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
 * Contas de cota diária com uso fora do padrão no dia (`planos:vigiar-cota-diaria`). Só informa:
 * nada foi bloqueado nem cobrado a mais.
 */
class CotaDiariaUsoAnormalAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{account_id:int,nome:string,plano:string,cota_dia:int,usadas_hoje:int,caras_hoje:int,dias_cota_cheia:int}>  $contas
     */
    public function __construct(
        public array $contas,
        public int $limiteCaras,
        public int $diasCheia,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    /** Uma linha por conta, sem travessão (texto lido pelo Felipe). */
    private function linha(array $c): string
    {
        return "Conta {$c['account_id']} ({$c['nome']}, {$c['plano']}): {$c['usadas_hoje']} de {$c['cota_dia']} hoje, "
            ."{$c['caras_hoje']} em fontes pagas".($c['dias_cota_cheia'] > 0 ? ", cota cheia {$c['dias_cota_cheia']} dias seguidos" : '');
    }

    private function titulo(): string
    {
        $n = count($this->contas);

        return $n === 1 ? 'Uma conta com uso fora do padrão na cota diária' : "{$n} contas com uso fora do padrão na cota diária";
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = Blocos::comEtiqueta(new MailMessage, 'Cota diária', Blocos::AMBAR)
            ->subject('[OficialData] '.$this->titulo())
            ->greeting($this->titulo().'.')
            ->line("Alarme: mais de {$this->limiteCaras} consultas em fontes pagas no dia, ou a cota cheia {$this->diasCheia} dias seguidos. Nada foi bloqueado.");
        foreach ($this->contas as $c) {
            $mail->line($this->linha($c));
        }

        return $mail->line('O que fazer: abrir a conta no admin e ver se o uso é de um escritório real ou de revenda pela tela.');
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $m = Mensagem::make($this->titulo(), '🟡 Cota diária');
        foreach ($this->contas as $c) {
            $m = $m->linha($this->linha($c));
        }

        return $m;
    }
}
