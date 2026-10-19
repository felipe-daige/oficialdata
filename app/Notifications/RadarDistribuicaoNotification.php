<?php

namespace App\Notifications;

use App\Services\Monitoramento\RadarDistribuicaoService;
use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "N processos novos no radar X" — um e-mail por radar por varredura, com a lista dos processos
 * distribuídos desde o aviso anterior ({@see RadarDistribuicaoService}). Só escalares no payload:
 * a fila serializa a notificação.
 */
class RadarDistribuicaoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<array<string, mixed>>  $itens  até {@see RadarDistribuicaoService::ITENS_NO_EMAIL} */
    public function __construct(
        public int $radarId,
        public string $nome,
        public int $total,
        public array $itens,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $umSo = $this->total === 1;
        $mail = Blocos::comEtiqueta(new MailMessage, 'Radar de distribuição', Blocos::NAVY);

        $mail->subject(($umSo ? '1 processo novo' : "{$this->total} processos novos").' · '.$this->nome)
            ->greeting($umSo ? 'Um processo novo foi distribuído.' : "{$this->total} processos novos foram distribuídos.")
            ->line('Processos do eproc do TJSP que batem com o radar **'.$this->nome.'**, distribuídos desde o último aviso.')
            ->line(Blocos::listaAlertas(array_map(fn (array $i) => [
                'titulo' => $i['numero'].' · '.$i['classe'],
                'severidade' => 'baixa',
                'rotulo' => trim($i['distribuido_em'].' · '.$i['localidade'].' · '.$i['grau'].'º grau', ' ·'),
                'valor_risco' => 0,
            ], $this->itens)));

        $partes = array_filter(array_map(fn (array $i) => $i['ativo'] !== '' || $i['passivo'] !== ''
            ? $i['numero'].': '.($i['ativo'] !== '' ? $i['ativo'] : '—').' × '.($i['passivo'] !== '' ? $i['passivo'] : '—')
            : null, $this->itens));

        if ($partes !== []) {
            $mail->line('**Partes** (pelo nome, como publicadas na lista de distribuição):');
            foreach ($partes as $linha) {
                $mail->line($linha);
            }
        }

        if ($this->total > count($this->itens)) {
            $mail->line('Este e-mail mostra os '.count($this->itens).' primeiros. A lista completa está no radar.');
        }

        return $mail->action('Abrir o radar', route('app.processos.radar.show', $this->radarId))
            ->line('Cobertura: eproc do TJSP. Processos distribuídos pelo e-SAJ não entram neste radar.')
            ->salutation('Aviso automático · OficialData');
    }
}
