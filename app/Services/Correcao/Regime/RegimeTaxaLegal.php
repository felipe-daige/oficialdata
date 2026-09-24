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
            'defasado' => false, 'corrigido_ate' => null, 'erro' => null, 'trechos' => [],
        ];

        if ($de === null || $ate->lessThanOrEqualTo($de)) {
            return $vazio;
        }

        try {
            $r = $this->correcao->corrigir($valorCents, $de->copy()->startOfMonth(), $ate->copy()->startOfMonth(), 'ipca');
            $corrigido = $r['valor_corrigido_cents'];
            $inicioJuros = $deJuros && $deJuros->greaterThan($de) ? $deJuros : $de;
            $juros = $rendeJuros ? (int) round($this->somaJurosPct($inicioJuros, $ate) * $corrigido / 100) : 0;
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
        ];
    }

    /**
     * Soma das taxas mensais (SELIC − IPCA, mínimo 0) no intervalo, pro rata die
     * no mês parcial. Juros simples (não capitalizados), conforme art. 406 §1º CC.
     */
    private function somaJurosPct(CarbonInterface $de, CarbonInterface $ate): float
    {
        $soma = 0.0;
        $cursor = $de->copy();

        while ($cursor->lessThan($ate)) {
            $proxMes = $cursor->copy()->startOfMonth()->addMonth();
            $fim = $proxMes->lessThan($ate) ? $proxMes : $ate->copy();
            $diasTrecho = (int) $cursor->diffInDays($fim);
            $diasNoMes = max(1, $cursor->copy()->daysInMonth);
            $mesRef = $cursor->copy()->startOfMonth();

            $selic = $this->repo->variacaoMensalPct('selic', $mesRef) ?? 0.0;
            $ipca = $this->repo->variacaoMensalPct('ipca', $mesRef) ?? 0.0;
            $soma += max(0.0, $selic - $ipca) * ($diasTrecho / $diasNoMes);

            $cursor = $fim;
        }

        return $soma;
    }

    public function rotulo(): string
    {
        return 'Taxa Legal (Lei 14.905/2024)';
    }

    public function baseLegal(): string
    {
        return 'Correção pelo IPCA + juros = SELIC deduzido o IPCA (zerados se negativo) — Lei 14.905/2024, art. 406, §1º, do Código Civil.';
    }
}
