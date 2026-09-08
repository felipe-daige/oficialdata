<?php

namespace App\Notifications;

use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Boas-vindas ao novo usuário (signup com trial).
 * Disparada de AuthController::createTrialAccount DEPOIS do DB::commit().
 * Valores comerciais sempre em R$.
 */
class BoasVindasNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public float $saldoTrial,
        public int $validadeDias,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = Blocos::comEtiqueta(new MailMessage, 'Conta ativada');

        return $mail
            ->subject('Sua conta OficialData está pronta')
            ->greeting('Bem-vindo, '.$notifiable->name.'.')
            // 🔴 O saldo NÃO existe quando este e-mail sai (2026-09-08): ele é creditado ao
            // confirmar o e-mail. Prometer no passado manda a pessoa abrir o painel esperando o
            // valor e encontrar R$ 0,00 — e este é justamente o e-mail que traz o link.
            ->line('Sua conta está no ar. Reservamos um saldo de boas-vindas para você testar com dado real — **sem cartão e sem cobrança automática** no fim do período. Falta só confirmar seu e-mail no botão abaixo para ele entrar na conta.')
            ->line(Blocos::hero(
                Blocos::brl($this->saldoTrial),
                'Saldo de boas-vindas · aguardando confirmação',
                'Válido por '.$this->validadeDias.' dias a partir da confirmação · vale para qualquer consulta'
            ))
            ->line('## Por onde começar')
            ->line(Blocos::passos([
                ['Consulte um CNPJ', 'Um cliente ou fornecedor. Sai o Score Fiscal com certidões, situação cadastral e regime tributário.'],
                ['Importe um SPED (EFD)', 'O BI Fiscal abre com faturamento, carga tributária e as divergências entre o que foi apurado e o que foi escriturado.'],
                ['Ligue o monitoramento', 'Seus CNPJs críticos passam a ser reconsultados sozinhos — você é avisado quando a situação vira.'],
            ]))
            ->action('Abrir meu painel', url('/app/dashboard'))
            ->line('Não sabe qual consulta usar no seu caso? Responda este e-mail — quem lê é gente, não robô.');
    }
}
