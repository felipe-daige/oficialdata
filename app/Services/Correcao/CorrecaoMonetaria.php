<?php

namespace App\Services\Correcao;

use Carbon\CarbonInterface;

class CorrecaoMonetaria
{
    public function __construct(private RepositorioIndices $repo) {}

    /**
     * Corrige $valorCents de $de até $ate pelo $indice (inpc|ipca|igpm).
     *
     * @return array{valor_corrigido_cents:int,fator:float,defasado:bool,corrigido_ate:?string}
     */
    public function corrigir(int $valorCents, CarbonInterface $de, CarbonInterface $ate, string $indice): array
    {
        $indiceDe = $this->repo->indiceDoMes($indice, $de);
        $indiceAte = $this->repo->indiceDoMes($indice, $ate);
        $defasado = false;
        $corrigidoAte = null;

        // Mês-alvo ainda não publicado: usa o último disponível.
        if ($indiceAte === null) {
            $ultimo = $this->repo->ultimoMesDisponivel($indice);
            if ($ultimo !== null) {
                $indiceAte = $this->repo->indiceDoMes($indice, $ultimo);
                $defasado = true;
                $corrigidoAte = $ultimo->format('m/Y');
            }
        }

        // Sem dados utilizáveis → fator 1 (nominal), sem quebrar.
        if ($indiceDe === null || $indiceAte === null || $indiceDe == 0.0) {
            return [
                'valor_corrigido_cents' => $valorCents,
                'fator' => 1.0,
                'defasado' => $defasado,
                'corrigido_ate' => $corrigidoAte,
            ];
        }

        $fator = $indiceAte / $indiceDe;

        return [
            'valor_corrigido_cents' => (int) round($valorCents * $fator),
            'fator' => $fator,
            'defasado' => $defasado,
            'corrigido_ate' => $corrigidoAte,
        ];
    }
}
