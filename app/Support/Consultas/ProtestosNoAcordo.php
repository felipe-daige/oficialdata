<?php

namespace App\Support\Consultas;

use App\Models\User;

/**
 * Protestos fechado por escrito no acordo personalizado da conta (`cenprot_liberado` = false).
 *
 * É o que sobrou da trava do primeiro depósito, retirada em 01/01/2027: ninguém recebe mais saldo
 * sem depositar, então toda consulta abre igual para toda conta. O acordo segue valendo.
 * Lida pela vitrine, pelo `precificar()`, pela reconsulta, pelos relatórios e pela própria fonte:
 * quem valida antes de cobrar e quem executa depois concordam.
 */
final class ProtestosNoAcordo
{
    public const MOTIVO = 'Protestos não faz parte do acordo desta conta. Fale com o suporte para incluir.';

    public static function fechada(string $chave, ?int $userId): bool
    {
        if ($chave !== 'protestos' || $userId === null) {
            return false;
        }
        $acordo = AcordoComercial::para(User::find($userId)?->accountOwner());

        return ! ($acordo['cenprot_liberado'] ?? true);
    }

    /** @param  array<int, string>  $chaves */
    public static function algumaFechada(array $chaves, ?int $userId): bool
    {
        return in_array('protestos', $chaves, true) && self::fechada('protestos', $userId);
    }
}
