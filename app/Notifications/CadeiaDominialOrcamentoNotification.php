<?php

namespace App\Notifications;

use App\Models\CertidaoPedido;
use App\Support\Mail\Blocos;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Cadeia dominial: o cartório informou o valor (`orcado`) ou o prazo para aprovar acaba em 24 h
 * (`lembrete`). Texto ao cliente sem emoji e sem travessão; uma informação por linha no WhatsApp.
 */
class CadeiaDominialOrcamentoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $pedidoId, public string $tipo) {}

    public function via(object $notifiable): array
    {
        return ['mail', \App\Notifications\Channels\WhatsappChannel::class];
    }

    /** @return array{0: CertidaoPedido, 1: array<string, mixed>, 2: string, 3: string} */
    private function dados(): array
    {
        $p = CertidaoPedido::findOrFail($this->pedidoId);
        $o = (array) ($p->correlacao['orcamento'] ?? []);
        $i = (array) ($p->alvo_contexto['imovel'] ?? []);
        $imovel = 'Matrícula '.($i['matricula'] ?? '').', '.($i['cartorio'] ?? '').'º RI de '.($i['municipio'] ?? '').'/'.($i['uf'] ?? '');
        $vence = isset($o['vence_em']) ? Carbon::parse($o['vence_em'])->timezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i') : '';

        return [$p, $o, $imovel, $vence];
    }

    public static function reais(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }

    private function link(): string
    {
        return \Illuminate\Support\Facades\Route::has('app.consulta.cadeia-dominial')
            ? route('app.consulta.cadeia-dominial') : url('/app/consultas/cadeia-dominial');
    }

    public function toWhatsapp(object $notifiable): \App\Support\Whatsapp\AvisoWhatsapp
    {
        [, $o, $imovel, $vence] = $this->dados();
        $nome = trim((string) strtok((string) ($notifiable->name ?? ''), ' '));
        $linhas = [
            ($nome !== '' ? "Olá, {$nome}. " : 'Olá. ').($this->tipo === 'lembrete'
                ? 'O orçamento da sua certidão de cadeia dominial vence amanhã.'
                : 'O cartório informou o valor da sua certidão de cadeia dominial.'),
            '',
            '*Imóvel:* '.$imovel,
            '*Emolumento do cartório:* '.self::reais((float) ($o['emolumento'] ?? 0)),
            '*Taxa de serviço:* '.self::reais((float) ($o['taxa'] ?? 0)),
            '*Total:* '.self::reais((float) ($o['total'] ?? 0)),
            '*Aprove até:* '.$vence,
            '',
            'Nada é cobrado antes da sua aprovação. Para aprovar ou cancelar:',
            $this->link(),
        ];

        return new \App\Support\Whatsapp\AvisoWhatsapp(chave: 'cadeia:'.$this->pedidoId.':'.$this->tipo.':'.($o['versao'] ?? ''),
            texto: implode("\n", $linhas));
    }

    public function toMail(object $notifiable): MailMessage
    {
        [, $o, $imovel, $vence] = $this->dados();
        $assunto = $this->tipo === 'lembrete' ? 'Seu orçamento vence amanhã' : 'Orçamento do cartório disponível';

        return Blocos::comEtiqueta(new MailMessage, 'Cadeia dominial', Blocos::NAVY)
            ->subject($assunto.' · Certidão de cadeia dominial')
            ->greeting($this->tipo === 'lembrete' ? 'O prazo para aprovar acaba amanhã.' : 'O cartório informou o valor.')
            ->line('Imóvel: '.$imovel.'.')
            ->line('Emolumento do cartório: '.self::reais((float) ($o['emolumento'] ?? 0)).'. Taxa de serviço: '
                .self::reais((float) ($o['taxa'] ?? 0)).'. **Total: '.self::reais((float) ($o['total'] ?? 0)).'**.')
            ->line('Aprove até '.$vence.'. Depois disso o cartório cancela o pedido e é preciso pedir de novo.')
            ->action('Aprovar ou cancelar', $this->link())
            ->line('Nada é cobrado antes da sua aprovação. A certidão sai em até 5 dias úteis depois do pagamento ao cartório.');
    }
}
