<?php

namespace App\Notifications;

use App\Models\MercadoPagoPayment;
use App\Notifications\Channels\TelegramChannel;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa o operador que uma compra de saldo voltou para o cartão (reembolso ou chargeback) e o
 * saldo correspondente já saiu da conta.
 *
 * O débito é automático; o aviso existe porque o resto é decisão humana: conta que ficou negativa
 * gastou dinheiro que não pagou, e um chargeback pode ser contestado no painel do Mercado Pago
 * (com prazo). Se a disputa for ganha, o saldo NÃO volta sozinho — é ajuste manual.
 */
class CompraEstornadaAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public MercadoPagoPayment $payment,
        public float $valorEstornado,
        public float $saldoApos,
        public string $status,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    private function motivo(): string
    {
        return $this->status === MercadoPagoPayment::STATUS_CHARGED_BACK ? 'Chargeback' : 'Reembolso';
    }

    private function cliente(): string
    {
        $user = $this->payment->user;

        return $user ? trim("{$user->name} {$user->sobrenome}")." ({$user->email})" : "usuário #{$this->payment->user_id}";
    }

    public function toMail(object $notifiable): MailMessage
    {
        $negativo = $this->saldoApos < 0;

        $mail = Blocos::comEtiqueta(new MailMessage, $this->motivo(), $negativo ? Blocos::VERMELHO : Blocos::AMBAR);

        $mail->subject("{$this->motivo()} de compra: ".Blocos::brl($this->valorEstornado).' retirados do saldo')
            ->greeting('Uma compra de saldo voltou para quem pagou.')
            ->line('O valor devolvido já saiu do saldo da conta.')
            ->line(Blocos::ficha([
                'Cliente' => $this->cliente(),
                'Pagamento' => "{$this->payment->gatewayNome()} #{$this->payment->mp_payment_id}",
                'Valor da compra' => Blocos::brl((float) $this->payment->valor),
                'Retirado agora' => Blocos::brl($this->valorEstornado),
                'Saldo depois' => Blocos::brl($this->saldoApos),
            ], $this->motivo()));

        if ($negativo) {
            $mail->line(Blocos::destaque(
                'A conta ficou negativa: o cliente já tinha gastado parte do saldo. Consumo travado até cobrir.',
                Blocos::VERMELHO
            ));
        }

        if ($this->status === MercadoPagoPayment::STATUS_CHARGED_BACK) {
            $mail->line("Chargeback pode ser contestado no painel do {$this->payment->gatewayNome()}, dentro do prazo. Se a disputa for ganha, o saldo não volta sozinho: é ajuste manual.");
        }

        return $mail;
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $msg = Mensagem::make("{$this->motivo()} de compra", $this->saldoApos < 0 ? '🔴 Conta negativa' : '🟡 Saldo retirado');

        $msg->linha('Compra de saldo voltou para quem pagou. O valor já saiu da conta.');

        $msg->ficha([
            'Cliente' => $this->cliente(),
            'Pagamento' => ($this->payment->gateway === MercadoPagoPayment::GATEWAY_ASAAS ? 'Asaas' : 'MP')." #{$this->payment->mp_payment_id}",
            'Retirado' => Blocos::brl($this->valorEstornado),
            'Saldo depois' => Blocos::brl($this->saldoApos),
        ]);

        return $msg;
    }
}
