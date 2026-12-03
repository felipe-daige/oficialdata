<?php

namespace App\Notifications\Ficha;

use App\Support\Ficha\MarcaFicha;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Mensalidade paga ou vencida, com a cara da Ficha: o assinante dela não conhece a OficialData. */
class AssinaturaFichaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  string  $tipo  'paga' ou 'vencida', o mesmo recibo do `ProcessarCobrancaAsaas` */
    public function __construct(public string $tipo, public string $plano, public float $valor = 0.0, public ?string $proximaRenovacao = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->tipo !== 'paga') {
            return EmailFicha::montar('Mensalidade do plano '.$this->plano.' em aberto', 'Não recebemos a mensalidade',
                'A mensalidade do plano '.$this->plano.' venceu sem pagamento. Pague a fatura que o Asaas mandou para continuar recebendo o crédito do mês.',
                'Ver meu plano', MarcaFicha::url('/conta/plano'));
        }

        return EmailFicha::montar('Plano '.$this->plano.' confirmado', 'Recebemos a mensalidade',
            'Recebemos R$ '.number_format($this->valor, 2, ',', '.').' do plano '.$this->plano.'. O crédito do mês já está na sua conta.'
            .($this->proximaRenovacao !== null ? ' Próxima mensalidade: '.$this->proximaRenovacao.'.' : ''),
            'Ver meu plano', MarcaFicha::url('/conta/plano'));
    }
}
