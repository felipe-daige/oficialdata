<?php

namespace App\Support;

/** Oferta pública: pedido de trial sujeito à aprovação manual, sem saldo. */
final class TrialOferta
{
    public static function maximo(): float
    {
        return 0.0;
    }

    public static function valorEPrazo(): string
    {
        return 'trial Empresarial de '.(int) config('trial.validade_dias', 7).' dias, sujeito à aprovação do administrador';
    }

    public static function comCondicao(): string
    {
        return 'conta grátis e solicite o '.self::valorEPrazo();
    }
}
