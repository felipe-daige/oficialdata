<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Pesquisa processual do TJPR (Projudi), 1º grau, por CPF/CNPJ/nome/número. */
class TjprProjudiPrimeiroGrauFonte extends ProjudiProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjpr_projudi_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjpr';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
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
        return [1];
    }
}
