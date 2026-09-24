<?php

namespace App\Services\Consultas\Projudi;

/**
 * Lê a RELAÇÃO da consulta pública do Projudi (TJPR) e devolve a lista de processos no shape
 * `data[0].processos[]` que `ProcessosDeRelacaoSimples` e a persistência já consomem.
 *
 * ## O que a tela entrega
 *
 * A busca por CPF/CNPJ (ou nome) devolve uma TABELA — não uma ficha. Cada linha tem quatro colunas
 * (medido em 2026-09-21, `consulta.tjpr.jus.br/projudi_consulta`):
 *
 *  - **Processo**: o número CNJ em `<em class="normal">`, e um link `consultaPublica.do?_tj=<hash>`
 *    que abre a FICHA. O hash é guardado em `ficha_url`.
 *  - **Partes**: subtabela `<font>RÓTULO:</font>` + `<ul><li>` de nomes. 🔴 O RÓTULO varia com o
 *    grau: 1º grau usa "Polo Ativo/Passivo"; 2º grau usa "Recorrente/Recorrido/Terceiro". Por isso
 *    o parser é AGNÓSTICO ao rótulo — lê o que a origem escreveu e usa como chave do polo.
 *  - **Distribuição**: já em `Y-m-d H:i:s`.
 *  - **Classe (Assunto)**: "Classe <br> (Assunto)".
 *
 * 🔴 Diferenças do 2º grau que já quebraram o parser uma vez: `<em class="normal" >` (com espaço
 * antes do `>`) e o número com sufixo (`… RecIno`). Ambos tratados aqui.
 *
 * 🔴 Só a RELAÇÃO. E o Projudi lista as PARTES só para ALGUMAS linhas (medido: ~6 de 17 no 1º
 * grau) — o resto vem sem partes na lista; elas moram na ficha, atrás do mesmo `_tj`. Completar é
 * passo à parte (como no eproc). Este parser nunca inventa parte que a lista não trouxe.
 */
class ProjudiResultadoParser
{
    /**
     * @return array{processos: list<array<string, mixed>>, total: ?int, pagina_atual: int, total_paginas: int, tem_mais_paginas: bool}
     */
    public function processos(string $html, string $baseUrl, int $grau): array
    {
        $html = str_replace("\r", '', $html);

        if (! preg_match('#<tbody>(.*?)</tbody>#si', $html, $mBody)) {
            return ['processos' => [], 'total' => $this->total($html), 'pagina_atual' => 1, 'total_paginas' => 1, 'tem_mais_paginas' => false];
        }

        $processos = [];
        $blocos = preg_split('#(?=<tr class="(?:even|odd)")#i', $mBody[1]);

        foreach ($blocos as $bloco) {
            // `attention` é linha destacada pela origem (3 de 20 na Copel) — só `normal` descartava
            // 15% da página em silêncio.
            if (! preg_match('#<em class="(?:normal|attention)"[^>]*>\s*(\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4})#', $bloco, $mNum)) {
                continue;
            }

            $ficha = null;
            if (preg_match('#href="(/projudi_consulta/processo/consultaPublica\.do\?_tj=[a-f0-9]{40,})"#i', $bloco, $mF)) {
                $ficha = rtrim($baseUrl, '/').$mF[1];
            }

            $registro = ['processo' => $mNum[1]];

            $rotulos = [];
            foreach ($this->partes($bloco) as [$chave, $nomes]) {
                $registro[$chave] = $nomes;
                $rotulos[] = $chave;
            }
            if ($rotulos !== []) {
                $registro['partes_rotulos'] = $rotulos;
            }

            $registro += array_filter([
                'distribuicao' => $this->distribuicao($bloco),
                'classe' => $this->classe($bloco),
                'assunto' => $this->assunto($bloco),
                'ficha_url' => $ficha,
                'grau' => $grau,
            ], fn ($v) => $v !== null && $v !== '');

            $processos[] = $registro;
        }

        [$atual, $totalPaginas] = $this->paginacao($html);

        return [
            'processos' => $processos,
            'total' => $this->total($html),
            'pagina_atual' => $atual,
            'total_paginas' => $totalPaginas,
            'tem_mais_paginas' => $totalPaginas > $atual,
        ];
    }

    /**
     * Os polos da linha, agnóstico ao rótulo: cada `<font>RÓTULO:</font>` seguido de `<ul><li>`.
     *
     * @return list<array{0: string, 1: string}> pares [chave_do_polo, nomes ` | `]
     */
    private function partes(string $bloco): array
    {
        if (! preg_match('#<table class="form">(.*?)</table>#si', $bloco, $mT)) {
            return [];
        }

        if (! preg_match_all('#<font[^>]*>\s*(.*?)\s*</font>(.*?)(?=<font[^>]*>|$)#si', $mT[1], $ms, PREG_SET_ORDER)) {
            return [];
        }

        $out = [];
        foreach ($ms as $m) {
            $rotulo = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $rotulo = trim($rotulo, " \t\n\r\0\x0B:\u{00A0}");
            $chave = $this->chavePolo($rotulo);
            if ($chave === '') {
                continue;
            }

            preg_match_all('#<li[^>]*>(.*?)</li>#si', $m[2], $li);
            $nomes = array_values(array_filter(array_map(
                fn ($x) => trim(html_entity_decode(strip_tags($x), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                $li[1],
            ), fn ($x) => $x !== ''));

            if ($nomes !== []) {
                $out[] = [$chave, implode(' | ', $nomes)];
            }
        }

        return $out;
    }

    /** "Polo Ativo" → `polo_ativo`; "Recorrido" → `recorrido`; "Terceiro" → `terceiro`. */
    private function chavePolo(string $rotulo): string
    {
        $s = preg_replace('/[\x{0300}-\x{036f}]/u', '', \Normalizer::isNormalized($rotulo) ? $rotulo : (\Normalizer::normalize($rotulo, \Normalizer::FORM_D) ?: $rotulo));
        $s = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '_', $s));

        return trim($s, '_');
    }

    private function distribuicao(string $bloco): ?string
    {
        return preg_match('#(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})#', $bloco, $m) ? $m[1] : null;
    }

    private function classe(string $bloco): ?string
    {
        return preg_match('#<td[^>]*style="text-align:center"[^>]*>\s*([^<(]+?)\s*(?:<br|\()#si', $bloco, $m)
            ? $this->limpar($m[1]) : null;
    }

    private function assunto(string $bloco): ?string
    {
        return preg_match('#\(([^)]{2,})\)\s*</td>\s*</tr>#si', $bloco, $m) ? $this->limpar($m[1]) : null;
    }

    private function total(string $html): ?int
    {
        // O rodapé da relação é a declaração da origem: "30467 registro(s) encontrado(s), exibindo
        // de 1 até 20". O padrão genérico fica de fallback para layout que não traga essa frase.
        if (preg_match('#(\d[\d.]*)\s*registro\(s\)\s*encontrado#i', $html, $m)
            || preg_match('#(\d[\d.]*)\s*(?:processo|resultado|registro)s?\b#i', $html, $m)) {
            return (int) preg_replace('/\D/', '', $m[1]);
        }

        return null;
    }

    /**
     * Página atual e última página, lidas do `#navigator` da relação: a atual é o `<b>N</b>` (a
     * única sem link) e a última é o maior `processoPageNumber` dos links (medido: Copel no 1º grau
     * aponta para 1524, com 30.467 registros a 20 por página).
     *
     * 🔴 Só o navegador conta. Os cabeçalhos de ordenação da tabela também escrevem
     * `processoPageNumber` (sempre `'1'`), e o teste antigo — "existe link para página ≥ 2" —
     * dizia que havia mais páginas também na ÚLTIMA, cujos links apontam para trás.
     *
     * @return array{0: int, 1: int}
     */
    private function paginacao(string $html): array
    {
        if (! preg_match('#<div id="navigator">(.*?)</div>\s*</div>#si', $html, $mNav)
            && ! preg_match('#<div id="navigator">(.*)$#si', $html, $mNav)) {
            return [1, 1];
        }

        $nav = $mNav[1];
        $atual = preg_match('#<b>\s*(\d+)\s*</b>#', $nav, $mB) ? max(1, (int) $mB[1]) : 1;
        $maior = preg_match_all("#processoPageNumber'\]\.value='(\d+)'#", $nav, $mL)
            ? max(array_map('intval', $mL[1])) : 1;

        return [$atual, max($atual, $maior)];
    }

    private function limpar(string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
