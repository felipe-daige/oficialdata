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
 * Avisa o operador que conta(s) do assistente passaram do teto de gasto do dia. Disparado pelo
 * `assistente:vigiar-gasto`, no mesmo molde do `ApiFilaParadaAdmin` (e-mail + Telegram).
 */
class AssistenteGastoAcimaDoTetoAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<array{dono: int, faixa: int, gasto: float, teto: float}> $achados */
    public function __construct(public array $achados) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    public static function acao(): string
    {
        return 'Conferir o gasto da conta e, se for indevido, desligar com `ASSISTENTE_ATIVO=false` '
            .'(config:cache em app, workers e scheduler + queue:restart).';
    }

    /** @return array<string, string> */
    private function ficha(): array
    {
        $f = [];
        foreach ($this->achados as $a) {
            $f['Conta '.$a['dono'].' / faixa '.$a['faixa']] = sprintf('R$ %s de R$ %s',
                number_format($a['gasto'], 2, ',', '.'), number_format($a['teto'], 2, ',', '.'));
        }

        return $f;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return Blocos::comEtiqueta(new MailMessage, 'Assistente', Blocos::AMBAR)
            ->subject('[OficialData] Gasto do assistente acima do teto')
            ->greeting('O gasto do assistente passou do teto do dia.')
            ->line(Blocos::ficha($this->ficha(), 'Ocorrência'))
            ->line('O que fazer: '.self::acao());
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        return Mensagem::make('Gasto do assistente acima do teto', '🟡 Assistente')
            ->ficha($this->ficha())
            ->linha(str_replace('`', '', self::acao()));
    }
}
