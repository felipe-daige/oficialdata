<?php

namespace App\Notifications;

use App\Models\ConsultaLote;
use App\Support\Mail\Blocos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Desfecho da Pesquisa Prévia que passou da espera de tela — nos dois sentidos: chegou, ou venceu
 * sem chegar e o valor voltou.
 *
 * O e-mail existe porque a tela de processamento já foi embora. Quem esperou 3 minutos, viu o card
 * dizer "acompanhando" e fechou o navegador não tem outro jeito de saber que o resultado saiu — e
 * cliente sem notícia repete o pedido, que aqui significa **outro emolumento**.
 *
 * Por isso a linha "não peça de novo" é obrigatória nos dois casos: no sucesso porque já está
 * pronto, e na devolução porque o valor voltou e refazer é decisão consciente, não reflexo.
 *
 * 🔴 O e-mail CARREGA O DESFECHO, não só o aviso de que ele existe. Dizer "o resultado chegou,
 * clique para ver" obriga a abrir o sistema para descobrir a única coisa que importa — se achou
 * imóvel ou não. O `$bloco` (desfecho já normalizado pela fonte) dá o número de imóveis, o alcance
 * da busca e o caminho do comprovante, que vai ANEXO. Só escalares/arrays: o payload é serializado
 * na fila.
 *
 * O e-mail diz POR ONDE o pedido entrou (`$origem` do lote): API ou consulta na plataforma. Quem
 * integra casa o aviso com o próprio sistema pelo protocolo da API, que é o id do lote; quem usa a
 * tela não tem protocolo de API. Até 2026-10-08 os dois recebiam o mesmo texto (lote 889).
 */
class PesquisaPreviaProntaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Mesmo teto do aviso de certidão: acima disso o SMTP recusa/atrasa e o e-mail sai só com link. */
    private const ANEXO_MAX_BYTES = 15 * 1024 * 1024;

    public function __construct(
        public ?string $protocolo,
        public ?string $documento,
        public ?string $uf,
        public ?int $loteId,
        public bool $pronta,
        public array $bloco = [], // desfecho normalizado: ocorrencia, imoveis, cobertura, comprovante_arquivo
        public ?string $origem = null, // `consulta_lotes.origem`; null em aviso enfileirado antes do campo
    ) {}

    private function viaApi(): bool
    {
        return $this->origem === ConsultaLote::ORIGEM_API;
    }

    /** Por onde o pedido entrou — e, na API, o protocolo que o integrador acompanha. */
    private function canal(): array
    {
        return $this->viaApi()
            ? ['Pedido feito por' => 'API', 'Protocolo da API' => $this->loteId !== null ? (string) $this->loteId : null]
            : ['Pedido feito por' => 'Consulta na plataforma'];
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->pronta ? $this->mailPronta() : $this->mailDevolvida();
    }

    private function mailPronta(): MailMessage
    {
        $achou = ($this->bloco['ocorrencia'] ?? false) === true;
        $imoveis = (int) ($this->bloco['total_registros'] ?? count((array) ($this->bloco['imoveis'] ?? [])));
        $provisorio = ($this->bloco['provisorio'] ?? false) === true;

        $mail = Blocos::comEtiqueta(
            new MailMessage,
            $achou ? 'Imóveis encontrados' : 'Resultado disponível',
            $achou ? Blocos::NAVY : Blocos::VERDE,
        );

        $anexou = $this->anexarComprovante($mail);

        $assunto = $this->viaApi() ? 'Busca de imóveis pela API' : 'Busca de imóveis';

        $mail->subject($achou
                ? $assunto.' · '.$imoveis.' '.($imoveis === 1 ? 'imóvel encontrado' : 'imóveis encontrados')
                : $assunto.' · nada consta')
            ->greeting('O ONR respondeu.')
            ->line($this->viaApi()
                ? 'A varredura dos cartórios de registro de imóveis levou mais que o normal. O resultado '
                    .'chegou e já está disponível no protocolo '.$this->loteId.' da API.'
                : 'A varredura dos cartórios de registro de imóveis levou mais que o normal, então '
                    .'a tela de processamento não pôde esperar. O resultado chegou e já está na sua consulta.');

        // O desfecho é a mensagem do e-mail: fora do corpo do texto, em cartão.
        $mail->line(Blocos::hero(
            $achou ? (string) $imoveis : 'Nada consta',
            $achou ? ($imoveis === 1 ? 'Imóvel encontrado' : 'Imóveis encontrados') : 'Resultado da busca',
            $this->leituraDoDesfecho($achou, $provisorio),
            $achou ? Blocos::NAVY : Blocos::VERDE,
        ));

        $mail->line(Blocos::ficha(array_filter([
            ...$this->canal(),
            'Documento pesquisado' => $this->bloco['pesquisado_documento'] ?? $this->documento,
            'Nome no cadastro do ONR' => $this->bloco['pesquisado_nome'] ?? null,
            'Estado' => $this->bloco['uf'] ?? $this->uf,
            'Protocolo no ONR' => $this->protocolo,
            'Data da pesquisa' => $this->bloco['data_pesquisa'] ?? null,
        ]), 'Pesquisa Prévia'));

        // 🔴 O ALCANCE É O QUE DÁ VALOR AO "NADA CONSTA". Sem ele, uma busca negativa é a nossa
        // palavra; com ele, é uma ausência auditável contra o relatório do ONR.
        $cobertura = $this->fichaCobertura();
        if ($cobertura !== null) {
            $mail->line($cobertura);
        }

        // Os imóveis achados, se couberem: quem recebe quer saber ONDE penhorar, não só quantos.
        $lista = $this->fichaImoveis();
        if ($lista !== null) {
            $mail->line($lista);
        }

        // 🔴 INDÍCIO, nunca CONFIRMADO — o mesmo carimbo que o card e o comprovante levam. A prévia
        // diz que o documento APARECE na matrícula, não a que título. Omitir isto num e-mail que
        // anuncia "3 imóveis encontrados" vende titularidade que a fonte não afirma.
        if ($achou) {
            $mail->line(Blocos::aviso(
                'Isto é um indício, não prova de propriedade',
                'A Pesquisa Prévia informa que o documento aparece na matrícula — não a que título '
                .'(proprietário, credor, parte em ato). Quem confirma titularidade é a Pesquisa '
                .'Qualificada ou a certidão de inteiro teor da matrícula.',
                'atencao',
            ));
        }

        if ($provisorio) {
            $mail->line(Blocos::aviso(
                'Resultado ainda provisório na origem',
                'O ONR continua retentando cartórios que não responderam. O resultado pode mudar até '
                .'a busca fechar — reconfira na consulta antes de usar como conclusão.',
                'atencao',
            ));
        }

        if (($this->bloco['entregue_apos_devolucao'] ?? false) === true) {
            $mail->line('Este resultado chegou **depois do estorno**. Ele fica com você sem custo: o valor '
                .'devolvido continua no seu saldo.');
        }

        $mail->line('**Você não precisa pedir de novo** — este pedido já foi pago e concluído. Cada '
            .'nova busca é um emolumento novo de cartório.');

        if ($anexou) {
            $mail->line('O **comprovante da busca está anexo** e também fica no seu Meus Arquivos, '
                .'junto ao resultado da consulta.');
        }

        return $this->comLinkDoLote($mail);
    }

    private function mailDevolvida(): MailMessage
    {
        $mail = Blocos::comEtiqueta(new MailMessage, 'Valor devolvido', Blocos::AMBAR);

        // Não culpa o ONR: no lote 889 ele respondeu, e quem não trouxe o resultado a tempo fomos nós.
        $mail->subject($this->viaApi()
                ? 'A busca de imóveis pela API não foi entregue — o valor voltou'
                : 'A busca de imóveis do titular não foi entregue — o valor voltou')
            ->greeting('O resultado não chegou a tempo.')
            ->line('O pedido foi protocolado e pago no ONR, mas o resultado não foi entregue '
                .'dentro do prazo. **O valor já voltou integralmente para o seu saldo** — você não '
                .'precisa pedir estorno nem falar com o suporte.')
            ->line(Blocos::ficha(array_filter([
                ...$this->canal(),
                'Documento pesquisado' => $this->documento,
                'Estado' => $this->uf,
                'Protocolo no ONR' => $this->protocolo,
            ]), 'Pesquisa Prévia'))
            ->line('O pedido continua registrado do nosso lado. Se o ONR responder depois, o '
                .'resultado aparece na consulta sem custo novo.');

        return $this->comLinkDoLote($mail);
    }

    /** Uma linha dizendo o que o desfecho significa — o número sozinho não é leitura. */
    private function leituraDoDesfecho(bool $achou, bool $provisorio): string
    {
        if ($provisorio) {
            return 'Resultado provisório: a origem ainda está retentando cartórios.';
        }

        return $achou
            ? 'O documento aparece na matrícula destes imóveis — indício, não prova de propriedade.'
            : 'Nenhum imóvel encontrado nos cartórios varridos.';
    }

    /** O alcance da busca — o que separa "não tem imóvel" de "procuramos em N cartórios". */
    private function fichaCobertura(): ?\Illuminate\Support\HtmlString
    {
        $c = (array) ($this->bloco['cobertura'] ?? []);
        if ($c === []) {
            return null;
        }

        $linhas = array_filter([
            'Cartórios pesquisados' => ($c['cartorios_consultados'] ?? null) !== null
                ? (string) $c['cartorios_consultados'] : null,
            'Cidades pesquisadas' => ($c['cidades_consultadas'] ?? null) !== null
                ? (string) $c['cidades_consultadas'] : null,
            'Cartórios indisponíveis' => ($c['indisponiveis'] ?? 0) > 0 ? (string) $c['indisponiveis'] : null,
            'Acervo incompleto' => ($c['acervo_incompleto'] ?? 0) > 0 ? (string) $c['acervo_incompleto'] : null,
            'Leitura parcial' => ($c['leitura_parcial'] ?? false) ? 'Sim — a origem tem mais registros que o lido' : null,
            // A procedência do número vai junto: é da origem ou é nosso? Auditoria, não detalhe.
            'Números conferidos com o ONR' => ($c['numeros_da_origem'] ?? false) ? 'Sim' : null,
        ]);

        return $linhas === [] ? null : Blocos::ficha($linhas, 'Alcance da busca');
    }

    /** Os imóveis achados. Teto de 10: e-mail não é relatório, o PDF anexo tem a lista inteira. */
    private function fichaImoveis(): ?\Illuminate\Support\HtmlString
    {
        $imoveis = array_values((array) ($this->bloco['imoveis'] ?? []));
        if ($imoveis === []) {
            return null;
        }

        $mostrar = array_slice($imoveis, 0, 10);
        $linhas = [];

        foreach ($mostrar as $i => $imovel) {
            $imovel = (array) $imovel;
            $matricula = trim((string) ($imovel['matricula'] ?? '')) ?: 'sem número';
            $cartorio = trim((string) ($imovel['cartorio'] ?? ''));
            $uf = trim((string) ($imovel['uf'] ?? ''));

            $valor = trim($cartorio.($uf !== '' ? ' · '.$uf : ''));
            if (($imovel['acervo_incompleto'] ?? false) === true) {
                $valor .= ' (acervo incompleto)';
            }

            $linhas['Matrícula '.$matricula] = $valor !== '' ? $valor : '—';
        }

        if (count($imoveis) > count($mostrar)) {
            $linhas['E mais'] = (count($imoveis) - count($mostrar)).' imóvel(is) — lista completa no comprovante';
        }

        return Blocos::ficha($linhas, 'Imóveis encontrados');
    }

    /**
     * Anexa o comprovante da busca. Best-effort: arquivo sumido, disco fora ou PDF acima do teto
     * devolvem `false` e o e-mail sai só com o link — nunca falha o envio.
     */
    private function anexarComprovante(MailMessage $mail): bool
    {
        $path = trim((string) ($this->bloco['comprovante_arquivo'] ?? ''));
        if ($path === '' || mb_strtolower((string) pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf') {
            return false;
        }

        try {
            $disk = Storage::disk('local');
            if (! $disk->exists($path)) {
                return false;
            }

            $bytes = (int) $disk->size($path);
            if ($bytes <= 0 || $bytes > self::ANEXO_MAX_BYTES) {
                Log::info('Pesquisa Prévia: comprovante fora do teto de anexo', [
                    'bytes' => $bytes, 'teto' => self::ANEXO_MAX_BYTES,
                ]);

                return false;
            }

            $mail->attach(
                Attachment::fromStorageDisk('local', $path)->as($this->nomeAnexo())->withMime('application/pdf')
            );

            return true;
        } catch (\Throwable $e) {
            Log::warning('Falha ao anexar comprovante da Pesquisa Prévia', [
                'arquivo' => $path, 'erro' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /** Nome que o cliente arquiva — o do disco carrega o ULID, que não diz nada a quem recebe. */
    private function nomeAnexo(): string
    {
        $doc = trim((string) ($this->bloco['pesquisado_documento'] ?? $this->documento ?? ''));
        $base = 'Busca de imóveis (ONR)'.($doc !== '' ? ' - '.$doc : '');

        return trim((string) preg_replace('#[/\\\\:*?"<>|]+#', '-', $base)).'.pdf';
    }

    private function comLinkDoLote(MailMessage $mail): MailMessage
    {
        if ($this->loteId !== null) {
            $mail->action('Ver consulta', route('app.consulta.lote.show', $this->loteId));
        }

        return $mail;
    }
}
