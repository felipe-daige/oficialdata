<?php

namespace App\Services\Relatorios;

use App\Services\Cartorio\LeituraMatricula;
use Illuminate\Support\Str;

/**
 * Quem a matrícula mostra e o pedido não informou, e quais processos dos ônus abrir (Felipe, 14/12/2026:
 * "precisa de tudo isso sim pra ter o sistema mais completo de todos"). Só PLANEJA: quem executa é o
 * relatório (hoje o Posso comprar?, `ExecutarRelatorioImovel`). Regra pura, sem IA nem rede.
 *
 * - Co-dono: proprietário atual que nenhum vendedor informado casa (CPF, ou nome completo sem CPF).
 * - Cônjuge: o da qualificação do dono, em comunhão ou com regime não escrito; em separação de bens,
 *   fica fora (pode não precisar assinar). Cônjuge que também é dono vira um co-dono só.
 * - Nunca por nome: sem CPF/CNPJ de DV válido, a pessoa fica fora com `sem_documento`.
 * - Teto (`relatorios.imovel.pessoas_matricula_max`) soma vendedores extras informados e achados; o
 *   vendedor principal não conta. Processos: só ônus vigente com número CNJ, até
 *   `relatorios.imovel.processos_onus_max`, sem repetir o mesmo processo.
 */
final class PessoasDaMatricula
{
    public const TIPOS_ONUS_PROCESSO = ['penhora', 'arresto', 'sequestro', 'indisponibilidade', 'acao_averbada'];

    /**
     * @param  array<string,mixed>  $leitura  leitura concluída (`LeituraMatricula`)
     * @param  list<array{documento: string, nome: string}>  $informados  vendedores do pedido
     * @return array{
     *   pessoas: list<array{documento: string, nome: string, tipo_pessoa: string, papel: string, vinculo: string, ato: string}>,
     *   fora: list<array{nome: string, documento: ?string, papel: string, vinculo: string, motivo: string}>,
     *   processos: list<array{numero: string, ato: string, tipo_onus: string, credor: ?string}>,
     *   processos_fora: list<array{numero: ?string, ato: string, tipo_onus: string, motivo: string}>
     * }
     */
    public function planejar(array $leitura, array $informados, string $modo = 'compra'): array
    {
        [$pessoas, $fora] = $this->pessoas((array) ($leitura['proprietarios_atuais'] ?? []), $informados, $modo === 'fiador', in_array($modo, ['escritura', 'vigia'], true));
        [$processos, $processosFora] = $this->processos((array) ($leitura['onus_vigentes'] ?? []));

        return ['pessoas' => $pessoas, 'fora' => $fora, 'processos' => $processos, 'processos_fora' => $processosFora];
    }

    /** O motivo de quem (ou de qual processo) ficou de fora, em palavras, para o PDF e a tela. */
    public static function motivoTexto(?string $motivo): string
    {
        return match ($motivo) {
            'sem_documento' => 'CPF ou CNPJ ilegível na matrícula',
            'acima_do_limite' => 'Acima do limite de '.(int) config('relatorios.imovel.pessoas_matricula_max', 3).' pessoas por pedido',
            'separacao_de_bens' => 'Casamento com separação de bens: pode não precisar assinar',
            'numero_antigo' => 'Número anterior ao padrão nacional: confira no tribunal',
            'tribunal_nao_atendido' => 'Tribunal sem consulta automática: confira no tribunal',
            'processo_acima_do_limite' => 'Acima do limite de '.(int) config('relatorios.imovel.processos_onus_max', 5).' processos por pedido',
            'sem_resposta' => 'O tribunal não respondeu: confira no tribunal',
            default => (string) $motivo,
        };
    }

    /** true = comunhão (parcial ou universal) ou regime não escrito; false = separação de bens. */
    /**
     * O plano dos processos no formato gravado no pedido: os de dentro com `pendente` (o job lê pelo
     * número), os de fora já com o motivo. Status `pronto` quando não há o que ler.
     *
     * @return array{0: list<array<string,mixed>>, 1: string}
     */
    public static function processosParaGravar(array $plano): array
    {
        $vazio = ['tribunal' => null, 'consultado' => false, 'motivo' => null, 'classe' => null, 'situacao' => null, 'valor' => null,
            'partes' => [], 'ultima_movimentacao' => null];
        $pendentes = array_map(fn ($p) => ['numero' => $p['numero'], 'tribunal' => \App\Models\Processo::tribunalDoNumero($p['numero'])] + $vazio
            + ['ato' => $p['ato'], 'tipo_onus' => $p['tipo_onus'], 'credor' => $p['credor'], 'pendente' => true], (array) ($plano['processos'] ?? []));
        $fora = array_map(fn ($p) => ['numero' => $p['numero'], 'motivo' => $p['motivo']] + $vazio
            + ['ato' => $p['ato'], 'tipo_onus' => $p['tipo_onus'], 'credor' => null], (array) ($plano['processos_fora'] ?? []));

        return [array_merge($pendentes, $fora), $pendentes === [] ? 'pronto' : 'pendente'];
    }

    public static function consultaConjuge(?string $regime): bool
    {
        return ! self::separacaoConvencional($regime);
    }

    /**
     * Só a separação convencional (pacto antenupcial: "total", "absoluta", "convencional") dispensa a
     * assinatura do cônjuge. A obrigatória (ou "legal") não: STJ, REsp 1.163.074, e Súmula 377 do STF.
     */
    public static function separacaoConvencional(?string $regime): bool
    {
        $r = Str::lower(Str::ascii((string) $regime));

        return str_contains($r, 'separa') && ! str_contains($r, 'obrigat') && ! str_contains($r, 'legal');
    }

    /**
     * Se o cônjuge precisa assinar (CC art. 1.647: venda e fiança), pelo que a qualificação do dono diz.
     * `exigida`: casado (estado civil, regime ou cônjuge escrito) fora da separação convencional;
     * `dispensada`: separação convencional; `null`: não casado ou nada escrito (a matrícula pode estar
     * desatualizada, quem chama decide o aviso genérico). União estável: `null` (Súmula 332 é do casamento).
     */
    public static function outorgaConjugal(array $dono): ?string
    {
        $civil = Str::lower(Str::ascii((string) ($dono['estado_civil'] ?? '')));
        $regime = trim((string) ($dono['regime_bens'] ?? ''));
        $conjuge = trim((string) data_get($dono, 'conjuge.nome', ''));
        $casado = str_contains($civil, 'casad') && ! str_contains($civil, 'descasad');
        $naoCasado = $civil !== '' && ! $casado;
        if ($naoCasado || (! $casado && $regime === '' && $conjuge === '')) {
            return null;
        }

        return self::separacaoConvencional($regime) ? 'dispensada' : 'exigida';
    }

    /**
     * @param  list<array<string,mixed>>  $donos
     * @param  list<array{documento: string, nome: string}>  $informados
     * @return array{0: list<array<string,mixed>>, 1: list<array<string,mixed>>}
     */
    /**
     * @param  bool  $soConjugeDoInformado  fiador: o cônjuge de outro dono não muda nada para a fiança.
     * @param  bool  $tetoCheio  kit e vigia: o teto vale só para os achados (o digitado a mais é cobrado à parte).
     */
    private function pessoas(array $donos, array $informados, bool $soConjugeDoInformado = false, bool $tetoCheio = false): array
    {
        $docsInformados = array_filter(array_map(fn ($i) => self::doc($i['documento'] ?? null), $informados));
        $nomesInformados = array_filter(array_map(fn ($i) => ConferenciaVendedor::normalizarNome((string) ($i['nome'] ?? '')), $informados));
        $informado = fn (?string $doc, string $nome) => ($doc !== null && in_array($doc, $docsInformados, true))
            || ($doc === null && $nome !== '' && in_array(ConferenciaVendedor::normalizarNome($nome), $nomesInformados, true));

        $donos = array_values(array_filter($donos, 'is_array'));
        $docsDonos = array_filter(array_map(fn ($d) => self::doc($d['documento'] ?? null), $donos));
        $nomesDonos = array_map(fn ($d) => ConferenciaVendedor::normalizarNome((string) ($d['nome'] ?? '')), $donos);

        // Dono que é cônjuge de outro dono: o vínculo diz isso, e ele não entra de novo como cônjuge.
        $conjugeDe = [];
        foreach ($donos as $d) {
            $c = (array) ($d['conjuge'] ?? []);
            $cDoc = self::doc($c['documento'] ?? null);
            $cNome = ConferenciaVendedor::normalizarNome((string) ($c['nome'] ?? ''));
            foreach ($donos as $j => $outro) {
                if (($cDoc !== null && $cDoc === self::doc($outro['documento'] ?? null)) || ($cDoc === null && $cNome !== '' && $cNome === $nomesDonos[$j])) {
                    $conjugeDe[$j] ??= (string) ($d['nome'] ?? '');
                }
            }
        }

        $candidatos = [];
        $fora = [];
        foreach ($donos as $j => $d) {
            $doc = self::doc($d['documento'] ?? null);
            $nome = trim((string) ($d['nome'] ?? ''));
            if ($informado($doc, $nome)) {
                continue;
            }
            $vinculo = ($d['fracao'] ?? null) ? $d['fracao'].' do imóvel' : 'também é dono';
            if (isset($conjugeDe[$j])) {
                $vinculo .= ', cônjuge de '.$conjugeDe[$j];
            }
            $base = ['nome' => $nome, 'papel' => 'co_dono', 'vinculo' => $vinculo];
            if ($doc === null) {
                $fora[] = $base + ['documento' => null, 'motivo' => 'sem_documento'];
            } else {
                $candidatos[] = $base + ['documento' => $doc, 'ato' => (string) ($d['ato'] ?? '')];
            }
        }

        $vistos = array_fill_keys($docsDonos, true);
        foreach ($donos as $d) {
            $c = $d['conjuge'] ?? null;
            if (! is_array($c) || trim((string) ($c['nome'] ?? '')) === '') {
                continue;
            }
            if ($soConjugeDoInformado && ! $informado(self::doc($d['documento'] ?? null), trim((string) ($d['nome'] ?? '')))) {
                continue;
            }
            $doc = self::doc($c['documento'] ?? null);
            $nome = trim((string) $c['nome']);
            // Cônjuge que é dono já saiu acima; que é vendedor informado já é consultado.
            if (($doc !== null && isset($vistos[$doc])) || in_array(ConferenciaVendedor::normalizarNome($nome), $nomesDonos, true) || $informado($doc, $nome)) {
                continue;
            }
            $base = ['nome' => $nome, 'papel' => 'conjuge', 'vinculo' => 'cônjuge de '.trim((string) ($d['nome'] ?? ''))];
            if (! self::consultaConjuge($d['regime_bens'] ?? null)) {
                $fora[] = $base + ['documento' => $doc, 'motivo' => 'separacao_de_bens'];
            } elseif ($doc === null) {
                $fora[] = $base + ['documento' => null, 'motivo' => 'sem_documento'];
            } else {
                $candidatos[] = $base + ['documento' => $doc, 'ato' => (string) ($d['ato'] ?? '')];
            }
            if ($doc !== null) {
                $vistos[$doc] = true;
            }
        }

        // Kit: o vendedor digitado a mais paga R$ 29, então não come vaga de quem a matrícula mostra.
        $vagas = max(0, (int) config('relatorios.imovel.pessoas_matricula_max', 3) - ($tetoCheio ? 0 : max(0, count($informados) - 1)));
        $pessoas = [];
        foreach ($candidatos as $c) {
            if (count($pessoas) >= $vagas) {
                $fora[] = ['nome' => $c['nome'], 'documento' => $c['documento'], 'papel' => $c['papel'], 'vinculo' => $c['vinculo'], 'motivo' => 'acima_do_limite'];

                continue;
            }
            $pessoas[] = ['documento' => $c['documento'], 'nome' => $c['nome'], 'tipo_pessoa' => strlen($c['documento']) === 11 ? 'PF' : 'PJ',
                'papel' => $c['papel'], 'vinculo' => $c['vinculo'], 'ato' => $c['ato']];
        }

        return [$pessoas, $fora];
    }

    /**
     * @param  list<array<string,mixed>>  $onus
     * @return array{0: list<array<string,mixed>>, 1: list<array<string,mixed>>}
     */
    private function processos(array $onus): array
    {
        $max = max(0, (int) config('relatorios.imovel.processos_onus_max', 5));
        $processos = [];
        $fora = [];
        $vistos = [];
        foreach ($onus as $o) {
            if (! is_array($o) || ! in_array($o['tipo'] ?? null, self::TIPOS_ONUS_PROCESSO, true) || trim((string) ($o['processo'] ?? '')) === '') {
                continue;
            }
            $bruto = trim((string) $o['processo']);
            $ato = (string) ($o['ato'] ?? '');
            $tipo = (string) $o['tipo'];
            $cnj = self::cnj($bruto);
            if ($cnj === null) {
                $fora[] = ['numero' => $bruto, 'ato' => $ato, 'tipo_onus' => $tipo, 'motivo' => 'numero_antigo'];

                continue;
            }
            if (isset($vistos[$cnj])) {
                continue;
            }
            $vistos[$cnj] = true;
            if (count($processos) >= $max) {
                $fora[] = ['numero' => $cnj, 'ato' => $ato, 'tipo_onus' => $tipo, 'motivo' => 'acima_do_limite'];

                continue;
            }
            $processos[] = ['numero' => $cnj, 'ato' => $ato, 'tipo_onus' => $tipo, 'credor' => ($o['credor'] ?? null) ?: null];
        }

        return [$processos, $fora];
    }

    /** Número CNJ (NNNNNNN-DD.AAAA.J.TR.OOOO, com ou sem pontuação) em 20 dígitos; outro formato = null. */
    private static function cnj(string $numero): ?string
    {
        $limpo = preg_replace('/\s+/', '', $numero) ?? '';
        if (preg_match('/^\d{7}-?\d{2}\.?\d{4}\.?\d\.?\d{2}\.?\d{4}$/', $limpo) !== 1) {
            return null;
        }

        return preg_replace('/\D/', '', $limpo);
    }

    private static function doc(mixed $doc): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $doc) ?? '';

        return $digitos !== '' && LeituraMatricula::documentoValido($digitos) ? $digitos : null;
    }
}
