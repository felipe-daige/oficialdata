<?php

namespace App\Notifications;

use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Relatório periódico da vigilância: "vigiamos X, e nada novo apareceu".
 *
 * Existe por um defeito de PERCEPÇÃO, não de funcionamento: a vigilância, funcionando bem, fica
 * calada — a maioria dos clientes não é processada em nenhum mês. Silêncio é indistinguível de
 * serviço parado, e o assinante cancela achando que não serve. Este e-mail é a prova de trabalho.
 *
 * ⚠️ **Não é alerta.** Só sai quando NADA foi encontrado no período; se um processo novo apareceu,
 * o alerta alto já provou o serviço e mandar "nada novo" no mesmo mês diria o contrário do que
 * aconteceu. Por isso o assunto e o tom são de extrato, não de aviso.
 *
 * O número de verificações é o REAL (`varreduras_total`), nunca estimado por dias ÷ frequência:
 * um produto que declara amostragem em vez de prometer completude não pode apresentar cálculo
 * como se fosse medição.
 *
 * Spec: docs/verticais/advocacia/feats/vigilancia-da-parte.md
 */
class RelatorioVigilanciaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{nome:string,tribunal:string,grau:int,verificacoes:int,desde:?\Illuminate\Support\Carbon,ultima:?\Illuminate\Support\Carbon}>  $partes
     */
    public function __construct(
        private array $partes,
        private int $verificacoes,
        private \Illuminate\Support\Carbon $inicio,
        private \Illuminate\Support\Carbon $fim,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $quantas = count($this->partes);

        $mail = Blocos::comEtiqueta(new MailMessage, 'Extrato da vigilância', Blocos::VERDE);

        // Assunto sem alarme: quem lê a caixa de entrada na diagonal precisa saber, pelo assunto,
        // que NÃO há nada para fazer. Assunto ambíguo aqui gasta a atenção que o alerta real
        // precisa ter.
        $mail->subject('Vigilância em dia — nenhum processo novo em '
                .$quantas.' '.($quantas === 1 ? 'cliente' : 'clientes'))
            ->greeting('Sua vigilância continua rodando')
            ->line('Entre **'.$this->inicio->format('d/m/Y').'** e **'.$this->fim->format('d/m/Y').'** '
                .'fizemos **'.$this->verificacoes.'** '
                .($this->verificacoes === 1 ? 'verificação' : 'verificações')
                .' e **não encontramos processo novo** contra '
                .($quantas === 1 ? 'o cliente vigiado' : 'os clientes vigiados').'.');

        $mail->line(Blocos::ficha(
            collect($this->partes)->mapWithKeys(fn (array $p) => [
                $p['nome'].' · '.$p['tribunal'].' '.$p['grau'].'º grau' => $p['verificacoes'].' '
                    .($p['verificacoes'] === 1 ? 'verificação' : 'verificações')
                    .($p['ultima'] !== null ? ' · última em '.$p['ultima']->format('d/m/Y') : ''),
            ])->all(),
            'O que está sendo vigiado',
        ));

        return $mail
            ->action('Ver a vigilância', url('/app/vigilancia'))
            // A mesma ressalva do ato da compra, com o mesmo peso. É aqui que ela mais importa:
            // um extrato de "nada novo" é exatamente o momento em que o usuário poderia concluir
            // que a ausência de aviso equivale à ausência de processo.
            ->line('A relação do tribunal é paginada e não vem ordenada por movimentação, então a '
                .'vigilância é por **amostragem**: ela reduz muito o risco de descobrir tarde, mas '
                .'não garante ver todos os processos.')
            ->line('Vigiamos apenas os tribunais listados na contratação — ação fora deles não é '
                .'detectada.')
            ->line('Serviço auxiliar de acompanhamento. Não substitui a consulta ao Diário de '
                .'Justiça nem ao sistema do tribunal, e não constitui aviso oficial de prazo.');
    }
}
