<?php

namespace App\Support;

/**
 * Endereço de e-mail ÚNICO por pedido de certidão, sobre o catch-all do domínio.
 *
 * 🔴 Por que existe: o `email_envio` do `tribunal/tjsp/pedido-certidao` só aceita **1 uso a cada
 * 30 minutos por endereço**. Com a caixa fixa (`certidoes@`), um cliente pedindo as 5 certidões de
 * distribuição do mesmo alvo esperaria 2h30 em fila. Com um endereço por pedido, os 5 saem juntos.
 *
 * O catch-all do domínio foi LIGADO e medido em 2026-08-29: 6 endereços inventados
 * (`certidoes01@`…`certidoes-c2d4babc@`) chegaram todos em `certidoes@`, em segundos.
 * ⚠️ **Sub-endereçamento com `+` NÃO funciona nesta hospedagem** (`certidoes+xxx@` não chega):
 * o separador é `-`. Não trocar sem re-medir.
 *
 * 🔴 O endereço é decidido no pedido e GRAVADO junto dele (`certidao_pedidos.correlacao.email_envio`).
 * Nunca recalculado depois: com pedido em voo, o tribunal responde no endereço que constava dele —
 * recalcular perde a certidão. É a mesma razão pela qual a caixa só pôde ser trocada em 2026-08-12
 * com a fila zerada.
 *
 * Spec: docs/verticais/advocacia/certidoes-distribuicao-tjsp.md §3.
 */
final class EmailPedidoCertidao
{
    /** Separador do sub-endereço. `+` foi medido e NÃO chega nesta hospedagem. */
    private const SEPARADOR = '-';

    /**
     * Novo endereço para UM pedido. Com o catch-all desligado devolve a caixa fixa — a origem
     * segue aceitando o pedido, só que sujeita à janela de 30 min do endereço único.
     */
    public static function gerar(): string
    {
        $base = Marca::emailSolicitante();
        if (! (bool) config('advocacia.catchall_pedidos', true)) {
            return $base;
        }

        [$caixa, $dominio] = self::partes($base);
        if ($caixa === '' || $dominio === '') {
            return $base;
        }

        return $caixa.self::SEPARADOR.bin2hex(random_bytes(4)).'@'.$dominio;
    }

    /**
     * O endereço é um sub-endereço do catch-all (`certidoes-<hash>@dominio`) — e não a caixa fixa
     * nem um endereço de terceiro. É o que separa "mensagem de um pedido nosso" de "spam que o
     * catch-all aceitou", sem consultar o banco.
     */
    public static function ehSubEndereco(string $endereco): bool
    {
        $endereco = strtolower(trim($endereco));
        [$caixa, $dominio] = self::partes(Marca::emailSolicitante());
        if ($caixa === '' || $dominio === '') {
            return false;
        }

        return (bool) preg_match(
            '/^'.preg_quote($caixa.self::SEPARADOR, '/').'[a-z0-9]+@'.preg_quote($dominio, '/').'$/',
            $endereco,
        );
    }

    /** @return array{0:string,1:string} caixa + domínio, minúsculos; vazios se malformado. */
    private static function partes(string $endereco): array
    {
        $endereco = strtolower(trim($endereco));
        $pos = strrpos($endereco, '@');
        if ($pos === false) {
            return ['', ''];
        }

        return [substr($endereco, 0, $pos), substr($endereco, $pos + 1)];
    }
}
