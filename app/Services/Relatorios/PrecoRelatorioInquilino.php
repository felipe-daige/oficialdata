<?php

namespace App\Services\Relatorios;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\AcordoComercial;
use App\Support\Consultas\CustoFonte;

/**
 * Preço do R4 (§2): CPF R$ 29, CNPJ R$ 39, UF extra R$ 9,90 no Gratuito. Planos pagos levam a mesma
 * `margem_avulsa` do R1, o Corporativo assinado paga o custo, e ninguém paga abaixo do custo
 * estimado (pior caso, com o protesto de datas).
 */
class PrecoRelatorioInquilino
{
    public function __construct(private ComposicaoInquilino $composicao, private EntitlementService $entitlements) {}

    /** @return array{bruto: float, total: float, desconto_pct: ?float, custo_estimado: float, regra: string, ufs: int} */
    public function precificar(User $owner, string $tipoPessoa, array $ufs): array
    {
        $qtd = max(1, count(array_unique($ufs)));
        $bruto = round((float) config("relatorios.inquilino.precos.{$tipoPessoa}", 29.00)
            + (float) config('relatorios.inquilino.precos.uf_extra', 9.90) * ($qtd - 1), 2);
        $custo = round(array_sum(array_map(
            fn (string $f) => (float) (CustoFonte::de($f) ?? 0.0),
            $this->composicao->todasDoPedido($tipoPessoa, $ufs ?: ['SP']),
        )), 2);

        $regra = 'tabela';
        $descontoPct = null;
        $total = $bruto;
        if (AcordoComercial::corporativoAssinado((int) $owner->id)) {
            $regra = 'custo';
            $total = $custo;
        } elseif (($margem = $this->entitlements->margemAvulsa($owner)) !== null) {
            if ($margem['tipo'] === 'desconto') {
                $regra = 'desconto';
                $descontoPct = (float) $margem['valor'];
                $total = $bruto * (1 - $descontoPct / 100);
            } elseif ($margem['tipo'] === 'pct') {
                $regra = 'custo_mais';
                $total = min($bruto, $custo * (1 + (float) $margem['valor'] / 100));
            }
        }

        return [
            'bruto' => $bruto,
            'total' => round(max($total, $custo), 2),
            'desconto_pct' => $descontoPct,
            'custo_estimado' => $custo,
            'regra' => $regra,
            'ufs' => $qtd,
        ];
    }
}
