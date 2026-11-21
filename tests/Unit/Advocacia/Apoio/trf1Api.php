<?php

use Illuminate\Support\Facades\Http;

/*
 * Respostas sintéticas da API JSON da consulta pública 2.x do TRF1, no envelope medido na origem em
 * 13/11/2026: {status, code, messages[], result, pageInfo}. Compartilhado pelo teste do provider e
 * pelo teste do motor.
 */

if (! function_exists('trf1ApiRelacao')) {
    /** Relação de `/v1/processos`. `$teto` escreve o aviso que a origem dá ao cortar em 300. */
    function trf1ApiRelacao(int $de, int $ate, bool $teto = false, string $movimento = 'Conclusos para decisão (14/10/2026 11:51:42)'): array
    {
        $itens = [];
        foreach ($de <= $ate ? range($de, $ate) : [] as $i) {
            $itens[] = ['idProcesso' => 'tok'.$i, 'numeroProcesso' => str_pad((string) $i, 7, '0', STR_PAD_LEFT).'-00.2025.4.01.3600',
                'classe' => 'PROCEDIMENTO COMUM CÍVEL', 'classeSigla' => 'ProceComCiv', 'assunto' => 'Tarifa',
                'ultimaMovimentacao' => $movimento,
                'partes' => ['poloAtivo' => ['nomeParte' => 'AUTOR '.$i, 'qntOutros' => 0, 'sigiloso' => false, 'suspenso' => false],
                    'poloPassivo' => ['nomeParte' => 'ENERGISA MATO GROSSO', 'qntOutros' => 1, 'sigiloso' => false, 'suspenso' => false]]];
        }

        return ['status' => 'ok', 'code' => '200',
            'messages' => $teto ? ['Sua consulta retornou muitos processos e somente os 300 primeiros serão exibidos. Por favor, refine sua pesquisa.'] : [],
            'result' => $itens, 'pageInfo' => ['current' => 1, 'last' => $itens === [] ? 0 : 1, 'size' => 300, 'count' => count($itens)]];
    }
}

if (! function_exists('trf1ApiProcesso')) {
    /** Relação de um processo só, como a busca por número devolve. */
    function trf1ApiProcesso(string $numero, string $movimento = 'Conclusos para decisão (14/10/2026 11:51:42)'): array
    {
        $r = trf1ApiRelacao(1, 1, false, $movimento);
        $r['result'][0]['numeroProcesso'] = $numero;
        $r['result'][0]['idProcesso'] = 'tok-'.$numero;

        return $r;
    }
}

if (! function_exists('trf1ApiColecao')) {
    /** Página `$pagina` (base zero) de uma coleção da ficha com `$total` itens de `$tamanho` em `$tamanho`. */
    function trf1ApiColecao(array $todos, int $pagina = 0, int $tamanho = 100): array
    {
        $fatia = array_slice($todos, $pagina * $tamanho, $tamanho);

        return ['status' => 'ok', 'code' => '200', 'messages' => [], 'result' => $fatia,
            'pageInfo' => ['current' => $pagina + 1, 'last' => (int) ceil(count($todos) / $tamanho), 'size' => $tamanho, 'count' => count($todos)]];
    }
}

if (! function_exists('trf1ApiFicha')) {
    /**
     * Rotas da ficha de um processo: dados, três polos e movimentações (21, mais recente primeiro,
     * a 1ª em 06/04/2026 — dia ≤ 12, para pegar inversão dia/mês).
     */
    function trf1ApiFicha(string $numero, int $movimentos = 21): array
    {
        $movs = [];
        for ($i = 0; $i < $movimentos; $i++) {
            $movs[] = ['movimento' => 'Movimento '.$i, 'movimentoExcluido' => false, 'documento' => null,
                'dataAtualizacao' => sprintf('%02d/04/2026 17:00:00', 6 - min($i, 5)), 'idDocumento' => null];
        }
        $parte = fn (string $p) => ['participante' => $p, 'nome' => $p, 'tipo' => 'X', 'situacao' => 'Ativo', 'principal' => true];

        return [
            '*/v1/processos/*/dados*' => Http::response(['status' => 'ok', 'code' => '200', 'messages' => [], 'result' => [
                'numeroProcesso' => $numero, 'dataDistribuicao' => '2026-02-11T10:20:30', 'classeJudicial' => 'AGRAVO DE INSTRUMENTO (202)',
                'assunto' => 'DIREITO PREVIDENCIÁRIO (195)', 'jurisdicao' => 'Tribunal Regional Federal da 1ª Região',
                'orgaoJulgador' => 'Gab. 04 - DESEMBARGADORA FEDERAL', 'orgaoJulgadorColegiado' => '2ª Turma']]),
            '*/v1/processos/*/poloAtivo*' => Http::response(trf1ApiColecao([$parte('UNIÃO FEDERAL (AGRAVANTE)')])),
            '*/v1/processos/*/poloPassivo*' => Http::response(trf1ApiColecao([$parte('FULANO DE TAL - CPF: ***.947.028-** (AGRAVADO)'),
                $parte('ADVOGADA - OAB MT4719-A (ADVOGADO)')])),
            '*/v1/processos/*/outrosInteressados*' => Http::response(trf1ApiColecao([])),
            '*/v1/processos/*/movimentacoes*' => Http::response(trf1ApiColecao($movs)),
        ];
    }
}

if (! function_exists('trf1Buscas')) {
    /** Buscas da relação (não a ficha), na ordem em que saíram. */
    function trf1Buscas(): Illuminate\Support\Collection
    {
        return collect(Http::recorded())->map(fn ($par) => $par[0])
            ->filter(fn ($r) => preg_match('#/consultapublica/api/v1/processos\?#', $r->url()) === 1)->values();
    }
}

if (! function_exists('trf1Query')) {
    /** @return array<string, string> */
    function trf1Query($request): array
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);

        return $q;
    }
}

defined('TRF1_API_1G') || define('TRF1_API_1G', 'pje1g-consultapublica.trf1.jus.br/consultapublica/api/v1/processos?*');
defined('TRF1_API_2G') || define('TRF1_API_2G', 'pje2g-consultapublica.trf1.jus.br/consultapublica/api/v1/processos?*');
