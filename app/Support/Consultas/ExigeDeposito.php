<?php

namespace App\Support\Consultas;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\PricingCatalogService;

/**
 * Fontes que só abrem depois do PRIMEIRO DEPÓSITO da conta (decisão de 2026-09-28).
 *
 * São as que gastam dinheiro de terceiro pela nossa conta PJ — Cenprot Nacional e a cadeia do RI
 * Digital (pesquisa prévia, matrícula, inteiro teor), onde o emolumento sai na hora e ato
 * registral não estorna. Saldo de trial, bônus e crédito manual NÃO liberam: a mesma regra que
 * trava Compliance e Due Diligence (`PricingCatalogService::userHasFirstPurchase`).
 *
 * Conta sem saldo também libera (20/11/2026): só consulta pagando o Pix da primeira consulta.
 *
 * Liberam, nesta ordem: acordo personalizado vigente (no Cenprot, o flag `cenprot_liberado` do
 * acordo decide nos dois sentidos) · assinatura paga vigente · compra confirmada do DONO da conta
 * — membro herda o depósito de quem paga.
 * Dispensa operacional explícita por conta/fonte também libera o histórico de depósito;
 * não altera saldo, preços, finalidade ou a negativa expressa do Cenprot no acordo.
 *
 * A lista é config (`advocacia.fontes_exigem_deposito`); a regra é esta classe, lida pela vitrine,
 * pelo `precificar()`, pela reconsulta e pelo `aplicavelPara()` de cada fonte — quem valida antes
 * de cobrar e quem executa depois concordam.
 */
final class ExigeDeposito
{
    public const MOTIVO = 'Disponível depois do primeiro depósito de saldo na conta.';

    public static function bloqueada(string $chave, ?int $userId): bool
    {
        if ($userId === null || ! in_array($chave, (array) config('advocacia.fontes_exigem_deposito', []), true)) {
            return false;
        }

        $dono = User::find($userId)?->accountOwner();

        if ($dono === null) {
            return false;
        }

        $acordo = AcordoComercial::para($dono);

        if ($acordo !== null) {
            return $chave === 'protestos' && array_key_exists('cenprot_liberado', $acordo)
                ? ! $acordo['cenprot_liberado']
                : false;
        }

        // Liberação assistida por conta/fonte. Só dispensa o histórico de depósito:
        // saldo disponível, preço, finalidade e gates operacionais continuam obrigatórios.
        $dispensas = (array) config('advocacia.fontes_dispensa_deposito_por_conta', []);
        if ($dispensas !== []) {
            $contaId = $dono->ownedAccount()->value('id');
            if ($contaId !== null && in_array($chave, (array) ($dispensas[$contaId] ?? []), true)) {
                return false;
            }
        }

        if (app(EntitlementService::class)->planoContratado($dono)->codigo !== 'free') {
            return false;
        }

        // Pix da primeira consulta (Felipe, 20/11/2026): conta SEM saldo só consulta pagando — o Pix
        // do valor da consulta é dinheiro real, então a trava não tem o que proteger e a fonte abre.
        // A trava segue para quem tem saldo sem nunca ter depositado (trial legado, bônus, crédito
        // manual): é esse saldo que não pode virar emolumento pago pela nossa conta PJ.
        // 🔴 Fora de trial: o trial manual dá a cota do plano do trial com saldo R$ 0, e ali a fonte sairia
        // pela cota, sem Pix nenhum (achado do code review de 20/11). O Gratuito não tem cota.
        if ((float) $dono->credits <= 0 && ! $dono->hasActiveTrial()) {
            return false;
        }

        return ! app(PricingCatalogService::class)->userHasFirstPurchase($dono);
    }

    /** @param  array<int, string>  $chaves */
    public static function algumaBloqueada(array $chaves, ?int $userId): bool
    {
        foreach ($chaves as $chave) {
            if (self::bloqueada((string) $chave, $userId)) {
                return true;
            }
        }

        return false;
    }
}
