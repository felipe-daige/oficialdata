<?php

namespace App\Notifications\Ficha;

use App\Models\FichaPedido;
use App\Services\Ficha\AdminPedidosFicha;
use App\Support\Ficha\MarcaFicha;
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
        $motivo = $this->motivo ?: $this->pedido->motivo_atencao ?: 'Sem motivo registrado.';
        $caminho = '/app/admin/pedidos/'.$this->pedido->id;
        $url = MarcaFicha::url($caminho) ?: 'https://'.MarcaFicha::DOMINIO.$caminho;

        return Blocos::comEtiqueta(new MailMessage, 'Ficha do Imóvel', Blocos::VERMELHO)
            ->subject('Ficha do Imóvel: pedido #'.$this->pedido->id.' pago e parado ('.Blocos::brl($this->pedido->valor).')')
            ->greeting('Um pedido pago na Ficha do Imóvel precisa de você.')
            ->line(AdminPedidosFicha::mascarar($motivo))
            ->line(Blocos::ficha([
                'Comprador' => $this->pedido->user->email,
                'Pago' => Blocos::brl($this->pedido->valor),
                'Emolumento' => Blocos::brl($this->pedido->emolumento),
                'Cobrança no Asaas' => (string) ($this->pedido->pagamento?->mp_payment_id ?? ''),
            ], 'Dados do pedido'))
            ->action('Abrir pedido no admin', $url)
            ->line('Confira o andamento, o extrato do pedido e as ações disponíveis na área administrativa.');
    }
}
