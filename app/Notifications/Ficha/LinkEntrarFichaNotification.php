<?php

namespace App\Notifications\Ficha;

use App\Services\Ficha\LoginFicha;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LinkEntrarFichaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailFicha::montar('Seu link para entrar na Ficha do Imóvel', 'Entrar na Ficha do Imóvel',
            'O link vale por '.LoginFicha::MINUTOS.' minutos e funciona uma vez só. Se você não pediu, ignore este e-mail.',
            'Entrar', $this->url);
    }
}
