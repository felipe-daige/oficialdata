<?php

namespace App\Support\Mail;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * O KIT: os comprovantes arquivados de uma consulta, empacotados num ZIP e anexados ao e-mail.
 *
 * 🔴 Fonte única dos DOIS caminhos de entrega, porque eles prometem a mesma coisa ao mesmo cliente:
 * a {@see \App\Notifications\ConsultaConcluidaNotification} (lote que fecha na hora) e a
 * {@see \App\Notifications\ConsultaPendenteResolvida} (o que a origem só entregou horas depois).
 * Enquanto o ZIP morava só na primeira, a entrega diferida do lote 573 (2026-09-04) saiu sem
 * documento nenhum — um e-mail dizendo "resultado disponível" sobre um PDF que já estava no disco.
 *
 * 🔴 UM ZIP, nunca N anexos: um kit de 11 fontes viraria 11 arquivos soltos para arquivar à mão.
 *
 * 🔴 **Mas documento ÚNICO vai solto, no formato dele.** Compactar um PDF sozinho não junta coisa
 * alguma — só obriga o cliente a descompactar para chegar a um arquivo, e ZIP é o anexo que
 * cliente de e-mail corporativo mais bloqueia. Não é caso de borda: 117 dos 143 kits com
 * documento tinham UM só (82%, medido em 2026-09-04). O ZIP passa a existir onde ele resolve
 * algo, que é de dois documentos para cima.
 *
 * Best-effort em cada etapa: documento sumido é pulado, pacote acima do teto é descartado e o
 * e-mail sai só com o link. Anexo é conveniência — nunca pode derrubar o aviso.
 */
class KitDocumentos
{
    /** Teto do ZIP. Acima disso o e-mail sai só com o link (SMTP recusa/atrasa anexo grande). */
    public const ANEXO_MAX_BYTES = 15 * 1024 * 1024;

    /** Teto de documentos no kit. Lote de varredura em massa não vira anexo de 300 arquivos. */
    public const MAX_DOCUMENTOS = 40;

    /**
     * Anexa o ZIP dos `$paths` (caminhos no disco `local`) ao e-mail.
     *
     * `$fontes` (path => chave da fonte) faz o documento de cartório sair pela cópia sem o requerente
     * ({@see \App\Services\Consultas\Cartorio\DocumentoSemRequerente}). Se a cópia falhar, o documento
     * fica fora do e-mail; o link para a consulta continua no corpo.
     *
     * @param  list<string>  $paths
     * @param  array<string, string>  $fontes
     * @return array{0:bool,1:int} [anexou, quantos documentos entraram]
     */
    public static function anexar(MailMessage $mail, array $paths, string $nomeZip, ?int $loteId = null, array $fontes = []): array
    {
        $copias = [];

        try {
            $disk = Storage::disk('local');
            $arquivos = [];

            foreach ($paths as $path) {
                $path = trim((string) $path);

                if ($path === '' || isset($arquivos[$path]) || ! $disk->exists($path)) {
                    continue;
                }

                $fonte = $fontes[$path] ?? null;
                if ($fonte !== null && \App\Services\Consultas\Cartorio\DocumentoSemRequerente::aceitaFonte($fonte)) {
                    $copia = app(\App\Services\Consultas\Cartorio\DocumentoSemRequerente::class)->paraEntrega($disk->path($path), $fonte);
                    if ($copia === null) {
                        continue;
                    }
                    $copias[$path] = $copia;
                }

                $arquivos[$path] = basename($path);

                if (count($arquivos) >= self::MAX_DOCUMENTOS) {
                    break;
                }
            }

            if ($arquivos === []) {
                return [false, 0];
            }

            // Documento único: vai como ele é. `array_key_first` é o path no disco; o valor é o
            // nome que o cliente vê.
            if (count($arquivos) === 1) {
                $path = (string) array_key_first($arquivos);
                $conteudo = isset($copias[$path]) ? (string) file_get_contents($copias[$path]) : (string) $disk->get($path);

                if (strlen($conteudo) > self::ANEXO_MAX_BYTES) {
                    Log::info('Documento fora do teto de anexo', [
                        'lote' => $loteId, 'bytes' => strlen($conteudo), 'teto' => self::ANEXO_MAX_BYTES,
                    ]);

                    return [false, 0];
                }

                $mail->attachData($conteudo, $arquivos[$path], ['mime' => self::mimeDe($path)]);

                return [true, 1];
            }

            $zip = self::montarZip($arquivos, $disk, $copias);

            if ($zip === null) {
                return [false, 0];
            }

            if (strlen($zip) > self::ANEXO_MAX_BYTES) {
                Log::info('Kit de documentos fora do teto de anexo', [
                    'lote' => $loteId, 'bytes' => strlen($zip), 'teto' => self::ANEXO_MAX_BYTES,
                ]);

                return [false, 0];
            }

            $mail->attachData($zip, $nomeZip, ['mime' => 'application/zip']);

            return [true, count($arquivos)];
        } catch (\Throwable $e) {
            Log::warning('Falha ao montar o kit de documentos', [
                'lote' => $loteId, 'erro' => $e->getMessage(),
            ]);

            return [false, 0];
        } finally {
            foreach ($copias as $copia) {
                @unlink($copia);
            }
        }
    }

    /**
     * O ZIP em bytes. `ZipArchive` só trabalha em arquivo de verdade, então o pacote se monta num
     * temporário e é lido de volta — o disco local pode ser remoto, e `getRealPath()` nem sempre
     * existe.
     *
     * @param  array<string,string>  $arquivos  path no disco → nome dentro do ZIP
     */
    private static function montarZip(array $arquivos, \Illuminate\Contracts\Filesystem\Filesystem $disk, array $copias = []): ?string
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

                $zip->addFromString($nomeFinal, isset($copias[$path]) ? (string) file_get_contents($copias[$path]) : (string) $disk->get($path));
            }

            $zip->close();

            $bytes = @file_get_contents($temporario);

            return $bytes === false ? null : $bytes;
        } finally {
            @unlink($temporario);
        }
    }

    /**
     * MIME do documento solto.
     *
     * ⚠️ Pela EXTENSÃO, não por sniffing: o arquivo já foi arquivado por nós com o nome que a
     * fonte prometeu, e adivinhar o tipo do conteúdo faria um espelho de tela HTML chegar
     * anunciado como PDF — que o cliente de e-mail abre em branco. Quase tudo é PDF (394 de 399
     * comprovantes medidos); os poucos HTML são espelho de tela que a origem não entrega em PDF.
     */
    private static function mimeDe(string $path): string
    {
        return match (strtolower((string) pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'html', 'htm' => 'text/html',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'xml' => 'application/xml',
            'txt' => 'text/plain',
            default => 'application/octet-stream',
        };
    }

    /** O nome do ZIP que o cliente vê na caixa de entrada — igual nos dois avisos. */
    public static function nomeDoZip(int $loteId): string
    {
        return 'Consulta OficialData - lote '.$loteId.'.zip';
    }
}
