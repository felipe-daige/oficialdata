<?php

namespace App\Services\Correcao\Regime;

use App\Services\Correcao\CatalogoIndices;
use App\Services\Correcao\CorrecaoMonetaria;
use App\Services\Correcao\IndiceIndisponivelException;
use App\Services\Correcao\JurosMora;
use Carbon\CarbonInterface;

class RegimeTema810 implements RegimeCalculo
{
    public function __construct(private CorrecaoMonetaria $correcao) {}

    public function aplicar(
        int $valorCents,
        ?CarbonInterface $de,
        CarbonInterface $ate,
        bool $rendeJuros,
        ?CarbonInterface $deJuros = null,
    ): array {
        $vazio = [
            'correcao_cents' => 0, 'juros_cents' => 0, 'indice_label' => CatalogoIndices::rotulo('ipcae'),
            'defasado' => false, 'corrigido_ate' => null, 'erro' => null, 'trechos' => [], 'avisos' => [],
        ];

        if ($de === null || $ate->lessThanOrEqualTo($de)) {
            return $vazio;
        }

        try {
            $r = $this->correcao->corrigir($valorCents, CorrecaoMonetaria::mesBase($de), $ate->copy()->startOfMonth(), 'ipcae');
        } catch (IndiceIndisponivelException $e) {
            return [...$vazio, 'erro' => 'Não foi possível corrigir agora — exibindo valores nominais.'];
        }

        $corrigido = $r['valor_corrigido_cents'];
        $inicioJuros = $deJuros && $deJuros->greaterThan($de) ? $deJuros : $de;
        $dias = (int) $inicioJuros->diffInDays($ate);
        $juros = $rendeJuros ? JurosMora::calcular($corrigido, 1.0, $dias) : 0;

        return [
            'correcao_cents' => $corrigido - $valorCents,
            'juros_cents' => $juros,
            'indice_label' => CatalogoIndices::rotulo('ipcae'),
            'defasado' => $r['defasado'],
            'corrigido_ate' => $r['corrigido_ate'],
            'erro' => null,
            'trechos' => array_values(array_filter([$r['trecho'] ?? null])),
            'avisos' => array_values(array_filter([$r['aviso'] ?? null])),
        ];
    }

    public function rotulo(): string
    {
        return 'IPCA-E + 1% a.m. (Tema 810)';
    }

    public function baseLegal(): string
    {
        return 'Correção pelo IPCA-E + juros de 1% a.m. — STF RE 870.947 / Tema 810 da Repercussão Geral.';
    }
}
