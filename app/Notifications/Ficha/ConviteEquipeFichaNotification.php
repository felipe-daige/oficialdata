<?php

namespace App\Notifications\Ficha;

use App\Services\Ficha\EquipeFicha;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Convite para a equipe de um plano da Ficha. Vai para um endereço, não para uma conta. */
class ConviteEquipeFichaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $conta, public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailFicha::montar("{$this->conta} convidou você para a Ficha do Imóvel", 'Convite para a equipe',
            "{$this->conta} convidou você para pedir relatórios de imóveis pela conta da Ficha do Imóvel. Pelo link, você cria a sua senha e entra. O convite vale por ".EquipeFicha::DIAS_CONVITE.' dias. Se não esperava este e-mail, ignore.',
            'Aceitar o convite', $this->url);
    }
}
