<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Support\Dinheiro;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa que o caixa em um provedor está ACABANDO — antes de acabar.
 *
 * Irmão preventivo de {@see SaldoProvedorEsgotadoAdmin}, e deliberadamente com outro tom: lá o
 * cliente já está parado e o assunto começa com `[AÇÃO]`; aqui ainda dá tempo, ninguém está
 * esperando, e o e-mail existe para que a recarga aconteça sem pressa.
 *
 * 🔴 Este aviso **não tira a fonte da venda**. Saldo baixo ainda atende os próximos pedidos, e
 * bloquear cedo perderia venda que daria para entregar — quem tira fonte do ar é o breaker de
 * saúde, que responde a origem quebrada, não a caixa curto.
 */
class SaldoProvedorBaixoAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $provedor,
        public float $saldo,
        public float $limiar,
        public string $origemDoNumero = 'derivado',
        public ?float $gastoDiario = null,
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
        $nome = (string) config("provedores.rotulos.{$this->provedor}", $this->provedor);

        $mail = Blocos::comEtiqueta(new MailMessage, 'Aviso', '#b45309');

        $mail->subject("Saldo baixo em {$nome}: ".Dinheiro::brl($this->saldo))
            ->greeting("O caixa em {$nome} está acabando.")
            ->line('Ainda dá para atender os próximos pedidos: **nada foi bloqueado e nenhum cliente '
                .'está esperando**. Este aviso existe para a recarga acontecer sem pressa, quando o '
                .'saldo zera, o pedido represa e aí sim alguém fica esperando.');

        $ficha = [
            'Provedor' => $nome,
            'Saldo' => Dinheiro::brl($this->saldo).($this->origemDoNumero === 'derivado' ? ' (estimado)' : ' (lido no portal)'),
            'Alerta abaixo de' => Dinheiro::brl($this->limiar),
        ];

        // Só entra quando há consumo medido: "dura X dias" calculado sobre média zero viraria
        // "infinito", e um número inventado numa tela de dinheiro é pior que a ausência dele.
        if ($this->gastoDiario !== null && $this->gastoDiario > 0) {
            $ficha['Consumo médio'] = Dinheiro::brl($this->gastoDiario).' por dia';
            $ficha['Nesse ritmo, dura'] = max(0, (int) floor($this->saldo / $this->gastoDiario)).' dia(s)';
        }

        $mail->line(Blocos::ficha($ficha, 'Situação'));

        if ($this->origemDoNumero === 'derivado') {
            $mail->line('⚠️ Este saldo é **estimado**: parte do último valor conferido e desconta o que '
                .'passou pelo nosso registro. Ele nunca desconta a mais, se houver gasto por fora, o '
                .'real é MENOR que este.');
        }

        return $mail
            ->action('Abrir o painel de provedores', route('app.admin.dinheiro', ['gaveta' => 'caixa-provedores-'.$this->provedor]))
            ->line('Depois de recarregar, registre o novo saldo no painel: é o que faz a estimativa '
                .'voltar a valer.');
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $nome = (string) config("provedores.rotulos.{$this->provedor}", $this->provedor);

        $msg = Mensagem::make("Saldo baixo em {$nome}", '🟡 Aviso');

        $msg->linha('Nada foi bloqueado e ninguém está esperando. Dá para recarregar sem pressa, quando zera, o pedido represa.');

        $ficha = [
            'Saldo' => Dinheiro::brl($this->saldo).($this->origemDoNumero === 'derivado' ? ' (estimado)' : ' (lido no portal)'),
            'Alerta abaixo de' => Dinheiro::brl($this->limiar),
        ];

        if ($this->gastoDiario !== null && $this->gastoDiario > 0) {
            $ficha['Consumo médio'] = Dinheiro::brl($this->gastoDiario).' por dia';
            $ficha['Nesse ritmo, dura'] = max(0, (int) floor($this->saldo / $this->gastoDiario)).' dia(s)';
        }

        $msg->ficha($ficha);

        return $msg->link('Painel de provedores', route('app.admin.dinheiro', ['gaveta' => 'caixa-provedores-'.$this->provedor]));
    }
}
