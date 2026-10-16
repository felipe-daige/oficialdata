<?php

namespace App\Notifications;

use App\Console\Commands\CanarioTribunalCommand;
use App\Notifications\Channels\TelegramChannel;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa o operador que o canário tirou uma fonte de TRIBUNAL da venda — e qual das três causas foi.
 *
 * 🔴 Irmã do {@see RpaCanarioQuebrouAdmin}, e separada de propósito: a ação daquela manda comparar
 * `docker/rpa/seletores.json` ou o contrato da CNDT, e o e-SAJ não tem nenhum dos dois. O RPA já
 * pagou por isso uma vez — o e-mail mandou conferir env de outra fonte, e o operador perdeu a manhã
 * (2026-09-08). Cada família de canário diz o SEU passo a passo.
 */
class CanarioTribunalQuebrouAdmin extends Notification implements ShouldQueue
{
    use Concerns\RetentaAvisoOperacional, Queueable;

    public function __construct(
        public string $fonte,
        public string $codigo,
        public string $alvos,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    /**
     * O passo a passo por código. Público porque a pendência do kanban leva a MESMA ação — uma
     * segunda tabela de "código → o que fazer" divergiria desta no primeiro código novo.
     */
    public static function acaoPara(string $codigo): string
    {
        return match ($codigo) {
            CanarioTribunalCommand::FORMA_INESPERADA => 'O portal respondeu e o leitor não reconheceu a página. Rodar '
                .'`consulta:conferir-tribunal <fonte> --cnpj=<alvo>`, abrir a mesma busca no navegador e comparar '
                .'com as fixtures de `tests/Fixtures/Esaj/` — o conserto é no `Esaj\\ProcessoParser`.',
            CanarioTribunalCommand::RELACAO_VAZIA => 'Todos os alvos, que têm acervo medido, voltaram "sem resultado". '
                .'Repetir a busca no portal com a receita do `consulta:conferir-tribunal`: se o portal MOSTRA processos, '
                .'o defeito é da nossa busca (campo, caderno, zero à esquerda); se não mostra, o alvo perdeu acervo ali e '
                .'é trocado em `consultas.canario_tribunal.alvos`.',
            CanarioTribunalCommand::ORIGEM_SEM_RESPOSTA => 'Nenhum alvo recebeu resposta em corridas seguidas (timeout, '
                .'conexão recusada, 403/503). Não há leitor a corrigir: conferir o egresso — `via_proxy` do portal só vale '
                .'com `RPA_PROXY_ATIVO=true` — e o tempo do portal contra `ESAJ_TIMEOUT`.',
            default => 'Ler o log do canário antes de mexer na integração.',
        };
    }

    private function rede(): bool
    {
        return $this->codigo === CanarioTribunalCommand::ORIGEM_SEM_RESPOSTA;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = Blocos::comEtiqueta(new MailMessage, $this->rede() ? 'Origem sem resposta' : 'Canário de tribunal', $this->rede() ? Blocos::AMBAR : Blocos::NAVY);

        return $mail->subject("[OficialData] {$this->fonte} saiu da venda")
            ->greeting("O canário tirou {$this->fonte} da venda.")
            ->line($this->rede()
                ? 'O portal **não respondeu** em corridas seguidas. A fonte volta sozinha na primeira corrida que devolver acervo.'
                : 'A busca que o cliente faria **não devolveu acervo** para nenhum alvo. Enquanto isso durar, uma consulta sairia '
                    .'vazia ou irreconhecível — por isso a fonte parou de vender antes que alguém pagasse por ela.')
            ->line(Blocos::ficha(['Fonte' => $this->fonte, 'Código' => $this->codigo, 'Alvos' => $this->alvos], 'Ocorrência'))
            ->line('O que fazer: '.self::acaoPara($this->codigo));
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        return Mensagem::make("{$this->fonte} saiu da venda", $this->rede() ? '🟡 Origem sem resposta' : '🔵 Canário de tribunal')
            ->ficha(['Código' => $this->codigo, 'Alvos' => $this->alvos])
            ->linha(str_replace('`', '', self::acaoPara($this->codigo)));
    }
}
