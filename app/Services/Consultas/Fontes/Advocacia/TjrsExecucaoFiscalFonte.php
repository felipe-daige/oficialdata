<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRS · "Certidão Judicial Cível Negativa de 1º Grau - Execuções Fiscais" (`tipoDocumento` 9,
 * classe `cciv1ef`).
 *
 * A natureza sai do PDF real emitido em 2026-09-21 (código `a6c806e3a449681934b0b42b02c35d8c`):
 * *"por não constar distribuição de ação de execução fiscal em tramitação"*.
 *
 * ⚠️ **Execução fiscal ajuizada ≠ dívida ativa.** A CND estadual diz o que o Fisco do RS inscreveu;
 * esta diz o que ele já levou a JUÍZO. Uma empresa pode estar em dia na certidão de débitos e ter
 * execução fiscal correndo de exercício antigo — e o contrário também acontece, porque inscrição
 * recente ainda não virou processo. São perguntas diferentes, e o card precisa dizer isso.
 */
class TjrsExecucaoFiscalFonte extends TjrsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrs_execucao_fiscal';
    }

    protected function tipoDocumento(): string
    {
        return '9';
    }

    /** `execução fiscal` — não casa com a patrimonial, que diz "execução patrimonial". */
    protected function natureza(): string
    {
        return '/execu[çc][ãa]o fiscal/iu';
    }

    protected function objeto(): string
    {
        return 'ação de execução fiscal';
    }
}
