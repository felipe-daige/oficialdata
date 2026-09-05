<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJSP — 1º grau, lido direto do e-SAJ público (`esaj.tjsp.jus.br/cpopg`), R$ 0,00.
 *
 * Gêmea gratuita de `TjspPrimeiroGrauFonte` (InfoSimples, R$ 0,20). As duas declaram `8.26` e
 * grau 1; quem escolhe é o `TribunalRouter`, que prefere fonte `pronta()` e, entre duas prontas,
 * a registrada primeiro no `AppServiceProvider`.
 *
 * ## Medido em 2026-09-01 — o smoke que autoriza esta classe a existir
 *
 * Tudo com `curl` puro, do próprio `app-1` (host alemão), **sem proxy, sem browser, sem captcha,
 * sem cookie e sem login**:
 *
 * - `show.do?processo.codigo=68Z060WC90000&processo.foro=402` → `200`, 149 KB, ~1,8 s
 * - `search.do?cbPesquisa=DOCPARTE&…=02558157000162` → `200`, **1.000 processos**, 25 por página
 * - `search.do?cbPesquisa=DOCPARTE&…=11222333000181` → `200` + "Não existem informações
 *   disponíveis" (o "nada consta" da origem)
 * - 5 fichas seguidas sem pausa → `200` em todas, nenhum bloqueio
 *
 * Contra a fixture PAGA do mesmo processo: todos os campos batem, e as movimentações vão de
 * **5 para 105** — e com elas os atos COM TEOR vão de 1 para 8. O teor está nas duas origens,
 * embutido no `movimento`; quem o corta é a janela. Ver `EsajProcessosFonteBase`.
 *
 * ⚠️ **O 2º grau é outro acervo** (`cposg`), com URL própria — é uma classe irmã, não um parâmetro.
 * Mesma separação que a InfoSimples faz entre `primeiro-grau` e `segundo-grau`.
 */
class TjspEsajPrimeiroGrauFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjsp_esaj_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjsp';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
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
        return [1];
    }
}
