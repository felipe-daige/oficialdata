<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Avisa o operador que o PDPJ (CNJ) está falhando demais. Disparado pelo `pdpj:vigiar-recusa`. */
class PdpjRecusaAltaAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array{total: int, falhas: int, minutos: int, tribunais: list<string>} $medida */
    public function __construct(public array $medida) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    /** @param array{total: int, falhas: int} $m */
    public static function taxa(array $m): string
    {
        return sprintf('%d%% (%d de %d)', round(100 * $m['falhas'] / max(1, $m['total'])), $m['falhas'], $m['total']);
    }

    public static function acao(): string
    {
        return 'Com as sessões do PDPJ verdes em /app/admin/fontes?ver=inventario, quem recusa é o CNJ: nada a fazer além '
            .'de esperar, e a busca nacional sai com mais tribunais sem resposta. Com sessão vermelha, é o relogin.';
    }

    /** @return array<string, string> */
    private function ficha(): array
    {
        return [
            'Pedidos sem resposta' => self::taxa($this->medida),
            'Janela' => $this->medida['minutos'].' minutos',
            'Tribunais afetados' => implode(', ', $this->medida['tribunais']),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return Blocos::comEtiqueta(new MailMessage, 'PDPJ', Blocos::AMBAR)
            ->subject('[OficialData] PDPJ (CNJ) sem responder')
            ->greeting('O PDPJ deixou de responder a boa parte dos pedidos.')
            ->line(Blocos::ficha($this->ficha(), 'Ocorrência'))
            ->line('O que fazer: '.self::acao());
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        return Mensagem::make('PDPJ (CNJ) sem responder', '🟡 PDPJ')->ficha($this->ficha())->linha(self::acao());
    }
}
