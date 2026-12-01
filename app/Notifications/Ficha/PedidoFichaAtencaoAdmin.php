<?php

namespace App\Notifications\Ficha;

use App\Models\FichaPedido;
use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Pedido pago e parado. A devolução é decisão de uma pessoa (Felipe, 01/12/2026). */
class PedidoFichaAtencaoAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public FichaPedido $pedido, public ?string $motivo = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return Blocos::comEtiqueta(new MailMessage, 'Ficha do Imóvel', Blocos::VERMELHO)
            ->subject('Ficha do Imóvel: pedido #'.$this->pedido->id.' pago e parado ('.Blocos::brl($this->pedido->valor).')')
            ->greeting('Um pedido pago na Ficha do Imóvel precisa de você.')
            ->line($this->motivo ?: $this->pedido->motivo_atencao ?: 'Sem motivo registrado.')
            ->line(Blocos::ficha([
                'Comprador' => $this->pedido->user->email,
                'Pago' => Blocos::brl($this->pedido->valor),
                'Cartório' => Blocos::brl($this->pedido->emolumento),
                'Cobrança no Asaas' => (string) ($this->pedido->pagamento?->mp_payment_id ?? ''),
            ]))
            ->line('Nada foi devolvido sozinho. Para devolver, estorne a cobrança no painel do Asaas: o saldo da conta sai junto.');
    }
}
