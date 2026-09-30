<?php

namespace App\Notifications;

use App\Support\Mail\Blocos;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Saldo do 2º degrau do bônus de qualificação liberado. Disparada de BonusQualificacaoService::concluir. */
class BonusAtendimentoLiberadoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public float $valor,
        public ?CarbonInterface $validoAte,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = Blocos::comEtiqueta(new MailMessage, 'Saldo liberado', Blocos::VERDE);

        return $mail
            ->subject(Blocos::brl($this->valor).' de saldo grátis liberados na sua conta')
            ->greeting('Obrigado pela conversa, '.$notifiable->name.'.')
            ->line('Como combinado, liberamos saldo para você testar a OficialData nos seus casos reais.')
            ->line(Blocos::hero(
                Blocos::brl($this->valor),
                'Saldo grátis',
                $this->validoAte ? 'Válido até '.\App\Support\HoraBr::de($this->validoAte, 'd/m/Y') : 'Já disponível',
                Blocos::VERDE
            ))
            ->action('Usar meu saldo', url('/app/dashboard'))
            ->line('O saldo vale para qualquer consulta, pelo mesmo preço de quem paga.');
    }
}
