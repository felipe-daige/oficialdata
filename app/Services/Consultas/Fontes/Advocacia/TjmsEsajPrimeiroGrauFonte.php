<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMS — 1º grau, lido direto do e-SAJ público (`esaj.tjms.jus.br/cpopg5`).
 *
 * 🔴 **NASCE DESLIGADA, e a trava é DUPLA de propósito.** Este é o único portal e-SAJ do país que
 * pede captcha na busca por documento, e enquanto o solve não estiver plugado no `EsajProvider`
 * esta fonte devolveria o FORMULÁRIO com `200` — que o parser lê como "nada consta". Num produto
 * de prazo, "nada consta" falso é pior que fonte ausente.
 *
 * Por isso `pronta()` exige as duas coisas: a liberação normal da família
 * (`advocacia.fontes_publicas_liberadas`) **e** um segundo interruptor que só deve ser ligado
 * depois de um smoke real devolver contador. Liberar só o primeiro — o gesto natural de quem
 * está abrindo tribunais em série — não acende esta fonte.
 *
 * ## O captcha, medido em 2026-09-02
 *
 * reCAPTCHA **v3**: o formulário carrega `recaptcha/api.js?render=6Ld7VI4aAAAAAFv5gK5ePhA9j1sXMdAjV3_WX4Gg`
 * (a assinatura `?render=` é o que separa v3 de v2) e traz os campos `recaptcha_response_token`
 * e `uuidCaptcha`.
 *
 * A prova de que ele GATEIA a busca, e não só a consulta por nome: `DOCPARTE` com dois CNPJs
 * diferentes (o de teste e o do Bradesco) devolveu **os mesmos 43.838 bytes** nas duas — o
 * formulário de volta, byte a byte. Origem que ignora o filtro devolve sempre a mesma coisa.
 *
 * `CapSolver::resolverRecaptchaV3()` já existe. O que falta é o `EsajProvider` pedir o token e
 * mandá-lo no `search.do`, e um smoke que devolva contador. Custo estimado pelos números já
 * medidos na casa (`docs/plataforma/rpa/cndt-tst.md`): ~R$ 0,015 por solve no 2Captcha,
 * ~US$ 0,008 no CapSolver. Seria a ÚNICA fonte e-SAJ com custo de caixa.
 *
 * ✅ O 2º grau do mesmo tribunal é grátis e sem captcha — {@see TjmsEsajSegundoGrauFonte}.
 */
class TjmsEsajPrimeiroGrauFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjms_esaj_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjms';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Mato Grosso do Sul';
    }

    /** Segmento `J.TR` do CNJ para a Justiça Estadual. */
    public function tribunaisAtendidos(): array
    {
        return ['8.12'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }

    /**
     * A liberação da família NÃO basta aqui.
     *
     * O segundo interruptor (`ESAJ_TJMS_1G_CAPTCHA_PRONTO`) existe para que ligar o TJMS junto com
     * os outros tribunais — que é o gesto natural — não acenda uma fonte que responde formulário.
     * Ligue-o só depois de um smoke por `DOCPARTE` devolver contador.
     */
    public function pronta(): bool
    {
        return parent::pronta()
            && (bool) config('consultas.providers.esaj.portais.tjms.captcha_pronto', false);
    }
}
