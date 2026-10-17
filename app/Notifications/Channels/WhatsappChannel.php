<?php

namespace App\Notifications\Channels;

use App\Jobs\EnviarAvisoWhatsappJob;
use App\Support\TelefoneBr;
use App\Support\Whatsapp\AvisoWhatsapp;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Canal que leva ao WhatsApp do CLIENTE o aviso de entrega assíncrona (certidão pronta), em
 * paralelo ao e-mail — que continua obrigatório e sai sempre.
 *
 * 🔴 **Nunca lança, nunca envia.** Só decide se deve e põe o {@see EnviarAvisoWhatsappJob} na
 * fila. A rede e as novas tentativas ficam no job, com backoff próprio: se a Evolution caísse
 * aqui dentro, o retry da notificação podia repetir o e-mail junto (mesma razão do
 * {@see TelegramChannel}).
 *
 * Quem não recebe: canal desligado (`services.evolution.avisos_ativo`), cliente que desligou em
 * /app/configuracoes (`users.whatsapp_avisos`), telefone que não é celular. Aviso já enfileirado
 * (mesma `chave`) não sai de novo por 7 dias.
 */
class WhatsappChannel
{
    public const TTL_DEDUP_DIAS = 7;

    public function send(object $notifiable, Notification $notification): void
    {
        try {
            if (! method_exists($notification, 'toWhatsapp')
                || ! config('services.evolution.avisos_ativo')
                || ! ($notifiable->whatsapp_avisos ?? false)) {
                return;
            }

            $telefone = TelefoneBr::canonico($notifiable->telefone ?? null);
            if (! TelefoneBr::ehCelular($telefone)) {
                return;
            }

            $aviso = $notification->toWhatsapp($notifiable);
            if (! $aviso instanceof AvisoWhatsapp) {
                return;
            }

            if (! Cache::add(self::chaveDedup($aviso), true, now()->addDays(self::TTL_DEDUP_DIAS))) {
                return;
            }

            try {
                EnviarAvisoWhatsappJob::dispatch((int) $notifiable->id, $telefone, $aviso);
            } catch (\Throwable $e) {
                Cache::forget(self::chaveDedup($aviso));
                throw $e;
            }
        } catch (\Throwable $e) {
            Log::warning('WhatsappChannel: aviso não enfileirado', [
                'notificacao' => $notification::class, 'erro' => $e->getMessage(),
            ]);
        }
    }

    public static function chaveDedup(AvisoWhatsapp $aviso): string
    {
        return 'whatsapp:aviso:'.$aviso->chave;
    }
}
