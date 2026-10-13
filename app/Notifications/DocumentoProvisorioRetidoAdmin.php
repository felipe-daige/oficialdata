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
 * A origem disse "pronto", mas o PDF não traz o código do validador — o motor reteve e segue
 * conferindo ({@see \App\Services\Consultas\Contracts\FonteExigeCodigoNoPdf}).
 *
 * Caso conhecido: o cartório anexa o recibo do pedido antes da certidão (pedido #85, 1º RI de
 * Dourados/MS, 2026-10-08). Caso que exige olho humano: a ORIGEM mudou o layout e a certidão
 * verdadeira chegou sem o código — aí ela fica retida até alguém olhar o PDF guardado.
 *
 * `prazoVencido`: o segundo (e último) aviso do pedido, quando o prazo do cartório vence e a origem
 * ainda só entrega o provisório. No #85 o cartório emitiu e a InfoSimples seguiu no recibo — sem
 * ação humana o pedido acabaria em estorno com a certidão parada no ONR. O cliente não vê nada
 * disto; o card dele continua "em emissão".
 */
class DocumentoProvisorioRetidoAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $pedidoId,
        public string $fonte,
        public string $protocolo,
        public string $origem,
        public ?string $retido,
        public ?int $loteId,
        public bool $prazoVencido = false,
    ) {}

    private function comando(): string
    {
        return 'php artisan certidoes:entregar-manual '.$this->pedidoId.' <caminho-do-pdf>';
    }

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->prazoVencido) {
            return Blocos::comEtiqueta(new MailMessage, 'Entrega manual', Blocos::VERMELHO)
                ->subject('Prazo vencido, só o recibo · pedido #'.$this->pedidoId.' precisa de entrega manual')
                ->greeting('O prazo do cartório venceu e a origem ainda só devolve o documento provisório.')
                ->line('Se o cartório já emitiu (no #85 o acompanhamento dele dizia FINALIZADO), a certidão '
                    .'está no RI Digital e o nosso caminho automático não a alcança. Sem ação, o pedido acaba '
                    .'em estorno no fim da janela, com o emolumento perdido.')
                ->line(Blocos::ficha(array_filter([
                    'Pedido' => '#'.$this->pedidoId,
                    'Fonte' => $this->fonte,
                    'Protocolo' => $this->protocolo !== '' ? $this->protocolo : null,
                    'Origem' => $this->origem !== '' ? $this->origem : null,
                    'Lote' => $this->loteId !== null ? '#'.$this->loteId : null,
                ]), 'Pedido'))
                ->line('**O que fazer:** baixe a certidão no RI Digital (conta PJ → Meus pedidos → protocolo acima), '
                    .'suba o PDF para o servidor e rode `'.$this->comando().'`. O comando confere o código do '
                    .'validador e entrega pelo caminho normal (card, e-mail, WhatsApp e webhook da API).')
                ->salutation('Aviso automático · OficialData');
        }

        return Blocos::comEtiqueta(new MailMessage, 'Documento retido', Blocos::AMBAR)
            ->subject('Documento provisório retido · pedido #'.$this->pedidoId)
            ->greeting('A origem devolveu um PDF que não prova ser a certidão.')
            ->line('O pedido continua em emissão e o motor segue conferindo. Nada foi entregue ao cliente.')
            ->line(Blocos::ficha(array_filter([
                'Pedido' => '#'.$this->pedidoId,
                'Fonte' => $this->fonte,
                'Protocolo' => $this->protocolo !== '' ? $this->protocolo : null,
                'Origem' => $this->origem !== '' ? $this->origem : null,
                'Lote' => $this->loteId !== null ? '#'.$this->loteId : null,
                'PDF retido' => $this->retido ?? 'não guardado',
            ]), 'Pedido'))
            ->line('Se o PDF for o recibo do pedido, não há nada a fazer: a certidão chega numa das '
                .'próximas conferências. Se for a certidão verdadeira sem o link do validador, a origem '
                .'mudou o layout — entregue com `'.$this->comando().' --sem-codigo` depois de conferir o '
                .'PDF, e ajuste a leitura. Se o prazo do cartório vencer só com o recibo, chega um segundo aviso.')
            ->salutation('Aviso automático · OficialData');
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        if ($this->prazoVencido) {
            return Mensagem::make('Entrega manual necessária', '🔴 Pedido #'.$this->pedidoId)
                ->linha('Prazo do cartório vencido e a origem ainda só devolve o recibo.')
                ->ficha(array_filter([
                    'Fonte' => $this->fonte,
                    'Protocolo' => $this->protocolo !== '' ? $this->protocolo : null,
                    'Origem' => $this->origem !== '' ? $this->origem : null,
                ]))
                ->linha('Baixar no RI Digital (conta PJ) e rodar: '.$this->comando());
        }

        return Mensagem::make('Documento provisório retido', '🟡 Pedido #'.$this->pedidoId)
            ->linha('A origem disse "pronto", mas o PDF não traz o código do validador. Segue em emissão.')
            ->ficha(array_filter([
                'Fonte' => $this->fonte,
                'Protocolo' => $this->protocolo !== '' ? $this->protocolo : null,
                'Origem' => $this->origem !== '' ? $this->origem : null,
                'PDF retido' => $this->retido,
            ]))
            ->linha('Recibo do pedido: nada a fazer. Certidão sem o link: ajustar a leitura.');
    }
}
