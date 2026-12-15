<?php

namespace App\Notifications\Ficha;

use App\Models\FichaPedido;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Cadeia dominial na Ficha: o pedido foi ao cartório (`pedido`), ou o cartório informou o valor (`orcado`). O
 * link é o do pedido, onde o cliente aprova e paga. Sem travessão.
 */
class OrcamentoFichaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public FichaPedido $pedido, public string $tipo) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = MarcaFicha::url('/pedidos/'.$this->pedido->token);
        if ($this->tipo === 'orcado') {
            $vence = data_get($this->pedido->dados, 'orcamento.vence_em');
            $ate = $vence ? \Carbon\Carbon::parse($vence)->timezone('America/Sao_Paulo')->format('d/m/Y').' às '.\Carbon\Carbon::parse($vence)->timezone('America/Sao_Paulo')->format('H:i') : null;

            return EmailFicha::montar('O cartório informou o valor', 'O cartório informou o valor',
                'O pedido "Quem foi dono antes" custa R$ '.number_format((float) $this->pedido->valor, 2, ',', '.').', já com o emolumento do cartório.'
                .($ate ? ' Aprove e pague até '.$ate.'. Depois disso o cartório cancela o pedido, e nada é cobrado.' : ''),
                'Ver o valor e aprovar', $url);
        }

        return EmailFicha::montar('Pedimos o orçamento ao cartório', 'Pedimos o orçamento ao cartório',
            'O cartório informa o valor em até 3 dias úteis. Avisamos por e-mail quando ele responder. Nada é cobrado antes da sua aprovação. Guarde este e-mail: o link é só seu.',
            'Abrir o pedido', $url);
    }
}
