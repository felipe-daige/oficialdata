<?php

namespace App\Notifications;

use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa o CLIENTE que a emissão dele está pendente — não falhou.
 *
 * A diferença entre "pendente" e "erro" é operacional, não cosmética: diante de um erro o cliente
 * refaz o pedido, e cada refazer custa uma chamada paga ao provedor sem emitir nada. Dizendo que o
 * pedido está na fila, ele espera.
 *
 * O e-mail não menciona que o motivo é falta de crédito NOSSO no portal. Não é omissão útil ao
 * cliente saber: para ele o fato relevante é que o pedido está garantido e sai sem nova ação dele.
 */
class EmissaoRepresadaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $descricao = '') {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = Blocos::comEtiqueta(new MailMessage, 'Emissão pendente', Blocos::NAVY);

        $mail->subject('[OficialData] Sua emissão está na fila')
            ->greeting('Recebemos seu pedido e ele está garantido.')
            ->line('O documento ainda não foi emitido pelo cartório. **Você não precisa fazer nada** — '
                .'a emissão sai automaticamente e avisamos assim que o documento estiver disponível.');

        if (trim($this->descricao) !== '') {
            $mail->line(Blocos::ficha(['Documento' => $this->descricao], 'Pedido'));
        }

        $mail->line('Não refaça o pedido: um novo pedido não acelera a emissão e pode gerar cobrança '
            .'duplicada.');

        // Canal direto durante a espera. Vale nos dois sentidos: o cliente sai do escuro sem abrir
        // chamado, e a mensagem dele funciona como SEGUNDO aviso de que o crédito no portal acabou
        // — o primeiro é o e-mail automático ao admin, que pode passar batido numa caixa cheia.
        // É o canal COMERCIAL: pedido parado é atendimento, não defeito da plataforma. O aviso do
        // crédito, portanto, depende de quem atende escalar — ver `_contato-espera.blade.php`.
        if (($whatsapp = trim((string) config('support.comercial_whatsapp_url'))) !== '') {
            $mail->line('Se for urgente, fale com a gente: '.$whatsapp);
        }

        return $mail->action('Acompanhar meus pedidos', url('/app'));
    }
}
