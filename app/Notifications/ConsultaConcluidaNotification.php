<?php

namespace App\Notifications;

use App\Support\CertidaoBadge;
use App\Support\FonteSemVeredito;
use App\Support\Mail\Blocos;
use App\Support\NomeFonte;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * "Sua consulta está pronta" — a ENTREGA do lote síncrono, com o kit de documentos anexo.
 *
 * 🔴 Por que existe: o lote síncrono não mandava e-mail NENHUM. As fontes que acabam na hora
 * (CND Federal, CNDT, MPF, STJ, CEIS, CNEP, PGFN…) emitem um PDF cada — o lote 516 fechou com
 * ONZE — e todos ficavam só na tela. Quem rodou a consulta, fechou o navegador e precisou do
 * documento depois tinha de voltar ao sistema e baixar fonte por fonte. As assíncronas (certidão,
 * Pesquisa Prévia) já avisavam por e-mail; a consulta que entregou tudo na hora era a única sem
 * comprovante na caixa de entrada.
 *
 * 🔴 UM e-mail por LOTE, nunca um por fonte: um kit de 11 fontes viraria 11 e-mails no mesmo
 * minuto. Por isso o anexo é um ZIP — 11 anexos soltos são um estorvo para arquivar, e o ZIP
 * carrega o nome do lote.
 *
 * 🔴 NÃO substitui os avisos das assíncronas. Fonte de duas etapas fecha o lote em `EM_EMISSAO` e
 * entrega horas depois: aqui ela aparece como PENDENTE, e quem avisa que ficou pronta é a
 * `CertidaoProntaNotification`. Prometer o documento de quem ainda não emitiu seria mentir no
 * assunto do e-mail.
 *
 * Payload só com escalares/arrays — a notificação é serializada na fila.
 */
class ConsultaConcluidaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Teto do ZIP. Acima disso o e-mail sai só com o link (SMTP recusa/atrasa anexo grande). */
    private const ANEXO_MAX_BYTES = 15 * 1024 * 1024;

    /** Teto de documentos no kit. Lote de varredura em massa não vira anexo de 300 arquivos. */
    private const MAX_DOCUMENTOS = 40;

    /**
     * Teto de fichas no corpo.
     *
     * 🔴 O Gmail CORTA a mensagem em ~102 KB e esconde o resto atrás de "ver mensagem completa" —
     * junto com o botão e o rodapé. O lote 516 tem 15 alvos e rendeu 154 KB: o e-mail chegaria
     * truncado ao vivo. Acima do teto o corpo vira resumo e o detalhe fica na consulta (e no kit).
     */
    private const MAX_ALVOS_DETALHADOS = 6;

    /**
     * @param  list<array{nome: string, documento: ?string, fontes: list<array{chave: string, status: ?string, arquivo: ?string}>}>  $alvos
     */
    public function __construct(
        public int $loteId,
        public array $alvos = [],
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$total, $irregulares, $pendentes, $comVeredito] = $this->contagem();
        $limpo = $irregulares === 0;

        // 🔴 Sem NENHUMA fonte de veredito, não há o que declarar limpo. Um lote só de fontes de
        // dado (ficha investigativa, veículos, marcas) anunciando **"Nada consta"** afirmaria uma
        // regularidade que fonte nenhuma ali certifica — o mesmo erro do "Apontamentos
        // encontrados", só que na direção oposta.
        $semVeredito = $comVeredito === 0;

        $mail = Blocos::comEtiqueta(
            new MailMessage,
            $limpo ? 'Consulta concluída' : 'Apontamentos encontrados',
            $limpo ? Blocos::VERDE : Blocos::NAVY,
        );

        [$anexou, $documentos] = $this->anexarKit($mail);

        $mail->subject($this->assunto($irregulares, $semVeredito))
            ->greeting('A consulta terminou.')
            ->line($this->aberturaTexto($total, $anexou, $documentos));

        // O veredito é a mensagem do e-mail: fora do corpo do texto, em cartão.
        $consultadas = $total.' '.($total === 1 ? 'fonte consultada' : 'fontes consultadas');

        if ($semVeredito) {
            $mail->line(Blocos::hero(
                (string) $total,
                $total === 1 ? 'Fonte consultada' : 'Fontes consultadas',
                'Consulta de dados: o que a origem respondeu está abaixo'
                    .($anexou ? ', e o documento de cada uma vai no anexo.' : '.'),
                Blocos::NAVY,
            ));
        } else {
            $mail->line(Blocos::hero(
                $limpo ? 'Nada consta' : (string) $irregulares,
                $limpo ? 'Resultado da consulta' : ($irregulares === 1 ? 'Fonte com apontamento' : 'Fontes com apontamento'),
                $limpo
                    ? ($comVeredito === 1
                        ? 'A fonte consultada não apontou irregularidade.'
                        : 'Nenhuma das '.$comVeredito.' fontes de regularidade apontou irregularidade.')
                    : 'De '.$consultadas.'. Veja abaixo quais, e confira o documento de cada uma.',
                $limpo ? Blocos::VERDE : Blocos::VERMELHO,
            ));
        }

        foreach (array_slice($this->alvos, 0, self::MAX_ALVOS_DETALHADOS) as $alvo) {
            $ficha = $this->fichaDoAlvo((array) $alvo);
            if ($ficha !== null) {
                $mail->line($ficha);
            }
        }

        $ocultos = count($this->alvos) - self::MAX_ALVOS_DETALHADOS;
        if ($ocultos > 0) {
            $mail->line(Blocos::destaque(
                'E mais <strong>'.$ocultos.'</strong> '.($ocultos === 1 ? 'alvo consultado' : 'alvos consultados')
                .' neste lote. O resultado de todos está na consulta'
                .($documentos > 0 ? ', e os documentos vão no anexo.' : '.')
            ));
        }

        // 🔴 O QUE AINDA NÃO CHEGOU precisa estar dito. Sem esta linha, o cliente lê "consulta
        // concluída" com 9 documentos anexos e conclui que o kit está completo — quando a certidão
        // que ele mais queria ainda está sendo emitida pelo tribunal.
        if ($pendentes > 0) {
            $mail->line(Blocos::aviso(
                $pendentes === 1 ? '1 fonte ainda está sendo emitida' : $pendentes.' fontes ainda estão sendo emitidas',
                'Certidões de duas etapas (tribunal e cartório) levam horas para sair. Você recebe um '
                .'e-mail com cada documento assim que o órgão emitir — não é preciso pedir de novo.',
                'atencao',
            ));
        }

        $mail->action('Ver a consulta completa', url(route('app.consulta.lote.show', $this->loteId, false)));

        $mail->line($anexou
            ? 'Os documentos também ficam no seu **Meus Arquivos**, junto ao resultado da consulta.'
            : 'Os documentos ficam no seu **Meus Arquivos**, junto ao resultado da consulta.')
            // A rota canônica: `/app/configuracoes` responde 301 e um redirect no e-mail é um salto a mais
            // (e alguns clientes de e-mail nem seguem).
            ->line(Blocos::preferenciasResumo(url(route('app.configuracoes', [], false))))
            ->salutation('Aviso automático · OficialData');

        return $mail;
    }

    private function assunto(int $irregulares, bool $semVeredito): string
    {
        $alvo = count($this->alvos) === 1 ? ($this->alvos[0]['nome'] ?? null) : null;
        $sufixo = $alvo !== null && trim((string) $alvo) !== ''
            ? ' · '.$alvo
            : ' · '.count($this->alvos).' alvos';

        if ($semVeredito) {
            // "nada consta" no ASSUNTO é a afirmação mais lida do e-mail — e a que menos se pode
            // fazer sobre um lote onde nenhuma fonte certifica regularidade.
            return 'Consulta concluída'.$sufixo;
        }

        return ($irregulares > 0
            ? 'Consulta concluída · '.$irregulares.' '.($irregulares === 1 ? 'apontamento' : 'apontamentos')
            : 'Consulta concluída · nada consta').$sufixo;
    }

    private function aberturaTexto(int $total, bool $anexou, int $documentos): string
    {
        $base = 'Consultamos '.$total.' '.($total === 1 ? 'fonte oficial' : 'fontes oficiais').'. ';

        if (! $anexou) {
            return $base.'O resultado já está na sua conta.';
        }

        // 🔴 Kit truncado precisa DIZER que é parcial. Um ZIP com 40 de 162 documentos, anunciado
        // como "os documentos", faz o cliente arquivar o anexo e acreditar que tem tudo.
        $parcial = $documentos >= self::MAX_DOCUMENTOS;

        if ($parcial) {
            return $base.'Os **'.$documentos.' primeiros documentos** vão anexos a este e-mail, num '
                .'único arquivo ZIP; os demais estão no Meus Arquivos.';
        }

        return $base.($documentos === 1
            ? 'O **documento** vai anexo a este e-mail, num arquivo ZIP.'
            : 'Os **'.$documentos.' documentos** vão anexos a este e-mail, num único arquivo ZIP.');
    }

    /**
     * Totais que sustentam o assunto e o cartão.
     *
     * @return array{0:int,1:int,2:int,3:int} [fontes, irregulares, pendentes, com veredito]
     */
    private function contagem(): array
    {
        $total = 0;
        $irregulares = 0;
        $pendentes = 0;
        $comVeredito = 0;

        foreach ($this->alvos as $alvo) {
            foreach ((array) ($alvo['fontes'] ?? []) as $fonte) {
                $total++;
                $label = $this->badge((array) $fonte)['label'] ?? null;

                if ($label !== null) {
                    $comVeredito++;
                }
                if ($label === 'Irregular') {
                    $irregulares++;
                }
                if ($label === CertidaoBadge::STATUS_EM_ANDAMENTO) {
                    $pendentes++;
                }
            }
        }

        return [$total, $irregulares, $pendentes, $comVeredito];
    }

    /** "INDETERMINADO" e "Indeterminada" são a mesma palavra — repetir uma da outra não informa. */
    private function mesmaPalavra(string $a, string $b): bool
    {
        $normalizar = static fn (string $t) => mb_substr(
            preg_replace('/[^a-z]/', '', mb_strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $t) ?: $t)) ?? '',
            0, 8,
        );

        return $normalizar($a) !== '' && $normalizar($a) === $normalizar($b);
    }

    /**
     * O veredito da fonte — ou `null` quando ela não emite veredito nenhum.
     *
     * 🔴 `FonteSemVeredito` é a MESMA lista que a tela usa, e ela existe porque o `CertidaoBadge`
     * inverte o sinal nessas fontes: `status: "Positiva"` ali significa "encontrei", não "há
     * dívida". Sem esta guarda o e-mail anunciava **"Apontamentos encontrados"** e carimbava
     * *"Positiva (Irregular)"* sobre a ficha de contatos de um CPF — o achado que o cliente pagou
     * para receber, entregue como se fosse um problema dele.
     *
     * @param  array{chave?: string, status?: ?string}  $fonte
     * @return array{label: string, hex: string}|null
     */
    private function badge(array $fonte): ?array
    {
        if (FonteSemVeredito::inclui(trim((string) ($fonte['chave'] ?? '')))) {
            return null;
        }

        return CertidaoBadge::classificar($fonte['status'] ?? null);
    }

    /** Uma ficha por alvo: cada fonte com o desfecho que ela devolveu. */
    private function fichaDoAlvo(array $alvo): ?HtmlString
    {
        $fontes = (array) ($alvo['fontes'] ?? []);
        if ($fontes === []) {
            return null;
        }

        $linhas = [];
        foreach ($fontes as $fonte) {
            $fonte = (array) $fonte;
            $label = NomeFonte::de((string) ($fonte['chave'] ?? ''));
            $status = trim((string) ($fonte['status'] ?? ''));

            // O status cru é o que o órgão respondeu ("Negativa"); a leitura do badge é o que ele
            // SIGNIFICA ("Regular"). A leitura só entra quando ACRESCENTA: "Positiva (Irregular)"
            // desfaz a armadilha da palavra — certidão positiva é a RUIM, e quem lê rápido lê
            // "positiva" como boa notícia. "Negativa (Regular)" em 162 linhas é só ruído, e ruído
            // em toda linha faz o olho pular justamente a que importa.
            // Fonte sem veredito mostra o que a origem respondeu e nada mais: a leitura do badge
            // ali é a inversão que este e-mail já cometeu uma vez.
            $leitura = $this->badge($fonte)['label'] ?? null;

            if ($leitura === null) {
                $valor = FonteSemVeredito::leitura($status) ?? ($status !== '' ? $status : 'Consultada');
                $linhas[$label] = $valor;

                continue;
            }

            $valor = $status !== '' ? $status : $leitura;

            if ($leitura === 'Irregular' && ! $this->mesmaPalavra($valor, $leitura)) {
                $valor .= ' ('.$leitura.')';
            }

            $linhas[$label] = $valor;
        }

        $titulo = trim((string) ($alvo['nome'] ?? '')) ?: 'Alvo consultado';
        $documento = trim((string) ($alvo['documento'] ?? ''));

        return Blocos::ficha($linhas, $documento !== '' ? $titulo.' · '.$documento : $titulo);
    }

    /**
     * Empacota os comprovantes num ZIP e anexa. Best-effort em cada etapa: documento sumido é
     * pulado, ZIP acima do teto é descartado e o e-mail sai só com o link.
     *
     * @return array{0:bool,1:int} [anexou, quantos documentos]
     */
    private function anexarKit(MailMessage $mail): array
    {
        try {
            $disk = Storage::disk('local');
            $arquivos = [];

            foreach ($this->alvos as $alvo) {
                foreach ((array) ($alvo['fontes'] ?? []) as $fonte) {
                    $path = trim((string) (((array) $fonte)['arquivo'] ?? ''));
                    if ($path === '' || isset($arquivos[$path]) || ! $disk->exists($path)) {
                        continue;
                    }

                    $arquivos[$path] = basename($path);

                    if (count($arquivos) >= self::MAX_DOCUMENTOS) {
                        break 2;
                    }
                }
            }

            if ($arquivos === []) {
                return [false, 0];
            }

            $zip = $this->montarZip($arquivos, $disk);
            if ($zip === null) {
                return [false, 0];
            }

            if (strlen($zip) > self::ANEXO_MAX_BYTES) {
                Log::info('Consulta concluída: kit fora do teto de anexo', [
                    'lote' => $this->loteId, 'bytes' => strlen($zip), 'teto' => self::ANEXO_MAX_BYTES,
                ]);

                return [false, 0];
            }

            $mail->attachData($zip, 'Consulta OficialData - lote '.$this->loteId.'.zip', [
                'mime' => 'application/zip',
            ]);

            return [true, count($arquivos)];
        } catch (\Throwable $e) {
            Log::warning('Falha ao montar o kit da consulta concluída', [
                'lote' => $this->loteId, 'erro' => $e->getMessage(),
            ]);

            return [false, 0];
        }
    }

    /**
     * O ZIP em bytes. `ZipArchive` só trabalha em arquivo de verdade, então o pacote se monta num
     * temporário e é lido de volta — o disco local pode ser remoto, e `getRealPath()` nem sempre
     * existe.
     *
     * @param  array<string,string>  $arquivos  path no disco → nome dentro do ZIP
     */
    private function montarZip(array $arquivos, \Illuminate\Contracts\Filesystem\Filesystem $disk): ?string
    {
        $temporario = tempnam(sys_get_temp_dir(), 'kit_').'.zip';

        try {
            $zip = new \ZipArchive;
            if ($zip->open($temporario, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                return null;
            }

            $usados = [];
            foreach ($arquivos as $path => $nome) {
                // Dois alvos com a mesma fonte geram nomes iguais dentro do ZIP, e o segundo
                // sobrescreveria o primeiro em silêncio.
                $nomeFinal = $nome;
                for ($i = 2; isset($usados[$nomeFinal]); $i++) {
                    $nomeFinal = pathinfo($nome, PATHINFO_FILENAME).' ('.$i.').'.pathinfo($nome, PATHINFO_EXTENSION);
                }
                $usados[$nomeFinal] = true;

                $zip->addFromString($nomeFinal, (string) $disk->get($path));
            }

            $zip->close();

            $bytes = @file_get_contents($temporario);

            return $bytes === false ? null : $bytes;
        } finally {
            @unlink($temporario);
        }
    }
}
