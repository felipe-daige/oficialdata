<?php

namespace App\Console\Commands;

use App\Models\CertidaoPedido;
use App\Notifications\CertidaoProntaNotification;
use App\Notifications\Channels\WhatsappChannel;
use App\Support\Mail\DestinatarioConsulta;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Manda pelo WhatsApp o aviso de uma certidão JÁ baixada — para pedido entregue antes do canal
 * existir ou para reenviar à mão. Só o WhatsApp: o e-mail daquele pedido já saiu.
 *
 * Passa pelo mesmo canal da entrega automática, então valem as mesmas travas (canal ligado,
 * opt-out do cliente, celular válido, dedup de 7 dias). `--previa` mostra o texto e não envia.
 */
class CertidaoEnviarWhatsappCommand extends Command
{
    protected $signature = 'certidoes:enviar-whatsapp {pedido : id do certidao_pedidos} {--previa : só mostra o texto}';

    protected $description = 'Envia (ou mostra) o aviso de certidão pronta no WhatsApp de quem pediu';

    public function handle(): int
    {
        $pedido = CertidaoPedido::find((int) $this->argument('pedido'));

        if ($pedido === null || $pedido->estado !== CertidaoPedido::BAIXADA) {
            $this->error('Pedido não encontrado ou ainda não baixado.');

            return self::FAILURE;
        }

        $destinatario = DestinatarioConsulta::doLote($pedido->consulta_lote_id, $pedido->user);
        if ($destinatario === null) {
            $this->error('Sem destinatário para este pedido.');

            return self::FAILURE;
        }

        $alvo = $pedido->participante ?? $pedido->cliente;
        $notificacao = new CertidaoProntaNotification(
            $pedido->tipo,
            (string) $pedido->alvo_documento,
            $pedido->status_certidao,
            $pedido->arquivo_path,
            $pedido->certidao_codigo,
            $pedido->consulta_lote_id,
            array_filter(['razao_social' => $alvo?->razao_social ?: ($alvo->nome ?? null)]),
            $pedido->solicitado_em?->toIso8601String(),
            $pedido->concluido_em?->toIso8601String(),
        );

        $aviso = $notificacao->toWhatsapp($destinatario);
        $this->line('Para: '.$destinatario->name.' · '.$destinatario->telefone
            .' · avisos '.($destinatario->whatsapp_avisos ? 'ligados' : 'DESLIGADOS'));
        $this->line('Anexo: '.($aviso->nomeArquivo ?? '—'));
        $this->newLine();
        $this->line($aviso->texto);

        if ($this->option('previa')) {
            return self::SUCCESS;
        }

        Notification::sendNow($destinatario, $notificacao, [WhatsappChannel::class]);
        $this->info('Enfileirado (se passou nas travas do canal). Acompanhe em /app/whatsapp.');

        return self::SUCCESS;
    }
}
