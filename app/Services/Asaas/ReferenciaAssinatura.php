<?php

namespace App\Services\Asaas;

/**
 * O `externalReference` da assinatura no Asaas: `user:{id}|plano:{codigo}|ciclo:{mensal|anual}`, ou
 * `user:{id}|oferta:{chave}|ciclo:mensal` para a oferta exclusiva (preço negociado de
 * `config/ofertas.php`, aberta pelo admin com `asaas:oferta-exclusiva`).
 *
 * É o pedido de checkout — quem paga, qual plano, qual ciclo — guardado do lado do Asaas até a 1ª
 * cobrança ser paga. Só vale lido da API (nunca do corpo do webhook), e as cobranças herdam o mesmo
 * valor da assinatura (medido no sandbox).
 */
final class ReferenciaAssinatura
{
    public static function montar(int $userId, string $codigoPlano, string $ciclo): string
    {
        return PrefixoReferencia::com("user:{$userId}|plano:{$codigoPlano}|ciclo:{$ciclo}");
    }

    public static function montarOferta(int $userId, string $oferta): string
    {
        return PrefixoReferencia::com("user:{$userId}|oferta:{$oferta}|ciclo:mensal");
    }

    /** @return array{user_id: int, plano: string, ciclo: string, oferta: ?string}|null */
    public static function ler(?string $referencia): ?array
    {
        $referencia = PrefixoReferencia::minha($referencia);
        if ($referencia === null
            || ! preg_match('/^user:(\d+)\|(plano|oferta):([a-z0-9_]+)\|ciclo:(mensal|anual)$/', $referencia, $m)) {
            return null;
        }

        $oferta = $m[2] === 'oferta';

        return [
            'user_id' => (int) $m[1],
            'plano' => $oferta ? \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO : $m[3],
            'ciclo' => $m[4],
            'oferta' => $oferta ? $m[3] : null,
        ];
    }
}
