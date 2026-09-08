<?php

namespace App\Support;

/**
 * A frase do trial nas páginas públicas — fonte única.
 *
 * O fragmento "R$ 20,00 de saldo grátis por 30 dias" estava escrito à mão em 5 blades
 * (`solucoes/{index,advogados,contadores,imobiliarias}`, `partials/auth-aside`), cada uma
 * remontando `Dinheiro::brl(config(...))` do seu jeito. Número repetido é número que diverge:
 * o `CLAUDE.md` já dizia 60 dias enquanto a produção rodava 30.
 *
 * 🔴 Desde 2026-09-08 o saldo NÃO entra no cadastro — ele é creditado ao confirmar o e-mail
 * (ver `SaldoService::liberarTrialPendente`). Promessa pública que não diz isso vira dívida na
 * primeira tela: a pessoa cria a conta esperando R$ 20 e encontra R$ 0,00.
 */
final class TrialOferta
{
    /** "R$ 20,00 de saldo grátis por 30 dias" — o fragmento, para encaixar numa frase maior. */
    public static function valorEPrazo(): string
    {
        return Dinheiro::brl((float) config('trial.saldo_reais'))
            .' de saldo grátis por '.(int) config('trial.validade_dias').' dias';
    }

    /** O mesmo, com a condição que a torna verdadeira. Use este em toda PROMESSA. */
    public static function comCondicao(): string
    {
        return self::valorEPrazo().', liberados ao confirmar seu e-mail';
    }
}
