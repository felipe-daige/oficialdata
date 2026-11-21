<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Mensagem mínima: o teor integral permanece na ficha autenticada. */
class AvisoProcessualNotification extends Notification
{
    public function __construct(
        private string $numero, private string $categoria, private string $url,
        private string $data, private string $resumo, private string $cliente, private string $origem,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Novidade no processo '.$this->numero)
            ->line($this->cliente.' · '.$this->categoria.' · '.$this->resumo)
            ->line('Ato em '.$this->data.' · '.$this->origem)
            ->line('Consulte o teor e a cobertura na ficha do processo.')
            ->action('Abrir processo', $this->url);
    }
}
