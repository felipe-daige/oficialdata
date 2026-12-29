<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Busca nominal na lista de sanções do Reino Unido (UK Sanctions List), só pela base própria (`listas_publicas`). */
class UkSancoesFonte extends FonteSancaoNominal
{
    public function chave(): string
    {
        return 'uk_sancoes';
    }

    public function slug(): string
    {
        return 'uk/sancoes';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.uk_sancoes', 1.00);
    }

    protected function nomeLista(): string
    {
        return 'do Reino Unido';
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
