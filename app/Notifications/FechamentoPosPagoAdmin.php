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
 * Dia de fechamento de provedor PÓS-PAGO (Sollos): o mês que acabou e quanto pagar.
 * Disparado por `provedores:fechar-pos-pago` — ver `PosPagoProvedorService::avisarFechamento()`.
 */
class FechamentoPosPagoAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{nome: string, quantidade: int, subtotal: float}>  $porConsulta
     */
    public function __construct(
        public string $rotulo,
        public string $competencia,
        public ?float $valorOrigem,
        public float $valorLedger,
        public ?int $chamadas,
        public array $porConsulta = [],
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    private function valor(): string
    {
        return Dinheiro::brl($this->valorOrigem ?? $this->valorLedger);
    }

    /** @return array<string, string> */
    private function ficha(): array
    {
        $ficha = [
            'Provedor' => $this->rotulo,
            'Competência' => $this->competencia,
            'A pagar' => $this->valor().($this->valorOrigem === null ? ' (estimado pelo nosso registro; a Sollos não respondeu)' : ''),
            'Nosso registro' => Dinheiro::brl($this->valorLedger),
            'Chamadas' => $this->chamadas !== null ? (string) $this->chamadas : '-',
        ];
        foreach (array_slice($this->porConsulta, 0, 5) as $item) {
            $ficha[$item['nome']] = $item['quantidade'].'× · '.Dinheiro::brl($item['subtotal']);
        }

        return $ficha;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = Blocos::comEtiqueta(new MailMessage, 'Fechamento do mês', '#1e4679');

        return $mail->subject("[OficialData] {$this->rotulo}, fechamento de {$this->competencia}: {$this->valor()}")
            ->greeting("Fechou {$this->competencia} na {$this->rotulo}.")
            ->line('A conta é pós-paga e fecha todo dia 1. O valor abaixo é o que a própria '
                .$this->rotulo.' informa para o mês. Pague, ou fale com eles se algo não bater, e '
                .'registre o pagamento no painel.')
            ->line(Blocos::ficha($this->ficha(), 'Resumo'))
            ->action('Registrar o pagamento', route('app.admin.dinheiro', ['gaveta' => 'custos']));
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $msg = Mensagem::make("{$this->rotulo}: fechamento de {$this->competencia}", '🧾 A pagar: '.$this->valor());
        $msg->linha('Conta pós-paga: pague ou acerte com eles e registre no painel.');
        $msg->ficha($this->ficha());

        return $msg->link('Registrar pagamento', route('app.admin.dinheiro', ['gaveta' => 'custos']));
    }
}
