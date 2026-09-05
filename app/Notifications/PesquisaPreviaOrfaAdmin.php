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
 * Avisa o operador que existe pedido pago no PNB do ONR **sem linha nossa**.
 *
 * 🔴 É a única classe de problema desta camada em que o dinheiro já saiu e o sistema não sabia.
 * Aconteceu em 2026-08-19: dois pedidos, R$ 15,24, debitados do saldo pré-pago sem nenhum registro
 * do nosso lado. Nada em `rpa:reconciliar` os encontrava, porque aquela varredura parte da NOSSA
 * linha — e a nossa linha não existia.
 *
 * O aviso é o produto porque a decisão é humana e não pode ser adivinhada: `user_id` é NOT NULL, e
 * escolher um dono por eliminação poria na conta de alguém um débito que talvez não seja dele. O
 * operador abre a listagem, identifica de quem foi o pedido e decide entregar, estornar ou abrir
 * chamado.
 */
class PesquisaPreviaOrfaAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<array<string,mixed>> $orfaos linhas da listagem do PNB sem par local */
    public function __construct(public array $orfaos) {}

    public function via(object $notifiable): array
    {
        // Telegram AO LADO do e-mail, nunca no lugar: o e-mail traz protocolo e valor de cada um; o
        // Telegram é o cutucão. Pedido pendente vence em 5 dias no portal, então "amanhã de manhã"
        // pode ser tarde demais para recuperar o que já foi pago.
        return ['mail', TelegramChannel::class];
    }

    private function total(): float
    {
        return array_sum(array_map(fn (array $o) => (float) ($o['valor'] ?? 0), $this->orfaos));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $quantos = count($this->orfaos);
        $total = $this->total();

        $mail = Blocos::comEtiqueta(new MailMessage, 'Dinheiro sem dono', Blocos::AMBAR);

        $mail->subject($quantos === 1
                ? 'Pesquisa Prévia: 1 pedido no ONR sem registro nosso'
                : "Pesquisa Prévia: {$quantos} pedidos no ONR sem registro nosso")
            ->greeting('A reconciliação achou pedido pago que o sistema não conhece.')
            ->line($quantos === 1
                ? 'Existe um pedido na listagem do PNB sem nenhuma linha correspondente em '
                    .'`pesquisa_previa_pedidos`. O emolumento saiu do saldo pré-pago e nenhum cliente '
                    .'está associado a ele.'
                : "Existem {$quantos} pedidos na listagem do PNB sem linha correspondente em "
                    .'`pesquisa_previa_pedidos`. O emolumento saiu do saldo pré-pago e nenhum cliente '
                    .'está associado a eles.');

        if ($total > 0) {
            $mail->line(Blocos::destaque('Total exposto: '.Blocos::brl($total), Blocos::AMBAR));
        }

        foreach (array_slice($this->orfaos, 0, 10) as $orfao) {
            $mail->line(Blocos::ficha(array_filter([
                'Protocolo' => $orfao['protocolo'] ?? null,
                'Documento pesquisado' => $orfao['documento'] ?? null,
                'Nome' => $orfao['nome'] ?? null,
                'Status na origem' => $orfao['status'] ?? null,
                'Valor' => isset($orfao['valor']) ? Blocos::brl((float) $orfao['valor']) : null,
                'Pedido em' => $orfao['pedido_em'] ?? null,
            ]), 'Pedido órfão'));
        }

        if ($quantos > 10) {
            $mail->line('… e mais '.($quantos - 10).'. A lista completa sai em `php artisan rpa:reconciliar --listagem`.');
        }

        return $mail->line(
            '🔴 **Não repita o pedido.** Protocolar de novo paga o emolumento outra vez, e ele não '
            .'estorna. Confira a listagem no portal, identifique de quem foi a solicitação e decida '
            .'entregar, estornar ou abrir chamado no ONR.'
        );
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $quantos = count($this->orfaos);
        $total = $this->total();

        $msg = Mensagem::make(
            $quantos === 1 ? 'Pedido órfão no ONR' : "{$quantos} pedidos órfãos no ONR",
            '🟡 Dinheiro sem dono',
        );

        $msg->linha('Pedido pago no PNB sem linha nossa. O emolumento já saiu do saldo pré-pago.');

        $primeiro = $this->orfaos[0] ?? [];

        $msg->ficha(array_filter([
            'Protocolo' => $primeiro['protocolo'] ?? null,
            'Documento' => $primeiro['documento'] ?? null,
            'Total exposto' => $total > 0 ? Blocos::brl($total) : null,
            'Órfãos' => $quantos > 1 ? (string) $quantos : null,
        ]));

        return $msg->linha('Não repetir o pedido — o emolumento não estorna. Conferir a listagem no portal.');
    }
}
