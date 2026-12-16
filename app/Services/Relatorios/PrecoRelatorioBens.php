<?php

namespace App\Services\Relatorios;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\AcordoComercial;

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
                if (\App\Support\Consultas\ExigeDeposito::bloqueada('pesquisa_previa_bens', $owner->id)) {
                    throw new \RuntimeException(\App\Support\Consultas\ExigeDeposito::MOTIVO);
                }
                throw new \RuntimeException('UF sem preço disponível para pesquisa de imóveis.');
            }
        }
        $imoveis = array_intersect_key($precos, array_flip($ufs));
        $emolumentos = array_sum(array_map(fn ($uf) => (float) config("rpa.onr.cobertura_por_uf.{$uf}.valor", 0), $ufs));
        $base = (float) config('relatorios.bens.precos.base', 49) + $extras * (float) config('relatorios.bens.precos.empresa_extra', 9.9);
        $fontes = array_unique(array_merge($this->identificacao->identificacao($tipo), $tipo === 'PF' ? $this->identificacao->confirmacaoPf() : [], $this->composicao->patrimonio($tipo, [])['base']));
        $custo = CustoRelatorio::somar($fontes);
        $custo += (5 + $extras) * CustoRelatorio::somar($this->composicao->empresas());
        $custo += 10 * CustoRelatorio::unitario('sigef_detalhes_parcela');
        // Reserva conservadora para até 5 páginas SIGEF por alvo/empresa.
        $custo += 4 * (6 + $extras) * CustoRelatorio::unitario('sigef_parcelas');
        $totalBase = $base;
        $regra = 'tabela';
        $desconto = null;
        if (AcordoComercial::corporativoAssinado((int) $owner->id)) {
            $totalBase = $custo;
            $regra = 'custo';
        } elseif (($m = $this->entitlements->margemRelatorios($owner)) !== null) {
            if ($m['tipo'] === 'desconto') {
                $desconto = (float) $m['valor'];
                $totalBase = $base * (1 - $desconto / 100);
                $regra = 'desconto';
            } elseif ($m['tipo'] === 'pct') {
                $totalBase = min($base, $custo * (1 + (float) $m['valor'] / 100));
                $regra = 'custo_mais';
            }
        }
        $piso = $custo;
        $reservaOperacional = ReservaOperacionalRelatorio::estimar('bens');
        if (\App\Support\Planos\EscadaPlanos::ativa($owner)) {
            $custo += $reservaOperacional['total'];
            $desconto = (float) (\App\Support\Planos\EscadaPlanos::caps($owner)['desconto_relatorios_pct'] ?? 0);
            $totalBase = round($base * (1 - $desconto / 100), 2);
            $piso = \App\Support\Planos\EscadaPlanos::comImpostos($custo);
            $regra = 'desconto_com_piso';
        }
        $totalBase = round(max($totalBase, $piso), 2);

        return ['bruto' => round($base + array_sum($imoveis), 2), 'total' => round($totalBase + array_sum($imoveis), 2),
            'base_total' => $totalBase, 'desconto_pct' => $desconto, 'regra' => $regra, 'ufs' => count($ufs),
            'empresas' => 5 + $extras, 'empresas_extras' => $extras, 'imoveis_por_uf' => $imoveis,
            'imoveis_total' => round(array_sum($imoveis), 2), 'emolumentos' => round($emolumentos, 2),
            'taxas_pesquisa' => round(array_sum($imoveis) - $emolumentos, 2),
            'reserva_operacional' => $reservaOperacional + ['aplicada' => \App\Support\Planos\EscadaPlanos::ativa($owner)],
            'custo_estimado' => round($custo + $emolumentos, 2), 'precos_por_uf' => $precos,
            'nacional_total' => round(array_sum($precos), 2)];
    }
}
