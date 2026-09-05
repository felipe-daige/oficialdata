<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMG — acervo PJe, lido da consulta pública pelo container de RPA. R$ 0,00.
 *
 * ## O que ela é, e o que NÃO é
 *
 * ⚠️ **Não é a gêmea gratuita de `tjmg_processos`.** São ACERVOS DIFERENTES do mesmo tribunal: a
 * fonte paga lê a consulta processual clássica; esta lê o **PJe**, o sistema eletrônico. Um não
 * enxerga o outro — a mesma separação que existe no TJRJ entre `/processo` e `/processo-eproc`, e
 * no TRF2 entre Apolo e eproc.
 *
 * 🔴 Por isso ela fica FORA da vitrine mesmo abrindo acervo: quem escolhe entre as duas é o
 * `TribunalRouter`, e pôr dois cards "TJMG" na prateleira faria o cliente adivinhar qual acervo
 * quer — pergunta que ele não tem como responder. Ver `$fontesPesquisaProcessual` em
 * `config/advocacia.php`.
 *
 * ## Medido em 2026-09-02 — o smoke que autoriza esta classe
 *
 * Chromium no `oficialdata-rpa-1`, via proxy BR, CNPJ `02558157000162`:
 * **30 processos** na relação. Ficha do `1260282-31.1999.8.13.0024`: classe
 * `[CÍVEL] AÇÃO CIVIL COLETIVA (63)`, órgão `5ª Vara Cível da Comarca de Belo Horizonte`,
 * **3 no polo ativo** (com dois advogados e OAB), **23 no polo passivo** — três páginas do
 * Datascroller percorridas —, 15 movimentos e 10 documentos.
 *
 * ✅ **Captcha DESLIGADO aqui:** `executarReCaptcha()` é `if (false) { grecaptcha… }` e não há
 * `data-sitekey`. O container confere isso a cada consulta e recusa com `CAPTCHA_VISIVEL` se o
 * tribunal ligar — porque a alternativa é o portal devolver a listagem INTEIRA (18,5 milhões de
 * linhas) e nós apresentarmos isso como "os processos da parte".
 */
class TjmgPjeProcessosFonte extends PjeProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjmg_pje_processos';
    }

    protected function tribunal(): string
    {
        return 'tjmg';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Justiça de Minas Gerais';
    }

    /** Segmento `J.TR` do CNJ para a Justiça Estadual de Minas Gerais. */
    public function tribunaisAtendidos(): array
    {
        return ['8.13'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
