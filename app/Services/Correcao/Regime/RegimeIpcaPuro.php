<?php

namespace App\Services\Correcao\Regime;

use App\Services\Correcao\CatalogoIndices;
use App\Services\Correcao\CorrecaoMonetaria;
use App\Services\Correcao\IndiceIndisponivelException;
use Carbon\CarbonInterface;

/**
 * Só correção monetária pelo IPCA do IBGE, sem juros. Sentença que manda "corrigir pelo
 * IPCA/IBGE" e trata juros à parte (ou não os concede). Antes só dava pelo Personalizado com
 * juros zerados à mão — ninguém achava (pedido de cliente, 2026-09-24).
 */
class RegimeIpcaPuro implements RegimeCalculo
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
            'correcao_cents' => 0, 'juros_cents' => 0, 'indice_label' => CatalogoIndices::rotulo('ipca'),
            'defasado' => false, 'corrigido_ate' => null, 'erro' => null, 'trechos' => [], 'avisos' => [],
        ];

        if ($de === null || $ate->lessThanOrEqualTo($de)) {
            return $vazio;
        }

        try {
            $r = $this->correcao->corrigir($valorCents, CorrecaoMonetaria::mesBase($de), $ate->copy()->startOfMonth(), 'ipca');
        } catch (IndiceIndisponivelException $e) {
            return [...$vazio, 'erro' => 'Não foi possível corrigir agora — exibindo valores nominais.'];
        }

        return [
            'correcao_cents' => $r['valor_corrigido_cents'] - $valorCents,
            'juros_cents' => 0, // sem juros por definição; deJuros sem efeito
            'indice_label' => CatalogoIndices::rotulo('ipca'),
            'defasado' => $r['defasado'],
            'corrigido_ate' => $r['corrigido_ate'],
            'erro' => null,
            'trechos' => array_values(array_filter([$r['trecho'] ?? null])),
            'avisos' => array_values(array_filter([$r['aviso'] ?? null])),
        ];
    }

    public function rotulo(): string
    {
        return 'IPCA (IBGE) — só correção, sem juros';
    }

    public function baseLegal(): string
    {
        return 'Correção monetária pelo IPCA/IBGE (número-índice, SIDRA tabela 1737), sem incidência de juros.';
    }
}
