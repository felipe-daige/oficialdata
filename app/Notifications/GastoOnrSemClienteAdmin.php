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
use Illuminate\Support\Carbon;

/**
 * Saiu dinheiro do caixa do ONR sem pedido nosso que explique — ver {@see \App\Services\Provedores\VigiaCaixaOnr}.
 */
class GastoOnrSemClienteAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public float $valor,
        public Carbon $desde,
        public Carbon $ate,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $sp = fn (Carbon $c) => $c->copy()->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i');

        return Blocos::comEtiqueta(new MailMessage, 'Ação', '#dc2626')
            ->subject('[AÇÃO] Gasto no ONR sem cliente — '.Dinheiro::brl($this->valor))
            ->greeting('Saiu dinheiro do caixa do ONR sem pedido nosso que explique.')
            ->line('O saldo lido no portal caiu mais do que o registrado pelo sistema, em duas leituras seguidas. '
                .'Alguém pediu na nossa conta por fora da tela e da API: teste, agente, script ou acesso direto ao portal.')
            ->line(Blocos::ficha([
                'Valor sem dono' => Dinheiro::brl($this->valor),
                'Entre' => $sp($this->desde).' e '.$sp($this->ate),
            ], 'O que foi visto'))
            ->action('Abrir a trilha (só sem cliente)', url('/app/admin/consultas?execucao=sem_cliente'))
            ->line('Para saber o quê: os pedidos do dia na conta do ONR, ou o estado dos pedidos gravado pelo robô `rpa-onr` em `/estado/onr/`.');
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $sp = fn (Carbon $c) => $c->copy()->setTimezone('America/Sao_Paulo')->format('d/m H:i');

        return Mensagem::make('Gasto no ONR sem cliente', '🔴 Ação')
            ->linha('O saldo do portal caiu mais do que o sistema registrou. Pedido feito por fora da tela e da API.')
            ->ficha(['Valor sem dono' => Dinheiro::brl($this->valor), 'Entre' => $sp($this->desde).' e '.$sp($this->ate)])
            ->link('Trilha — só sem cliente', url('/app/admin/consultas?execucao=sem_cliente'));
    }
}
