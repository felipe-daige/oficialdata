<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Support\Dinheiro;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa o OPERADOR que o crédito da NOSSA conta em um provedor pré-pago acabou e que há pedido de
 * cliente parado por causa disso.
 *
 * É o aviso mais caro de não existir em toda a feature. Nenhuma automação resolve falta de caixa:
 * o pedido fica represado até um humano depositar. Sem este e-mail, a fila cresce em silêncio, o
 * cliente espera um documento que nunca sai, e o operador só descobre por reclamação.
 */
class SaldoProvedorEsgotadoAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $provedor,
        public int $pedidosNaFila = 0,
        public float $custoEstimado = 0.0,
    ) {}

    public function via(object $notifiable): array
    {
        // Telegram entra ao LADO do e-mail, nunca no lugar: o e-mail é o documento com a causa e o
        // passo a passo; o Telegram é o cutucão que faz o operador abrir o e-mail agora, e não à
        // tarde. Laravel enfileira um job por canal; falha do push retenta sem repetir e-mail.
        return ['mail', TelegramChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $nome = $this->nomeDoProvedor();

        $mail = Blocos::comEtiqueta(new MailMessage, 'Ação necessária', '#dc2626');

        return $mail
            ->subject("[AÇÃO] Sem crédito em {$nome}: pedido de cliente parado")
            ->greeting("O saldo da nossa conta em {$nome} acabou.")
            ->line('Pedidos de clientes foram **represados** em vez de falhados: eles continuam de pé '
                .'e serão emitidos assim que houver crédito. **Isto não se resolve sozinho**, nenhuma '
                .'automação repõe caixa.')
            ->line(Blocos::ficha(array_filter([
                'Provedor' => $nome,
                'Pedidos aguardando' => $this->pedidosNaFila > 0 ? (string) $this->pedidosNaFila : null,
                'Custo estimado para liberar' => $this->custoEstimado > 0
                    ? Dinheiro::brl($this->custoEstimado)
                    : null,
            ]), 'Situação'))
            ->line('O que fazer, nesta ordem: **1)** depositar crédito no portal do provedor; '
                .'**2)** abrir a fila no painel e mandar processar.')
            ->action('Abrir a fila de créditos', route('app.admin.index', ['fila' => 'credito', 'detalhes' => 1]))
            ->line('Enquanto o crédito não entra, novos pedidos continuam entrando na fila, não há '
                .'perda, só espera.');
    }

    private function nomeDoProvedor(): string
    {
        return match ($this->provedor) {
            'ri_digital' => 'RI Digital (ONR)',
            'infosimples' => 'InfoSimples',
            default => $this->provedor,
        };
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $nome = $this->nomeDoProvedor();

        return Mensagem::make("Sem crédito em {$nome}", '🔴 Ação necessária')
            ->linha('Pedido de cliente PARADO. Os pedidos foram represados, não falhados, saem assim que houver crédito. Nenhuma automação repõe caixa.')
            ->ficha([
                'Pedidos aguardando' => $this->pedidosNaFila > 0 ? (string) $this->pedidosNaFila : null,
                'Custo para liberar' => $this->custoEstimado > 0 ? Dinheiro::brl($this->custoEstimado) : null,
            ])
            ->linha('1) depositar crédito no portal do provedor; 2) abrir a fila e mandar processar.')
            ->link('Abrir a fila de créditos', route('app.admin.index', ['fila' => 'credito', 'detalhes' => 1]));
    }
}
