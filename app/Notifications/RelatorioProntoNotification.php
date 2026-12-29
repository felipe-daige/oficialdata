<?php

namespace App\Notifications;

use App\Models\RelatorioPedido;
use App\Support\Mail\Blocos;
use App\Support\Pdf\TextoComprovante;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** O Conhecer ficou pronto. Só diz que saiu e leva até ele: o que foi encontrado fica atrás do login. */
class RelatorioProntoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public string $produto;

    public string $alvo;

    public string $caminho;

    public function __construct(RelatorioPedido $pedido)
    {
        $nome = (string) (data_get($pedido->dados_identificacao, 'nome') ?? $pedido->nome_informado ?? '');
        $this->produto = $pedido->rotuloTipo();
        $this->alvo = $nome !== '' ? TextoComprovante::nome($nome) : $pedido->documentoFormatado();
        $this->caminho = route('app.relatorios.resultado', ['id' => $pedido->id, 'estudio' => 1], false);
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return Blocos::comEtiqueta(new MailMessage, 'Relatório pronto')
            ->subject("Relatório pronto: {$this->alvo}")
            ->greeting("{$this->produto}: {$this->alvo}")
            ->line('O relatório que você pediu está pronto, com a resposta, os processos encontrados e o PDF.')
            ->action('Ver o relatório', url($this->caminho));
    }
}
