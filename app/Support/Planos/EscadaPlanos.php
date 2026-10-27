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

    /** Cartório ONR gasta a cota do plano? Sim quando há degrau ({@see degrauCartorio}). */
    public static function cartorioNaCota(array $caps): bool
    {
        return self::degrauCartorio($caps) !== null;
    }

    /**
     * Degrau que dá a taxa do cartório DENTRO da cota (`planos.onr.taxas_na_cota`, Felipe,
     * 2026-10-27): o maior degrau da escada cuja cota o plano alcança — Comercial, Empresarial e
     * acordo com cota grande ficam no do Escritório; cota menor que a do Essencial fica sem
     * cartório na cota. `cartorio_na_cota` explícito vence: `false` tira, `true` põe no topo.
     */
    public static function degrauCartorio(array $caps): ?string
    {
        if (($caps['escada_ordinarias'] ?? false) !== true) {
            return null;
        }
        $degraus = array_keys((array) config('planos.onr.taxas_na_cota', []));
        if (array_key_exists('cartorio_na_cota', $caps)) {
            return $caps['cartorio_na_cota'] ? (end($degraus) ?: null) : null;
        }

        $cota = (int) ($caps['consultas_inclusas_mes'] ?? 0);
        $degrau = null;
        foreach ($degraus as $codigo) {
            $minimo = config("planos.escada.{$codigo}.consultas");
            if ($minimo !== null && $cota >= (int) $minimo) {
                $degrau = $codigo;
            }
        }

        return $degrau;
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
