<?php

namespace App\Notifications\Ficha;

use App\Models\FichaPedido;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Link do pedido, para quem fechar a página antes de pagar. */
class PedidoFichaCriadoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public FichaPedido $pedido)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailFicha::montar('Seu pedido na Ficha do Imóvel', 'Recebemos o seu pedido',
            'Falta o pagamento de R$ '.number_format((float) ($this->pedido->pagamento?->valor ?? $this->pedido->valor), 2, ',', '.').' no Pix. Pelo link abaixo você paga e acompanha. Guarde este e-mail: o link é só seu. Para ver todos os pedidos na sua conta, crie uma senha em '.MarcaFicha::url('/senha').' com este e-mail.',
            'Abrir o pedido', MarcaFicha::url('/pedidos/'.$this->pedido->token));
    }
}
