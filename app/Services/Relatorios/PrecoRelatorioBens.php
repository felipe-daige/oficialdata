<?php

namespace App\Services\Relatorios;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\AcordoComercial;
use App\Support\Consultas\CustoFonte;

class PrecoRelatorioBens
{
    public function __construct(private ComposicaoBens $composicao, private ComposicaoEssencial $identificacao, private EntitlementService $entitlements) {}

    public function precificar(User $owner, string $tipo, array $ufs, int $extras = 0): array
    {
        $extras = max(0, min(15, $extras));
        $ufs = array_values(array_unique($ufs));
        $precos = $this->composicao->precosPorUf($owner);
        foreach ($ufs as $uf) {
            if (! isset($precos[$uf])) {
                throw new \RuntimeException('UF sem preço disponível para pesquisa de imóveis.');
            }
        }
        $imoveis = array_intersect_key($precos, array_flip($ufs));
        $emolumentos = array_sum(array_map(fn ($uf) => (float) config("rpa.onr.cobertura_por_uf.{$uf}.valor", 0), $ufs));
        $base = (float) config('relatorios.bens.precos.base', 99) + $extras * (float) config('relatorios.bens.precos.empresa_extra', 9.9);
        $fontes = array_unique(array_merge($this->identificacao->identificacao($tipo), $tipo === 'PF' ? $this->identificacao->confirmacaoPf() : [], $this->composicao->patrimonio($tipo, [])['base']));
        $custo = array_sum(array_map(fn ($f) => (float) (CustoFonte::de($f) ?? 0), $fontes));
        $custo += (5 + $extras) * array_sum(array_map(fn ($f) => (float) (CustoFonte::de($f) ?? 0), $this->composicao->empresas()));
        $custo += 10 * (float) (CustoFonte::de('sigef_detalhes_parcela') ?? 0);
        // Reserva conservadora para até 5 páginas SIGEF por alvo/empresa.
        $custo += 4 * (6 + $extras) * (float) (CustoFonte::de('sigef_parcelas') ?? 0);
        $totalBase = $base;
        $regra = 'tabela';
        $desconto = null;
        if (AcordoComercial::corporativoAssinado((int) $owner->id)) {
            $totalBase = $custo;
            $regra = 'custo';
        } elseif (($m = $this->entitlements->margemAvulsa($owner)) !== null) {
            if ($m['tipo'] === 'desconto') {
                $desconto = (float) $m['valor'];
                $totalBase = $base * (1 - $desconto / 100);
                $regra = 'desconto';
            } elseif ($m['tipo'] === 'pct') {
                $totalBase = min($base, $custo * (1 + (float) $m['valor'] / 100));
                $regra = 'custo_mais';
            }
        }
        $totalBase = round(max($totalBase, $custo), 2);

        return ['bruto' => round($base + array_sum($imoveis), 2), 'total' => round($totalBase + array_sum($imoveis), 2),
            'base_total' => $totalBase, 'desconto_pct' => $desconto, 'regra' => $regra, 'ufs' => count($ufs),
            'empresas' => 5 + $extras, 'empresas_extras' => $extras, 'imoveis_por_uf' => $imoveis,
            'imoveis_total' => round(array_sum($imoveis), 2), 'emolumentos' => round($emolumentos, 2),
            'custo_estimado' => round($custo + $emolumentos, 2), 'precos_por_uf' => $precos,
            'nacional_total' => round(array_sum($precos), 2)];
    }
}
