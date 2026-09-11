<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJSP · CERTIDÃO DE EXECUÇÃO CRIMINAL (`modelo=7`). Porta de MENOR atrito do lado criminal: ao
 * contrário do `modelo=6`, não pede gênero, filiação nem nascimento — só CPF e nome.
 */
class TjspExecucaoPenalFonte extends TjspDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjsp_execucao_penal';
    }

    protected function modelo(): string
    {
        return '7';
    }

    /** PJ pelo mesmo motivo do `modelo=6` — ver o docblock de `TjspCriminalFonte::aceitaPessoa()`. */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /** Medido: a mensagem da origem nomeia os modelos "6 ou 7" — este é o 7. */
    protected function exigeNomeMae(): bool
    {
        return true;
    }
}
