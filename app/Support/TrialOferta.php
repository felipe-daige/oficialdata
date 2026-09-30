<?php

namespace App\Support;

/**
 * Oferta pública de saldo grátis. Desde 2026-09-30 o cadastro NÃO concede trial: o saldo vem do
 * bônus de qualificação (formulário + atendimento). Ver docs/produtos/bonus-qualificacao.md.
 * O nome da classe ficou por compatibilidade com as views da landing.
 */
final class TrialOferta
{
    /** Teto do bônus de qualificação: formulário + atendimento (docs/produtos/bonus-qualificacao.md). */
    public static function maximo(): float
    {
        return round((float) config('bonus_qualificacao.valor_formulario')
            + (float) config('bonus_qualificacao.teto_atendimento'), 2);
    }

    /** "até R$ 50,00 de saldo grátis por 30 dias" — o fragmento, para encaixar numa frase maior. */
    public static function valorEPrazo(): string
    {
        return 'até '.Dinheiro::brl(self::maximo()).' de saldo grátis por '
            .(int) config('bonus_qualificacao.validade_dias').' dias';
    }

    public static function comCondicao(): string
    {
        return 'conta grátis e '.self::valorEPrazo().' para testar em casos reais';
    }
}
