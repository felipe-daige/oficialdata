<?php

namespace App\Support\Whatsapp;

/**
 * Lê o `message` bruto da Evolution (mesmo shape no webhook e no backfill de histórico
 * `/chat/findMessages`) — fonte única pra não duplicar entre `WhatsappWebhookController` e o
 * comando de importação.
 */
final class ExtratorMensagem
{
    public static function tipo(array $message): string
    {
        return match (true) {
            isset($message['conversation']) => 'text',
            isset($message['extendedTextMessage']) => 'text',
            isset($message['imageMessage']) => 'image',
            isset($message['audioMessage']) => 'audio',
            isset($message['videoMessage']) => 'video',
            isset($message['documentMessage']) => 'document',
            isset($message['stickerMessage']) => 'sticker',
            isset($message['locationMessage']) => 'location',
            isset($message['interactiveMessage']) => 'interactive',
            default => 'other',
        };
    }

    public static function texto(array $message): ?string
    {
        return $message['conversation']
            ?? $message['extendedTextMessage']['text']
            ?? $message['imageMessage']['caption']
            ?? $message['videoMessage']['caption']
            ?? $message['documentMessage']['caption']
            ?? $message['interactiveMessage']['body']['text']
            ?? null;
    }

    /** Chave do `message` que carrega o anexo, por tipo. Texto e localização não têm. */
    private const CHAVES_MIDIA = [
        'image' => 'imageMessage',
        'audio' => 'audioMessage',
        'video' => 'videoMessage',
        'document' => 'documentMessage',
        'sticker' => 'stickerMessage',
    ];

    /** Extensão de repouso por tipo, pro caso do WhatsApp não mandar `fileName` (áudio nunca manda). */
    private const EXTENSAO_PADRAO = [
        'image' => 'jpg',
        'audio' => 'ogg',
        'video' => 'mp4',
        'document' => 'bin',
        'sticker' => 'webp',
    ];

    /**
     * Metadados do anexo, lidos do MESMO `message` bruto — nada de coluna nova no banco: o
     * `payload` jsonb da mensagem já guarda tudo isto, e o binário em si nunca é nosso (ver
     * `WhatsappController::midia()`, que faz proxy em streaming sem tocar no disco).
     *
     * `miniatura` é o achado que paga a feature: o WhatsApp embute um `jpegThumbnail` de poucos
     * kB dentro do próprio `imageMessage`/`videoMessage`/`documentMessage`, então a bolha mostra
     * preview com ZERO ida à Evolution — abrir uma conversa com 26 áudios e 3 PDFs não baixa nada.
     *
     * @return array{tipo: string, nome: string, mime: ?string, tamanho: ?int, duracao: ?int, miniatura: ?string}|null
     */
    public static function midia(array $message): ?array
    {
        $tipo = self::tipo($message);
        $chave = self::CHAVES_MIDIA[$tipo] ?? null;

        if ($chave === null || ! is_array($message[$chave] ?? null)) {
            return null;
        }

        $bloco = $message[$chave];
        $nome = trim((string) ($bloco['fileName'] ?? ''));

        return [
            'tipo' => $tipo,
            'nome' => $nome !== '' ? $nome : $tipo.'.'.self::EXTENSAO_PADRAO[$tipo],
            'mime' => self::textoOuNulo($bloco['mimetype'] ?? null),
            'tamanho' => self::inteiroOuNulo($bloco['fileLength'] ?? null),
            'duracao' => self::inteiroOuNulo($bloco['seconds'] ?? null),
            'miniatura' => self::miniatura($bloco['jpegThumbnail'] ?? null),
        ];
    }

    /**
     * `fileLength` chega em duas formas: string no webhook e objeto `{low, high, unsigned}` no
     * `/chat/findMessages` (é um Long do protobuf serializado). `high` só importaria acima de
     * 4 GB, que o WhatsApp não transporta — ler o `low` basta e evita aritmética de 64 bits.
     */
    private static function inteiroOuNulo(mixed $valor): ?int
    {
        if (is_array($valor)) {
            $valor = $valor['low'] ?? null;
        }

        return is_numeric($valor) ? (int) $valor : null;
    }

    /**
     * A miniatura vem base64 na maioria dos payloads e em bytes crus em alguns — reencodar o que
     * já é base64 produziria uma imagem quebrada, então o teste é se o texto SOBREVIVE ao
     * decode/encode. `strict` é o que separa os dois: base64 decodificado com lixo devolve `false`.
     */
    private static function miniatura(mixed $valor): ?string
    {
        if (! is_string($valor) || $valor === '') {
            return null;
        }

        $cru = base64_decode($valor, true);
        $base64 = ($cru !== false && base64_encode($cru) === $valor) ? $valor : base64_encode($valor);

        return 'data:image/jpeg;base64,'.$base64;
    }

    private static function textoOuNulo(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }
}
