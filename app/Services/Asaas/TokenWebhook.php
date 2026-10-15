<?php

namespace App\Services\Asaas;

/**
 * Token do webhook de RECEBIMENTO do Asaas (header `asaas-access-token`).
 *
 * `services.asaas.webhook_token` quando o `.env` define; senão, derivado da `app.key` — secreto,
 * estável e sem depender de `config:cache` para existir. Vazio só sem APP_KEY, e aí o webhook
 * recusa tudo.
 */
final class TokenWebhook
{
    public static function valor(): string
    {
        $explicito = (string) config('services.asaas.webhook_token');
        if ($explicito !== '') {
            return $explicito;
        }

        $chave = (string) config('app.key');

        return $chave === '' ? '' : 'od_'.hash_hmac('sha256', 'asaas-webhook-recebimento', $chave);
    }
}
