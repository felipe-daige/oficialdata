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
 *   1. `custo_provedor`        — medido no `header.price` da InfoSimples (`advocacia:custos-medidos`)
 *   2. `custo_provedor_ciclo`  — fonte de DUAS ETAPAS: pedido + conferências somados, lidos à mão
 *   3. `custo_provedor_tabela` — contrato do provedor que não é InfoSimples (Direct Data)
 *
 * ⚠️ O passo 0 vem antes das tabelas de propósito: linha de custo envelhece quando a fonte troca de
 * provedor, e foi o que aconteceu com a `cndt` (R$ 0,24 medidos da InfoSimples, hoje robô nosso).
 */
class CustoFonte
{
    /** @var list<string> As três tabelas, na ordem em que uma vence a outra. */
    private const TABELAS = ['custo_provedor', 'custo_provedor_ciclo', 'custo_provedor_tabela'];

    /**
     * Custo em R$ por chamada, ou `null` quando a fonte não está em nenhuma das três tabelas.
     *
     * Sem memo estático de propósito: o custo depende do PROVEDOR de hoje, que é config
     * (`consultas.cndt_provider`), e um memo de processo devolveria o preço do flag anterior. Quem
     * chama dentro de laço já memoiza por usuário e fonte (`CatalogoFontesAvulsas`).
     */
    public static function de(?string $chave): ?float
    {
        if ($chave === null || $chave === '') {
            return null;
        }

        // 🔴 O custo é o do provedor de HOJE, não o de quem mediu. Fonte que migrou para robô nosso
        // (a `cndt` migrou, e volta atrás por env) custa R$ 0,00 mesmo tendo linha na tabela de
        // medição — cobrar do Corporativo o número velho seria margem disfarçada de repasse.
        if (! self::provedorCobra($chave)) {
            return 0.0;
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

        foreach (self::TABELAS as $tabela) {
            foreach (array_keys((array) config("advocacia.{$tabela}", [])) as $chave) {
                // Passa por `de()`, não pelo valor cru: a fonte que migrou para robô nosso entra na
                // faixa como R$ 0,00, que é o que ela custa e o que a fatura vai mostrar.
                $custos[$chave] ??= self::de($chave) ?? 0.0;
            }
        }

        return $custos;
    }
}
