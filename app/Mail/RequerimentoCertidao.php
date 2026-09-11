<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Requerimento de certidão enviado a uma ORIGEM (um tribunal), não a um cliente.
 *
 * 🔴 É o único e-mail do sistema cujo destinatário é externo e institucional — todos os outros vão
 * para usuários nossos. Duas consequências que não podem ser perdidas numa refatoração:
 *
 *  1. **O `Reply-To` é o endereço único do pedido** (`certidoes-<hash>@`, sobre o catch-all). O
 *     `From` não pode ser ele: a hospedagem só autentica `MAIL_USERNAME` como remetente. Se o
 *     tribunal responder ao remetente em vez de usar o campo "E-mail para entrega da certidão" do
 *     requerimento, é o `Reply-To` que mantém a resposta dentro da trilha — sem ele a certidão cai
 *     em `contato@`, onde o `CertidaoEmailIngestor` não a procura.
 *  2. **Corpo curto e sem marca.** Quem lê é um servidor do cartório judicial abrindo dezenas de
 *     pedidos; o que importa é o anexo. E-mail promocional aqui é ruído que atrapalha o deferimento.
 */
class RequerimentoCertidao extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  string  $pdf  o requerimento renderizado (bytes), anexado ao e-mail
     */
    public function __construct(
        public string $assunto,
        public string $corpo,
        public string $pdf,
        public string $arquivo,
        public string $responderPara,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->assunto,
            replyTo: [$this->responderPara],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.requerimento-certidao',
            with: ['corpo' => $this->corpo],
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdf, $this->arquivo)->withMime('application/pdf'),
        ];
    }
}
