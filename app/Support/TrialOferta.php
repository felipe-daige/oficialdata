<?php

namespace App\Support;

/** Oferta pública: pedido de trial sujeito à aprovação manual, sem saldo. */
final class TrialOferta
{
    public static function maximo(): float
    {
        return 0.0;
    }

    /**
     * Nome comercial do plano que o trial manual empresta — hoje o Comercial (R$ 899), lido do
     * banco por `trial.plano_manual_codigo`. Literal de queda para ambiente sem planos semeados.
     */
    public static function plano(): string
    {
        return (string) (\App\Models\SubscriptionPlan::where('codigo', config('trial.plano_manual_codigo', 'corporativo'))->value('nome')
            ?: 'Comercial');
    }

    public static function valorEPrazo(): string
    {
        return 'trial do plano '.self::plano().' de '.(int) config('trial.validade_dias', 7).' dias, sujeito à aprovação do administrador';
    }

    public static function comCondicao(): string
    {
        return 'conta grátis e solicite o '.self::valorEPrazo();
    }
}
