<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Services\Rpa\JuntasSessaoVigia;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa o OPERADOR que a sessão de uma ou mais juntas caiu (ou que o keep-alive parou) e que só um
 * login humano pelo VNC traz de volta. Ver {@see JuntasSessaoVigia}.
 *
 * O ponto do aviso é o que a máquina não resolve: o gov.br é fechado a login automatizado, então a
 * reentrada sozinha só funciona enquanto a sessão da própria junta vale. Quando ela acaba, nenhum
 * pedido de certidão dessas juntas sai até alguém logar.
 */
class JuntaSessaoCaiuAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $juntas chaves do catálogo (`jucees`, `jucemg`…) */
    public function __construct(public array $juntas, public string $motivo) {}

    public function via(object $notifiable): array
    {
        // Mesmo par dos outros avisos do RPA: o e-mail é o passo a passo, o Telegram é o cutucão.
        return ['mail', TelegramChannel::class];
    }

    private function nomes(): string
    {
        $nomes = array_map(fn (string $j) => JuntasSessaoVigia::JUNTAS[$j] ?? strtoupper($j), $this->juntas);

        return $nomes === [] ? 'juntas' : implode(', ', $nomes);
    }

    private function abertura(): string
    {
        return $this->motivo === 'silencio'
            ? 'O keep-alive das juntas parou de relatar há mais de '.JuntasSessaoVigia::SILENCIO_MINUTOS.' minutos. '
                .'Quase sempre é o Chrome do login humano que morreu (restart do rpa-1) — e as sessões morreram com ele.'
            : 'A sessão caiu e não deu para reentrar sozinho: a junta pediu o gov.br de novo, e o gov.br '
                .'não aceita login automatizado. Enquanto ninguém logar, nada desses alvos sai (certidão da junta, IE do CCC).';
    }

    private function passos(): string
    {
        $alvos = implode(',', $this->juntas) ?: 'jucees,jucemg';

        return 'O que fazer: rodar `docker/rpa/ferramentas/login-humano-vnc.sh abrir --rotulo govbr --url '
            .'https://certidoes.tjsp.jus.br/identificarSolicitante` (ou religar o VNC no Chrome que já está aberto), '
            .'logar no gov.br, e depois `encadear --rotulo govbr --alvos '.$alvos.'` e `manter --rotulo govbr --alvos '
            .$alvos.'`'.(in_array('ccc', $this->juntas, true) ? ' e `atendente --rotulo govbr` (o CCC só responde com o atendente de pé)' : '')
            .(in_array('mte', $this->juntas, true) ? ' e `atendente --rotulo govbr --qual mte` (a certidão do MTE só sai com ele de pé)' : '')
            .'. Passo a passo em docs/plataforma/rpa/playbook-rpa-novo.md §1.1.4.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $assunto = $this->motivo === 'silencio'
            ? "[AÇÃO] Keep-alive das juntas parou ({$this->nomes()})"
            : "[AÇÃO] Sessão caiu: {$this->nomes()}";

        return Blocos::comEtiqueta(new MailMessage, 'Ação necessária', '#dc2626')
            ->subject($assunto)
            ->greeting($this->motivo === 'silencio' ? 'O keep-alive das juntas parou.' : "A sessão de {$this->nomes()} caiu.")
            ->line($this->abertura())
            ->line(Blocos::ficha(['Alvos' => $this->nomes(), 'Motivo' => $this->motivo === 'silencio' ? 'keep-alive sem relato' : 'sessão perdida'], 'Ocorrência'))
            ->line($this->passos());
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        return Mensagem::make(
            $this->motivo === 'silencio' ? 'Keep-alive das juntas parou' : "Sessão caiu: {$this->nomes()}",
            '🔴 Ação necessária',
        )
            ->linha($this->abertura())
            ->linha('Precisa de login humano no gov.br pelo VNC — depois, encadear e manter. Detalhe no e-mail.');
    }
}
