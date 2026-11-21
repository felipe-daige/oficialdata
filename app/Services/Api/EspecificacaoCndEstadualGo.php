<?php

namespace App\Services\Api;

/**
 * CND Estadual de Goiás — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_go` — **fechado**: contrato medido por `GET` público, nenhuma emissão
 * real ainda (no portal, o `POST` é o ato).
 *
 * 🔴 **O portal emite a certidão do tipo 01, Dívida Ativa** — é a única opção do formulário, o que a
 * IN GSF 405/1999 chama de Certidão de Débito Inscrito em Dívida Ativa. Antes de abrir o gate é
 * preciso conferir contra o que a revenda entrega para GO: se o escopo for menor, o cliente
 * compraria a mesma `cnd_estadual` e receberia menos documento.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaGoFonte}.
 */
class EspecificacaoCndEstadualGo extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'GO';

    protected const ORGAO = 'SEFAZ-GO';

    protected const ESTADO = 'Goiás';
}
