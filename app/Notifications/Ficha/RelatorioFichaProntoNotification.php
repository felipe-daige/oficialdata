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
        // Documento avulso do cartório não é relatório: o e-mail diz o que ficou pronto.
        $documento = \App\Support\Ficha\DocumentosFicha::doProduto((string) $this->pedido->produto);
        if ($documento !== null && \App\Support\Ficha\DocumentosFicha::exigeLogin((string) $this->pedido->produto)) {
            return EmailFicha::montar('A consulta de endereço ficou pronta', 'A sua consulta ficou pronta',
                'Entre na sua conta para ver o resultado e baixar o PDF. Ele fica disponível por 6 meses, só para a sua conta.',
                'Ver o resultado', MarcaFicha::url('/pedidos/'.$this->pedido->token));
        }
        if ($documento !== null) {
            return EmailFicha::montar($documento['nome'].' ficou pronta', 'O seu documento ficou pronto',
                'Abra o link para baixar o PDF. Guarde uma cópia: ele fica disponível por 6 meses. O link é só seu: quem tiver acesso a ele consegue abrir o documento.',
                'Abrir o documento', MarcaFicha::url('/pedidos/'.$this->pedido->token));
        }

        return EmailFicha::montar('O relatório do imóvel ficou pronto', 'O relatório ficou pronto',
            'Abra o link para ler e baixar o PDF. Guarde uma cópia: ele fica disponível por 6 meses. O link é só seu: quem tiver acesso a ele consegue abrir o relatório.',
            'Abrir o relatório', MarcaFicha::url('/pedidos/'.$this->pedido->token));
    }
}
