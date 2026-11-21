<?php

namespace App\Support\Consultas;

/**
 * Quanto UMA consulta desta fonte custa do NOSSO caixa, ou `null` quando não se sabe.
 *
 * Autoridade única das três tabelas de custo de `config/advocacia.php`, na ordem em que uma vence a
 * outra. Existe porque o número é o PREÇO do plano AO CUSTO (`planos_ao_custo`), e três lugares
 * diferentes precisavam concordar sobre ele — a fonte avulsa (`CatalogoFontesAvulsas`), a varredura
 * de monitoramento (`PrecoMonitoramento`) e a matriz de planos (`MatrizPlanos`, que anuncia a faixa
 * na vitrine). Duas delas já liam duas tabelas cada uma, com a mesma expressão copiada; a terceira
 * lia só a primeira e por isso anunciava um teto de R$ 0,30 que a fatura desmentia.
 *
 * 🔴 `null` é a resposta honesta para fonte não mapeada, e quem chama TEM de tratá-la caindo no
 * preço de tabela. Devolver 0.0 aqui venderia de graça toda fonte nova — o erro inverso, e mais
 * caro, do que o que o plano ao custo veio corrigir.
 *
 * A ordem da resolução:
 *
 *   0. o PROVEDOR de hoje cobra? (`provedores_pagos`) — se não, R$ 0,00 e acabou
 *   0.5. a chave tem CAMINHO DIRETO liberado E NÃO tem entrada em `custo_provedor_ciclo`? — se
 *        sim, o custo é o da DIRETA (`custo_provedor.<direta>`, ou R$ 0,00 sem linha), nunca o da
 *        revenda. Fonte de CICLO com direta liberada pula este passo de propósito: só a
 *        conferência trocou de caminho, o pedido segue pago, e `custo_provedor_ciclo.<chave>` já
 *        é o custo do ciclo parcial — ver o passo 2 abaixo e o docblock do atalho em `de()`.
 *   1. `custo_provedor`        — medido no `header.price` da InfoSimples (`advocacia:custos-medidos`)
 *   2. `custo_provedor_ciclo`  — fonte de DUAS ETAPAS: pedido + conferências somados, lidos à mão
 *   3. `custo_provedor_tabela` — contrato do provedor que não é InfoSimples (Direct Data)
 *
 * ⚠️ O passo 0 vem antes das tabelas de propósito: linha de custo envelhece quando a fonte troca de
 * provedor, e foi o que aconteceu com a `cndt` (R$ 0,24 medidos da InfoSimples, hoje robô nosso) e,
 * do mesmo jeito, com toda fonte que ganhou caminho direto (passo 0.5): `certidao_stj` continuava
 * com `custo_provedor.certidao_stj = 0.20` (a medição da revenda, preservada de propósito para o dia
 * em que a direta for desligada) mesmo depois de `certidao_stj_direta` entrar no ar a R$ 0 — sem o
 * passo 0.5 o preço "ao custo" cobrava pela revenda parada.
 *
 * `de()` responde "quanto"; `tabela()` responde "de qual tabela" — ou seja, de qual PROVEDOR. As
 * duas perguntas divergem desde 2026-09-14 (D21): "ao custo" (`planos_ao_custo`) só se aplica à
 * InfoSimples (`custo_provedor`/`custo_provedor_ciclo`), nunca à Direct Data
 * (`custo_provedor_tabela`), que mantém a escada própria de `precos_por_plano`. Ver docblock de
 * `tabela()`.
 */
class CustoFonte
{
    /** @var list<string> As três tabelas, na ordem em que uma vence a outra. */
    private const TABELAS = ['custo_provedor', 'custo_provedor_ciclo', 'custo_provedor_tabela'];

    /**
     * Custo de serviço NOSSO por consulta (captcha resolvido no 2Captcha, por exemplo), que não
     * passa por provedor pago e por isso o passo 0 zeraria. Vence tudo: é o que sai do caixa hoje.
     */
    private const PROPRIO = 'custo_proprio';

    /**
     * Custo em R$ por chamada, ou `null` quando a fonte não está em nenhuma das três tabelas.
     *
     * Sem memo estático de propósito: o custo depende do PROVEDOR de hoje, que é config
     * (`consultas.cndt_provider`), e um memo de processo devolveria o preço do flag anterior. Quem
     * chama dentro de laço já memoiza por usuário e fonte (`CatalogoFontesAvulsas`).
     */
    public static function de(?string $chave): ?float
    {
        if ($chave === CndEstadualAdministrativa::CHAVE) {
            return self::de('cnd_estadual');
        }
        if ($chave === null || $chave === '') {
            return null;
        }

        if (($proprio = config('advocacia.'.self::PROPRIO.".{$chave}")) !== null) {
            return max(0.0, (float) $proprio);
        }

        // 🔴 O custo é o do provedor de HOJE, não o de quem mediu. Fonte que migrou para robô nosso
        // (a `cndt` migrou, e volta atrás por env) custa R$ 0,00 mesmo tendo linha na tabela de
        // medição — cobrar do Corporativo o número velho seria margem disfarçada de repasse.
        if (! self::provedorCobra($chave)) {
            return 0.0;
        }

        // 🔴 O custo é o do caminho que RODA hoje (2026-09-30). Fonte com caminho direto LIBERADO
        // sai pelo robô nosso — cobrar o número da revenda infla o peso da franquia e o preço
        // "ao custo". O gate é só a lista versionada de liberação, sem sondar o nó de RPA: isto
        // roda dentro de laço de catálogo, e `pronta()` faz rede.
        //
        // 🔴 Ronda de fix 1 (2026-09-30): o atalho NÃO se aplica quando a chave tem entrada em
        // `custo_provedor_ciclo`. Fonte de CICLO (pedido + conferências) com direta liberada só
        // trocou a CONFERÊNCIA de caminho — o PEDIDO continua rodando na revenda, pago. O valor de
        // `custo_provedor_ciclo.<chave>` já É o custo do ciclo PARCIAL medido à mão (ex.:
        // `certidao_tjsp` caiu de 0,52 para 0,28 em 2026-09-18, exatamente quando a conferência
        // saiu da revenda) — zerar isso aqui cobraria R$ 0,00 por um pedido que a InfoSimples ainda
        // fatura. O atalho serve só para fonte de UMA etapa, onde "direta liberada" já significa
        // "não sobra chamada paga nenhuma" (`certidao_stj`, `certidao_trf`, `certidao_mpf`: sem
        // linha em `custo_provedor_ciclo`).
        //
        // Exceção (2026-10-06): quando o PEDIDO também saiu da revenda — a direta declara
        // `protocoloDiretoConfigurado()` (SAJ do TJSP/TJMS, desde 2026-09-11) —, o ciclo não tem
        // mais chamada paga e o custo é o da direta. O eproc do TJSP não declara: o pedido dele
        // depende da sessão gov.br viva e volta à revenda quando ela cai.
        $temCustoDeCiclo = config("advocacia.custo_provedor_ciclo.{$chave}") !== null;

        $direta = \App\Services\Consultas\CaminhoDiretoResolver::CAMINHOS_DIRETOS[$chave] ?? null;
        $cicloTodoDireto = $temCustoDeCiclo && $direta !== null
            && ($fonteDireta = app(\App\Services\Consultas\FonteRegistry::class)->get($direta)) !== null
            && method_exists($fonteDireta, 'protocoloDiretoConfigurado')
            && $fonteDireta->protocoloDiretoConfigurado();
        if ((! $temCustoDeCiclo || $cicloTodoDireto) && $direta !== null
            && in_array($direta, (array) config('advocacia.fontes_publicas_liberadas', []), true)) {
            $custoDireta = config("advocacia.custo_provedor.{$direta}");

            return $custoDireta === null ? 0.0 : max(0.0, (float) $custoDireta);
        }

        foreach (self::TABELAS as $tabela) {
            $custo = config("advocacia.{$tabela}.{$chave}");

            if ($custo !== null) {
                return max(0.0, (float) $custo);
            }
        }

        return null;
    }

    /**
     * De qual das três tabelas o custo desta fonte veio, ou `null` quando não está em nenhuma
     * (inclusive quando o provedor não cobra — `de()` devolve R$ 0,00 sem olhar tabela nenhuma).
     *
     * Existe porque "de qual provedor" e "quanto custa" são perguntas diferentes: `de()` responde
     * só a segunda. Quem decide por PROVEDOR usa isto — caso de
     * {@see \App\Services\Advocacia\CatalogoFontesAvulsas::precoAoCustoPara()}, que exclui
     * `custo_provedor_tabela` (Direct Data) do preço "ao custo" (decisão do Felipe, 2026-09-14,
     * D21): "ao custo" nasceu em 2026-09-02 sobre o custo homogêneo (~R$0,24) da InfoSimples, e
     * `planos_ao_custo` ganhando o `corporativo` (Escritório) expôs que ele também capturava a
     * Direct Data — cujo custo é próprio e mais alto, com escada DEDICADA em `precos_por_plano`
     * desenhada sobre aquele número. "Ao custo" pulava essa escada e vendia por MENOS do que ela
     * cobraria: medido em 2026-09-14, `protestos` caiu de R$4,50 (escada) para R$3,50 (custo puro,
     * -R$1,00), `historico_veicular` de R$3,50 para R$1,80 (-R$1,70) e `obito_parentescos` de
     * R$2,50 para R$1,44 (-R$1,06) — margem perdida, não repasse. O mesmo vale para `enterprise`
     * (Corporativo): a decisão é por PROVEDOR, não por tier, e afeta os dois planos que estão em
     * `planos_ao_custo`.
     */
    /**
     * A fonte é da Direct Data (provedor que NÃO é a InfoSimples)?
     *
     * O critério é a origem do custo: `custo_provedor_tabela` é a tabela de contrato dela, e as
     * outras duas são medições da InfoSimples. Preferido a uma lista de chaves porque fonte nova
     * daquele provedor nasce classificada sem ninguém lembrar de editar nada.
     */
    public static function ehDirectData(string $chave): bool
    {
        return self::tabela($chave) === 'custo_provedor_tabela';
    }

    public static function tabela(?string $chave): ?string
    {
        if ($chave !== null && $chave !== '' && config('advocacia.'.self::PROPRIO.".{$chave}") !== null) {
            return self::PROPRIO;
        }
        if ($chave === null || $chave === '' || ! self::provedorCobra($chave)) {
            return null;
        }

        foreach (self::TABELAS as $tabela) {
            if (config("advocacia.{$tabela}.{$chave}") !== null) {
                return $tabela;
            }
        }

        return null;
    }

    /**
     * Este provedor nos cobra por chamada?
     *
     * `true` também para a fonte que não declara provedor: quem não sabe de onde vem a chamada não
     * pode decidir que ela é grátis. A ausência cai nas tabelas, e a ausência nelas cai no preço
     * fixo do plano — o caminho conservador de sempre.
     */
    private static function provedorCobra(string $chave): bool
    {
        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($chave);

        if ($fonte === null || ! method_exists($fonte, 'provider')) {
            return true;
        }

        return in_array($fonte->provider(), (array) config('advocacia.provedores_pagos', []), true);
    }

    /**
     * Todos os custos conhecidos, em R$ — a faixa que a vitrine anuncia para o plano AO CUSTO.
     *
     * ⚠️ Chave repetida em duas tabelas conta UMA vez, com o valor que `de()` devolveria: a faixa
     * tem de ser a dos preços que o cliente vê, não a de números que nenhuma cobrança usa.
     *
     * @return array<string, float>
     */
    public static function todos(): array
    {
        $custos = [];

        foreach ([self::PROPRIO, ...self::TABELAS] as $tabela) {
            foreach (array_keys((array) config("advocacia.{$tabela}", [])) as $chave) {
                // Passa por `de()`, não pelo valor cru: a fonte que migrou para robô nosso entra na
                // faixa como R$ 0,00, que é o que ela custa e o que a fatura vai mostrar.
                $custos[$chave] ??= self::de($chave) ?? 0.0;
            }
        }

        return $custos;
    }
}
