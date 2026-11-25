<?php

namespace App\Support\Api;

use App\Models\ConsultaLote;
use App\Models\User;

/**
 * Cortesia da busca processual nacional por CONTA, com teto de buscas.
 *
 * Felipe, 23/11/2026: piloto pela plataforma, "o teto pra ele são 2 buscas". Enquanto sobra
 * cortesia, a conta enxerga a busca ({@see User::podeBuscaNacional()}) e a cotação sai R$ 0 sem
 * gastar a cota do plano ({@see PrecoBuscaNacional::cotar()}); esgotado o teto, volta ao portão e ao
 * preço normais. Acordo personalizado não serve: por decisão, ele não muda o preço da busca.
 *
 * Conta o que a conta JÁ pediu de busca nacional, menos lote em `erro` (nada entregue, nada gasto).
 * Lista em `config('api.busca_nacional.cortesia')` (`conta:buscas`), para abrir e fechar sem deploy.
 */
final class CortesiaBuscaNacional
{
    /** @return array<int, int> id da conta => teto de buscas */
    public static function mapa(): array
    {
        $mapa = [];
        foreach (explode(',', (string) config('api.busca_nacional.cortesia', '')) as $par) {
            if (preg_match('/^\s*(\d+)\s*:\s*(\d+)\s*$/', $par, $m) && (int) $m[2] > 0) {
                $mapa[(int) $m[1]] = (int) $m[2];
            }
        }

        return $mapa;
    }

    /** Buscas de cortesia que ainda sobram para a conta de quem pede (dono ou membro). */
    public static function restantes(User $quem): int
    {
        $mapa = self::mapa();
        if ($mapa === []) {
            return 0;
        }

        $dono = $quem->accountOwner();
        $conta = $dono->ownedAccount()->value('id');
        if ($conta === null || ! isset($mapa[(int) $conta])) {
            return 0;
        }

        $usadas = ConsultaLote::where('user_id', $dono->id)
            ->whereNotNull('resultado_resumo->busca_nacional')
            ->where('status', '!=', 'erro')
            ->count();

        return max(0, $mapa[(int) $conta] - $usadas);
    }
}
