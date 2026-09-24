<?php

namespace App\Services\Correcao;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class CorrecaoMonetaria
{
    public function __construct(private RepositorioIndices $repo) {}

    /**
     * Mês cujo número-índice é a BASE da correção de uma data: o anterior ao dela. Assim o fator
     * inclui a inflação do próprio mês da data-base, como a Calculadora do Cidadão do BCB (IPCA de
     * 01/2025 a 08/2026 = I(ago/26) ÷ I(dez/24)).
     *
     * Até 2026-09-24 a base era o mês da data e o fator perdia um mês de inflação: 50 mil de
     * 15/01/2025 davam R$ 53.665,50 contra R$ 53.751,36 do BCB — diferença que a parte contrária
     * acha conferindo pela calculadora pública.
     */
    public static function mesBase(CarbonInterface $data): Carbon
    {
        return Carbon::parse($data)->startOfMonth()->subMonthNoOverflow();
    }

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
