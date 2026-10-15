<?php

namespace App\Services\Consultas\Tjmt;

use App\Models\Processo;
use App\Support\Oab;

/**
 * Item/detalhe da Consulta Processual do TJMT → registro `processos[]` (contrato e-SAJ).
 *
 * Puro: não faz HTTP. Contrato medido em 2026-10-15 — docs/provedores/tjmt/consulta-processual.md.
 *
 * - O mesmo processo chega pela BUSCA (`ProcessosJudiciais/v2`: tem `dataHoraInicio` e
 *   `orgaoJulgador` em texto) e pelo DETALHE (`ProcessosJudiciais/{numero}/{codigo}`: tem `eventos`,
 *   `assuntos`, `localidade` e `orgaoJulgador` em objeto). O registro nasce do item e o detalhe
 *   completa por cima.
 * - Polo pelo rótulo da origem (`AGRAVANTE`, `Réu(s)`, `Indiciado(a)`), declarado em
 *   `partes_rotulos` — a base aceita universo aberto de rótulos.
 * - CPF de pessoa física sai MASCARADO em `partes_documentos`; CNPJ sai inteiro.
 * - Sem a ficha, a trilha não foi servida: `movimentacoes_nao_servidas`, nunca "0 movimentações".
 */
final class TjmtProcessoMapper
{
    /** `idSistema` da origem (lido do bundle do SPA em 2026-10-15). */
    public const SISTEMAS = [1 => 'PJe', 2 => 'PJe', 5 => 'Apolo', 9 => 'Projudi'];

    /** Chaves do registro que um rótulo de parte não pode sobrescrever. */
    private const RESERVADAS = [
        'processo', 'codigo_processo', 'grau', 'sistema_origem', 'classe', 'assunto', 'foro', 'vara',
        'juiz', 'relator', 'valor_acao', 'normalizado_valor_acao', 'distribuicao', 'situacao',
        'partes_rotulos', 'partes_documentos', 'parte_consultada', 'parte_consultada_polo',
        'identidade_confirmada', 'ultimas_movimentacoes', 'leitura_rasa', 'movimentacoes_nao_servidas',
        'ficha_restrita', 'oab_nao_confirmada', 'ultimo_evento_em',
    ];

    /**
     * @param  array<string, mixed>  $item  item de `ProcessosJudiciais/v2`
     * @param  array<string, mixed>|null  $detalhe  `ProcessosJudiciais/{numero}/{codigo}`
     * @return array<string, mixed>
     */
    public function registro(array $item, ?array $detalhe = null, ?string $documentoAlvo = null): array
    {
        $fonte = $detalhe === null ? $item : $detalhe + $item;
        $numero = preg_replace('/\D/', '', (string) ($fonte['numeroUnico'] ?? '')) ?? '';
        $grau = (int) ($fonte['idGrauJurisdicao'] ?? 0) === 2 ? 2 : 1;
        $idSistema = (int) ($fonte['idSistema'] ?? 0);

        $base = [
            'processo' => (string) Processo::formatarNumero($numero),
            'codigo_processo' => preg_replace('/\D/', '', (string) ($fonte['codigoProcesso'] ?? '')) ?? '',
            'grau' => $grau,
            'sistema_origem' => self::SISTEMAS[$idSistema] ?? 'Sistema '.$idSistema,
        ];

        if (($fonte['segredo'] ?? false) === true) {
            // Leitura RASA: a persistência só preenche o que falta — processo monitorado que vira
            // sigiloso não perde a ficha já lida — e o card diz "não servidas", nunca "0".
            return $base + ['situacao' => 'Segredo de justiça', 'ficha_restrita' => true,
                'leitura_rasa' => true, 'movimentacoes_nao_servidas' => true];
        }

        $registro = $base + array_filter([
            'classe' => trim((string) data_get($fonte, 'classe.nome', '')),
            'assunto' => $this->assunto($detalhe),
            'foro' => $this->foro($fonte, $grau),
            'vara' => $this->orgao($fonte['orgaoJulgador'] ?? null),
            'distribuicao' => $this->dataHora((string) ($item['dataHoraInicio'] ?? '')),
            'situacao' => ($fonte['arquivado'] ?? false) === true ? 'Arquivado' : '',
        ], fn (string $v) => $v !== '');

        $valor = (float) ($fonte['valorCausa'] ?? 0);
        if ($valor > 0) {
            $registro['valor_acao'] = 'R$ '.number_format($valor, 2, ',', '.');
            $registro['normalizado_valor_acao'] = $valor;
        }

        // `Y-m-d` da movimentação mais recente: decide qual instância de um mesmo número vence
        // na persistência (ver `TjmtConsultaProcessualProvider::ordenarInstancias`).
        if (($ultimo = $this->ultimoEvento($item, $detalhe)) !== '') {
            $registro['ultimo_evento_em'] = $ultimo;
        }

        $registro += $this->partes((array) ($fonte['partes'] ?? []), $documentoAlvo);

        if ($detalhe !== null) {
            $registro['ultimas_movimentacoes'] = $this->movimentacoes((array) ($detalhe['eventos'] ?? []));
        } else {
            $registro['leitura_rasa'] = true;
            $registro['movimentacoes_nao_servidas'] = true;
        }

        return $registro;
    }

    /**
     * A grafia da origem é desta OAB? Número igual (sem zeros à esquerda) e, se a origem escreveu
     * uma UF, a UF do alvo. Medido em 2026-10-15: `20607`, `20.607`, `15695/MT`, `GO 21.287`,
     * `27595/O` — sufixo de uma letra não é UF.
     */
    public static function oabCasa(string $daOrigem, Oab $alvo): bool
    {
        $maiusculo = strtoupper($daOrigem);
        $numero = ltrim(preg_replace('/\D/', '', $maiusculo) ?? '', '0');

        if ($numero === '' || $numero !== $alvo->numero) {
            return false;
        }

        preg_match_all('/[A-Z]{2}/', preg_replace('/^\s*OAB/', '', $maiusculo) ?? '', $m);

        return $m[0] === [] || in_array($alvo->uf, $m[0], true);
    }

    /**
     * O item veio de uma busca por OAB: o advogado de mesmo número é o do alvo?
     *
     * `confirmada` = algum advogado casa (identidade = CPF dele, ou o nome sem CPF);
     * `outra_uf` = só há advogado de mesmo número com OUTRA UF escrita — descartável;
     * `ausente` = nenhum advogado de mesmo número publicado — o item fica, marcado.
     *
     * @return array{0: 'confirmada'|'outra_uf'|'ausente', 1: list<string>}
     */
    public static function conferirOab(array $item, Oab $alvo): array
    {
        $identidades = [];
        $outraUf = false;

        foreach ((array) ($item['partes'] ?? []) as $parte) {
            foreach ((array) ($parte['advogados'] ?? []) as $advogado) {
                $documentos = collect((array) ($advogado['documentos'] ?? []));
                $oab = $documentos->firstWhere('descricaoTipo', 'OAB')['numero'] ?? null;

                if (! is_string($oab) || ltrim(preg_replace('/\D/', '', $oab) ?? '', '0') !== $alvo->numero) {
                    continue;
                }

                if (! self::oabCasa($oab, $alvo)) {
                    $outraUf = true;

                    continue;
                }

                $cpf = preg_replace('/\D/', '', (string) ($documentos->firstWhere('descricaoTipo', 'CPF')['numero'] ?? '')) ?? '';
                $identidades[$cpf !== '' ? $cpf : trim((string) ($advogado['nome'] ?? ''))] = true;
            }
        }

        if ($identidades !== []) {
            return ['confirmada', array_map('strval', array_keys($identidades))];
        }

        return [$outraUf ? 'outra_uf' : 'ausente', []];
    }

    /**
     * Polos pelo rótulo da origem, documentos (CPF mascarado) e a parte consultada.
     *
     * @param  list<mixed>  $partes
     * @return array<string, mixed>
     */
    private function partes(array $partes, ?string $documentoAlvo): array
    {
        $alvo = preg_replace('/\D/', '', (string) $documentoAlvo) ?? '';
        $polos = [];
        $documentos = [];
        $nomeAlvo = null;
        $polosDoAlvo = [];

        foreach ($partes as $parte) {
            if (! is_array($parte)) {
                continue;
            }

            $nome = trim((string) ($parte['nome'] ?? ''));
            $rotulo = $this->rotulo((string) data_get($parte, 'tipo.descricao', ''));

            if ($nome === '' || $rotulo === '') {
                continue;
            }

            $polos[$rotulo][$nome] = true;

            $crus = [];
            foreach ((array) ($parte['documentos'] ?? []) as $doc) {
                $tipo = strtoupper(trim((string) ($doc['descricaoTipo'] ?? '')));
                $num = preg_replace('/\D/', '', (string) ($doc['numero'] ?? '')) ?? '';

                if (in_array($tipo, ['CPF', 'CNPJ'], true) && $num !== '') {
                    $crus[$tipo] = $num;
                }
            }

            if ($alvo !== '' && in_array($alvo, $crus, true)) {
                $nomeAlvo ??= $nome;
                $polosDoAlvo[$rotulo] = true;
            }

            $advogados = [];
            foreach ((array) ($parte['advogados'] ?? []) as $advogado) {
                $oab = collect((array) ($advogado['documentos'] ?? []))->firstWhere('descricaoTipo', 'OAB')['numero'] ?? null;
                $advogados[] = array_filter([
                    'nome' => trim((string) ($advogado['nome'] ?? '')),
                    'oab' => is_string($oab) ? trim($oab) : '',
                ], fn (string $v) => $v !== '');
            }

            $documentos[] = array_filter([
                'nome' => $nome,
                'polo' => $rotulo,
                'documentos' => array_map(fn (string $n) => strlen($n) === 11 ? self::mascararCpf($n) : $n, $crus),
                'advogados' => array_values(array_filter($advogados)),
            ], fn ($v) => $v !== [] && $v !== '');
        }

        $saida = [];
        foreach ($polos as $rotulo => $nomes) {
            $saida[$rotulo] = implode('; ', array_keys($nomes));
        }
        $saida['partes_rotulos'] = array_map('strval', array_keys($polos));

        if ($documentos !== []) {
            $saida['partes_documentos'] = $documentos;
        }

        if ($alvo !== '') {
            $saida['identidade_confirmada'] = $nomeAlvo !== null;

            if ($nomeAlvo !== null) {
                $saida['parte_consultada'] = $nomeAlvo;
                $saida['parte_consultada_polo'] = $this->primeiraMaiuscula(implode(' e ', array_keys($polosDoAlvo)));
            }
        }

        return $saida;
    }

    /** @return list<array{data: string, movimento: string, evento?: int}> */
    private function movimentacoes(array $eventos): array
    {
        $eventos = array_values(array_filter($eventos, 'is_array'));
        usort($eventos, fn (array $a, array $b) => strcmp((string) ($b['data'] ?? ''), (string) ($a['data'] ?? '')));

        $saida = [];
        foreach ($eventos as $evento) {
            $texto = trim(preg_replace('/\s+/u', ' ', (string) ($evento['descricao'] ?? '')) ?? '');

            if ($texto === '' || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) ($evento['data'] ?? ''), $m)) {
                continue;
            }

            $saida[] = array_filter([
                'data' => "{$m[3]}/{$m[2]}/{$m[1]}",
                'movimento' => $texto,
                'evento' => isset($evento['idProcessoEvento']) ? (int) $evento['idProcessoEvento'] : null,
            ], fn ($v) => $v !== null);
        }

        return $saida;
    }

    /** A data mais recente da trilha da ficha; sem ficha, a do último evento da busca. */
    private function ultimoEvento(array $item, ?array $detalhe): string
    {
        $datas = array_map(
            fn ($evento) => is_array($evento) ? substr((string) ($evento['data'] ?? ''), 0, 10) : '',
            $detalhe !== null ? (array) ($detalhe['eventos'] ?? []) : [$item['ultimoEvento'] ?? null],
        );
        $datas = array_filter($datas, fn (string $d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d));

        return $datas === [] ? '' : max($datas);
    }

    private function assunto(?array $detalhe): string
    {
        $assuntos = array_values(array_filter((array) ($detalhe['assuntos'] ?? []), 'is_array'));

        foreach ($assuntos as $assunto) {
            if (($assunto['principal'] ?? false) === true) {
                return trim((string) ($assunto['descricao'] ?? ''));
            }
        }

        return trim((string) ($assuntos[0]['descricao'] ?? ''));
    }

    /** 1º grau: a comarca (`jurisdicao`). 2º grau: a sede (`localidade`, só no detalhe). */
    private function foro(array $fonte, int $grau): string
    {
        return trim((string) ($grau === 2 ? data_get($fonte, 'localidade.descricao', '') : data_get($fonte, 'jurisdicao.nome', '')));
    }

    /** Na busca o órgão é texto; no detalhe é objeto com `nome`. */
    private function orgao(mixed $orgao): string
    {
        return trim((string) (is_array($orgao) ? ($orgao['nome'] ?? '') : ($orgao ?? '')));
    }

    /** `2026-07-28T20:45:36.823` → `28/07/2026 20:45` (o formato que `ProcessosDeRelacaoSimples` lê). */
    private function dataHora(string $iso): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/', $iso, $m) ? "{$m[3]}/{$m[2]}/{$m[1]} {$m[4]}:{$m[5]}" : '';
    }

    private function rotulo(string $descricao): string
    {
        $rotulo = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $descricao) ?? ''));

        return in_array($rotulo, self::RESERVADAS, true) ? 'parte '.$rotulo : $rotulo;
    }

    private function primeiraMaiuscula(string $texto): string
    {
        return mb_strtoupper(mb_substr($texto, 0, 1)).mb_substr($texto, 1);
    }

    private static function mascararCpf(string $cpf): string
    {
        return '***.'.substr($cpf, 3, 3).'.'.substr($cpf, 6, 3).'-**';
    }
}
