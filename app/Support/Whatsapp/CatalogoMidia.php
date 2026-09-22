<?php

namespace App\Support\Whatsapp;

use Illuminate\Http\UploadedFile;

/**
 * Traduz um arquivo anexado pelo agente no `tipo` de bolha que gravamos e no `mediatype` que a
 * Evolution entende — um lugar só, porque os dois vocabulários coincidem hoje e é fácil deixarem
 * de coincidir sem ninguém notar.
 *
 * O `tipo` aqui é o MESMO conjunto que {@see ExtratorMensagem::tipo()} devolve para mensagem
 * recebida: a bolha enviada e a recebida são renderizadas pelo mesmo código, então divergir aqui
 * quebraria só um dos lados.
 */
final class CatalogoMidia
{
    /**
     * Áudio é decidido pelo MIME, não pela extensão: o agente pode anexar `.oga`, `.opus`, `.m4a`
     * ou `.mp3`, e todos precisam sair pela bolha de voz.
     */
    public static function tipoDe(UploadedFile $arquivo): string
    {
        $mime = strtolower((string) ($arquivo->getMimeType() ?: ''));

        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'audio/') => 'audio',
            str_starts_with($mime, 'video/') => 'video',
            default => 'document',
        };
    }

    /**
     * `mediatype` do `POST /message/sendMedia`. Áudio não aparece aqui de propósito — ele tem
     * endpoint próprio ({@see \App\Services\Whatsapp\EvolutionWhatsappService::enviarAudio()}),
     * e mandá-lo por `sendMedia` produziria um anexo de clipe em vez de bolha de voz.
     */
    public static function mediatypeDe(string $tipo): string
    {
        return match ($tipo) {
            'image' => 'image',
            'video' => 'video',
            default => 'document',
        };
    }
}
