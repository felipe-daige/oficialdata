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
 * O passaporte do Anubis de um TRT não renova e está acabando — quando vencer, a consulta e o
 * monitoramento daquele tribunal voltam `retry` sem fim. Disparado pelo `pje:anubis-renovar`.
 */
class AnubisPassaporteFalhouAdmin extends Notification implements ShouldQueue
{
    use Concerns\RetentaAvisoOperacional, Queueable;

    public function __construct(
        public string $portal,
        public string $motivo,
        public int $falhas,
        public ?string $expiraEm,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    public static function acao(): string
    {
        return 'Rodar `docker exec -u www-data oficialdata-scheduler-1 php artisan pje:anubis-renovar --forcar` e ler o motivo. '
            .'Binário ausente: `sh app/Services/Consultas/Anubis/bin/build.sh` no host. Dificuldade/algoritmo novo: '
            .'medir de novo (docs/provedores/trt23/pje-consulta-anubis.md) e, se não houver saída, pôr as fontes do '
            .'tribunal em `advocacia.fontes_em_manutencao`.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = Blocos::comEtiqueta(new MailMessage, 'Consulta processual', Blocos::AMBAR);

        return $mail->subject("[OficialData] Anubis do {$this->portal} não renova")
            ->greeting("O passaporte do Anubis do {$this->portal} não está renovando.")
            ->line('Quando ele vencer, a consulta por número e o monitoramento deste tribunal param de responder.')
            ->line(Blocos::ficha([
                'Tribunal' => $this->portal,
                'Falhas seguidas' => (string) $this->falhas,
                'Passaporte vence' => $this->expiraEm ?? 'já vencido',
                'Motivo' => $this->motivo,
            ], 'Ocorrência'))
            ->line('O que fazer: '.self::acao());
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        return Mensagem::make("Anubis do {$this->portal} não renova", '🟡 Consulta processual')
            ->ficha([
                'Falhas' => (string) $this->falhas,
                'Vence' => $this->expiraEm ?? 'já vencido',
                'Motivo' => $this->motivo,
            ])
            ->linha(str_replace('`', '', self::acao()));
    }
}
