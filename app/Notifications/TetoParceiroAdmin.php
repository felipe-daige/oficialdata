<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TetoParceiroAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $tipo, public string $texto) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Teto de cartório do parceiro')->line($this->texto);
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        return Mensagem::make('Teto de cartório do parceiro', 'API')->linha($this->texto);
    }
}
