<?php

namespace App\Support\Pdf;

/**
 * Texto bruto de um PDF, o suficiente para casar um PADRÃO conhecido — não um extrator de conteúdo.
 *
 * Existe por causa da certidão de inteiro teor do ONR: o corpo do documento é imagem escaneada, mas
 * a camada de texto carrega o link do validador de assinatura
 * (`assinador-web.onr.org.br/docs/XXXXX-XXXXX-XXXXX-XXXXX`) — o único dado estruturado que sai do
 * PDF sem OCR, e a prova de que a certidão é autêntica.
 *
 * 🔴 Por que não uma biblioteca: medido no PDF real de 2026-08-13 (1,06 MB, `P26080508027D`) — 50
 * streams, 40 deles `FlateDecode` e o link legível dentro deles depois de um `gzuncompress`. Os 10
 * que não inflam são as imagens das páginas, que não interessam. Trazer um parser de PDF inteiro
 * para achar uma URL seria dependência nova em produção para um `preg_match`.
 *
 * ⚠️ **Não serve para ler o TEOR do documento.** Não decodifica operadores de texto, não junta
 * `Tj`/`TJ` com kerning, não trata `ASCIIHexDecode`/`LZWDecode`. Uma frase quebrada em vários
 * operadores sai quebrada. Serve para casar identificador contíguo, que é o caso do validador.
 */
class TextoPdf
{
    /** Streams a inflar por chamada. Teto de sanidade: PDF com milhares de objetos não trava o worker. */
    private const MAX_STREAMS = 400;

    /**
     * Concatena o que der para ler do PDF: o conteúdo cru mais os streams inflados.
     *
     * O cru entra porque nem tudo é comprimido — anotações de link e metadados aparecem em claro em
     * muitos geradores, e nesse caso nem é preciso inflar nada.
     */
    public static function de(string $bytes): string
    {
        if ($bytes === '') {
            return '';
        }

        $partes = [$bytes];

        if (preg_match_all('~stream\r?\n(.*?)endstream~s', $bytes, $m) > 0) {
            foreach (array_slice($m[1], 0, self::MAX_STREAMS) as $stream) {
                $texto = self::inflar(trim($stream, "\r\n"));

                if ($texto !== null) {
                    $partes[] = $texto;
                }
            }
        }

        return implode("\n", $partes);
    }

    /**
     * `gzuncompress` no stream, ou null quando ele não é `FlateDecode` (imagem JPEG, fonte
     * embutida, stream já em claro).
     *
     * O `@` é deliberado: stream não-inflável é o caso NORMAL — num PDF escaneado a maioria são as
     * imagens das páginas. Deixar o warning subir encheria o log de produção com ruído previsível a
     * cada certidão entregue.
     */
    private static function inflar(string $stream): ?string
    {
        if ($stream === '') {
            return null;
        }

        $texto = @gzuncompress($stream);

        return is_string($texto) && $texto !== '' ? $texto : null;
    }
}
