<?php

namespace App\Services\Correcao\Regime;

use App\Services\Correcao\CorrecaoMonetaria;
use App\Services\Correcao\IndiceIndisponivelException;
use Carbon\CarbonInterface;

class RegimeSelicPura implements RegimeCalculo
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
            'correcao_cents' => 0, 'juros_cents' => 0, 'indice_label' => 'SELIC acumulada (BCB)',
            'defasado' => false, 'corrigido_ate' => null, 'erro' => null, 'trechos' => [], 'avisos' => [],
        ];

        if ($de === null || $ate->lessThanOrEqualTo($de)) {
            return $vazio;
        }

        try {
            $r = $this->correcao->corrigir($valorCents, CorrecaoMonetaria::mesBase($de), $ate->copy()->startOfMonth(), 'selic');
        } catch (IndiceIndisponivelException $e) {
            return [...$vazio, 'erro' => 'Não foi possível corrigir agora — exibindo valores nominais.'];
        }

        return [
            'correcao_cents' => $r['valor_corrigido_cents'] - $valorCents,
            'juros_cents' => 0, // SELIC já embutida na correção; deJuros sem efeito
            'indice_label' => 'SELIC acumulada (BCB)',
            'defasado' => $r['defasado'],
            'corrigido_ate' => $r['corrigido_ate'],
            'erro' => null,
            'trechos' => array_values(array_filter([$r['trecho'] ?? null])),
            'avisos' => array_values(array_filter([$r['aviso'] ?? null])),
        ];
    }

    public function rotulo(): string
    {
        return 'SELIC pura (correção e juros embutidos)';
    }

    public function baseLegal(): string
    {
        return 'Atualização pela taxa SELIC acumulada — correção e juros já embutidos no índice.';
    }
}
