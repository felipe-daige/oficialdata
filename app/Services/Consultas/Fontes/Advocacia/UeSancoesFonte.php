<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Busca nominal na lista consolidada de sanções financeiras da União Europeia, só pela base própria (`listas_publicas`). */
class UeSancoesFonte extends FonteSancaoNominal
{
    public function chave(): string
    {
        return 'ue_sancoes';
    }

    public function slug(): string
    {
        return 'ue/sancoes';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.ue_sancoes', 1.00);
    }

    protected function nomeLista(): string
    {
        return 'da União Europeia';
    }

    protected function extrasSemCorrespondencia(array $raw): array
    {
        return ['site_origem' => $raw['site_origem'] ?? null];
    }

    protected function camposResumo(): array
    {
        return array_keys(self::COLUNAS_BASE_PROPRIA);
    }
}
