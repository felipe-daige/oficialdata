<?php

namespace App\Support\Planos;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\AcordoComercial;
use App\Support\Consultas\CustoFonte;

final class EscadaPlanos
{
    public static function capabilities(array $oferta): array
    {
        return [
            'escada_ordinarias' => true,
            'consultas_inclusas_mes' => (int) $oferta['consultas'],
            'certidoes_inclusas_mes' => 0,
            'protesto_divida_inclusas_mes' => 0,
            'processos_monitorados_inclusos' => 0,
            'partes_inclusas' => (int) $oferta['partes'],
            'relatorios_essencial_inclusos_mes' => (int) $oferta['essencial'],
            'relatorios_completo_inclusos_mes' => (int) $oferta['completo'],
            // Escada pública: `desconto` único (extras e relatórios). Ofertas de topo: só relatórios.
            'desconto_relatorios_pct' => (int) ($oferta['desconto'] ?? $oferta['desconto_relatorios']),
            'fontes_inclusas' => [],
        ];
    }

    public static function caps(User|int|null $user): array
    {
        $user = is_int($user) ? User::find($user) : $user;

        if ($user === null) {
            return [];
        }
        $owner = $user->accountOwner();
        $ent = app(EntitlementService::class);
        if ($owner->hasActiveTrial() && $owner->trial_source === 'trial_empresarial_admin' && ! ($owner->subscription?->vigente() && $owner->subscription?->plan?->codigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO)) {
            return (array) $ent->planFor($owner)->capabilities;
        }

        return (array) $ent->planoContratado($owner)->capabilities;
    }

    public static function ativa(User|int|null $user): bool
    {
        return (self::caps($user)['escada_ordinarias'] ?? false) === true;
    }

    /** O plano que vale para preço e cota é da categoria investigativa? */
    public static function investigativo(User|int|null $user): bool
    {
        return (self::caps($user)['categoria'] ?? null) === \App\Models\SubscriptionPlan::CATEGORIA_INVESTIGATIVO;
    }

    /**
     * Cartório ONR gasta a cota e, dentro dela, sai só pelo emolumento? Do Escritório para cima
     * (Felipe, 2026-10-27): plano na escada com cota de pelo menos a do Escritório. Essencial e
     * Profissional pagam a taxa com o desconto do plano (`PrecoOnr`). `cartorio_na_cota` explícito
     * na capability vence a regra.
     */
    public static function cartorioNaCota(array $caps): bool
    {
        if (($caps['escada_ordinarias'] ?? false) !== true) {
            return false;
        }
        if (array_key_exists('cartorio_na_cota', $caps)) {
            return (bool) $caps['cartorio_na_cota'];
        }

        return (int) ($caps['consultas_inclusas_mes'] ?? 0) >= (int) config('planos.escada.escritorio.consultas', 100);
    }

    public static function ordinaria(string $chave): bool
    {
        if (AcordoComercial::ehRepasse($chave) || ! in_array($chave, config('planos.ordinarias', []), true)) {
            return false;
        }
        $custo = config("advocacia.custo_maximo.{$chave}") ?? CustoFonte::de($chave);

        return $custo !== null && (float) $custo <= (float) config('planos.reserva_ordinaria', 0.05);
    }

    public static function comImpostos(float $valor): float
    {
        $taxa = min(99.0, max(0.0, (float) config('advocacia.custo_impostos_taxas_pct', 15))) / 100;

        return ceil(($valor / (1 - $taxa) - 0.0000001) * 100) / 100;
    }
}
