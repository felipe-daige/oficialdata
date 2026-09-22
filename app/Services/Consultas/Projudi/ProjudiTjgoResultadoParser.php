<?php

namespace App\Services\Consultas\Projudi;

/**
 * Lê a RELAÇÃO da consulta pública do Projudi (TJGO) — "Pública processual"
 * (`BuscaProcesso?TipoConsultaProcesso=24`) — e devolve `data[0].processos[]`.
 *
 * ## Por que é OUTRO parser, e não o do TJPR
 *
 * O TJGO roda Projudi "de fábrica", não o fork SCMPP do TJPR: markup diferente (`<div
 * class='coluna15'><b>RÓTULO</b></div><div class='coluna80'>NOME</div>` em vez de
 * `<font>RÓTULO:</font><ul><li>`), sem coluna de classe/assunto, distribuição em `d/m/Y H:i:s`
 * (não ISO) e paginação por lista de links `buscaPublica(N)`, não por texto declarado.
 *
 * 🔴 **A busca é ÚNICA para 1º e 2º grau** — o link da vitrine diz "Consultar Processos de 1º e
 * 2º grau" (`TipoConsultaProcesso=24`) e a linha não carrega nenhum marcador de instância. Por
 * isso este parser NUNCA escreve a chave `grau`: inventar um valor seria afirmar o que a origem
 * não declarou. Pela mesma razão não há `classe`/`assunto` — a relação não traz essas colunas;
 * elas moram na ficha (atrás de `Id_Processo`, POST, não GET simples — completação é passo à
 * parte, como no TJPR e no eproc).
 *
 * Medido em 2026-09-22, alvo `00000000000191` (Banco do Brasil): 15 processos na página 1 de
 * 1.945. Ver docs/provedores/tjgo-projudi/smokes.md.
 */
class ProjudiTjgoResultadoParser
{
    /**
     * @return array{processos: list<array<string, mixed>>, tem_mais_paginas: bool, nada_consta: bool}
     */
    public function processos(string $html, string $baseUrl): array
    {
        $html = str_replace("\r", '', $html);

        if (stripos($html, "mensagemErro = 'Nenhum Processo foi localizado") !== false) {
            return ['processos' => [], 'tem_mais_paginas' => false, 'nada_consta' => true];
        }

        if (! preg_match('#<tbody id="tabListaProcesso">(.*?)</tbody>#si', $html, $mBody)) {
            return ['processos' => [], 'tem_mais_paginas' => false, 'nada_consta' => false];
        }

        $processos = [];
        $blocos = preg_split('#(?=<tr class="TabelaLinha)#i', $mBody[1]);

        foreach ($blocos as $bloco) {
            if (! preg_match('#<td\s*>\s*(\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4})\s*</td>#', $bloco, $mNum)) {
                continue;
            }

            $registro = ['processo' => $mNum[1]];

            $rotulos = [];
            foreach ($this->partes($bloco) as [$chave, $nome]) {
                $registro[$chave] = $nome;
                $rotulos[] = $chave;
            }
            if ($rotulos !== []) {
                $registro['partes_rotulos'] = $rotulos;
            }

            if (($distribuicao = $this->distribuicao($bloco)) !== null) {
                $registro['distribuicao'] = $distribuicao;
            }

            $processos[] = $registro;
        }

        return [
            'processos' => $processos,
            'tem_mais_paginas' => $this->temMaisPaginas($html),
            'nada_consta' => false,
        ];
    }

    /**
     * Os polos da linha, agnóstico ao rótulo: `<div class='coluna15'><b>RÓTULO</b></div>
     * <div class='coluna80'>NOME</div>`. Mesma garantia do parser do TJPR — nunca inventa polo.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function partes(string $bloco): array
    {
        if (! preg_match_all(
            "#<div class='coluna15'>\s*<b>\s*(.*?)\s*</b>\s*</div>\s*<div class='coluna80'>\s*(.*?)\s*</div>#si",
            $bloco,
            $ms,
            PREG_SET_ORDER,
        )) {
            return [];
        }

        $out = [];
        foreach ($ms as $m) {
            $rotulo = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $chave = $this->chavePolo($rotulo);
            $nome = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($chave === '' || $nome === '') {
                continue;
            }

            $out[] = [$chave, $nome];
        }

        return $out;
    }

    /** "Polo Passivo" → `polo_passivo`; "Polo Ativo" → `polo_ativo`. */
    private function chavePolo(string $rotulo): string
    {
        $s = preg_replace('/[\x{0300}-\x{036f}]/u', '', \Normalizer::isNormalized($rotulo) ? $rotulo : (\Normalizer::normalize($rotulo, \Normalizer::FORM_D) ?: $rotulo));
        $s = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '_', $s));

        return trim($s, '_');
    }

    /** `d/m/Y H:i:s` (a única forma que a origem usa) → `Y-m-d H:i:s`, nunca via `Carbon::parse`. */
    private function distribuicao(string $bloco): ?string
    {
        if (! preg_match('#<td\s*>(\d{2})/(\d{2})/(\d{4})\s+(\d{2}:\d{2}:\d{2})</td>#', $bloco, $m)) {
            return null;
        }

        return "{$m[3]}-{$m[2]}-{$m[1]} {$m[4]}";
    }

    /** Mais de 1 link de página na paginação (`buscaPublica(N)`) = há próxima página. */
    private function temMaisPaginas(string $html): bool
    {
        return preg_match_all('#onclick="buscaPublica\((\d+)\)"#', $html, $m) > 0
            && max(array_map('intval', $m[1] ?? [0])) > 0;
    }
}
