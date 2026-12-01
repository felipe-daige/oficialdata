<?php

namespace App\Notifications;

use App\Models\ConsultaResultado;
use App\Services\Consultas\Saude\EntregaPendencia;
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
 * "O resultado que faltava já está disponível" — entrega diferida das consultas penduradas por
 * indisponibilidade da origem (docs/plataforma/camada-consultas/saude-fontes.md).
 *
 * AGRUPADA POR LOTE de propósito: um kit com 3 fontes penduradas manda 1 e-mail listando as 3, e
 * não 3 e-mails para a mesma pessoa no mesmo minuto.
 *
 * O tom evita pedir desculpa por falha nossa: quem caiu foi o órgão. O que o usuário precisa saber
 * é que (a) não precisou fazer nada, (b) não foi cobrado duas vezes e (c) onde ver o resultado.
 *
 * 🔴 **ENTREGA o resultado, não só o recado.** A primeira versão listava fonte e CNPJ e mandava o
 * cliente de volta ao sistema. No lote 573 (2026-09-04) isso significou avisar sobre uma CND
 * Federal cujo PDF já estava arquivado e cujo veredito já era conhecido — enquanto o lote que fecha
 * na hora entrega o kit em ZIP pela `ConsultaConcluidaNotification`. Quem esperou o órgão voltar é
 * exatamente quem menos deve ter trabalho de procurar.
 *
 * 🔴 O resultado é lido pelo PAR de caminhos do produto ({@see EntregaPendencia::chavesDoPar()}): a
 * pendência vive sob a chave VENDIDA (`cnd_federal`), e quem entregou pode ter sido o robô, sob a
 * chave direta. Ler só a chave da pendência devolveria um e-mail vazio sobre uma certidão emitida.
 */
class ConsultaPendenteResolvida extends Notification implements ShouldQueue
{
    use Queueable;

    /** @var list<array{fonte: string, nome: string, documento: ?string, status: ?string, arquivo: ?string}> */
    public array $itens;

    /** @param Collection<int, \App\Models\ConsultaPendencia> $pendencias */
    public function __construct(Collection $pendencias, public int $loteId)
    {
        // Só escalares no payload: a fila serializa a notificação, e carregar models Eloquent
        // aqui deixaria o job refém do estado do banco no momento do processamento. Pela mesma
        // razão o resultado é lido AGORA — o desfecho que motivou o e-mail é o de agora.
        $this->itens = $pendencias->map(function ($p) {
            $desfecho = $this->desfecho($p);

            return [
                'fonte' => (string) $p->fonte,
                'nome' => NomeFonte::de($p->fonte),
                'documento' => $p->alvo_documento,
                'status' => $desfecho['status'],
                'arquivo' => $desfecho['arquivo'],
            ];
        })->values()->all();
    }

    /**
     * O que ficou gravado para esta pendência — status da fonte e comprovante ARQUIVADO.
     *
     * Só o documento arquivado entra: `comprovante` cru é URL da origem, e ela expira em dias
     * (memory project-comprovantes-expiram).
     *
     * @return array{status: ?string, arquivo: ?string}
     */
    private function desfecho(\App\Models\ConsultaPendencia $pendencia): array
    {
        $coluna = $pendencia->alvo_tipo === 'cliente' ? 'cliente_id' : 'participante_id';

        $resultado = ConsultaResultado::where('consulta_lote_id', $pendencia->referencia_id)
            ->where($coluna, $pendencia->alvo_id)
            ->first();

        $dados = (array) ($resultado?->resultado_dados ?? []);

        foreach (EntregaPendencia::chavesDoPar((string) $pendencia->fonte) as $chave) {
            $bloco = $dados[$chave] ?? null;

            if (! is_array($bloco) || $bloco === []) {
                continue;
            }

            $arquivo = trim((string) ($bloco['comprovante_arquivo'] ?? ''));
            $status = trim((string) ($bloco['status'] ?? '')) ?: trim((string) ($bloco['status_consulta'] ?? ''));

            // A porta que ENTREGOU manda: a outra pode ter deixado um bloco de falha para trás
            // (o "Sem emissão online" do robô), e ele não é o desfecho do produto.
            if ($arquivo !== '') {
                return ['status' => $status !== '' ? $status : null, 'arquivo' => $arquivo];
            }

            $parcial ??= ['status' => $status !== '' ? $status : null, 'arquivo' => null];
        }

        return $parcial ?? ['status' => null, 'arquivo' => null];
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $quantidade = count($this->itens);
        $umaSo = $quantidade === 1;

        $frase = $umaSo
            ? 'A consulta que não pôde ser concluída porque o órgão oficial estava fora do ar foi '
                .'refeita automaticamente, e o resultado já está na sua consulta.'
            : "As {$quantidade} consultas que não puderam ser concluídas porque o órgão oficial "
                .'estava fora do ar foram refeitas automaticamente, e os resultados já estão na sua consulta.';

        $mail = Blocos::comEtiqueta(new MailMessage, 'Resultado disponível', Blocos::VERDE);

        [$anexou, $documentos] = KitDocumentos::anexar(
            $mail,
            array_column($this->itens, 'arquivo'),
            KitDocumentos::nomeDoZip($this->loteId),
            $this->loteId,
            array_column($this->itens, 'fonte', 'arquivo'),
        );

        $mail->subject($umaSo
                ? 'O resultado da sua consulta já está disponível'
                : "Os {$quantidade} resultados pendentes já estão disponíveis")
            ->greeting('O que faltava já chegou.')
            ->line($frase)
            // A ficha traz o DESFECHO de cada fonte, não só o nome dela: é a resposta que o cliente
            // esperou, e quem abre o e-mail no celular não vai abrir o sistema para descobri-la.
            ->line(Blocos::ficha(
                collect($this->itens)
                    ->mapWithKeys(fn ($i) => [$i['nome'] => $this->valorDaLinha($i)])
                    ->all(),
                $umaSo ? 'Consulta concluída' : 'Consultas concluídas',
            ));

        // 🔴 O alcance de cada certidão entregue — ver `RessalvaDeLeitura`. Sem isto a linha diria
        // "Negativa" sobre uma certidão que cobre uma comarca, ou só condenação transitada.
        $ressalvas = VereditoFonte::ressalvas(array_map(
            fn (array $i) => [(string) $i['fonte'], $i['status'] ?? null],
            $this->itens,
        ));

        if ($ressalvas !== []) {
            $mail->line(Blocos::ressalvas($ressalvas));
        }

        if ($anexou) {
            $mail->line($documentos === 1
                // Documento único vai SOLTO — ver `KitDocumentos::anexar()`. Prometer ZIP aqui
                // faria o cliente procurar um arquivo que não está no e-mail.
                ? 'O **documento** vai anexo a este e-mail.'
                : 'Os **'.$documentos.' documentos** vão anexos a este e-mail, num único arquivo ZIP.');
        }

        $mail->line('**Você não precisou fazer nada e não foi cobrado de novo**: o valor da consulta '
                .'original ficou reservado enquanto tentávamos, e só foi confirmado agora que o '
                .'resultado chegou.')
            // `app.consulta.lote.show` — a rota /app/consulta/resultado/{id} NÃO existe;
            // usar route() em vez de url() para o link quebrar no teste, e não na caixa do cliente.
            ->action('Ver resultado', route('app.consulta.lote.show', $this->loteId));

        return $mail;
    }

    /**
     * A linha da ficha: veredito quando a fonte deu um, o documento do alvo quando ela não deu
     * (fonte que ainda não gravou status não pode inventar desfecho).
     *
     * @param  array{documento: ?string, fonte: string, status: ?string}  $item
     */
    private function valorDaLinha(array $item): string
    {
        $documento = trim((string) ($item['documento'] ?? '')) ?: '-';
        $status = $item['status'] ?? null;

        if ($status === null || trim($status) === '') {
            return $documento;
        }

        return VereditoFonte::linhaComRessalva((string) $item['fonte'], $status).' · '.$documento;
    }
}
