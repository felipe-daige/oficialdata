<?php

namespace App\Support;

use App\Models\User;

/**
 * Tours guiados que existem e quem já os viu.
 *
 * O roteiro (passos, alvos, textos) mora no cliente, em `public/js/tour-guiado.js` — ele depende
 * do DOM da tela e muda junto com ela. Aqui fica só o que precisa de servidor: a lista fechada de
 * chaves aceitas e o registro "já viu", que decide a abertura automática na primeira visita.
 *
 * O registro é do ATOR, nunca do dono da conta (mesma regra da visão do menu): o colaborador que
 * chega à tela nova tem de ver o tour mesmo que o dono já tenha visto. Mora em
 * `users.dashboard_prefs['tours']` — a coluna jsonb já existia, então não há migration.
 *
 * docs/plataforma/tour-guiado.md
 */
final class ToursGuiados
{
    /**
     * Chave nova aqui E um `registrar()` no tour-guiado.js — um sem o outro não abre nada.
     * "Visto" é por TELA do tour: a 1ª usa a chave pura, as seguintes `chave:pagina`.
     */
    public const CHAVES = ['consulta-alvos', 'consulta-alvos:fontes'];

    public static function existe(string $chave): bool
    {
        return in_array($chave, self::CHAVES, true);
    }

    /** @return list<string> */
    public static function vistosPor(?User $ator): array
    {
        $tours = (array) ($ator?->dashboard_prefs['tours'] ?? []);

        return array_values(array_intersect(self::CHAVES, array_keys($tours)));
    }

    public static function marcarVisto(User $ator, string $chave): void
    {
        // `array_replace_recursive`, não atribuição: o jsonb guarda também a visão do menu.
        $ator->dashboard_prefs = array_replace_recursive(
            $ator->dashboard_prefs ?? [],
            ['tours' => [$chave => now('America/Sao_Paulo')->toIso8601String()]],
        );
        $ator->save();
    }

    public static function ator(): ?User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : auth()->user();
    }
}
