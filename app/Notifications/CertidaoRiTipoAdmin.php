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
 * Modo vigiado das certidões por tipo (F2a): a equipe sabe de cada envio pago ao cartório.
 * docs/provedores/onr/produtos-novos.md
 */
class CertidaoRiTipoAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    private const TITULOS = [
        'tentativa' => ['Certidão do imóvel sendo pedida ao cartório', '🟡'],
        'protocolado' => ['Certidão do imóvel protocolada', '🟢'],
        'recusado' => ['Certidão do imóvel recusada antes do ato', '🟠'],
        'ambiguo' => ['Certidão do imóvel sem confirmação', '🔴'],
        'conferencia_humana' => ['Certidão do imóvel precisa de conferência humana', '🔴'],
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
        return self::TITULOS[$this->evento][0] ?? 'Certidão do imóvel';
    }

    private function orientacao(): string
    {
        return match ($this->evento) {
            'tentativa' => 'O robô está pedindo a certidão no RI Digital agora. Chega outro aviso com o protocolo ou com o motivo.',
            'protocolado' => 'Nada a fazer: a conferência própria acompanha o pedido até o PDF chegar.',
            'recusado' => 'Nada foi enviado ao cartório e o cliente foi estornado. Veja o motivo antes de liberar outro pedido.',
            'ambiguo' => 'Não repita o pedido. A reconciliação lê a intenção guardada no robô; confira em RI Digital, Certidão Digital, Meus pedidos, se houver pedido de hoje.',
            default => 'A reconciliação não achou prova. Confira no RI Digital e acerte à mão; nunca peça de novo.',
        };
    }

    /** @return array<string, string> */
    private function ficha(): array
    {
        return array_filter([
            'Pedido' => '#'.$this->pedidoId,
            'Protocolo' => $this->protocolo !== '' ? $this->protocolo : null,
            'Onde' => $this->origem !== '' ? $this->origem : null,
            'Detalhe' => $this->detalhe,
            'Lote' => $this->loteId !== null ? '#'.$this->loteId : null,
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return Blocos::comEtiqueta(new MailMessage, 'Certidão do imóvel', in_array($this->evento, ['ambiguo', 'conferencia_humana'], true) ? Blocos::VERMELHO : Blocos::AMBAR)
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
