<?php

namespace App\Notifications;

use App\Support\Mail\Blocos;
use App\Support\Mail\KitDocumentos;
use App\Support\Mail\VereditoFonte;
use App\Support\NomeFonte;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * "Suas certidões estão prontas" — gêmea de {@see ConsultaPendenteResolvida}, mas para o lote de
 * certidões de 2 etapas ({@see \App\Services\Consultas\CertidaoPedidoService}).
 *
 * AGRUPADA POR LOTE de propósito, mesma razão da irmã: um pedido de 4 certidões do TJMS pro mesmo
 * CNPJ (mesmo lote) mandava 4 e-mails — um por `CertidaoPedido`, cada um saindo assim que A SUA
 * própria etapa 2 emitia, sem saber dos irmãos. `CertidaoPedidoService::notificarLoteSeCompleto()`
 * só dispara esta notificação quando TODOS os pedidos do lote chegam a estado terminal, e manda
 * UMA vez. Lote de 1 pedido continua saindo pela {@see CertidaoProntaNotification} de sempre —
 * sem esperar nada, sem mudança de comportamento pro caso comum.
 */
class CertidaoLoteProntoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @var list<array{tipo: string, nome: string, documento: ?string, status: ?string, arquivo: ?string, codigo: ?string}> */
    public array $itens;

    /** Certidões listadas no WhatsApp; o resto fica no resultado e no e-mail. */
    private const ITENS_WHATSAPP = 5;

    /** @param Collection<int, \App\Models\CertidaoPedido> $pedidos só os que chegaram BAIXADA */
    public function __construct(Collection $pedidos, public int $loteId)
    {
        // Só escalares no payload — mesma razão da ConsultaPendenteResolvida: a fila serializa a
        // notificação, e carregar models Eloquent aqui deixaria o job refém do estado do banco.
        $this->itens = $pedidos->map(fn ($p) => [
            'tipo' => (string) $p->tipo,
            'nome' => NomeFonte::de((string) $p->tipo),
            'documento' => $p->alvo_documento,
            'status' => $p->status_certidao,
            'arquivo' => $p->arquivo_path,
            'codigo' => $p->certidao_codigo,
        ])->values()->all();
    }

    public function via(object $notifiable): array
    {
        // E-mail sempre; WhatsApp é paralelo e o próprio canal decide se manda (opt-out do cliente).
        return ['mail', \App\Notifications\Channels\WhatsappChannel::class];
    }

    /**
     * Aviso do lote no WhatsApp: só texto com a lista e o link. Vários PDFs viram várias
     * mensagens soltas no celular; o kit completo continua no e-mail e no resultado.
     */
    public function toWhatsapp(object $notifiable): \App\Support\Whatsapp\AvisoWhatsapp
    {
        $nome = trim((string) strtok((string) ($notifiable->name ?? ''), ' '));
        $quantidade = count($this->itens);

        $linhas = [
            ($nome !== '' ? "Olá, {$nome}. " : 'Olá. ')
                .($quantidade === 1 ? 'Sua certidão ficou pronta.' : "Suas {$quantidade} certidões ficaram prontas."),
            '',
        ];
        foreach (array_slice($this->itens, 0, self::ITENS_WHATSAPP) as $item) {
            $linhas[] = '*'.$item['nome'].'*'.(filled($item['status']) ? ': '.$item['status'] : '');
        }
        if ($quantidade > self::ITENS_WHATSAPP) {
            $linhas[] = '+ '.($quantidade - self::ITENS_WHATSAPP).' no resultado';
        }
        $linhas[] = '';
        $linhas[] = 'Ver no OficialData:';
        $linhas[] = url(route('app.consulta.lote.show', $this->loteId, false));

        return new \App\Support\Whatsapp\AvisoWhatsapp(
            chave: 'certidao-lote:'.$this->loteId,
            texto: implode("\n", $linhas),
            imagem: \App\Support\Whatsapp\ImagemAviso::CERTIDOES_PRONTAS,
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $quantidade = count($this->itens);
        $umaSo = $quantidade === 1;

        $mail = Blocos::comEtiqueta(new MailMessage, 'Certidões emitidas', Blocos::VERDE);

        [$anexou, $documentos] = KitDocumentos::anexar(
            $mail,
            array_column($this->itens, 'arquivo'),
            KitDocumentos::nomeDoZip($this->loteId),
            $this->loteId,
            array_column($this->itens, 'tipo', 'arquivo'),
        );

        $mail->subject($umaSo
                ? 'Sua certidão está pronta'
                : "Suas {$quantidade} certidões estão prontas")
            ->greeting($umaSo ? 'A certidão foi emitida.' : 'As certidões foram emitidas.')
            ->line($umaSo
                ? 'A certidão que você solicitou já foi emitida e está pronta.'
                : "As {$quantidade} certidões que você solicitou já foram emitidas e estão prontas.")
            // O veredito de cada fonte, não só o nome dela — resposta que o cliente esperou.
            ->line(Blocos::ficha(
                collect($this->itens)
                    ->mapWithKeys(fn ($i) => [$i['nome'] => $this->valorDaLinha($i)])
                    ->all(),
                $umaSo ? 'Certidão' : 'Certidões',
            ));

        // O alcance de cada certidão entregue — ver `RessalvaDeLeitura`.
        $ressalvas = VereditoFonte::ressalvas(array_map(
            fn (array $i) => [(string) $i['tipo'], $i['status'] ?? null],
            $this->itens,
        ));

        if ($ressalvas !== []) {
            $mail->line(Blocos::ressalvas($ressalvas));
        }

        if ($anexou) {
            $mail->line($documentos === 1
                ? 'O **documento** vai anexo a este e-mail.'
                : 'Os **'.$documentos.' documentos** vão anexos a este e-mail, num único arquivo ZIP.');
        }

        $mail->line('O prazo de validade é definido por cada órgão emissor e está impresso na própria '
                .'certidão. Para uso em licitação, contrato ou financiamento, verifique se ainda está no '
                .'prazo na data da entrega.')
            ->action('Ver resultado', route('app.consulta.lote.show', $this->loteId))
            ->line('O mesmo material fica guardado no seu **Meus Arquivos**, junto ao resultado da consulta.')
            ->salutation('Aviso automático · OficialData');

        return $mail;
    }

    /**
     * A linha da ficha: veredito quando a fonte deu um, o documento do alvo quando não deu.
     *
     * @param  array{documento: ?string, tipo: string, status: ?string}  $item
     */
    private function valorDaLinha(array $item): string
    {
        $documento = trim((string) ($item['documento'] ?? '')) ?: '-';
        $status = $item['status'] ?? null;

        if ($status === null || trim($status) === '') {
            return $documento;
        }

        return VereditoFonte::linhaComRessalva((string) $item['tipo'], $status).' · '.$documento;
    }
}
