<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Fecha o ciclo: a fonte que saiu da venda voltou.
 *
 * 🔴 É a metade que faltava do aviso, e sem ela o canal não respondia a pergunta que o operador
 * realmente faz — "isso ainda está quebrado?". O e-mail de saída dizia que a fonte caiu e nunca
 * mais falava do assunto, então a caixa de entrada guardava um alarme sem desfecho: o operador
 * tinha de abrir a tela para saber se precisava agir, o que anula o motivo de existir do aviso.
 *
 * Com o par saída/retorno o silêncio passa a significar alguma coisa: aviso de saída SEM retorno é
 * uma fonte ainda fora; nenhum dos dois é uma fonte que nunca teve problema.
 *
 * Só é enviada quando a SAÍDA chegou a ser anunciada — ver `FonteSaudeService::avisarRetorno()`.
 * Anunciar a alta de uma internação que o operador não soube que houve seria ruído novo no lugar
 * do que se acabou de tirar.
 */
class FonteVoltouAdmin extends Notification implements ShouldQueue
{
    use Concerns\RetentaAvisoOperacional, Queueable;

    public function __construct(
        public string $chave,
        public string $nome,
        public Carbon $foraDesde,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    /**
     * Quanto tempo ficou fora, em português e sem precisão falsa.
     *
     * É o dado que classifica o episódio de relance: minutos é oscilação da origem, horas é queda
     * de verdade, e a diferença entre as duas muda o que o operador faz na segunda vez.
     */
    private function tempoFora(): string
    {
        $segundos = max(0, (int) $this->foraDesde->diffInSeconds(now()));

        if ($segundos < 60) {
            return "{$segundos}s";
        }

        if ($segundos < 3600) {
            return intdiv($segundos, 60).' min';
        }

        $horas = intdiv($segundos, 3600);
        $minutos = intdiv($segundos % 3600, 60);

        return $minutos > 0 ? "{$horas}h{$minutos}min" : "{$horas}h";
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = Blocos::comEtiqueta(new MailMessage, 'Normalizado', Blocos::VERDE);

        return $mail->subject("[OficialData] {$this->nome} voltou")
            ->greeting("{$this->nome} voltou a vender.")
            ->line('A origem respondeu de novo e a fonte está de volta ao catálogo. **Não há ação pendente.**')
            ->line(Blocos::ficha([
                'Fonte' => $this->nome,
                'Chave' => $this->chave,
                'Ficou fora' => $this->tempoFora(),
                // O Laravel roda em UTC por decisão de projeto; quem imprime hora usa o `HoraBr`,
                // senão a queda das 23h40 de São Paulo sai datada do dia seguinte.
                'Desde' => \App\Support\HoraBr::de($this->foraDesde),
            ], 'Desfecho'))
            ->action('Ver fontes', url('/app/admin/fontes'));
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        return Mensagem::make("{$this->nome} voltou", '🟢 Normalizado')
            ->linha('A origem respondeu de novo e a fonte está de volta ao catálogo. Não há ação pendente.')
            ->ficha([
                'Chave' => $this->chave,
                'Ficou fora' => $this->tempoFora(),
            ])
            ->link('Ver fontes', url('/app/admin/fontes'));
    }
}
