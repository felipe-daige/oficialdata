<?php

namespace App\Notifications\Ficha;

use App\Models\FichaPedido;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RelatorioFichaProntoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public FichaPedido $pedido) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailFicha::montar('O relatório do imóvel ficou pronto', 'O relatório ficou pronto',
            'Abra o link para ler e baixar o PDF. Guarde uma cópia: ele fica disponível por 6 meses. O link é só seu: quem tiver acesso a ele consegue abrir o relatório.',
            'Abrir o relatório', MarcaFicha::url('/pedidos/'.$this->pedido->token));
    }
}
