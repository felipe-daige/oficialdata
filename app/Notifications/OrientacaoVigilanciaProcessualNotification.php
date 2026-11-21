<?php

namespace App\Notifications;

use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Orientação de uso para quem acompanha processos pela repetição do catálogo de Consultas em vez
 * da Vigilância (2026-10-27). Não é alerta de produto nem aviso automático: sai pelo comando
 * `vigilancia:orientar`, com texto aprovado pelo Felipe antes do disparo.
 *
 * Por que existe: a assinatura à la carte por frequência aceita qualquer fonte do catálogo,
 * inclusive as processuais, e nesse caminho o cliente só recebe "o resultado mudou" — sem
 * movimentação classificada, prazo ou linha do tempo, e cobrado por ciclo em vez de consumir a
 * franquia de partes do plano. Enquanto o gate não desvia sozinho, a conversa é manual.
 *
 * Síncrona de propósito (sem ShouldQueue na prática de envio): quem dispara é um comando único que
 * precisa saber, na hora, se o e-mail saiu — o WhatsApp do mesmo contato depende disso.
 */
class OrientacaoVigilanciaProcessualNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $tribunal  rótulo do tribunal como o cliente o lê ("TJMG 1º grau")
     * @param  string  $alvo  nome do cliente/participante monitorado, como está no cadastro
     */
    public function __construct(
        public string $tribunal,
        public string $alvo,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = Blocos::comEtiqueta(new MailMessage, 'Orientação de uso');

        return $mail
            ->subject('Monitoramento do '.$this->tribunal.' na sua conta — caminho recomendado')
            ->greeting($notifiable->name.', tudo bem?')
            ->line(
                'Revisando as contas, vimos que a de vocês tem um monitoramento ativo do '
                .$this->tribunal.' para a '.$this->alvo.', criado pelo catálogo de Consultas com '
                .'repetição a cada 7 dias. Ele funciona, mas é o caminho mais fraco para o que '
                .'vocês querem: ele reconsulta a fonte e avisa que o resultado mudou, **sem dizer '
                .'o que mudou**.'
            )
            ->line(
                'Para acompanhar processos de uma parte, o recurso certo é a **Vigilância**, em '
                .'Processos. A diferença prática:'
            )
            ->line(Blocos::passos([
                ['Movimentação classificada', 'Com o teor do ato, em vez de apenas "mudou algo".'],
                ['Prazos e audiências', 'Na agenda, exportáveis.'],
                ['Linha do tempo e acervo da parte', 'Que a repetição por fonte não monta.'],
                ['Acompanhamento por parte e grau', 'Não por consulta avulsa repetida.'],
            ]))
            ->line(
                'Também muda a cobrança: a vigilância de partes entra na franquia do plano de '
                .'vocês, enquanto a repetição pelo catálogo é cobrada por ciclo. Confirmamos os '
                .'números com vocês antes de qualquer mudança.'
            )
            ->action('Abrir a Vigilância', url('/app/vigilancia'))
            ->line(
                'Podemos fazer essa transferência para vocês, sem perder histórico. Se quiser, '
                .'responda este e-mail combinando um horário.'
            )
            ->line(
                'E um pedido: se algo no sistema não estiver claro, ou se vocês tiverem batido em '
                .'qualquer problema, conta pra gente. Preferimos ouvir a reclamação e corrigir do '
                .'que descobrir depois pelo relatório.'
            )
            ->line('Qualquer dúvida, estamos à disposição.');
    }
}
