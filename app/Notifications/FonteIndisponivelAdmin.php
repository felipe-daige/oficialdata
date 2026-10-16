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
 * Avisa o OPERADOR que o breaker tirou uma fonte da venda (docs/plataforma/camada-consultas/saude-fontes.md).
 *
 * Sem isto a automação é silenciosa: a fonte sai do catálogo sozinha — que é o comportamento certo —
 * mas ninguém fica sabendo, e o operador só descobre quando um cliente pergunta por que a consulta
 * sumiu. O ponto do aviso é ele decidir o que a máquina não decide: falar com a InfoSimples, avisar
 * clientes afetados, ou fixar a fonte se souber que a queda é longa.
 */
class FonteIndisponivelAdmin extends Notification implements ShouldQueue
{
    use Concerns\RetentaAvisoOperacional, Queueable;

    public function __construct(
        public string $chave,
        public string $nome,
        public string $motivo,
        public bool $permanente = false,
        public int $pendenciasAfetadas = 0,
        public float $valorRetido = 0.0,
    ) {}

    public function via(object $notifiable): array
    {
        // Telegram entra ao LADO do e-mail, nunca no lugar: o e-mail é o documento com a causa e o
        // passo a passo; o Telegram é o cutucão que faz o operador abrir o e-mail agora, e não à
        // tarde. Laravel enfileira um job por canal; falha do push retenta sem repetir e-mail.
        return ['mail', TelegramChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Permanente (602/603) é outro problema: não se cura por sonda e exige ação humana no
        // painel da InfoSimples. Misturar com "origem oscilou" faria o operador ignorar os dois.
        $cor = $this->permanente ? '#dc2626' : Blocos::NAVY;
        $etiqueta = $this->permanente ? 'Ação necessária' : 'Fonte fora do ar';

        $mail = Blocos::comEtiqueta(new MailMessage, $etiqueta, $cor);

        $mail->subject(($this->permanente ? '[AÇÃO] ' : '[OficialData] ')."{$this->nome} saiu da venda")
            ->greeting("{$this->nome} está indisponível.")
            ->line($this->permanente
                ? 'O provedor respondeu com um código **permanente** — o endpoint não existe mais no '
                    .'catálogo ou não está habilitado na conta. **Isto não se recupera sozinho**: a '
                    .'sonda automática não vai reabrir a fonte, é preciso agir no painel da InfoSimples.'
                : 'A detecção automática tirou a fonte da venda porque a origem oficial parou de '
                    .'responder. A sonda continua tentando e a fonte volta sozinha no primeiro sucesso.')
            ->line(Blocos::ficha(array_filter([
                'Fonte' => $this->nome,
                'Chave' => $this->chave,
                'Evidência' => $this->motivo,
                'Consultas aguardando' => $this->pendenciasAfetadas > 0 ? (string) $this->pendenciasAfetadas : null,
                'Valor retido' => $this->valorRetido > 0 ? \App\Support\Dinheiro::brl($this->valorRetido) : null,
            ]), 'Ocorrência'));

        if ($this->pendenciasAfetadas > 0) {
            $mail->line('As consultas já feitas ficaram **penduradas com o valor retido** — elas são '
                .'reentregues sozinhas quando a origem voltar, e estornadas se não voltar dentro do prazo.');
        }

        return $mail->action('Ver fontes', url('/app/admin/fontes'));
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $msg = Mensagem::make(
            "{$this->nome} saiu da venda",
            $this->permanente ? '🔴 Ação necessária' : '🟡 Fonte fora do ar',
        );

        $msg->linha($this->permanente
            ? 'Código permanente do provedor: não se recupera sozinho, a sonda não vai reabrir. Exige ação no painel da InfoSimples.'
            : 'A origem parou de responder. A sonda continua tentando e a fonte volta sozinha no primeiro sucesso.');

        $msg->ficha([
            'Chave' => $this->chave,
            'Evidência' => $this->motivo,
            'Consultas aguardando' => $this->pendenciasAfetadas > 0 ? (string) $this->pendenciasAfetadas : null,
            'Valor retido' => $this->valorRetido > 0 ? \App\Support\Dinheiro::brl($this->valorRetido) : null,
        ]);

        return $msg->link('Ver fontes', url('/app/admin/fontes'));
    }
}
