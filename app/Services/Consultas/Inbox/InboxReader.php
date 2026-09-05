<?php

namespace App\Services\Consultas\Inbox;

/**
 * Leitor da caixa de sistema (trilha 2 etapas por e-mail). Abstrai o transporte (IMAP) da lógica
 * de ingestão. O adaptador concreto usa `webklex/php-imap` (sockets puros, não a ext-imap
 * deprecada) — enquanto a lib/creds não existirem, `disponivel()` devolve false e a ingestão é
 * no-op (feature gated).
 */
interface InboxReader
{
    /** True quando o transporte está configurado E disponível (creds + extensão/lib presentes). */
    public function disponivel(): bool;

    /**
     * Lê e-mails NÃO PROCESSADOS da caixa. O reader NÃO decide o que fazer — só entrega os DTOs.
     * A marcação de "lido"/processado é feita por `marcarProcessado` após a ingestão (idempotência).
     *
     * @return iterable<EmailRecebido>
     */
    public function naoLidos(int $limite = 50): iterable;

    /** Marca o e-mail como processado na caixa (flag \Seen / move de pasta), pós-ingestão. */
    public function marcarProcessado(string $messageId): void;
}
