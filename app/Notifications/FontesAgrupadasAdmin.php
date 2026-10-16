<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Services\Consultas\Saude\AvisosFonteAgrupados;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * VÁRIAS fontes caíram (ou voltaram) juntas — um aviso só, com a lista.
 *
 * É o caso que gerou ~40 e-mails de cada lado em 2026-09-28 (saldo do proxy residencial zerado):
 * queda simultânea quase sempre é UMA causa comum — proxy, provedor, captcha —, e o operador precisa
 * da causa e da lista, não de 40 cópias. Ver {@see AvisosFonteAgrupados}.
 */
class FontesAgrupadasAdmin extends Notification implements ShouldQueue
{
    use Concerns\RetentaAvisoOperacional, Queueable;

    /** @param  list<array<string, mixed>>  $itens */
    public function __construct(public string $tipo, public array $itens) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    private function saida(): bool
    {
        return $this->tipo === AvisosFonteAgrupados::SAIDA;
    }

    private function permanentes(): int
    {
        return count(array_filter($this->itens, fn (array $i) => (bool) ($i['permanente'] ?? false)));
    }

    /** Motivo → nomes, o mais frequente primeiro: a causa comum aparece em cima. @return array<string, list<string>> */
    private function porMotivo(): array
    {
        $grupos = [];
        foreach ($this->itens as $i) {
            $grupos[(string) ($i['motivo'] ?? 'sem motivo registrado')][] = (string) $i['nome'];
        }
        uasort($grupos, fn (array $a, array $b) => count($b) <=> count($a));

        return $grupos;
    }

    private function titulo(): string
    {
        $n = count($this->itens);

        return $this->saida() ? "{$n} fontes saíram da venda" : "{$n} fontes voltaram";
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->saida()
            ? Blocos::comEtiqueta(new MailMessage, $this->permanentes() > 0 ? 'Ação necessária' : 'Fontes fora do ar', $this->permanentes() > 0 ? '#dc2626' : Blocos::NAVY)
            : Blocos::comEtiqueta(new MailMessage, 'Normalizado', Blocos::VERDE);

        $mail->subject(($this->saida() && $this->permanentes() > 0 ? '[AÇÃO] ' : '[OficialData] ').$this->titulo())
            ->greeting($this->titulo().'.')
            ->line($this->saida()
                ? 'Caíram juntas, o que costuma ser **uma causa comum** (saída de proxy, saldo de provedor, captcha). '
                    .'A detecção automática tirou as fontes da venda; elas voltam sozinhas no primeiro sucesso.'
                : 'A origem respondeu de novo e as fontes estão de volta ao catálogo. **Não há ação pendente.**');

        if ($this->saida()) {
            foreach ($this->porMotivo() as $motivo => $nomes) {
                $mail->line('**'.count($nomes).' × '.$motivo.'**')->line(implode(' · ', $nomes));
            }
        } else {
            $mail->line(implode(' · ', array_map(fn (array $i) => (string) $i['nome'], $this->itens)));
        }

        return $mail->action('Ver fontes', url('/app/admin/fontes'));
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $msg = Mensagem::make($this->titulo(), $this->saida() ? '🔴 Fontes fora do ar' : '🟢 Normalizado');

        if ($this->saida()) {
            foreach ($this->porMotivo() as $motivo => $nomes) {
                $msg->linha(count($nomes).' × '.$motivo);
            }
        } else {
            $msg->linha('Não há ação pendente.');
        }

        return $msg->link('Ver fontes', url('/app/admin/fontes'));
    }
}
