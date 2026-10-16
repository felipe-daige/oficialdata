<?php

namespace App\Notifications\Channels;

use App\Support\Telegram\Mensagem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Canal de notificação que empurra o aviso pro Telegram do OPERADOR.
 *
 * Não é um segundo canal de produto: nenhum cliente recebe nada por aqui. É o cutucão do plantão —
 * saldo do provedor acabou, fonte saiu da venda, canário do RPA quebrou. Coisas em que o e-mail
 * chega certo mas pode ficar horas sem ser aberto, e o custo da demora é fila de cliente parada.
 *
 * Em ShouldQueue, Laravel cria um job por canal. Falha daqui precisa lançar para a fila
 * retentar somente o Telegram; não reenfileira o e-mail. Chamadas síncronas continuam sem
 * exceção de transporte. Logs/exceções não incluem URL com token nem corpo da mensagem.
 *
 * Sem pacote de terceiro de propósito: a Bot API é um POST com dois campos, e `vendor/` vem da
 * IMAGEM enquanto `app/` vem de bind-mount — dependência nova publica código sem o pacote e derruba
 * a produção inteira em 500.
 */
class TelegramChannel
{
    private const BASE = 'https://api.telegram.org';

    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toTelegram')) {
            return;
        }

        $token = trim((string) config('telegram.bot.token'));

        if ($token === '') {
            return;
        }

        $chatId = $this->destino($notifiable, $notification);

        if ($chatId === '') {
            return;
        }

        $texto = (string) $notification->toTelegram($notifiable);

        if (trim($texto) === '') {
            return;
        }

        try {
            $resposta = Http::timeout((int) config('telegram.bot.timeout', 10))
                ->asJson()
                ->post(self::BASE."/bot{$token}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $texto,
                    'parse_mode' => 'HTML',
                    // Preview de link rouba a tela toda da notificação e o link daqui é sempre
                    // pro nosso painel, que exige sessão — a prévia sairia como tela de login.
                    'link_preview_options' => ['is_disabled' => true],
                ]);

            if ($resposta->successful() && $resposta->json('ok') === true) {
                Log::info('telegram: sendMessage aceito', [
                    'notificacao' => $notification::class,
                    'id_notificacao' => $notification->id ?? null,
                    'status' => $resposta->status(),
                ]);

                return;
            }

            // A API devolve 200 com `ok:false` em erro de aplicação (chat_id errado, bot bloqueado):
            // olhar só o status HTTP daria sucesso silencioso.
            $codigo = $resposta->json('error_code');
            $falha = [
                'status' => $resposta->status(),
                'error_code' => is_int($codigo) ? $codigo : null,
            ];
        } catch (\Throwable $e) {
            // A mensagem de ConnectionException pode conter a URL inteira com o bot token.
            $falha = ['falha_tipo' => $e::class];
        }

        Log::warning('telegram: sendMessage falhou', $falha + [
            'notificacao' => $notification::class,
            'id_notificacao' => $notification->id ?? null,
        ]);
        if ($notification instanceof ShouldQueue) {
            // Sem encadear a exceção HTTP: failed_jobs também deve ficar sem token/URL.
            throw new \RuntimeException('Falha no canal Telegram do plantão; confira status e tipo no log.');
        }
    }

    /**
     * Chat de destino — decidido SÓ pelo notifiable.
     *
     * Sem cair no `chat_id` do `.env` como padrão de propósito: os avisos daqui são disparados com
     * `Notification::send($admins, …)`, um envio por admin. Um padrão global faria cada admin novo
     * virar uma CÓPIA da mesma mensagem no mesmo chat. Quem sabe se este usuário é o operador do
     * plantão é o próprio {@see \App\Models\User::routeNotificationForTelegram}.
     */
    private function destino(object $notifiable, Notification $notification): string
    {
        if (! method_exists($notifiable, 'routeNotificationFor')) {
            return '';
        }

        return trim((string) ($notifiable->routeNotificationFor('telegram', $notification) ?? ''));
    }
}
