<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Modo vigiado do pedido próprio da certidão de inteiro teor (F4): a equipe sabe de cada tentativa.
 * docs/provedores/onr/pedido-proprio-certidao-plano.md
 *
 * - `tentativa`: o robô vai pedir (intenção gravada, cotação e créditos conferidos);
 * - `protocolado`: o portal deu protocolo — a conferência (F1) segue sozinha;
 * - `recusado`: parou ANTES do ato, nada foi enviado; o cliente é estornado;
 * - `ambiguo`: o ato pode ter acontecido sem prova — só a listagem decide, nunca outro pedido;
 * - `reconciliacao_humana`: a listagem não achou o protocolo na janela inteira.
 */
class PedidoProprioCertidaoAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    private const TITULOS = [
        'tentativa' => ['Pedido próprio de certidão em andamento', '🟡'],
        'protocolado' => ['Pedido próprio de certidão protocolado', '🟢'],
        'recusado' => ['Pedido próprio de certidão recusado antes do ato', '🟠'],
        'ambiguo' => ['Pedido próprio de certidão sem confirmação', '🔴'],
        'reconciliacao_humana' => ['Pedido próprio de certidão precisa de conferência humana', '🔴'],
    ];

    public function __construct(
        public int $pedidoId,
        public string $evento,
        public string $protocolo,
        public string $origem,
        public ?string $detalhe,
        public ?int $loteId,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    private function titulo(): string
    {
        return self::TITULOS[$this->evento][0] ?? 'Pedido próprio de certidão';
    }

    private function orientacao(): string
    {
        return match ($this->evento) {
            'tentativa' => 'O robô está pedindo a certidão no RI Digital agora. Chega outro aviso com o protocolo ou com o motivo.',
            'protocolado' => 'Nada a fazer: a conferência própria acompanha o pedido até a certidão chegar.',
            'recusado' => 'Nada foi enviado ao cartório e o cliente é estornado. Veja o motivo; se for tela do portal, ajuste antes de liberar outro pedido.',
            'ambiguo' => 'Não repita o pedido. Confira no RI Digital (conta PJ → Certidão Digital → Meus pedidos) se há pedido de hoje nesta serventia; o acompanhamento automático segue lendo a listagem.',
            default => 'A listagem não mostrou o protocolo na janela inteira. Confira no RI Digital e, se houver pedido, reconcilie à mão. Nunca peça de novo.',
        };
    }

    /** @return array<string, string> */
    private function ficha(): array
    {
        return array_filter([
            'Pedido' => '#'.$this->pedidoId,
            'Protocolo' => $this->protocolo !== '' ? $this->protocolo : null,
            'Origem' => $this->origem !== '' ? $this->origem : null,
            'Detalhe' => $this->detalhe,
            'Lote' => $this->loteId !== null ? '#'.$this->loteId : null,
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return Blocos::comEtiqueta(new MailMessage, 'Pedido próprio', in_array($this->evento, ['ambiguo', 'reconciliacao_humana'], true) ? Blocos::VERMELHO : Blocos::AMBAR)
            ->subject($this->titulo().' · pedido #'.$this->pedidoId)
            ->greeting($this->titulo().'.')
            ->line($this->orientacao())
            ->line(Blocos::ficha($this->ficha(), 'Pedido'))
            ->salutation('Aviso automático · OficialData');
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        return Mensagem::make($this->titulo(), (self::TITULOS[$this->evento][1] ?? '🟡').' Pedido #'.$this->pedidoId)
            ->linha($this->orientacao())
            ->ficha($this->ficha());
    }
}
