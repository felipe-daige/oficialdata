<?php

namespace App\Notifications\Ficha;

use App\Services\Ficha\LoginFicha;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Link de uso único da Ficha: confirmar o e-mail da conta nova, ou criar e trocar a senha. */
class LinkEntrarFichaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $url, public string $tipo = LoginFicha::CONFIRMAR) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $prazo = 'O link vale por '.LoginFicha::MINUTOS.' minutos e funciona uma vez só.';

        return $this->tipo === LoginFicha::SENHA
            ? EmailFicha::montar('Crie a sua senha na Ficha do Imóvel', 'Crie a sua senha',
                'Use o link para criar uma senha nova e entrar. '.$prazo.' Se você não pediu, ignore este e-mail: a senha atual continua valendo.',
                'Criar senha', $this->url)
            : EmailFicha::montar('Confirme o seu e-mail na Ficha do Imóvel', 'Confirme o seu e-mail',
                'Abra o link para confirmar o e-mail e entrar na sua conta. '.$prazo.' Se você não criou conta, ignore este e-mail.',
                'Confirmar e entrar', $this->url);
    }
}
