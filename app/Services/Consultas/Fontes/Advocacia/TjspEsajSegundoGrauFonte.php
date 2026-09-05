<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJSP — 2º grau, lido direto do e-SAJ público (`esaj.tjsp.jus.br/cposg`), R$ 0,00.
 *
 * Gêmea gratuita de `TjspSegundoGrauFonte` (InfoSimples, R$ 0,20), e o outro acervo do mesmo
 * portal: `cposg` é um sistema separado do `cpopg`, com URL, campos e paginação próprios — por
 * isso é uma classe irmã e não um parâmetro.
 *
 * ## Medido em 2026-09-01 — o smoke que autoriza esta classe a existir
 *
 * `curl` puro do próprio `app-1` (host alemão), sem proxy, sem login e sem captcha, no
 * `2210819-07.2025.8.26.0000` e no `2045349-55.2024.8.26.0000`: `200`, ficha com número, classe,
 * assunto, seção, órgão julgador, relator, valor da ação, partes e advogados.
 *
 * ## As três diferenças que custaram tentativa (não redescobrir)
 *
 * 1. 🔴 **Os campos do formulário têm OUTROS nomes.** O `cpopg` prefixa com `dadosConsulta.`; aqui
 *    é `dePesquisaNuUnificado`/`dePesquisa`, mais `localPesquisa.cdLocal=-1` (o combo "todos os
 *    foros"). Mandar o conjunto do 1º grau devolve o formulário de volta com `200` — parece
 *    resposta e não é. Tratado em `EsajProvider::buscarPorNumero`.
 * 2. 🔴 **A ficha vem SEM movimentação nenhuma.** O portal carrega os atos por AJAX, de 5 em 5,
 *    em `carregarMovimentacoesAjax.do?cdProcesso=…&cursor=…`, e cada página só entrega o cursor da
 *    seguinte. Ficha com 0 atos, 4 páginas, 19 atos no processo medido. Parar na primeira página
 *    devolveria exatamente a janela de 5 da fonte paga. Tratado em
 *    `EsajProvider::comMovimentacoesDoSegundoGrau`.
 * 3. ⚠️ **A busca por DOCUMENTO da parte não indexa.** `cbPesquisa=DOCPARTE` com CNPJ (formatado
 *    ou não) devolveu "Não existem informações disponíveis" num CNPJ que tem 1.000 processos no 1º
 *    grau. Por isso `aceitaBuscaPorDocumento()` é `false` aqui: declarar cobertura que a origem
 *    não atende faria o roteador vender varredura de parte que nunca acha nada — que é o defeito
 *    exato que a fonte paga do 2º grau já tinha ("relação como lista de escalares").
 *
 * O nome do campo muda, o resto não: o mesmo `ProcessoParser` lê a ficha, porque `relator` e
 * `órgão julgador` entram como candidatos de `juiz` e `vara`.
 */
class TjspEsajSegundoGrauFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjsp_esaj_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjsp';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de São Paulo';
    }

    /** Segmento `J.TR` do CNJ para a Justiça Estadual de São Paulo. */
    public function tribunaisAtendidos(): array
    {
        return ['8.26'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }

    /**
     * 🔴 `false`, e é MEDIÇÃO — não conservadorismo.
     *
     * O `cposg` respondeu "Não existem informações disponíveis" a `cbPesquisa=DOCPARTE` com o CNPJ
     * `02558157000162`, que no `cpopg` devolve 1.000 processos. Sem índice por documento, a
     * varredura por parte no 2º grau não existe nesta origem; declarar que existe faria o
     * `TribunalRouter` escolher esta fonte para uma busca que sempre volta vazia, e "nada consta"
     * falso é a pior resposta possível num produto de prazo.
     */
    public function aceitaBuscaPorDocumento(): bool
    {
        return false;
    }
}
