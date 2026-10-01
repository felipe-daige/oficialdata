<?php

namespace App\Support\Planos;

use App\Models\SubscriptionPlan;
use App\Support\Consultas\PrecoAvulsaInfosimplesResolver;

/**
 * "Equivale a R$ X em consultas e certidões avulsas" — a linha de valor dos cards pagos da
 * escada 2026-10 (spec `docs/comercial/precos-planos/escada-2026-10.md` §5.2, gancho 2).
 *
 * A conta é a cota do plano ao preço avulso do Gratuito: consultas × preço avulso + certidões ×
 * preço avulso. Desde 79bf6f6f (2026-09-20) certidão de tribunal e consulta avulsa cobram o
 * MESMO piso cheio — `PrecoAvulsaInfosimplesResolver::PADRAO`, o preço que `CatalogoFontesAvulsas`
 * resolve para um comprador Gratuito (`$userId = null`). Nenhum literal aqui: muda lá, muda aqui.
 * É por isso que a vitrine (/precos), o início e o llms.txt leem daqui, nunca de um literal no blade.
 *
 * Arredonda para BAIXO: a linha de valor nunca promete mais do que a conta dá.
 */
final class ValorAvulsoEquivalente
{
    /** Preço da consulta avulsa no Gratuito ("Consulta a partir de R$ 1,00"). */
    public const PRECO_CONSULTA = PrecoAvulsaInfosimplesResolver::PADRAO;

    /** Preço único das certidões de tribunal no avulso — mesmo piso cheio da consulta. */
    public const PRECO_CERTIDAO = PrecoAvulsaInfosimplesResolver::PADRAO;

    /**
     * @param  SubscriptionPlan|array<string, mixed>  $plano  plano ou as capabilities dele
     */
    public static function de(SubscriptionPlan|array $plano): int
    {
        $caps = $plano instanceof SubscriptionPlan ? ($plano->capabilities ?? []) : $plano;

        $valor = (int) ($caps['consultas_inclusas_mes'] ?? 0) * self::PRECO_CONSULTA
            + (int) ($caps['certidoes_inclusas_mes'] ?? 0) * self::PRECO_CERTIDAO;

        return (int) floor($valor + 1e-9);
    }

    /** "R$ 1.700" — inteiro, separador de milhar pt-BR, espaço comum. */
    public static function rotulo(SubscriptionPlan|array $plano): string
    {
        return 'R$ '.number_format(self::de($plano), 0, ',', '.');
    }
}
