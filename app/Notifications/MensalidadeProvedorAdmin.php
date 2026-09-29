<?php

namespace App\Notifications;

use App\Notifications\Channels\TelegramChannel;
use App\Services\Provedores\MensalidadeProvedorService;
use App\Support\Dinheiro;
use App\Support\Mail\Blocos;
use App\Support\Telegram\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Assinatura de provedor vencendo — ou já vencida, com as fontes fora da venda.
 *
 * Irmão do {@see SaldoProvedorBaixoAdmin} no formato e o oposto dele no eixo: lá o caixa acaba aos
 * poucos e a fonte continua vendendo; aqui a data chega de uma vez e, quando chega, a origem
 * **para de responder para todo mundo ao mesmo tempo**.
 *
 * 🔴 Sai por e-mail E pelo Telegram de plantão (`@oficialdatabot`, Bot API), que é um caminho
 * INDEPENDENTE do provedor vencido: quando quem venceu é o bot do Skynet, a ponte MTProto está
 * justamente a peça que não entrega — e mandar o aviso por ela seria pedir ao vencido que avisasse
 * do próprio vencimento.
 */
class MensalidadeProvedorAdmin extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $fontes */
    public function __construct(
        public string $provedor,
        public string $rotulo,
        public string $estado,
        public float $valorReais,
        public ?\DateTimeInterface $validoAte = null,
        public ?int $diasRestantes = null,
        public array $fontes = [],
        public ?string $evidencia = null,
        // Proxies do IPRoyal são cobrados em dólar e por GB (2026-09-28).
        public ?string $moeda = null,
        public ?float $consumoMb = null,
        public ?int $franquiaMb = null,
    ) {}

    private function valor(): string
    {
        return $this->moeda !== null
            ? $this->moeda.' '.number_format($this->valorReais, 2, ',', '.')
            : Dinheiro::brl($this->valorReais);
    }

    private function consumo(): ?string
    {
        return $this->franquiaMb !== null && $this->consumoMb !== null
            ? number_format($this->consumoMb, 1, ',', '.').' MB de '.$this->franquiaMb.' MB ('.(int) round($this->consumoMb * 100 / max(1, $this->franquiaMb)).'%)'
            : null;
    }

    public function via(object $notifiable): array
    {
        return ['mail', TelegramChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $vencida = $this->estado === MensalidadeProvedorService::ESTADO_VENCIDA;

        $mail = Blocos::comEtiqueta(
            new MailMessage,
            $vencida ? 'Ação necessária' : 'Aviso',
            $vencida ? '#dc2626' : '#b45309',
        );

        $mail->subject(($vencida ? '[AÇÃO] ' : '[OficialData] ')
                ."Mensalidade do {$this->rotulo} — ".($vencida ? 'vencida, fontes fora do ar' : 'vence em breve'))
            ->greeting($vencida
                ? "A assinatura do {$this->rotulo} venceu."
                : "A assinatura do {$this->rotulo} está para vencer.");

        $mail->line($vencida
            ? 'A origem recusou a consulta dizendo que o plano expirou. **As fontes abaixo saíram da '
                .'venda** e voltam sozinhas assim que o pagamento for registrado no painel — nenhum '
                .'cliente é cobrado enquanto isso, e quem já tinha consultado foi estornado.'
            : 'Ainda está tudo no ar. O aviso existe para o pagamento acontecer antes do corte: **no '
                .'dia em que vence, as fontes param todas de uma vez**, porque a origem passa a '
                .'recusar toda consulta.');

        $mail->line(Blocos::ficha(array_filter([
            'Provedor' => $this->rotulo,
            'Valor' => $this->valor().' por mês',
            'Consumo desde o pagamento' => $this->consumo() ?? '—',
            'Válida até' => $this->validoAte?->format('d/m/Y'),
            'Faltam' => $this->diasRestantes !== null && $this->diasRestantes >= 0 ? "{$this->diasRestantes} dia(s)" : null,
            'Fontes afetadas' => $this->fontes !== [] ? implode(', ', $this->fontes) : null,
            'O que a origem respondeu' => $this->evidencia,
        ]), $vencida ? 'Ocorrência' : 'Situação'));

        return $mail
            ->action('Registrar o pagamento', url('/app/admin/provedores'))
            ->line('Depois de pagar, registre no painel: é o registro que **destrava as fontes** e '
                .'reinicia a contagem dos 30 dias.');
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $vencida = $this->estado === MensalidadeProvedorService::ESTADO_VENCIDA;

        $msg = Mensagem::make(
            "Mensalidade do {$this->rotulo}",
            $vencida ? '🔴 Vencida — fontes fora do ar' : '🟡 Vence em breve',
        );

        $msg->linha($vencida
            ? 'A origem recusou a consulta dizendo que o plano expirou. As fontes saíram da venda e voltam ao registrar o pagamento.'
            : 'Ainda no ar. No dia do vencimento todas as fontes deste provedor param de uma vez.');

        $msg->ficha(array_filter([
            'Valor' => $this->valor().'/mês',
            'Válida até' => $this->validoAte?->format('d/m/Y'),
            'Faltam' => $this->diasRestantes !== null && $this->diasRestantes >= 0 ? "{$this->diasRestantes} dia(s)" : null,
            'Fontes' => $this->fontes !== [] ? implode(', ', $this->fontes) : null,
            'A origem disse' => $this->evidencia,
        ]));

        return $msg->link('Registrar pagamento', url('/app/admin/provedores'));
    }
}
