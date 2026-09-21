<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRS · "Certidão Judicial Cível Negativa de 1º Grau - Execuções Patrimoniais" (`tipoDocumento` 8,
 * classe `cciv1ep`).
 *
 * A natureza sai do PDF real emitido em 2026-09-21 (código `0894c53c67615ab575ff0596af9b2b85`):
 * *"por não constar distribuição de ação de execução patrimonial em tramitação"*.
 *
 * É a que responde a pergunta que a cível genérica não responde: existe execução correndo contra
 * o patrimônio do alvo? Documento separado da `certidao_tjrs_execucao_fiscal` (tipo 9) — aquela é
 * a cobrança do Estado, esta é a do credor privado.
 */
class TjrsExecucaoPatrimonialFonte extends TjrsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrs_execucao_patrimonial';
    }

    protected function tipoDocumento(): string
    {
        return '8';
    }

    /** `execução patrimonial` — não casa com a fiscal, que diz "execução fiscal". */
    protected function natureza(): string
    {
        return '/execu[çc][ãa]o patrimonial/iu';
    }

    protected function objeto(): string
    {
        return 'ação de execução patrimonial';
    }
}
