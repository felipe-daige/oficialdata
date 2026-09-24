<?php

namespace App\Services\Correcao;

use Carbon\CarbonInterface;

/**
 * Juros pela Taxa Legal (Lei 14.905/2024, art. 406 §1º CC) num intervalo: soma SIMPLES das taxas
 * mensais, pro rata die no mês parcial.
 *
 * Fonte única da conta: o RegimeTaxaLegal e a fase `juros_indice = taxa_legal` do Personalizado
 * (preset "contra particular" depois de 30/08/2024) chamam daqui — duas cópias divergiriam no
 * primeiro ajuste. Ver docs/produtos/calculos/atualizacao-judicial.md e assistente.md.
 */
class TaxaLegalMensal
{
    public function __construct(private RepositorioIndices $repo) {}

    /**
     * A taxa do mês é a que o BCB PUBLICA (SGS 29543, Res. CMN 5.171/2024). Até 2026-09-24 o
     * sistema fazia SELIC − IPCA do mesmo mês por conta própria, que não é a conta do CMN (ela usa
     * a SELIC e o IPCA-15 do mês anterior, por divisão): 100 mil desde 10/09/2024 davam R$ 392,89
     * de juros a mais. Mês sem taxa oficial (antes da vigência, ou BCB fora do ar) cai na
     * aproximação SELIC − IPCA; sem nenhuma das duas o mês fica de fora e vira aviso — antes o
     * IPCA ausente contava como 0 e o mês corrente entrava com a SELIC inteira.
     *
     * @return array{0:float,1:array<int,string>} [soma em %, meses sem taxa ('m/Y')]
     */
    public function somaPct(CarbonInterface $de, CarbonInterface $ate): array
    {
        $soma = 0.0;
        $semTaxa = [];
        $cursor = $de->copy();

        while ($cursor->lessThan($ate)) {
            $proxMes = $cursor->copy()->startOfMonth()->addMonth();
            $fim = $proxMes->lessThan($ate) ? $proxMes : $ate->copy();
            $diasTrecho = (int) $cursor->diffInDays($fim);
            $diasNoMes = max(1, $cursor->copy()->daysInMonth);
            $mesRef = $cursor->copy()->startOfMonth();

            $taxa = $this->taxaDoMes($mesRef);
            if ($taxa === null) {
                $semTaxa[] = $mesRef->format('m/Y');
            } else {
                $soma += $taxa * ($diasTrecho / $diasNoMes);
            }

            $cursor = $fim;
        }

        return [$soma, $semTaxa];
    }

    /**
     * Mensagem padrão para os meses sem taxa — a mesma no regime e na fase.
     *
     * @param  array<int,string>  $mesesSemTaxa
     */
    public static function aviso(array $mesesSemTaxa): ?string
    {
        return $mesesSemTaxa === [] ? null
            : 'Taxa Legal ainda sem número para '.implode(', ', $mesesSemTaxa).' — juros desse(s) mês(es) não entraram.';
    }

    /** Taxa Legal do mês em %: oficial do BCB; senão SELIC − IPCA (mínimo 0); senão null. */
    private function taxaDoMes(CarbonInterface $mes): ?float
    {
        try {
            $oficial = $this->repo->variacaoMensalPct('taxa_legal', $mes);
        } catch (IndiceIndisponivelException) {
            $oficial = null;
        }
        if ($oficial !== null) {
            return max(0.0, $oficial);
        }

        $selic = $this->repo->variacaoMensalPct('selic', $mes);
        $ipca = $this->repo->variacaoMensalPct('ipca', $mes);

        return $selic === null || $ipca === null ? null : max(0.0, $selic - $ipca);
    }
}
