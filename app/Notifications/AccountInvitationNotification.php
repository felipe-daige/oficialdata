<?php

namespace App\Notifications;

use App\Models\Account;
use App\Models\User;
use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly Account $account,
        private readonly User $inviter,
        private readonly string $token,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Registro neutro e profissional: o destinatário costuma ser alguém que ainda não
     * conhece a plataforma e que vai decidir com base neste texto se cria credencial.
     *
     * Três escolhas deliberadas:
     *
     * 1. **Sem saudação pessoal.** O título faz as vezes de assunto do documento. Não há
     *    nome do convidado (só temos o e-mail) e "Prezado(a)" marca gênero de alguém que
     *    não se apresentou.
     * 2. **Nome completo de quem convida.** `users.name` guarda só o primeiro nome; num
     *    escritório com mais de uma Fabiana, "Fabiana convidou você" não identifica nada.
     * 3. **Motivo do envio próprio** (`viewData['motivo']`): o rodapé padrão afirma que o
     *    destinatário TEM conta na OficialData, e no convite isso é falso — ele é
     *    justamente quem ainda não tem.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $convidante = trim($this->inviter->name.' '.($this->inviter->sobrenome ?? ''));
        $conta = $this->account->nome;

        $mail = Blocos::comEtiqueta(new MailMessage, 'Convite de equipe');
        $mail->viewData['motivo'] = 'Você recebeu este e-mail porque foi convidado a integrar uma conta na OficialData. '
            .'Se não reconhece o convite, basta ignorar esta mensagem.';

        return $mail
            ->subject('Convite para integrar a conta '.$conta.' na OficialData')
            ->greeting('Convite para integrar a equipe')
            ->line($convidante.', responsável pela conta '.$conta.' na OficialData, convidou você a integrar a equipe.')
            ->line('O acesso é individual e nominal: você define suas próprias credenciais e toda atividade permanece registrada em seu nome. As consultas são debitadas do saldo da conta '.$conta.', e o titular define os módulos disponíveis a cada integrante.')
            ->action('Aceitar convite', route('equipe.convite.aceitar', ['token' => $this->token]))
            ->line('Este convite é pessoal e intransferível, tem validade de 7 dias e admite uso único. Caso não reconheça este convite, desconsidere esta mensagem.');
    }
}
