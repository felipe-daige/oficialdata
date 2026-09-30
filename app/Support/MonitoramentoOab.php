<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Quem enxerga o monitoramento por OAB funcionando — fonte ÚNICA do gate (mesmo desenho de
 * `BuscaBens`). Janela fechada desde 2026-09-30, decisão do Felipe: só admin entra; o resto vê a
 * vitrine "em breve" e o item da sidebar leva o selo. O item CONTINUA no menu: esconder o destino
 * seria mentir por omissão sobre um produto que existe e vai abrir.
 *
 * Consumidores: `OabController` (tela e as três escritas), sidebar e o modal "Buscar processos".
 * Abrir para todos = `monitoramento_oab.publico` verdadeiro na config (+ `config:cache` em app,
 * workers e scheduler), sem tocar nesta classe.
 *
 * Spec: docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3.
 */
class MonitoramentoOab
{
    /** Gate desta requisição. Lê o ATOR, nunca `Auth::user()` direto — ver `BuscaBens::liberada()`. */
    public static function liberado(): bool
    {
        return self::liberadoPara(self::ator());
    }

    public static function liberadoPara(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return self::janelaPublica() || (bool) $user->is_admin;
    }

    /** A janela está aberta para a base? É o que decide o selo da sidebar — que aparece para todos. */
    public static function janelaPublica(): bool
    {
        return (bool) config('monitoramento_oab.publico', false);
    }

    private static function ator(): ?User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();
    }
}
