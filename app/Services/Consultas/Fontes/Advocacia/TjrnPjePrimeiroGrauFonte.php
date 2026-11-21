<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRN — 1º grau pela consulta pública PJe 2.x (16/11/2026), pela ponte do navegador honesto (o Akamai
 * nega o `curl`). Só CNPJ: os documentos das partes vêm mascarados. Base: {@see PjeConsultaPublicaProcessosFonteBase}.
 */
class TjrnPjePrimeiroGrauFonte extends PjeConsultaPublicaProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjrn_pje_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjrn';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Rio Grande do Norte';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.20'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
