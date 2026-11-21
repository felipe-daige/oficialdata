<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResumoAvisosProcessuaisNotification extends Notification
{
    /** @param list<string> $linhas */
    public function __construct(private array $linhas, private string $url, private int $total) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject('Resumo dos processos acompanhados')
            ->line($this->total.' novidade(s) detectada(s):');
        foreach (array_slice($this->linhas, 0, 12) as $linha) {
            $mail->line($linha);
        }
        if (count($this->linhas) > 12) {
            $mail->line('Outras novidades estão no acervo.');
        }

        return $mail->action('Abrir processos', $this->url);
    }
}
