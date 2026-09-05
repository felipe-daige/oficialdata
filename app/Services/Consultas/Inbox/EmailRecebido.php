<?php

namespace App\Services\Consultas\Inbox;

/**
 * DTO de um e-mail lido da caixa de sistema (trilha 2 etapas). Neutro ao transporte: o adaptador
 * IMAP (`InboxReader`) produz estes; o `CertidaoEmailIngestor` os consome. Assim a lógica de
 * ingestão (casamento/allowlist/quarentena) é testável com fixtures, sem IMAP real.
 */
class EmailRecebido
{
    /**
     * @param  array<int, array{nome:string, conteudo:string, mime:string}>  $anexos
     */
    public function __construct(
        public readonly string $messageId,
        public readonly string $remetente,   // e-mail do remetente (from), minúsculo
        public readonly string $assunto,
        public readonly string $corpo,       // texto plano do corpo
        public readonly array $anexos = [],
        public readonly ?\DateTimeInterface $recebidoEm = null,
        /**
         * Destinatários (To/Cc/Delivered-To), minúsculos. Com o catch-all do domínio ligado, é o
         * endereço de DESTINO que diz de qual pedido a mensagem é (`certidoes-<hash>@`) — e é o
         * único filtro que separa isso do spam que o catch-all passou a aceitar.
         *
         * @var list<string>
         */
        public readonly array $destinatarios = [],
    ) {}

    /**
     * Sub-endereço do catch-all entre os destinatários (`certidoes-<hash>@dominio`), ou ''.
     * A caixa fixa (`certidoes@`) NÃO é sub-endereço: ela continua servindo a trilha antiga.
     */
    public function subEnderecoPedido(): string
    {
        foreach ($this->destinatarios as $destino) {
            if (\App\Support\EmailPedidoCertidao::ehSubEndereco((string) $destino)) {
                return strtolower(trim((string) $destino));
            }
        }

        return '';
    }

    /** Domínio do remetente (parte após @), minúsculo. Vazio se malformado. */
    public function dominioRemetente(): string
    {
        $pos = strrpos($this->remetente, '@');

        return $pos === false ? '' : strtolower(substr($this->remetente, $pos + 1));
    }

    /** Primeiro anexo PDF (o comprovante da certidão), ou null. */
    public function primeiroPdf(): ?array
    {
        foreach ($this->anexos as $anexo) {
            $mime = strtolower((string) ($anexo['mime'] ?? ''));
            $nome = strtolower((string) ($anexo['nome'] ?? ''));
            if ($mime === 'application/pdf' || str_ends_with($nome, '.pdf')) {
                return $anexo;
            }
        }

        return null;
    }

    /** Texto onde procurar correlação (protocolo/documento): assunto + corpo + nomes de anexo. */
    public function textoBusca(): string
    {
        $nomes = implode(' ', array_map(fn ($a) => (string) ($a['nome'] ?? ''), $this->anexos));

        return mb_strtolower($this->assunto.' '.$this->corpo.' '.$nomes);
    }
}
