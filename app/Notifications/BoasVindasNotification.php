<?php

namespace App\Notifications;

use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Boas-vindas ao novo usuário. Disparada de AuthController::createTrialAccount DEPOIS do
 * DB::commit(). Desde 2026-09-30 o cadastro não concede saldo: o e-mail convida para o bônus
 * de qualificação (docs/produtos/bonus-qualificacao.md). Valores comerciais sempre em R$.
 */
class BoasVindasNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public float $bonusMaximo) {}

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
            ->line('Sua conta gratuita está no ar, **sem cartão e sem cobrança automática**.')
            ->line(Blocos::hero(
                config('trial.validade_dias').' dias',
                'Trial do '.\App\Support\TrialOferta::plano().' após aprovação',
                'Responda o formulário e aguarde a aprovação manual',
                Blocos::VERDE
            ))
            ->action('Solicitar trial', url('/app/ganhe-saldo'))
            ->line('Confirme seu e-mail para solicitar o trial. A aprovação não concede saldo.')
            ->line('## Por onde começar')
            ->line(Blocos::passos([
                ['Consulte um CNPJ', 'Um cliente ou fornecedor. Sai o Score Fiscal com certidões, situação cadastral e regime tributário.'],
                ['Importe um SPED (EFD)', 'O BI Fiscal abre com faturamento, carga tributária e as divergências entre o que foi apurado e o que foi escriturado.'],
                ['Ligue o monitoramento', 'Seus CNPJs críticos passam a ser reconsultados sozinhos — você é avisado quando a situação vira.'],
            ]))
            ->line('Não sabe qual consulta usar no seu caso? Responda este e-mail — quem lê é gente, não robô.');
    }
}
