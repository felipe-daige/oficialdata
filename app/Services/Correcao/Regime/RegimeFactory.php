<?php

namespace App\Services\Correcao\Regime;

use App\Services\Correcao\CorrecaoMonetaria;
use App\Services\Correcao\RepositorioIndices;
use App\Services\Correcao\TaxaLegalMensal;
use Carbon\Carbon;

class RegimeFactory
{
    public function __construct(
        private CorrecaoMonetaria $correcao,
        private RepositorioIndices $repo,
    ) {}

    /**
     * @param  array{indice?:string,juros_taxa_mensal?:float,juros_composto?:bool,fases?:array}  $params
     */
    public function criar(string $regime, array $params = []): RegimeCalculo
    {
        return match ($regime) {
            'tema810' => new RegimeTema810($this->correcao),
            'selic_pura' => new RegimeSelicPura($this->correcao),
            'ipca_puro' => new RegimeIpcaPuro($this->correcao),
            'personalizado' => new RegimePersonalizado($this->correcao, $this->montarFases($params), new TaxaLegalMensal($this->repo)),
            // Default legal atual (Lei 14.905): inclui slugs desconhecidos.
            default => new RegimeTaxaLegal($this->correcao, $this->repo),
        };
    }

    /**
     * Monta a timeline de fases. Sem `fases` → 1 fase a partir dos campos escalares
     * (retrocompatível). A 1ª fase é sempre aberta (início null).
     *
     * @param  array<string,mixed>  $params
     * @return Fase[]
     */
    private function montarFases(array $params): array
    {
        $fasesRaw = $params['fases'] ?? [];

        if (empty($fasesRaw)) {
            return [new Fase(
                $params['indice'] ?? 'ipca',
                (float) ($params['juros_taxa_mensal'] ?? 1.0),
                (bool) ($params['juros_composto'] ?? false),
                null,
            )];
        }

        $fases = [];
        foreach (array_values($fasesRaw) as $i => $f) {
            $inicio = ($i === 0 || empty($f['data_inicio']))
                ? null
                : Carbon::parse($f['data_inicio']);

            $fases[] = new Fase(
                $f['indice'] ?? null,
                (float) ($f['juros_taxa_mensal'] ?? 0),
                (bool) ($f['juros_composto'] ?? false),
                $inicio,
                $f['juros_indice'] ?? null,
            );
        }

        return $fases;
    }
}
