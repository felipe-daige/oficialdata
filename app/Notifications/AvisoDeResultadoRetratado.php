<?php

namespace App\Notifications;

use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Retratação: um aviso de "resultado disponível" foi enviado sobre um resultado que NÃO existia.
 *
 * 🔴 **Este e-mail admite erro NOSSO, e é por isso que ele é diferente da
 * {@see ConsultaPendenteResolvida}.** Lá o tom evita pedir desculpa porque quem caiu foi o órgão
 * oficial e o cliente não perdeu nada. Aqui foi o nosso motor que declarou entregue uma certidão
 * que a Receita nunca emitiu (bug corrigido em `ebf8f645`), mandou o aviso e ainda ficou com o
 * dinheiro. Amenizar isso seria pior do que não escrever.
 *
 * Ordem deliberada: o que estava errado, o dinheiro de volta, o que de fato foi entregue, e por
 * último que não há nada a fazer. Quem recebe uma retratação quer primeiro saber o tamanho do
 * estrago, não a conclusão tranquilizadora.
 *
 * @param  list<int>  $lotes  lotes cujo aviso foi indevido
 */
class AvisoDeResultadoRetratado extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public array $lotes,
        public string $fonteNome,
        public float $valorDevolvido,
        public ?string $entregueDepois = null,
        public ?int $loteDoEntregue = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $lista = implode(' e ', array_map(fn ($id) => "#{$id}", $this->lotes));
        $plural = count($this->lotes) > 1;
        $valor = 'R$ '.number_format($this->valorDevolvido, 2, ',', '.');

        $mail = Blocos::comEtiqueta(new MailMessage, 'Correção', Blocos::AMBAR);

        $mail->subject('Correção: a '.$this->fonteNome.' das suas consultas '.$lista.' não foi emitida')
            ->greeting('Precisamos corrigir um aviso que enviamos.')
            ->line('Em 4 de setembro você recebeu '.($plural ? 'dois avisos' : 'um aviso')
                .' dizendo que o resultado da **'.$this->fonteNome.'** '
                .($plural ? 'das consultas' : 'da consulta').' '.$lista.' estava disponível. '
                .($plural ? '**Os dois estavam errados.**' : '**Ele estava errado.**')
                .' A Receita Federal não chegou a emitir essa certidão, e um defeito no nosso '
                .'sistema encerrou a tentativa como se tivesse dado certo.')
            ->line(Blocos::aviso(
                'O valor voltou para o seu saldo',
                'Devolvemos '.$valor.' — '.($plural ? 'R$ 1,00 por consulta' : 'o valor da fonte')
                .'. A devolução já está lançada no seu extrato e você não precisa pedir nada.',
                'sucesso',
            ));

        if ($this->entregueDepois !== null && $this->loteDoEntregue !== null) {
            $mail->line('**Uma boa notícia junto:** a **CNDT** da consulta #'.$this->loteDoEntregue
                .', que estava pendente desde aquele dia, foi emitida agora — '.$this->entregueDepois
                .'. Ela já está na sua consulta, com o PDF para download.')
                ->action('Ver a consulta #'.$this->loteDoEntregue, route('app.consulta.lote.show', $this->loteDoEntregue));
        }

        return $mail->line('As demais fontes dessas consultas foram entregues normalmente e não '
            .'foram afetadas. A falha já está corrigida.')
            ->salutation('Obrigado pela paciência — equipe OficialData.');
    }
}
