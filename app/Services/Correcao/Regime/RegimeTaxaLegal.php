<?php

namespace App\Services\Correcao\Regime;

use App\Services\Correcao\CatalogoIndices;
use App\Services\Correcao\CorrecaoMonetaria;
use App\Services\Correcao\IndiceIndisponivelException;
use App\Services\Correcao\RepositorioIndices;
use Carbon\CarbonInterface;

class RegimeTaxaLegal implements RegimeCalculo
{
    public function __construct(
        private CorrecaoMonetaria $correcao,
        private RepositorioIndices $repo,
    ) {}

    public function aplicar(
        int $valorCents,
        ?CarbonInterface $de,
        CarbonInterface $ate,
        bool $rendeJuros,
        ?CarbonInterface $deJuros = null,
    ): array {
        $vazio = [
            'correcao_cents' => 0, 'juros_cents' => 0, 'indice_label' => CatalogoIndices::rotulo('ipca'),
            'defasado' => false, 'corrigido_ate' => null, 'erro' => null, 'trechos' => [], 'avisos' => [],
        ];

        if ($de === null || $ate->lessThanOrEqualTo($de)) {
            return $vazio;
        }

        try {
            $r = $this->correcao->corrigir($valorCents, CorrecaoMonetaria::mesBase($de), $ate->copy()->startOfMonth(), 'ipca');
            $corrigido = $r['valor_corrigido_cents'];
            $inicioJuros = $deJuros && $deJuros->greaterThan($de) ? $deJuros : $de;
            [$pctJuros, $mesesSemTaxa] = $rendeJuros ? $this->somaJurosPct($inicioJuros, $ate) : [0.0, []];
            $juros = (int) round($pctJuros * $corrigido / 100);
        } catch (IndiceIndisponivelException $e) {
            return [...$vazio, 'erro' => 'Não foi possível corrigir agora — exibindo valores nominais.'];
        }

        return [
            'correcao_cents' => $corrigido - $valorCents,
            'juros_cents' => $juros,
            'indice_label' => CatalogoIndices::rotulo('ipca'),
            'defasado' => $r['defasado'],
            'corrigido_ate' => $r['corrigido_ate'],
            'erro' => null,
            'trechos' => array_values(array_filter([$r['trecho'] ?? null])),
            'avisos' => array_values(array_filter([
                $r['aviso'] ?? null,
                $mesesSemTaxa === [] ? null
                    : 'Taxa Legal ainda sem número para '.implode(', ', $mesesSemTaxa).' — juros desse(s) mês(es) não entraram.',
            ])),
        ];
    }

    /**
     * Soma das taxas mensais no intervalo, pro rata die no mês parcial. Juros simples (não
     * capitalizados), art. 406 §1º CC.
     *
     * A taxa do mês é a que o BCB PUBLICA (SGS 29543, Res. CMN 5.171/2024). Até 2026-09-24 o
     * sistema fazia SELIC − IPCA do mesmo mês por conta própria, que não é a conta do CMN (ela usa
     * a SELIC e o IPCA-15 do mês anterior, por divisão): 100 mil desde 10/09/2024 davam R$ 392,89
     * de juros a mais. Mês sem taxa oficial (antes da vigência, ou BCB fora do ar) cai na
     * aproximação SELIC − IPCA; sem nenhuma das duas o mês fica de fora e vira aviso — antes o
     * IPCA ausente contava como 0 e o mês corrente entrava com a SELIC inteira.
     *
     * @return array{0:float,1:array<int,string>} [soma em %, meses sem taxa ('m/Y')]
     */
    private function somaJurosPct(CarbonInterface $de, CarbonInterface $ate): array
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

    public function rotulo(): string
    {
        return 'Taxa Legal (Lei 14.905/2024)';
    }

    public function baseLegal(): string
    {
        // "Selic" em caixa mista de propósito: a seção de fontes do PDF cita pela sigla em caixa
        // alta, e os juros vêm da série da Taxa Legal, não da SELIC.
        return 'Correção pelo IPCA + juros pela Taxa Legal publicada pelo Banco Central (Selic deduzida do IPCA, zerada se negativa) — Lei 14.905/2024, art. 406, §1º, do Código Civil; Res. CMN 5.171/2024.';
    }
}
