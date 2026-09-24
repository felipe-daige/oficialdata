<?php

namespace App\Services\Correcao;

use Carbon\CarbonInterface;

class CorrecaoMonetaria
{
    public function __construct(private RepositorioIndices $repo) {}

    /**
     * Corrige $valorCents de $de até $ate pelo $indice (inpc|ipca|igpm).
     *
     * `trecho` é o rastreio da conta — índice e mês de cada ponta + fator — para a memória de
     * cálculo mostrar de onde saiu o número (perito e parte contrária refazem por ele). Null
     * quando não houve correção de verdade (sem índice utilizável → nominal).
     *
     * `aviso` diz por que o trecho saiu nominal quando a série não cobre o período (ex.: poupança
     * só existe desde 2012) — antes o fator virava 1 calado e o débito perdia anos de correção.
     *
     * @return array{valor_corrigido_cents:int,fator:float,defasado:bool,corrigido_ate:?string,trecho:?array{indice:string,mes_de:string,indice_de:float,mes_ate:string,indice_ate:float,fator:float},aviso:?string}
     */
    public function corrigir(int $valorCents, CarbonInterface $de, CarbonInterface $ate, string $indice): array
    {
        $indiceDe = $this->repo->indiceDoMes($indice, $de);
        $indiceAte = $this->repo->indiceDoMes($indice, $ate);
        $mesAte = $ate;
        $defasado = false;
        $corrigidoAte = null;

        // Mês-alvo ainda não publicado: usa o último disponível.
        if ($indiceAte === null) {
            $ultimo = $this->repo->ultimoMesDisponivel($indice);
            if ($ultimo !== null) {
                $indiceAte = $this->repo->indiceDoMes($indice, $ultimo);
                $mesAte = $ultimo;
                $defasado = true;
                $corrigidoAte = $ultimo->format('m/Y');
            }
        }

        // Sem dados utilizáveis → fator 1 (nominal), sem quebrar.
        if ($indiceDe === null || $indiceAte === null || $indiceDe == 0.0) {
            $mesSemIndice = $indiceDe === null ? $de : $mesAte;

            return [
                'valor_corrigido_cents' => $valorCents,
                'fator' => 1.0,
                'defasado' => $defasado,
                'corrigido_ate' => $corrigidoAte,
                'trecho' => null,
                'aviso' => CatalogoIndices::rotulo($indice).' não tem número para '.$mesSemIndice->format('m/Y')
                    .' — esse trecho ficou sem correção.',
            ];
        }

        $fator = $indiceAte / $indiceDe;

        return [
            'valor_corrigido_cents' => (int) round($valorCents * $fator),
            'fator' => $fator,
            'defasado' => $defasado,
            'corrigido_ate' => $corrigidoAte,
            'trecho' => [
                'indice' => $indice,
                'mes_de' => $de->format('Y-m'),
                'indice_de' => (float) $indiceDe,
                'mes_ate' => $mesAte->format('Y-m'),
                'indice_ate' => (float) $indiceAte,
                'fator' => $fator,
            ],
            'aviso' => null,
        ];
    }
}
