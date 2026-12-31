<?php

namespace App\Support\Reports;

use App\Models\Cliente;
use App\Support\Documento;
use Illuminate\Support\Facades\Auth;

/**
 * Fonte única da senha de abertura dos relatórios em PDF.
 *
 * ## A regra, uma vez só
 *
 * A senha **não é escolhida** por quem exporta: é um documento que o destinatário já tem em mãos —
 * o CNPJ/CPF do cliente que o relatório cobre, ou o da empresa própria quando o relatório é da
 * carteira inteira. Isso vale para toda tela de export, e é por isso que mora aqui em vez de
 * repetido em cada controller: a tela precisa ANUNCIAR a senha antes do download
 * (`x-download-button`) e o controller passa a mesma senha a `Pdf\Documento::render` — divergir os dois
 * lados produziria um PDF que ninguém abre, e o usuário só descobriria ao tentar.
 *
 * ## Quando não há senha
 *
 * Cliente sem documento cadastrado devolve `null`, e o export sai **sem** senha em vez de estourar:
 * cifrar com string vazia produz um arquivo que nem o dono abre. A tela avisa antes, em âmbar.
 */
final class SenhaPdf
{
    /**
     * Documento (só dígitos) que abre o relatório de um cliente, ou da carteira quando `null`.
     *
     * O escopo é sempre o usuário autenticado — `whereKey()` sem `user_id` deixaria um `cliente_id`
     * chutado na query string revelar o documento de outra conta.
     */
    public static function documento(?int $clienteId = null): ?string
    {
        if (! Auth::check()) {
            return null;
        }

        $consulta = Cliente::query()->where('user_id', Auth::id());

        $cliente = $clienteId !== null
            ? $consulta->whereKey($clienteId)->first()
            : $consulta->empresaPropria()->first();

        $documento = Documento::normalizar((string) ($cliente->documento ?? ''));

        return ($documento ?? '') === '' ? null : $documento;
    }
}
