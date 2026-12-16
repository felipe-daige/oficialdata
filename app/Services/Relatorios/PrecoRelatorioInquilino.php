<?php

namespace App\Services\Relatorios;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\AcordoComercial;

/**
 * Preço do R4 (§2): CPF R$ 29, CNPJ R$ 39, UF extra R$ 9,90 no Gratuito. Planos pagos levam a mesma
 * margem de relatórios do R1, o Corporativo assinado paga o custo, e ninguém paga abaixo do custo
 * estimado (pior caso, com o protesto de datas).
 *
 * Fiador (05/12/2026): + R$ 39 no bruto e as consultas dele no custo; o emolumento da matrícula do
 * imóvel dele entra DEPOIS do desconto e do piso, como no R2. 🔴 Emolumento nunca tem desconto
 * nem cortesia: é dinheiro de cartório pago pela nossa conta PJ.
 */
class PrecoRelatorioInquilino
{
    public function __construct(private ComposicaoInquilino $composicao, private EntitlementService $entitlements) {}

    /**
     * @param  array{tipo_pessoa: string, imovel: array{uf: string}}|null  $fiador  saída do `FiadorLocacao::normalizar`
     * @return array{bruto: float, fiador_bruto: float, nosso: float, emolumentos: float, total: float, desconto_pct: ?float, custo_estimado: float, regra: string, ufs: int}
     */
    public function precificar(User $owner, string $tipoPessoa, array $ufs, ?array $fiador = null, float $emolumento = 0.0): array
    {
        $qtd = max(1, count(array_unique($ufs)));
        $fiadorBruto = $fiador !== null ? round((float) config('relatorios.inquilino.precos.fiador', 39.00), 2) : 0.0;
        $bruto = round((float) config("relatorios.inquilino.precos.{$tipoPessoa}", 29.00)
            + (float) config('relatorios.inquilino.precos.uf_extra', 9.90) * ($qtd - 1) + $fiadorBruto, 2);
        $custo = CustoRelatorio::somar($this->composicao->todasDoPedido($tipoPessoa, $ufs ?: ['SP']), paginar: true);
        if ($fiador !== null) {
            $custo = round($custo + CustoRelatorio::somar($this->composicao->todasDoPedido($fiador['tipo_pessoa'], [$fiador['imovel']['uf']]), paginar: true), 2);
            // Pior caso de quem a matrícula do imóvel do fiador mostra (cônjuge, outros donos) e dos processos
            // dos ônus (14/12/2026): incluído no preço, entra só no custo estimado, como no Posso comprar?.
            $pessoa = array_merge(...array_values(app(ComposicaoImovel::class)->pessoa('compra', 'PF', (string) $fiador['imovel']['uf']) ?: [[]]));
            $custo = round($custo + CustoRelatorio::somar($pessoa) * max(0, (int) config('relatorios.imovel.pessoas_matricula_max', 3))
                + max(0, (int) config('relatorios.imovel.processos_onus_max', 5)) * (float) config('relatorios.imovel.custo_processo_onus', 0.30), 2);
        }
        $emolumento = $fiador !== null ? round(max(0.0, $emolumento), 2) : 0.0;

        $regra = 'tabela';
        $descontoPct = null;
        $total = $bruto;
        if (AcordoComercial::corporativoAssinado((int) $owner->id)) {
            $regra = 'custo';
            $total = $custo;
        } elseif (($margem = $this->entitlements->margemRelatorios($owner)) !== null) {
            if ($margem['tipo'] === 'desconto') {
                $regra = 'desconto';
                $descontoPct = (float) $margem['valor'];
                $total = $bruto * (1 - $descontoPct / 100);
            } elseif ($margem['tipo'] === 'pct') {
                $regra = 'custo_mais';
                $total = min($bruto, $custo * (1 + (float) $margem['valor'] / 100));
            }
        }

        $reservaOperacional = ReservaOperacionalRelatorio::estimar('inquilino');
        if (\App\Support\Planos\EscadaPlanos::ativa($owner)) {
            $custo += $reservaOperacional['total'];
            $descontoPct = (float) (\App\Support\Planos\EscadaPlanos::caps($owner)['desconto_relatorios_pct'] ?? 0);
            $total = max(round($bruto * (1 - $descontoPct / 100), 2), \App\Support\Planos\EscadaPlanos::comImpostos($custo));
            $regra = 'desconto_com_piso';
        }

        $nosso = round(max($total, $custo), 2);

        return [
            'bruto' => $bruto,
            'fiador_bruto' => $fiadorBruto,
            'nosso' => $nosso,
            'emolumentos' => $emolumento,
            'total' => round($nosso + $emolumento, 2),
            'desconto_pct' => $descontoPct,
            'reserva_operacional' => $reservaOperacional + ['aplicada' => \App\Support\Planos\EscadaPlanos::ativa($owner)],
            'custo_estimado' => $custo,
            'regra' => $regra,
            'ufs' => $qtd,
        ];
    }
}
