<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte cujo documento entregue carrega, na CAMADA DE TEXTO do PDF, um código que prova a
 * autenticidade dele.
 *
 * Caso que criou o contrato: a certidão de inteiro teor do ONR. O corpo é imagem escaneada, mas o
 * texto traz o link do validador de assinatura — é como o cliente, um cartório ou um juiz confere
 * que o documento é autêntico. Sem persistir, o dado existia só dentro do PDF: quem recebesse o
 * arquivo por fora (anexo de processo, e-mail encaminhado) não tinha como conferir sem abri-lo.
 *
 * Quem implementa recebe o TEXTO já extraído ({@see \App\Support\Pdf\TextoPdf}), nunca o caminho do
 * arquivo — a fonte não sabe de disco nem de formato de PDF, só do padrão do próprio documento.
 */
interface FonteCodigoNoPdf
{
    /** Código de autenticidade no texto do PDF, ou null quando o documento não traz. */
    public function codigoValidador(string $textoDoPdf): ?string;

    /**
     * Onde conferir esse código, para o card não mostrar um identificador solto que ninguém sabe
     * usar. Recebe o código já extraído.
     */
    public function urlValidador(string $codigo): string;
}
