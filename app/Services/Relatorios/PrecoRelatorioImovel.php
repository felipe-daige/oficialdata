<?php

namespace App\Services\Relatorios;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\AcordoComercial;

/**
 * Preço do R2 (§2): R$ 129 no Gratuito, com até 3 pessoas a mais incluídas (vendedores digitados ou
 * co-dono e cônjuge achados na matrícula, Felipe 14/12/2026), mais o emolumento COTADO da
 * matrícula como repasse. O desconto do plano (mesma regra e piso do R1) vale só na parte nossa;
 * 🔴 emolumento nunca tem desconto nem cortesia — é dinheiro de cartório pago pela nossa conta PJ.
 * A leitura da matrícula (R$ 14,90 avulsa) está incluída.
 */
class PrecoRelatorioImovel
{
    public function __construct(private ComposicaoImovel $composicao, private EntitlementService $entitlements) {}

    /**
     * @param  list<array{tipo_pessoa: string, uf?: ?string}>  $vendedores
     * @return array{bruto: float, nosso: float, emolumento: float, total: float, desconto_pct: ?float, custo_estimado: float, regra: string, vendedores: int, ufs: int}
     */
    public function precificar(User $owner, array $vendedores, string $ufImovel, bool $comPrefeitura, float $emolumento, string $modo = 'compra', int $rodadas = 1): array
    {
        if (in_array($modo, ComposicaoImovel::MODOS_RURAIS, true)) {
            $preco = $this->precificar($owner, $vendedores, $ufImovel, $comPrefeitura, $emolumento);
            $adicional = round(max(0, (float) config("relatorios.{$modo}.adicional", 0)), 2);

            return array_replace($preco, [
                'adicional_'.$modo => $adicional,
                'bruto' => round($preco['bruto'] + $adicional, 2),
                'nosso' => round($preco['nosso'] + $adicional, 2),
                'total' => round($preco['total'] + $adicional, 2),
            ]);
        }

        $qtd = max(1, count($vendedores));
        $extras = (float) config('relatorios.imovel.precos.vendedor_extra', 29.00) * ($qtd - 1);
        $bruto = match ($modo) {
            // Vigia até a escritura (Felipe, 07 e 08/12/2026): R$ 49 + R$ 19 por vendedor extra, mais o cartório.
            'vigia' => round((float) config('relatorios.imovel.precos.vigia', 49.00)
                + (float) config('relatorios.imovel.precos.vigia_vendedor_extra', 19.00) * ($qtd - 1), 2),
            'anunciar' => round((float) config('relatorios.imovel.precos.anunciar', 59.00), 2),
            // Meu imóvel está regular? (Felipe, 22/12/2026): R$ 59 + cartório, sem extra por dono.
            'regular' => round((float) config('relatorios.imovel.precos.regular', 59.00), 2),
            // Kit da escritura (Felipe, 07/12/2026): R$ 99 + R$ 29 por vendedor extra, mais o cartório.
            'escritura' => round((float) config('relatorios.imovel.precos.escritura', 99.00) + $extras, 2),
            // Posso comprar? (Felipe, 14/12/2026): as pessoas a mais entram no preço, até o teto.
            default => round((float) config('relatorios.imovel.precos.base', 129.00), 2),
        };
        // O vigia roda as fontes do vendedor em cada rodada: o piso conta todas.
        $custo = round(CustoRelatorio::somar($this->composicao->todasDoPedido($vendedores ?: [['tipo_pessoa' => 'PF']], $ufImovel, $comPrefeitura, $modo)) * max(1, $rodadas), 2);
        // Processos dos ônus lidos pelo número: o pior caso entra no piso (a fonte muda com o tribunal).
        if (in_array($modo, ['compra', 'anunciar', 'escritura'], true)) {
            $custo = round($custo + (int) config('relatorios.imovel.processos_onus_max', 5) * (float) config('relatorios.imovel.custo_processo_onus', 0.30), 2);
        }
        // Vigia (Felipe, 14/12/2026): quem a matrícula mostra entra no começo e na véspera (2 rodadas); o
        // processo de cada ônus, em toda rodada.
        if ($modo === 'vigia') {
            $pacote = CustoRelatorio::somar(array_merge(...array_values($this->composicao->pessoa('vigia', 'PF', $ufImovel) ?: [[]])));
            $custo = round($custo + max(0, (int) config('relatorios.imovel.pessoas_matricula_max', 3)) * $pacote * 2
                + max(0, (int) config('relatorios.imovel.processos_onus_max', 5)) * (float) config('relatorios.imovel.custo_processo_onus', 0.30) * max(1, $rodadas), 2);
        }

        $regra = 'tabela';
        $descontoPct = null;
        $nosso = $bruto;

        if (AcordoComercial::corporativoAssinado((int) $owner->id)) {
            $regra = 'custo';
            $nosso = $custo;
        } elseif (($margem = $this->entitlements->margemRelatorios($owner)) !== null) {
            if ($margem['tipo'] === 'desconto') {
                $regra = 'desconto';
                $descontoPct = (float) $margem['valor'];
                $nosso = $bruto * (1 - $descontoPct / 100);
            } elseif ($margem['tipo'] === 'pct') {
                $regra = 'custo_mais';
                $nosso = min($bruto, $custo * (1 + (float) $margem['valor'] / 100));
            }
        }

        $reservaOperacional = ReservaOperacionalRelatorio::estimar('imovel');
        if (\App\Support\Planos\EscadaPlanos::ativa($owner)) {
            $custo += $reservaOperacional['total'];
            $descontoPct = (float) (\App\Support\Planos\EscadaPlanos::caps($owner)['desconto_relatorios_pct'] ?? 0);
            $nosso = max(round($bruto * (1 - $descontoPct / 100), 2), \App\Support\Planos\EscadaPlanos::comImpostos($custo));
            $regra = 'desconto_com_piso';
        }

        $nosso = round(max($nosso, $custo), 2);
        $emolumento = round(max(0.0, $emolumento), 2);

        return [
            'bruto' => $bruto,
            'nosso' => $nosso,
            'emolumento' => $emolumento,
            'total' => round($nosso + $emolumento, 2),
            'desconto_pct' => $descontoPct,
            'reserva_operacional' => $reservaOperacional + ['aplicada' => \App\Support\Planos\EscadaPlanos::ativa($owner)],
            'custo_estimado' => $custo,
            'regra' => $regra,
            'vendedores' => $qtd,
            'ufs' => 1,
        ];
    }
}
