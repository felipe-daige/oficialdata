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
        // 🔴 Só `true` quando a ORIGEM recusou (o flag de `registrarExpiracao`). Vencida pela data
        // registrada usava o mesmo texto "fontes fora do ar" e mandou alarme falso por um mês
        // (IPRoyal, 29/10 a 01/12/2026) com tudo no ar.
        public bool $bloqueado = false,
        // Tráfego restante lido da API da IPRoyal, em GB (o residencial não expira por data).
        public ?float $saldoGb = null,
    ) {}

    /**
     * Qual dos quatro avisos é este. A ordem importa: bloqueio real é o mais grave, e saldo lido
     * da API vale mais que a data estimada.
     */
    private function caso(): string
    {
        $vencida = $this->estado === MensalidadeProvedorService::ESTADO_VENCIDA;

        return match (true) {
            $this->bloqueado => 'bloqueada',
            $this->saldoGb !== null => $vencida ? 'trafego_zerado' : 'trafego_baixo',
            $vencida => 'data_passou',
            default => 'vencendo',
        };
    }

    private function gb(): ?string
    {
        return $this->saldoGb !== null ? number_format($this->saldoGb, 2, ',', '.').' GB' : null;
    }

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
        $caso = $this->caso();
        $grave = in_array($caso, ['bloqueada', 'trafego_zerado'], true);

        $mail = Blocos::comEtiqueta(
            new MailMessage,
            $grave ? 'Ação necessária' : 'Aviso',
            $grave ? '#dc2626' : '#b45309',
        );

        $mail->subject(($grave ? '[AÇÃO] ' : '[OficialData] ').match ($caso) {
            'bloqueada' => "Mensalidade do {$this->rotulo}: vencida, fontes fora do ar",
            'trafego_zerado' => "{$this->rotulo}: tráfego esgotado",
            'trafego_baixo' => "{$this->rotulo}: tráfego no fim ({$this->gb()})",
            'data_passou' => "Mensalidade do {$this->rotulo}: data registrada passou",
            default => "Mensalidade do {$this->rotulo}: vence em breve",
        })->greeting(match ($caso) {
            'bloqueada' => "A assinatura do {$this->rotulo} venceu.",
            'trafego_zerado' => "O tráfego do {$this->rotulo} acabou.",
            'trafego_baixo' => "O tráfego do {$this->rotulo} está no fim.",
            'data_passou' => "A data registrada da assinatura do {$this->rotulo} passou.",
            default => "A assinatura do {$this->rotulo} está para vencer.",
        });

        $mail->line(match ($caso) {
            'bloqueada' => 'A origem recusou a consulta dizendo que o plano expirou. **As fontes abaixo saíram da '
                .'venda** e voltam sozinhas assim que o pagamento for registrado no painel: nenhum '
                .'cliente é cobrado enquanto isso, e quem já tinha consultado foi estornado.',
            'trafego_zerado' => 'A IPRoyal informa saldo zero. **A saída devolve 402 e as fontes abaixo falham** '
                .'até a recarga, que é feita no painel da IPRoyal.',
            'trafego_baixo' => 'Ainda está no ar, mas a recarga automática da conta dispara antes deste '
                .'ponto: se o saldo chegou aqui, ela provavelmente falhou. Confira o cartão no painel da IPRoyal.',
            'data_passou' => '**Nada saiu da venda:** o aviso vem da data do último pagamento registrado no '
                .'painel, não de uma recusa da origem. Se a renovação já foi paga, registre o pagamento '
                .'para parar este aviso. Se não foi, as fontes param quando a origem recusar.',
            default => 'Ainda está tudo no ar. O aviso existe para o pagamento acontecer antes do corte: **no '
                .'dia em que vence, as fontes param todas de uma vez**, porque a origem passa a '
                .'recusar toda consulta.',
        });

        $mail->line(Blocos::ficha(array_filter([
            'Provedor' => $this->rotulo,
            'Valor' => $this->valor().' por mês',
            'Tráfego restante (IPRoyal)' => $this->gb(),
            'Consumo desde o pagamento' => $this->saldoGb === null ? ($this->consumo() ?? '-') : null,
            'Válida até' => $this->validoAte?->format('d/m/Y'),
            'Faltam' => $this->diasRestantes !== null && $this->diasRestantes >= 0 ? "{$this->diasRestantes} dia(s)" : null,
            'Fontes afetadas' => $this->fontes !== [] ? implode(', ', $this->fontes) : null,
            'O que a origem respondeu' => $this->evidencia,
        ]), $grave ? 'Ocorrência' : 'Situação'));

        return $mail
            ->action('Registrar o pagamento', route('app.admin.dinheiro', ['gaveta' => 'caixa-mensalidades-'.$this->provedor]))
            ->line('Depois de pagar, registre no painel: é o registro que **destrava as fontes** e '
                .'reinicia a contagem dos 30 dias.');
    }

    public function toTelegram(object $notifiable): Mensagem
    {
        $caso = $this->caso();

        $msg = Mensagem::make(
            "Mensalidade do {$this->rotulo}",
            match ($caso) {
                'bloqueada' => '🔴 Vencida: fontes fora do ar',
                'trafego_zerado' => '🔴 Tráfego esgotado',
                'trafego_baixo' => '🟡 Tráfego no fim',
                'data_passou' => '🟡 Data registrada passou',
                default => '🟡 Vence em breve',
            },
        );

        $msg->linha(match ($caso) {
            'bloqueada' => 'A origem recusou a consulta dizendo que o plano expirou. As fontes saíram da venda e voltam ao registrar o pagamento.',
            'trafego_zerado' => 'A IPRoyal informa saldo zero: a saída devolve 402 até a recarga.',
            'trafego_baixo' => 'Ainda no ar. A recarga automática dispara antes deste ponto: confira o cartão na IPRoyal.',
            'data_passou' => 'Nada saiu da venda. Se a renovação já foi paga, registre o pagamento no painel para parar este aviso.',
            default => 'Ainda no ar. No dia do vencimento todas as fontes deste provedor param de uma vez.',
        });

        $msg->ficha(array_filter([
            'Valor' => $this->valor().'/mês',
            'Tráfego restante' => $this->gb(),
            'Válida até' => $this->validoAte?->format('d/m/Y'),
            'Faltam' => $this->diasRestantes !== null && $this->diasRestantes >= 0 ? "{$this->diasRestantes} dia(s)" : null,
            'Fontes' => $this->fontes !== [] ? implode(', ', $this->fontes) : null,
            'A origem disse' => $this->evidencia,
        ]));

        return $msg->link('Registrar pagamento', route('app.admin.dinheiro', ['gaveta' => 'caixa-mensalidades-'.$this->provedor]));
    }
}
