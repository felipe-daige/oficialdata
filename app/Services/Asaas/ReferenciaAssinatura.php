<?php

namespace App\Services\Asaas;

/**
 * O `externalReference` da assinatura no Asaas: `user:{id}|plano:{codigo}|ciclo:{mensal|anual}`.
 *
 * É o pedido de checkout — quem paga, qual plano, qual ciclo — guardado do lado do Asaas até a 1ª
 * cobrança ser paga. Só vale lido da API (nunca do corpo do webhook), e as cobranças herdam o mesmo
 * valor da assinatura (medido no sandbox).
 */
final class ReferenciaAssinatura
{
    public static function montar(int $userId, string $codigoPlano, string $ciclo): string
    {
        return "user:{$userId}|plano:{$codigoPlano}|ciclo:{$ciclo}";
    }

    /** @return array{user_id: int, plano: string, ciclo: string}|null */
    public static function ler(?string $referencia): ?array
    {
        if (! is_string($referencia)
            || ! preg_match('/^user:(\d+)\|plano:([a-z0-9_]+)\|ciclo:(mensal|anual)$/', $referencia, $m)) {
            return null;
        }

        return ['user_id' => (int) $m[1], 'plano' => $m[2], 'ciclo' => $m[3]];
    }
}
