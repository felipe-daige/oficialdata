<?php

namespace App\Notifications;

use App\Services\Arquivos\ArquivoUsuarioService;
use App\Support\CertidaoBadge;
use App\Support\Documento;
use App\Support\HoraBr;
use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * "Sua certidão está pronta" — trilha de 2 etapas (docs/verticais/advocacia/certidoes.md).
 * Disparada por CertidaoPedidoService::notificarPronta ao concluir (protocolo OU e-mail).
 *
 * ENTREGA o documento: o PDF do comprovante vai ANEXO (era só um aviso com link; quem pediu a
 * certidão quer o arquivo na caixa de entrada, não mais um clique). O anexo é uma CÓPIA de
 * conveniência — a via arquivada continua no Meus Arquivos, que é o que o botão abre, porque o
 * link do tribunal expira em poucos dias e a evidência não pode depender da caixa do cliente.
 * Anexo só de PDF e com teto de tamanho (ANEXO_MAX_BYTES): a matrícula de imóvel do RI chega a
 * dezenas de MB e derruba o envio — nesse caso o e-mail sai sem anexo, só com o link.
 *
 * Design OficialData (Blocos). Sempre após o commit do pedido + try/catch no chamador (regra da casa).
 *
 * `$contexto` (montado pelo service) enriquece o aviso: razão social, se é Cliente ou Participante
 * (de quem) e a movimentação (12m + total). Só scalars/arrays — payload de fila enxuto.
 */
class CertidaoProntaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Teto do anexo. Acima disso o e-mail sai só com o link (provedor de SMTP recusa/atrasa).
     * 15 MB porque a certidão de inteiro teor do RI passa folgado de 8 MB e é justamente a entrega
     * mais cara do catálogo — a que mais merece chegar na caixa do cliente. A matrícula de 46 MB do
     * lote 355 continua fora, e para ela o link é o caminho.
     */
    private const ANEXO_MAX_BYTES = 15 * 1024 * 1024;

    public function __construct(
        public string $tipo,             // chave da fonte (ex.: certidao_trf)
        public string $documento,        // CPF/CNPJ só dígitos
        public ?string $statusCertidao,  // Negativa | Positiva | ...
        public ?string $arquivoPath,     // path no disco local (comprovantes/...)
        public ?string $certidaoCodigo,
        public ?int $consultaLoteId = null, // lote da consulta — destino do botão (view do resultado)
        public array $contexto = [],     // razao_social, tipo_label, mov_12m, mov_total
        public ?string $solicitadoEm = null, // ISO — quando o pedido entrou (mede a espera)
        public ?string $concluidoEm = null,  // ISO — quando o órgão emitiu (não é a hora do envio)
    ) {}

    public function via(object $notifiable): array
    {
        // E-mail sempre; WhatsApp é paralelo e o próprio canal decide se manda (opt-out do cliente).
        return ['mail', \App\Notifications\Channels\WhatsappChannel::class];
    }

    /**
     * O mesmo aviso no WhatsApp, curto: o que ficou pronto, de quem, o resultado e onde ver. O PDF
     * vai anexo pelo canal quando cabe. Texto de gente, sem emoji (regra da casa para o cliente).
     */
    public function toWhatsapp(object $notifiable): \App\Support\Whatsapp\AvisoWhatsapp
    {
        $nome = trim((string) strtok((string) ($notifiable->name ?? ''), ' '));
        $alvo = trim((string) ($this->contexto['razao_social'] ?? ''))
            ?: (Documento::formatar($this->documento) ?: $this->documento);
        [$link] = $this->linkPrincipal();

        $linhas = [
            ($nome !== '' ? "Olá, {$nome}. " : 'Olá. ').'Sua certidão ficou pronta.',
            '',
            '*'.\App\Support\NomeFonte::de($this->tipo).'*',
            '*Titular:* '.$alvo,
        ];
        if ($this->statusCertidao !== null && trim($this->statusCertidao) !== '') {
            $linhas[] = '*Resultado:* '.trim($this->statusCertidao);
        }
        if ($link !== null) {
            $linhas[] = '';
            $linhas[] = 'Ver no OficialData:';
            $linhas[] = $link;
        }

        return new \App\Support\Whatsapp\AvisoWhatsapp(
            chave: 'certidao:'.sha1($this->tipo.'|'.$this->documento.'|'.($this->arquivoPath ?? $this->concluidoEm ?? '')),
            texto: implode("\n", $linhas),
            arquivoPath: $this->arquivoPath,
            nomeArquivo: $this->nomeAnexo(),
            // Sem PDF que caiba no WhatsApp, sai a imagem do tipo com esta legenda.
            imagem: \App\Support\Whatsapp\ImagemAviso::CERTIDAO_PRONTA,
            fonteArquivo: $this->tipo,
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $fonteLabel = \App\Support\NomeFonte::de($this->tipo);
        $badge = $this->statusCertidao !== null && trim($this->statusCertidao) !== ''
            ? CertidaoBadge::classificar($this->statusCertidao)
            : null;
        $negativa = $badge !== null && $badge['label'] === 'Regular';
        $cor = $negativa ? Blocos::VERDE : Blocos::NAVY;

        // Botão leva pra VIEW DO RESULTADO da consulta (não pro download cru). A copy se ancora
        // no link pra não prometer um botão ausente.
        [$link, $linkLabel] = $this->linkPrincipal();

        $mail = Blocos::comEtiqueta(new MailMessage, 'Certidão emitida', $cor);

        // Anexa ANTES de escrever a copy: o texto muda conforme o PDF coube ou não no e-mail.
        $anexou = $this->anexarComprovante($mail);

        $mail->subject('Sua certidão está pronta · '.$fonteLabel
            .($this->statusCertidao !== null && trim($this->statusCertidao) !== '' ? ' · '.$this->statusCertidao : ''))
            ->greeting('A certidão foi emitida.')
            // 🔴 Quem emitiu depende da FONTE. O texto nasceu para as certidões judiciais e dizia
            // "o tribunal" para todo mundo — inclusive para a certidão de inteiro teor, que sai de
            // um CARTÓRIO de registro de imóveis. Chamar o cartório de tribunal num e-mail sobre um
            // documento de fé pública é errar o nome da instituição que assinou o documento.
            ->line($this->quemEmitiu().' concluiu a emissão da certidão solicitada. '
                .($anexou
                    ? 'O **PDF está anexo a este e-mail** e a via oficial também ficou arquivada na sua conta.'
                    : 'Ela já está **arquivada na sua conta**'.($link !== null ? ', acesse pelo botão abaixo.' : '.')));

        // 🔴 O alcance desta certidão — ver `RessalvaDeLeitura`. Este é o e-mail que mais precisa:
        // ele estampa "Negativa" em cartão grande e é o documento que o cliente encaminha.
        $ressalvas = \App\Support\RessalvaDeLeitura::paraDesfecho($this->tipo, $this->statusCertidao);

        // O resultado é a informação que o e-mail carrega: fora do corpo do texto, em cartão.
        if ($badge !== null) {
            $mail->line(Blocos::hero(
                $this->statusCertidao,
                'Resultado da certidão',
                $this->leituraDoResultado($badge['label'], $ressalvas !== []),
                $this->corDoResultado($badge['label']),
            ));
        }

        $mail->line(Blocos::ficha(array_filter([
            'Razão social' => $this->contexto['razao_social'] ?? null,
            'Documento' => Documento::formatar($this->documento) ?: $this->documento,
            'Tipo' => $this->contexto['tipo_label'] ?? null,
            'Certidão' => $fonteLabel,
            // Só quando acrescenta: no judiciário o emissor É o nome da certidão (linha acima).
            'Emitida por' => $this->orgaoEmissor() !== $fonteLabel ? $this->orgaoEmissor() : null,
            'Resultado' => $this->statusCertidao,
            'Leitura' => $badge !== null && $badge['label'] !== $this->statusCertidao ? $badge['label'] : null,
            'Código' => $this->certidaoCodigo,
            'Solicitada em' => HoraBr::de($this->solicitadoEm, 'd/m/Y \à\s H:i'),
            'Emitida em' => HoraBr::de($this->concluidoEm, 'd/m/Y \à\s H:i') ?? HoraBr::agora('d/m/Y \à\s H:i'),
        ]), 'Certidão'));

        if ($ressalvas !== []) {
            $mail->line(Blocos::ressalvas([$fonteLabel => $ressalvas], 'Como ler esta certidão'));
        }

        // Movimentação (12m + total) com a contraparte — contexto de negócio pro contador agir.
        $mov = $this->fichaMovimentacao();
        if ($mov !== null) {
            $mail->line($mov);
        }

        // Prazo de validade quem define é o órgão, e ele vem impresso no documento — dizer um
        // número aqui seria inventar (varia por certidão e por tribunal).
        $mail->line(Blocos::aviso(
            'Confira a validade no documento',
            'O prazo de validade é definido pelo órgão emissor e está impresso na própria certidão. '
            .'Para uso em licitação, contrato ou financiamento, verifique se ainda está no prazo na data da entrega.',
            $negativa ? 'sucesso' : 'info',
        ));

        if ($link !== null) {
            $mail->action($linkLabel, $link);
        }

        $mail->line($anexou
            ? 'A mesma via fica guardada no seu **Meus Arquivos**, junto ao resultado da consulta, '
                .'use-a se este e-mail se perder.'
            : 'O documento fica guardado no seu **Meus Arquivos**, junto ao resultado da consulta.')
            ->salutation('Aviso automático · OficialData');

        return $mail;
    }

    /**
     * Anexa o PDF do comprovante. Best-effort: qualquer tropeço (arquivo sumido, disco fora,
     * PDF gigante) devolve `false` e o e-mail sai só com o link — nunca falha o envio.
     */
    private function anexarComprovante(MailMessage $mail): bool
    {
        if ($this->arquivoPath === null || $this->arquivoPath === '') {
            return false;
        }

        try {
            $disk = Storage::disk('local');

            if (mb_strtolower((string) pathinfo($this->arquivoPath, PATHINFO_EXTENSION)) !== 'pdf') {
                return false;
            }

            if (! $disk->exists($this->arquivoPath)) {
                return false;
            }

            $bytes = (int) $disk->size($this->arquivoPath);
            if ($bytes <= 0 || $bytes > self::ANEXO_MAX_BYTES) {
                Log::info('Certidão pronta: comprovante fora do teto de anexo', [
                    'tipo' => $this->tipo, 'bytes' => $bytes, 'teto' => self::ANEXO_MAX_BYTES,
                ]);

                return false;
            }

            // Documento de cartório sai sem os dados do requerente; se a cópia falhar, fica só o link.
            if (\App\Services\Consultas\Cartorio\DocumentoSemRequerente::aceitaFonte($this->tipo)) {
                $bytesEntrega = app(\App\Services\Consultas\Cartorio\DocumentoSemRequerente::class)
                    ->bytesParaEntrega($disk->path($this->arquivoPath), $this->tipo);
                if ($bytesEntrega === null) {
                    return false;
                }
                $mail->attachData($bytesEntrega, $this->nomeAnexo(), ['mime' => 'application/pdf']);

                return true;
            }

            $mail->attach(
                Attachment::fromStorageDisk('local', $this->arquivoPath)
                    ->as($this->nomeAnexo())
                    ->withMime('application/pdf')
            );

            return true;
        } catch (\Throwable $e) {
            Log::warning('Falha ao anexar comprovante da certidão', [
                'tipo' => $this->tipo, 'arquivo' => $this->arquivoPath, 'erro' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Nome do anexo como o cliente arquiva: certidão + documento. O nome cru no disco carrega o
     * ULID do arquivamento, que não diz nada a quem recebe. Sem `/` e afins — CNPJ formatado tem
     * barra e cliente de e-mail trunca o nome no separador de caminho.
     */
    private function nomeAnexo(): string
    {
        $base = \App\Support\NomeFonte::de($this->tipo).' - '
            .(Documento::formatar($this->documento) ?: $this->documento);

        return trim((string) preg_replace('#[/\\\\:*?"<>|]+#', '-', $base)).'.pdf';
    }

    /** Uma linha dizendo o que o resultado significa — o status sozinho não é leitura. */
    private function leituraDoResultado(string $label, bool $comRessalva = false): string
    {
        return match ($label) {
            // 🔴 "Nada consta" sem qualificação é a frase que sai do e-mail para o parecer.
            'Regular' => $comRessalva
                ? 'Nada consta dentro do alcance desta certidão, leia a ressalva abaixo antes de concluir.'
                : 'Nada consta contra o documento consultado na base do órgão.',
            'Irregular' => 'Há apontamentos: abra o documento para ver o detalhamento.',
            'Indeterminada' => 'O órgão não conseguiu concluir a emissão online, verifique o documento.',
            default => 'Confira o documento para o teor completo.',
        };
    }

    /** Cor do cartão de resultado, limitada à paleta que o hero aceita. */
    private function corDoResultado(string $label): string
    {
        return match ($label) {
            'Regular' => Blocos::VERDE,
            'Irregular' => Blocos::VERMELHO,
            'Indeterminada', CertidaoBadge::STATUS_EM_ANDAMENTO => Blocos::AMBAR,
            default => Blocos::NAVY,
        };
    }

    /**
     * Destino do botão: a VIEW do resultado da consulta (onde a certidão aparece com todas as fontes
     * do CNPJ). Sem lote (edge), cai pro download em Meus Arquivos pra ainda ter botão.
     *
     * @return array{0:?string, 1:?string} [url, label]
     */
    /**
     * Quem emitiu, por família de fonte. Registro de imóveis é CARTÓRIO; o resto do catálogo
     * assíncrono é tribunal. Sem lista de exceção que precise de manutenção: as fontes do RI
     * Digital começam com `registradores_`.
     */
    private function quemEmitiu(): string
    {
        return str_starts_with($this->tipo, 'registradores_') ? 'O cartório' : 'O tribunal';
    }

    /** Instituição que assinou o documento, na ficha (mesma regra de família do quemEmitiu). */
    private function orgaoEmissor(): string
    {
        return str_starts_with($this->tipo, 'registradores_')
            ? 'Cartório de Registro de Imóveis'
            : \App\Support\NomeFonte::de($this->tipo);
    }

    private function linkPrincipal(): array
    {
        if ($this->consultaLoteId !== null) {
            // lote.show renderiza a PÁGINA do resultado; lote.resultados é o endpoint JSON (não abrir).
            return [url(route('app.consulta.lote.show', $this->consultaLoteId, false)), 'Ver resultado da consulta'];
        }

        if ($this->arquivoPath !== null) {
            $id = app(ArquivoUsuarioService::class)->identificador($this->arquivoPath);

            return [url(route('app.arquivos.download', $id, false)), 'Abrir em Meus Arquivos'];
        }

        return [null, null];
    }

    /** Ficha de movimentação (12m + total); null quando não há movimento nem contexto. */
    private function fichaMovimentacao(): ?HtmlString
    {
        $m12 = $this->contexto['mov_12m'] ?? null;
        $mt = $this->contexto['mov_total'] ?? null;

        $linhas = [];
        if (is_array($m12) && (int) ($m12['qtd'] ?? 0) > 0) {
            $linhas['Últimos 12 meses'] = $m12['qtd'].' nota(s) · '.Blocos::brl((float) $m12['valor']);
        }
        if (is_array($mt) && (int) ($mt['qtd'] ?? 0) > 0) {
            $linhas['Total histórico'] = $mt['qtd'].' nota(s) · '.Blocos::brl((float) $mt['valor']);
        }

        return $linhas === [] ? null : Blocos::ficha($linhas, 'Movimentação com esta contraparte');
    }
}
