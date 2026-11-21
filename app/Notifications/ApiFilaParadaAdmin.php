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
 * Avisa o operador que a fila `api` parou de andar — quase sempre o `worker-api` morto ou entupido.
 *
 * 🔴 É o único defeito da API que não aparece como erro em lugar nenhum: o cliente recebeu `202`,
 * o protocolo existe, e ele faz polling num lote que nenhum processo vai pegar. Disparado pelo
 * `api:sonda-fila` (§9.5 de docs/plataforma/api/padrao-de-implementacao.md).
 */
class ApiFilaParadaAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $pendentes,
        public int $idadeMinutos,
        public string $fila = 'api',
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    public static function acao(string $fila = 'api'): string
    {
        $worker = 'worker-'.$fila;

        return "Conferir o processo: `docker top oficialdata-{$worker}-1 -eo pid,etimes,cmd`. Sem processo, "
            ."subir com `docker compose --profile worker up -d --no-deps {$worker}` (nunca recriar o `app`). "
            ."Processo vivo e fila parada: `docker logs --tail 100 oficialdata-{$worker}-1` — um job preso no "
            .'robô segura a fila até o `--timeout=600`.';
    }

    /** Nome do sistema que depende da fila, para título, etiqueta e assunto. */
    private function rotulo(): string
    {
        return $this->fila === 'api' ? 'API pública' : 'Assistente';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $api = $this->fila === 'api';
        $mail = Blocos::comEtiqueta(new MailMessage, $this->rotulo(), Blocos::AMBAR);

        return $mail->subject($api
            ? "[OficialData] Fila da API parada há {$this->idadeMinutos} min"
            : "[OficialData] Fila do assistente parada há {$this->idadeMinutos} min")
            ->greeting($api ? 'A fila da API pública parou de andar.' : 'A fila do assistente parou de andar.')
            ->line($api
                ? 'Há consulta paga e aceita esperando um worker. O cliente recebeu protocolo e está acompanhando — nada falha do lado dele, só não anda.'
                : 'Há turno do assistente esperando um worker. A tela fica aguardando a resposta, sem erro.')
            ->line(Blocos::ficha([
                'Fila' => $this->fila,
                'Jobs esperando' => (string) $this->pendentes,
                'Mais antigo há' => "{$this->idadeMinutos} min",
            ], 'Ocorrência'))
            ->line('O que fazer: '.self::acao($this->fila));
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $api = $this->fila === 'api';

        return Mensagem::make($api ? "Fila da API parada há {$this->idadeMinutos} min" : "Fila do assistente parada há {$this->idadeMinutos} min", '🟡 '.$this->rotulo())
            ->ficha(['Fila' => $this->fila, 'Jobs esperando' => (string) $this->pendentes])
            ->linha(str_replace('`', '', self::acao($this->fila)));
    }
}
