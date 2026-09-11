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
     *
     * PÚBLICO de propósito: é a fronteira transporte→domínio, e era o único trecho da trilha por
     * e-mail sem teste — as duas correlações do CJF morriam AQUI, com a lógica do ingestor toda
     * verde (ela recebe DTOs já montados). Teste: `tests/Feature/Advocacia/InboxCorrelacaoCjfTest.php`.
     */
    public function montarDto(object $mensagem): ?EmailRecebido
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
                $this->corpo($mensagem, $anexos),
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
                foreach ($this->enderecosDe($mensagem->{$metodo}()) as $mail) {
                    $enderecos[] = $mail;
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

    /**
     * E-mails de um header de endereço, seja ele o `Attribute` do webklex, um array de `Address`
     * ou strings cruas.
     *
     * 🔴 `(array) $atributo` NÃO devolve os endereços. `Webklex\PHPIMAP\Attribute` guarda a lista
     * numa propriedade PROTEGIDA, então o cast entrega `["\0*\0name" => "to", "\0*\0values" => [...]]`
     * e o laço lia `->mail` de uma string — resultado sempre vazio. Era o que zerava o sub-endereço
     * do catch-all: medido em 2026-09-09 na caixa real, `To: certidoes-8cf50faf@` chegava íntegro
     * e virava `''`, então `subEnderecoPedido()` NUNCA retornava nada e a correlação por pedido de
     * 2026-09-03 nunca rodou. Consequência dupla: cópia de cortesia de certidão SÍNCRONA voltou a
     * virar fila (19 linhas em produção, todas duplicata de documento já entregue), e uma certidão
     * ASSÍNCRONA de verdade cairia em `sem_match` em vez de finalizar o pedido pago.
     *
     * @return list<string>
     */
    private function enderecosDe(mixed $valor): array
    {
        // `Attribute` expõe a lista por `all()`/`toArray()`; array puro já vem pronto.
        $itens = match (true) {
            is_object($valor) && method_exists($valor, 'all') => $valor->all(),
            is_object($valor) && method_exists($valor, 'toArray') => $valor->toArray(),
            is_array($valor) => $valor,
            default => [],
        };

        $out = [];
        foreach ((array) $itens as $item) {
            $mail = match (true) {
                is_object($item) => (string) ($item->mail ?? $item->full ?? ''),
                is_string($item) => $item,
                default => '',
            };
            // `full` pode vir como `Nome <mail@dominio>`: só o endereço interessa.
            if (preg_match('/<([^>]+)>/', $mail, $m)) {
                $mail = $m[1];
            }
            $mail = strtolower(trim($mail));
            if ($mail !== '') {
                $out[] = $mail;
            }
        }

        return $out;
    }

    /**
     * Texto do corpo. Quando o e-mail vem SEM corpo, cai na primeira parte textual anexada.
     *
     * 🔴 O CJF manda o corpo como PARTE `text/html` (a lib a entrega como anexo) e o e-mail em si
     * chega com `getTextBody()` e `getHTMLBody()` VAZIOS. É ali dentro que está o
     * `CPF/CNPJ consultado:` e o `Número da solicitação:` — as duas chaves que `candidatos()`
     * procura no texto. Sem esta queda, `textoBusca()` ficava só com o assunto genérico
     * ("Certidão Unificada da Justiça Federal"), a fila do operador enchia de linhas idênticas e
     * indistinguíveis, e o `resumo` da tela de quarentena aparecia em branco.
     *
     * @param  array<int, array{nome:string, conteudo:string, mime:string}>  $anexos
     */
    private function corpo(object $mensagem, array $anexos): string
    {
        $corpo = trim((string) ($mensagem->getTextBody() ?: $mensagem->getHTMLBody()));
        if ($corpo !== '') {
            return $corpo;
        }

        foreach ($anexos as $anexo) {
            $mime = strtolower((string) ($anexo['mime'] ?? ''));
            if (! str_contains($mime, 'text/html') && ! str_contains($mime, 'text/plain')) {
                continue;
            }

            $texto = $this->semEnvelopeMime((string) ($anexo['conteudo'] ?? ''));
            // A parte vem quoted-printable (`=C3=A3`, quebra mole `=\n`) — sem decodificar, o
            // documento com acento/quebra no meio não casaria.
            $texto = quoted_printable_decode($texto);
            // `strip_tags` tira a TAG e deixa o conteúdo — em `<style>` isso vira CSS no meio do
            // texto. Fora antes.
            $texto = (string) preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', $texto);
            $texto = html_entity_decode(strip_tags($texto), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $texto = trim((string) preg_replace('/\s+/u', ' ', $texto));
            if ($texto !== '') {
                return mb_substr($texto, 0, 2000);
            }
        }

        return '';
    }

    /**
     * Tira o envelope MIME de uma parte que a lib entregou crua: a linha de boundary, os cabeçalhos
     * da própria parte e o boundary de fechamento. Sobra o conteúdo.
     *
     * Vale para a parte do CJF: `getContent()` devolve o pedaço inteiro, e sem esta poda o `resumo`
     * da fila de quarentena começava com `------=_Part_...` e um `X-ETP-DOMAIN-AUTH-TOKEN` —
     * ilegível para o operador. Pior: o token é hexadecimal, então `candidatos()`, que compara o
     * documento contra o texto reduzido a DÍGITOS, ganhava uma tira de dígitos aleatórios onde um
     * CPF pode casar por acidente.
     */
    private function semEnvelopeMime(string $bruto): string
    {
        // Fecha-boundary (`--...--`) e qualquer linha de boundary solta.
        $texto = (string) preg_replace('/^--[-=_A-Za-z0-9.]+--?\s*$/m', '', $bruto);

        // Cabeçalhos da parte: só se o começo REALMENTE parecer bloco de cabeçalho MIME, para não
        // decapitar um corpo legítimo que por acaso tenha uma linha em branco no início.
        $partes = preg_split('/\R\s*\R/', ltrim($texto), 2);
        if (is_array($partes) && count($partes) === 2 && preg_match('/^Content-(Type|Transfer-Encoding):/mi', $partes[0])) {
            $texto = $partes[1];
        }

        return $texto;
    }
}
