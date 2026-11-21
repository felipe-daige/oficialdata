<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRF3 — 2º grau pela consulta pública PJe 2.x (16/11/2026), pela ponte do navegador honesto (Akamai).
 * Uma busca por consulta (teto 300), uma ficha e trava de ritmo. Base: {@see PjeConsultaPublicaProcessosFonteBase}.
 */
class Trf3PjeSegundoGrauFonte extends PjeConsultaPublicaProcessosFonteBase
{
    public function chave(): string
    {
        return 'trf3_pje_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'trf3';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'da 3ª Região';
    }

    public function tribunaisAtendidos(): array
    {
        return ['4.03'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }

    public function origemPorExtenso(): string
    {
        return 'O Tribunal Regional Federal da 3ª Região (TRF3)';
    }
}
