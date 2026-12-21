<?php

namespace App\Services\Api\BuscaNacional;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Support\Documento;
use App\Support\Monitoramento\TribunalCnj;
use App\Support\Uf;

/**
 * Resultado da busca processual nacional depois de terminada: a tela, o PDF e a planilha leem daqui.
 *
 * 🔴 Cada processo conta UMA vez, no tribunal do próprio número CNJ. O mesmo número vem por mais de uma
 * fonte (certidão eletrônica e física do TRT, 1º e 2º grau do TJBA, STJ) e somar linhas dava 1.923 onde
 * havia 1.564 (lote 1170, 24/11/2026).
 *
 * - O desfecho de cada pesquisa é o da API ({@see ProjecaoBuscaNacional}): duas leituras do mesmo lote
 *   não podem discordar.
 * - `nao_listados` = o que o tribunal contou e não listou (só a página 1 veio). Não dá para saber se
 *   repete, então entra no total do tribunal da fonte e é dito à parte.
 * - Estado = TJ e TRT de um estado só. TRT de dois estados, TRF e superiores ficam fora do mapa.
 * - BNDT (cadastro nacional) não é processo do TRT que emitiu a certidão: o número vale na origem dele.
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md §13.
 */
class ResultadoBuscaNacional
{
    public const ESFERAS = ['estadual' => 'Justiça Estadual', 'trabalhista' => 'Justiça do Trabalho', 'federal' => 'Justiça Federal', 'superior' => 'Tribunais superiores'];

    public function __construct(private readonly ProjecaoBuscaNacional $projecao) {}

    /** A página e o Estúdio contam o mesmo CNJ uma vez e incluem o que a origem só contou. */
    public function consolidar(array $pesquisas, array $dados): array
    {
        [$processos, $naoListados] = $this->processos($pesquisas, $dados);
        $tribunais = $this->tribunais($processos, $naoListados, $pesquisas);
        $total = array_sum(array_column($tribunais, 'n'));

        return compact('processos', 'naoListados', 'tribunais', 'total');
    }

    /** @return array<string, mixed> */
    public function montar(ConsultaLote $lote): array
    {
        $dados = [];
        $consultadoEm = $alvo = null;
        foreach (ConsultaResultado::with(['participante:id,razao_social', 'cliente:id,razao_social,nome'])
            ->where('consulta_lote_id', $lote->id)->get(['id', 'participante_id', 'cliente_id', 'resultado_dados', 'consultado_em']) as $linha) {
            $dados += is_array($linha->resultado_dados) ? $linha->resultado_dados : [];
            $consultadoEm ??= $linha->consultado_em;
            $alvo ??= $linha->participante?->razao_social ?: ($linha->cliente?->razao_social ?: $linha->cliente?->nome);
        }
        $pesquisas = array_values(array_filter($this->projecao->projetar($lote, $dados, $consultadoEm)['tribunais'] ?? [],
            fn (array $t): bool => $t['estado'] !== 'nao_executado'));

        ['processos' => $processos, 'naoListados' => $naoListados, 'tribunais' => $tribunais, 'total' => $total]
            = $this->consolidar($pesquisas, $dados);
        $documento = (string) ($lote->resultado_resumo['busca_nacional']['documento'] ?? '');

        $esferas = [];
        foreach (self::ESFERAS as $esfera => $nome) {
            $esferas[$esfera] = ['nome' => $nome, 'n' => array_sum(array_column(array_filter($tribunais, fn (array $t) => $t['esfera'] === $esfera), 'n')),
                'tribunais' => count(array_filter($tribunais, fn (array $t) => $t['esfera'] === $esfera))];
        }
        $siglas = array_values(array_unique(array_filter(array_map(fn (array $t) => (string) ($t['tribunal'] ?? $t['fonte']), $pesquisas))));
        $por = fn (array $estados): array => array_values(array_unique(array_map(fn (array $t) => (string) ($t['tribunal'] ?? $t['fonte']),
            array_filter($pesquisas, fn (array $t) => in_array($t['estado'], $estados, true)))));
        $respondeu = $por(['positiva', 'negativa', 'indeterminado']);
        $comProcesso = array_column($tribunais, 'sigla');
        $avisos = $this->avisos($pesquisas, $naoListados, $dados);
        [$ufs, $fora] = $this->mapa($tribunais, $pesquisas);
        $anos = [];
        foreach ($processos as $p) {
            if ($p['ano'] !== null) {
                $anos[$p['ano']] = ($anos[$p['ano']] ?? 0) + 1;
            }
        }
        ksort($anos);

        return [
            'alvo' => ['nome' => $alvo, 'documento' => $documento !== '' ? Documento::formatar($documento) : null, 'tipo' => strlen($documento) === 11 ? 'CPF' : 'CNPJ'],
            'consultado_em' => $consultadoEm,
            'total' => $total,
            'listados' => count($processos),
            'nao_listados' => array_sum($naoListados),
            'com_detalhe' => count(array_filter($processos, fn (array $p) => $p['classe'] !== null)),
            'bndt' => count(array_filter($processos, fn (array $p) => $p['bndt'])),
            'pesquisas' => ['previstas' => count($pesquisas), 'respondidas' => count(array_filter($pesquisas, fn (array $t) => $t['estado'] !== 'falhou'))],
            'tribunais_total' => count($siglas),
            'com_processo' => count($comProcesso),
            'sem_resposta' => array_values(array_diff($siglas, $respondeu)),
            'sem_processo' => array_values(array_diff($por(['negativa']), $comProcesso, $por(['indeterminado', 'positiva']))),
            'inconclusivos' => array_values(array_diff($por(['indeterminado']), $comProcesso)),
            'esferas' => $esferas,
            'tribunais' => $tribunais,
            'ufs' => $ufs,
            'fora_do_mapa' => $fora,
            'anos' => $anos,
            'avisos' => $avisos,
            'processos' => array_values($processos),
        ];
    }

    /**
     * Até `$max` linhas para o gráfico: os anos mais antigos viram uma só.
     *
     * @param  array<int, int>  $anos
     * @return array<int|string, int>
     */
    public static function anosResumidos(array $anos, int $max = 16): array
    {
        if (count($anos) <= $max) {
            return $anos;
        }
        $corte = array_keys($anos)[count($anos) - $max + 1];

        return ['até '.($corte - 1) => array_sum(array_filter($anos, fn (int $a) => $a < $corte, ARRAY_FILTER_USE_KEY))]
            + array_filter($anos, fn (int $a) => $a >= $corte, ARRAY_FILTER_USE_KEY);
    }

    /**
     * Uma entrada por processo, com o melhor detalhe entre as fontes que o listaram.
     *
     * @param  list<array<string, mixed>>  $pesquisas
     * @param  array<string, mixed>  $dados
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, int>}
     */
    private function processos(array $pesquisas, array $dados): array
    {
        $processos = $naoListados = $bndt = $deOutro = [];
        foreach ($pesquisas as $t) {
            // A certidão negativa do TRT também traz o BNDT, que é nacional.
            $bndt = [...$bndt, ...$this->bndtDe((array) ($dados[$t['fonte']] ?? []))];
            if ($t['estado'] !== 'positiva') {
                continue;
            }
            $sigla = (string) ($t['tribunal'] ?? $t['fonte']);
            $registros = array_values((array) ($t['registros'] ?? []));
            foreach ($registros as $i => $r) {
                $noBndt = ($r['orgao'] ?? null) === CeatDigitalTrtDiretaFonte::GRUPO_BNDT;
                $chave = $this->somar($processos, $r['processo'] ?? null, $t['fonte'].'#'.$i, $sigla, $this->projecao->segmentos($t['fonte'])[0] ?? '', $noBndt);
                if ($noBndt) {
                    continue;
                }
                if ($sigla !== $processos[$chave]['sigla']) {
                    $deOutro[] = [$chave, $sigla, $r];

                    continue;
                }
                $this->detalhar($processos[$chave], $r);
            }
            $faltam = (int) ($t['total_registros'] ?? 0) - count($registros);
            if ($faltam > 0) {
                $naoListados[$t['fonte']] = $faltam;
            }
        }
        // PDPJ ao lado da própria (TJMG): a base nacional conta de novo o que a própria já contou. Só soma o
        // que passar dos listados do tribunal e do não listado das outras fontes dele.
        foreach ($pesquisas as $t) {
            if (! isset($naoListados[$t['fonte']]) || ! $this->pdpjAoLado((string) $t['fonte'])) {
                continue;
            }
            $sigla = (string) ($t['tribunal'] ?? $t['fonte']);
            $jaContados = count(array_filter($processos, fn (array $p): bool => $p['sigla'] === $sigla));
            foreach ($pesquisas as $outra) {
                if ($outra['fonte'] !== $t['fonte'] && (string) ($outra['tribunal'] ?? $outra['fonte']) === $sigla) {
                    $jaContados += $naoListados[$outra['fonte']] ?? 0;
                }
            }
            $faltam = (int) $t['total_registros'] - $jaContados;
            if ($faltam > 0) {
                $naoListados[$t['fonte']] = $faltam;
            } else {
                unset($naoListados[$t['fonte']]);
            }
        }
        // O STJ lista o processo do TJ com a classe e o gabinete DELE: só vale sem o detalhe da origem, e dito.
        foreach ($deOutro as [$chave, $sigla, $r]) {
            if ($processos[$chave]['classe'] === null && $processos[$chave]['orgao'] === null) {
                $this->detalhar($processos[$chave], $r);
                $processos[$chave]['detalhe_de'] = $sigla;
            }
        }
        foreach ($bndt as $numero) {
            $this->somar($processos, $numero, 'bndt#'.$numero, '', '', true);
        }

        return [$processos, $naoListados];
    }

    private function pdpjAoLado(string $chave): bool
    {
        return in_array($chave, array_map(
            fn (string $s): string => PdpjProcessosFonte::PREFIXO.$s,
            (array) config('advocacia.pdpj_ao_lado_da_propria', []),
        ), true);
    }

    /**
     * Números do BNDT na certidão; nos blocos de antes de 24/11/2026 eles estão como se fossem uma vara.
     *
     * @return list<string>
     */
    private function bndtDe(array $bloco): array
    {
        $numeros = (array) ($bloco['bndt'] ?? []);
        foreach ((array) ($bloco['processos_por_vara'] ?? []) as $g) {
            if (is_array($g) && trim((string) ($g['vara'] ?? '')) === CeatDigitalTrtDiretaFonte::GRUPO_BNDT) {
                $numeros = [...$numeros, ...(array) ($g['processos'] ?? [])];
            }
        }

        return array_values(array_unique(array_map('strval', $numeros)));
    }

    /**
     * @param  array<string, mixed>  $processo
     * @param  array<string, mixed>  $r
     */
    private function detalhar(array &$processo, array $r): void
    {
        foreach (['classe', 'assunto', 'orgao'] as $campo) {
            $processo[$campo] ??= filled($r[$campo] ?? null) ? (string) $r[$campo] : null;
        }
        // Só a data: cada origem junta hora e forma ("13/11/2014 às 18:08 - Livre").
        $processo['distribuicao'] ??= preg_match('~\d{2}/\d{2}/\d{4}~', (string) ($r['distribuicao'] ?? ''), $m) ? $m[0]
            : (preg_match('~^(\d{4})-(\d{2})-(\d{2})~', (string) ($r['distribuicao'] ?? ''), $m) ? "$m[3]/$m[2]/$m[1]" : null);
    }

    /** @param  array<string, array<string, mixed>>  $processos */
    private function somar(array &$processos, ?string $numero, string $reserva, string $sigla, string $segmento, bool $bndt): string
    {
        $digitos = preg_replace('/\D/', '', (string) $numero) ?? '';
        $cnj = strlen($digitos) === 20;
        if ($cnj) {
            $segmento = substr($digitos, 13, 1).'.'.substr($digitos, 14, 2);
            $sigla = TribunalCnj::sigla($segmento);
        }
        $chave = $cnj ? $digitos : ($digitos !== '' ? $sigla.':'.$digitos : $reserva);
        $processos[$chave] ??= ['numero' => $cnj ? $this->mascara($digitos) : (filled($numero) ? trim((string) $numero) : null),
            'sigla' => $sigla, 'segmento' => $segmento, 'ano' => $cnj ? (int) substr($digitos, 9, 4) : null,
            'classe' => null, 'assunto' => null, 'orgao' => null, 'distribuicao' => null, 'detalhe_de' => null, 'fontes' => [], 'bndt' => false, 'so_bndt' => true];
        if ($bndt) {
            $processos[$chave]['bndt'] = true;
        } else {
            $processos[$chave]['so_bndt'] = false;
            $fonte = explode('#', $reserva)[0];
            if (! in_array($fonte, $processos[$chave]['fontes'], true)) {
                $processos[$chave]['fontes'][] = $fonte;
            }
        }

        return $chave;
    }

    /**
     * @param  array<string, array<string, mixed>>  $processos
     * @param  array<string, int>  $naoListados
     * @param  list<array<string, mixed>>  $pesquisas
     * @return list<array<string, mixed>>
     */
    private function tribunais(array $processos, array $naoListados, array $pesquisas): array
    {
        $tribunais = [];
        $abrir = function (string $sigla, string $segmento) use (&$tribunais): void {
            $tribunais[$sigla] ??= ['sigla' => $sigla, 'nome' => TribunalCnj::descricao($segmento), 'segmento' => $segmento, 'esfera' => $this->esfera($segmento),
                'uf' => $this->uf($segmento), 'n' => 0, 'listados' => 0, 'nao_listados' => 0, 'incompleto' => false, 'origens' => []];
        };
        foreach ($processos as $p) {
            $abrir($p['sigla'], $p['segmento']);
            $tribunais[$p['sigla']]['n']++;
            $tribunais[$p['sigla']]['listados']++;
        }
        foreach ($pesquisas as $t) {
            $sigla = (string) ($t['tribunal'] ?? $t['fonte']);
            $extra = $naoListados[$t['fonte']] ?? 0;
            if ($extra > 0) {
                $abrir($sigla, $this->projecao->segmentos($t['fonte'])[0] ?? '');
                $tribunais[$sigla]['n'] += $extra;
                $tribunais[$sigla]['nao_listados'] += $extra;
            }
            if ($t['estado'] === 'positiva' && isset($tribunais[$sigla])) {
                $tribunais[$sigla]['origens'][] = $this->origem($t);
                $tribunais[$sigla]['incompleto'] = $tribunais[$sigla]['incompleto'] || (bool) ($t['relacao_limitada'] ?? false);
            }
        }
        foreach ($tribunais as &$t) {
            $t['origens'] = array_values(array_unique($t['origens']));
        }
        unset($t);
        uasort($tribunais, fn (array $a, array $b) => ($b['n'] <=> $a['n']) ?: strnatcmp($a['sigla'], $b['sigla']));

        return array_values($tribunais);
    }

    /** @param  array<string, mixed>  $t */
    private function origem(array $t): string
    {
        return match (true) {
            str_starts_with($t['fonte'], 'ceat_trt_digital_nacional') => 'certidão eletrônica',
            str_starts_with($t['fonte'], 'ceat_trt_nacional') => 'certidão física',
            $t['grau'] === 3 => 'tribunal superior',
            $t['grau'] !== null => $t['grau'].'º grau',
            default => '1º e 2º grau',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $tribunais
     * @param  list<array<string, mixed>>  $pesquisas
     * @return array{0: array<string, array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function mapa(array $tribunais, array $pesquisas): array
    {
        $ufs = [];
        foreach (array_keys(PainelBuscaNacional::GRADE) as $uf) {
            $ufs[$uf] = ['nome' => Uf::nome($uf), 'n' => 0, 'aviso' => false];
        }
        ksort($ufs);
        $fora = [];
        foreach ($tribunais as $t) {
            if ($t['uf'] !== null && isset($ufs[$t['uf']])) {
                $ufs[$t['uf']]['n'] += $t['n'];
            } else {
                $fora[] = ['nome' => $t['sigla'], 'n' => $t['n']];
            }
        }
        foreach ($pesquisas as $t) {
            $uf = $this->uf($this->projecao->segmentos($t['fonte'])[0] ?? '');
            if ($t['estado'] === 'falhou' && $uf !== null && isset($ufs[$uf])) {
                $ufs[$uf]['aviso'] = true;
            }
        }

        return [$ufs, $fora];
    }

    /**
     * @param  list<array<string, mixed>>  $pesquisas
     * @param  array<string, int>  $naoListados
     * @param  array<string, mixed>  $dados
     * @return list<array<string, mixed>>
     */
    private function avisos(array $pesquisas, array $naoListados, array $dados): array
    {
        $avisos = ['falhou' => [], 'incompleto' => [], 'nao_listado' => []];
        foreach ($pesquisas as $t) {
            $base = ['sigla' => (string) ($t['tribunal'] ?? $t['fonte']), 'origem' => $this->origem($t), 'texto' => (string) ($t['mensagem'] ?? '')];
            if ($t['estado'] === 'falhou') {
                $avisos['falhou'][] = ['tipo' => 'falhou'] + $base;
            } elseif ($t['estado'] === 'positiva' && isset($naoListados[$t['fonte']])) {
                $n = $naoListados[$t['fonte']];
                $avisos['nao_listado'][] = ['tipo' => 'nao_listado', 'texto' => 'O tribunal contou mais '.number_format($n, 0, ',', '.').($n === 1 ? ' processo' : ' processos').' além dos listados aqui.'] + $base;
            } elseif ($t['estado'] === 'positiva' && ($t['relacao_limitada'] ?? false)) {
                $avisos['incompleto'][] = ['tipo' => 'incompleto', 'texto' => $this->periodosFaltando((array) ($dados[$t['fonte']]['periodos_pendentes'] ?? [])) ?? $base['texto']] + $base;
            }
        }

        return array_merge(...array_values($avisos));
    }

    /** O buraco da lista por período de autuação (PJe do TJBA), dito em números. */
    private function periodosFaltando(array $periodos): ?string
    {
        $periodos = array_values(array_filter($periodos, 'is_array'));
        if ($periodos === []) {
            return null;
        }
        $faltam = 0;
        $piso = false;
        foreach ($periodos as $p) {
            $faltam += isset($p['declarados']) ? max(0, (int) $p['declarados'] - (int) ($p['entregues'] ?? 0)) : 0;
            $piso = $piso || ! isset($p['declarados']) || ($p['limitada'] ?? false);
        }
        $br = fn (string $iso): string => implode('/', array_reverse(explode('-', $iso)));
        $de = $br((string) min(array_column($periodos, 'de') ?: ['']));
        $ate = $br((string) max(array_column($periodos, 'ate') ?: ['']));
        $quando = count($periodos) === 1 ? '1 período' : count($periodos).' períodos';

        return ($faltam > 0 ? ($faltam === 1 ? 'Falta ' : 'Faltam ').($piso ? 'ao menos ' : '').number_format($faltam, 0, ',', '.').($faltam === 1 ? ' processo' : ' processos').' de ' : 'A lista não cobre ')
            .$quando.' de autuação'.($de === $ate ? ' ('.$de.')' : ' entre '.$de.' e '.$ate).'. O tribunal não mostra todos numa busca por documento.';
    }

    private function esfera(string $segmento): string
    {
        return match (substr($segmento, 0, 1)) {
            '8' => 'estadual', '5' => 'trabalhista', '4' => 'federal', default => 'superior',
        };
    }

    /** UF do TJ ou do TRT de um estado só; TRT de dois estados, TRF e superiores não têm uma. */
    private function uf(string $segmento): ?string
    {
        $ufs = match (substr($segmento, 0, 1)) {
            '8' => TribunalCnj::ufs($segmento),
            '5' => CoberturaBuscaNacional::ufsDoTrt((int) substr($segmento, 2)),
            default => [],
        };

        return count($ufs) === 1 ? array_values($ufs)[0] : null;
    }

    private function mascara(string $d): string
    {
        return substr($d, 0, 7).'-'.substr($d, 7, 2).'.'.substr($d, 9, 4).'.'.substr($d, 13, 1).'.'.substr($d, 14, 2).'.'.substr($d, 16);
    }
}
