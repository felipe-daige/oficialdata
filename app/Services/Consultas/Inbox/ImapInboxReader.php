<?php

namespace App\Services\Consultas\Inbox;

use Illuminate\Support\Facades\Log;
use Webklex\PHPIMAP\ClientManager;

/**
 * Adaptador IMAP do InboxReader (trilha 2 etapas por e-mail). Lê a caixa de sistema
 * (`CERTIDOES_IMAP_USER` — **`certidoes@`**, a MESMA de `ADVOCACIA_EMAIL_SOLICITANTE`, que é o
 * remetente informado ao tribunal; conferido no `.env` implantado em 2026-08-15) via
 * `webklex/php-imap` (sockets puros — NÃO usa a ext-imap deprecada).
 * docs/verticais/advocacia/certidoes.md.
 *
 * Não é `contato@`: essa é a caixa pública de contato/suporte, recebe mensagem de gente de
 * verdade, e apontar o depurador para ela faz a hipótese errada demorar a cair quando uma
 * certidão some. Quem recebe o PDF do tribunal é a caixa que pediu — `certidoes@`.
 *
 * Gated: `disponivel()` exige a lib presente E as creds no config. Sem isso, o comando
 * `certidoes:ler-inbox` é no-op e toda a lógica de ingestão segue testável pelo ingestor (que
 * recebe DTOs, não IMAP).
 */
class ImapInboxReader implements InboxReader
{
    private array $cfg;

    public function __construct()
    {
        $this->cfg = (array) config('consultas.inbox.imap', []);
    }

    public function disponivel(): bool
    {
        return class_exists(ClientManager::class)
            && filled($this->cfg['host'] ?? null)
            && filled($this->cfg['username'] ?? null)
            && filled($this->cfg['password'] ?? null);
    }

    public function naoLidos(int $limite = 50): iterable
    {
        if (! $this->disponivel()) {
            return [];
        }

        try {
            $client = (new ClientManager)->make([
                'host' => $this->cfg['host'],
                'port' => (int) ($this->cfg['port'] ?? 993),
                'encryption' => $this->cfg['encryption'] ?: false,
                'validate_cert' => true,
                'username' => $this->cfg['username'],
                'password' => $this->cfg['password'],
                'protocol' => 'imap',
            ]);
            $client->connect();

            $pasta = $client->getFolderByName($this->cfg['pasta'] ?? 'INBOX');
            $mensagens = $pasta->query()->unseen()->limit($limite)->get();

            $out = [];
            foreach ($mensagens as $mensagem) {
                $dto = $this->montarDto($mensagem);
                if ($dto !== null) {
                    $out[] = $dto;
                }
            }

            $client->disconnect();

            return $out;
        } catch (\Throwable $e) {
            Log::warning('IMAP inbox: falha ao ler a caixa', ['erro' => $e->getMessage()]);

            return [];
        }
    }

    public function marcarProcessado(string $messageId): void
    {
        // Marcamos \Seen no próprio loop de leitura (o reader tem a mensagem em mãos). O comando
        // chama isto por simetria de contrato; a marcação real acontece em montarDto -> setFlag,
        // logo abaixo, para não reabrir a conexão por mensagem.
    }

    /**
     * Message do webklex -> DTO neutro. Marca \Seen ao ler (idempotência: um UNSEEN vira SEEN e
     * não reaparece na próxima varredura). Anexos vêm decodificados pela lib.
     */
    private function montarDto(object $mensagem): ?EmailRecebido
    {
        try {
            $from = $mensagem->getFrom();
            $remetente = strtolower(trim((string) ($from[0]->mail ?? '')));

            // Rede de segurança: alguns emissores oficiais (ex.: CJE/TJRJ, naoreponda.cje@tjrj.jus.br)
            // mandam o e-mail SEM header From nem Message-ID — só o envelope Return-Path traz o
            // remetente. Sem isto o remetente fica vazio (jamais casa a allowlist) e a idempotência
            // perde a âncora. Extrai do header cru como fallback.
            $raw = (string) ($mensagem->getHeader()->raw ?? '');
            if ($remetente === '' && preg_match('/^Return-Path:\s*<?([^>\s]+)>?/mi', $raw, $mm)) {
                $remetente = strtolower(trim($mm[1]));
            }

            $anexos = [];
            foreach ($mensagem->getAttachments() as $anexo) {
                $anexos[] = [
                    'nome' => (string) $anexo->getName(),
                    'conteudo' => (string) $anexo->getContent(),
                    'mime' => (string) $anexo->getMimeType(),
                ];
            }

            $recebido = null;
            try {
                $recebido = $mensagem->getDate()?->toDate();
            } catch (\Throwable) {
                // data ausente/malformada não impede a ingestão
            }

            // Sem Message-ID (emissores não-conformes) cai pro UID; sem UID confiável, âncora
            // sintética estável do header cru (mesmo e-mail => mesmo id => idempotência preservada).
            $messageId = (string) ($mensagem->getMessageId() ?: $mensagem->getUid());
            if ($messageId === '') {
                $messageId = 'sha1:'.sha1($raw !== '' ? $raw : $remetente.'|'.$mensagem->getSubject());
            }

            $dto = new EmailRecebido(
                $messageId,
                $remetente,
                (string) $mensagem->getSubject(),
                (string) ($mensagem->getTextBody() ?: $mensagem->getHTMLBody()),
                $anexos,
                $recebido,
                $this->destinatarios($mensagem, $raw),
            );

            // Marca lido só DEPOIS de extrair tudo — se a extração falhar, a mensagem segue UNSEEN
            // e é reprocessada (e a idempotência do ingestor por message_id evita duplicar).
            $mensagem->setFlag('Seen');

            return $dto;
        } catch (\Throwable $e) {
            Log::warning('IMAP inbox: falha ao montar DTO de uma mensagem', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Destinatários da mensagem. Com o catch-all do domínio ligado, o endereço de DESTINO é a
     * chave de correlação do pedido (`certidoes-<hash>@`) — e o filtro que impede o spam aceito
     * pelo catch-all de virar fila de quarentena.
     *
     * Lê `To`/`Cc` pela lib e, do header cru, `Delivered-To`/`X-Original-To`: entrega por catch-all
     * costuma preservar o endereço real ali mesmo quando o `To` do corpo traz outro.
     *
     * @return list<string>
     */
    private function destinatarios(object $mensagem, string $raw): array
    {
        $enderecos = [];

        foreach (['getTo', 'getCc'] as $metodo) {
            try {
                foreach ((array) $mensagem->{$metodo}() as $destino) {
                    $mail = strtolower(trim((string) ($destino->mail ?? '')));
                    if ($mail !== '') {
                        $enderecos[] = $mail;
                    }
                }
            } catch (\Throwable) {
                // header ausente/malformado não impede a ingestão
            }
        }

        if ($raw !== '' && preg_match_all('/^(?:Delivered-To|X-Original-To):\s*<?([^>\s]+)>?/mi', $raw, $mm)) {
            foreach ($mm[1] as $mail) {
                $enderecos[] = strtolower(trim($mail));
            }
        }

        return array_values(array_unique(array_filter($enderecos)));
    }
}
