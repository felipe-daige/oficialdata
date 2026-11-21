<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRN — 2º grau pela consulta pública PJe 2.x (16/11/2026), pela ponte do navegador honesto (o Akamai
 * nega o `curl`). Só CNPJ: os documentos das partes vêm mascarados. Base: {@see PjeConsultaPublicaProcessosFonteBase}.
 */
class TjrnPjeSegundoGrauFonte extends PjeConsultaPublicaProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjrn_pje_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjrn';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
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
        return [2];
    }
}
