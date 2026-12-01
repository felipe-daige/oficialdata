<?php

namespace App\Support\Whatsapp;

/**
 * O que uma notificação quer mandar pelo WhatsApp — montado no `toWhatsapp()` dela.
 *
 * Só escalares: vai serializado no payload do {@see \App\Jobs\EnviarAvisoWhatsappJob}.
 *
 * `chave` é a identidade do AVISO, não da mensagem: duas entregas da mesma certidão (retry da
 * notificação, reenvio manual) têm a mesma chave e só a primeira sai.
 */
final class AvisoWhatsapp
{
    public function __construct(
        public readonly string $chave,
        public readonly string $texto,
        public readonly ?string $arquivoPath = null, // disco `local`; só PDF vira anexo
        public readonly ?string $nomeArquivo = null,
        // Tipo de {@see ImagemAviso}: sai como imagem com legenda quando não há PDF que caiba.
        public readonly ?string $imagem = null,
        // Chave da fonte do PDF: documento de cartório sai pela cópia sem o requerente.
        public readonly ?string $fonteArquivo = null,
    ) {}
}
