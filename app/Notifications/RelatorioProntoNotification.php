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

    /** `$prontos` e `$falhas`: só no pedido de várias fichas, contando o grupo inteiro. */
    public function __construct(RelatorioPedido $pedido, public int $prontos = 0, public int $falhas = 0)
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
        if ($this->prontos + $this->falhas > 0) {
            return $this->doGrupo();
        }

        return Blocos::comEtiqueta(new MailMessage, 'Relatório pronto')
            ->subject("Relatório pronto: {$this->alvo}")
            ->greeting("{$this->produto}: {$this->alvo}")
            ->line('O relatório que você pediu está pronto, com a resposta, os processos encontrados e o PDF.')
            ->action('Ver o relatório', url($this->caminho));
    }

    private function doGrupo(): MailMessage
    {
        $titulo = match ($this->prontos) {
            0 => 'Não foi possível fazer os relatórios',
            1 => '1 relatório pronto',
            default => "{$this->prontos} relatórios prontos",
        };
        $email = Blocos::comEtiqueta(new MailMessage, $this->prontos ? 'Relatórios prontos' : 'Relatórios não feitos')->subject($titulo)->greeting($titulo);
        if ($this->prontos) {
            $email->line('O pedido que você fez terminou. Cada relatório tem a resposta, os processos encontrados e o PDF.');
        }
        if ($this->falhas) {
            $email->line($this->falhas === 1 ? '1 não pôde ser feito e o valor voltou ao seu saldo.' : "{$this->falhas} não puderam ser feitos e o valor voltou ao seu saldo.");
        }

        return $email->action('Ver os relatórios', route('app.relatorios.historico', ['estudio' => 1]));
    }
}
