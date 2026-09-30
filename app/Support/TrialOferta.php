<?php

namespace App\Support;

/** Oferta de saldo e benefícios do Corporativo no cadastro. */
final class TrialOferta
{
    /** Teto do bônus de qualificação: formulário + atendimento (docs/produtos/bonus-qualificacao.md). */
    public static function maximo(): float
    {
        return round((float) config('bonus_qualificacao.valor_formulario')
            + (float) config('bonus_qualificacao.teto_atendimento'), 2);
    }

    /** "R$ 20,00 de saldo grátis por 30 dias" — o fragmento, para encaixar numa frase maior. */
    public static function valorEPrazo(): string
    {
        return Dinheiro::brl((float) config('trial.saldo_reais'))
            .' de saldo grátis por '.(int) config('trial.validade_dias').' dias';
    }

    /** Oferta completa, incluindo plano e início do benefício. */
    public static function comCondicao(): string
    {
        return self::valorEPrazo().', com os benefícios do Corporativo desde o cadastro';
    }
}
