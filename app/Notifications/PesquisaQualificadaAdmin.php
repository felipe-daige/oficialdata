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
 * Modo vigiado da pesquisa qualificada (F2): a equipe sabe de cada envio pago ao ONR.
 * docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md
 */
class PesquisaQualificadaAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    private const TITULOS = [
        'tentativa' => ['Pesquisa qualificada sendo enviada ao ONR', '🟡'],
        'protocolado' => ['Pesquisa qualificada protocolada', '🟢'],
        'recusado' => ['Pesquisa qualificada recusada antes do ato', '🟠'],
        'ambiguo' => ['Pesquisa qualificada sem confirmação', '🔴'],
        'conferencia_humana' => ['Pesquisa qualificada precisa de conferência humana', '🔴'],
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
        return self::TITULOS[$this->evento][0] ?? 'Pesquisa qualificada';
    }

    private function orientacao(): string
    {
        return match ($this->evento) {
            'tentativa' => 'O robô está enviando a pesquisa ao RI Digital agora. Chega outro aviso com o protocolo ou com o motivo.',
            'protocolado' => 'Nada a fazer: os cartórios respondem em até 5 dias úteis.',
            'recusado' => 'Nada foi enviado ao ONR e o cliente foi estornado. Veja o motivo antes de liberar outro pedido.',
            'ambiguo' => 'Não repita o pedido. A reconciliação lê a intenção guardada no robô; confira em RI Digital, Pesquisa Qualificada, Minhas pesquisas, se houver pedido de hoje.',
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
        return Blocos::comEtiqueta(new MailMessage, 'Pesquisa qualificada', in_array($this->evento, ['ambiguo', 'conferencia_humana'], true) ? Blocos::VERMELHO : Blocos::AMBAR)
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
