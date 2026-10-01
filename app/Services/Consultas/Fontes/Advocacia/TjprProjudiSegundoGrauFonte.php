<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemMovimentacoes;

/** Pesquisa processual do TJPR (Projudi), 2º grau, por CPF/CNPJ/nome/número. */
class TjprProjudiSegundoGrauFonte extends ProjudiProcessosFonteBase implements FonteSemMovimentacoes
{
    public function chave(): string
    {
        return 'tjpr_projudi_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjpr';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Paraná';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.16'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}
