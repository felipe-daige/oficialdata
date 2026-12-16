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
            // Processos acompanhados inclusos (`planos.escada.*.processos`, 2026-10-31). Era 0 fixo,
            // e como isto entra por `array_replace` no seeder a constante zerava a cota que cada
            // plano declarava — o plano anunciava processos inclusos e cobrava todos. Oferta sem a
            // chave segue em 0, que é "sem cota", nunca "ilimitado".
            'processos_monitorados_inclusos' => (int) ($oferta['processos'] ?? 0),
            'partes_inclusas' => (int) $oferta['partes'],
            'relatorios_essencial_inclusos_mes' => (int) $oferta['essencial'],
            'relatorios_completo_inclusos_mes' => (int) $oferta['completo'],
            // Escada pública: `desconto` único (extras e relatórios). Ofertas de topo: só relatórios.
            'desconto_relatorios_pct' => (int) ($oferta['desconto'] ?? $oferta['desconto_relatorios']),
            'fontes_inclusas' => [],
        ] + (isset($oferta['consultas_dia']) ? [
            // Cota DIÁRIA (08/12/2026): só a oferta que a traz. Empresarial e Parceiro não têm
            // `consultas_dia`: seguem mensais.
            'consultas_inclusas_dia' => (int) $oferta['consultas_dia'],
            'cartorio_inclusos_dia' => (int) ($oferta['cartorio_dia'] ?? 0),
            'excedente_cota' => (float) config('planos.cota_diaria.excedente', 0.50),
        ] : []);
    }

    /** O plano destas capabilities vende cota DIÁRIA (`consultas_inclusas_dia` > 0)? */
    public static function diaria(array $caps): bool
    {
        return (int) ($caps['consultas_inclusas_dia'] ?? 0) > 0;
    }

    /**
     * Cota de consultas num mês de 30 dias: a do dia × 30 no plano de cota diária, a do mês no resto.
     * Para conta que precisa de um número mensal (economia do plano, valor da unidade); é o teto,
     * porque a cota do dia que sobra não passa para o dia seguinte.
     */
    public static function cotaMensalEquivalente(array $caps): int
    {
        return self::diaria($caps) ? (int) $caps['consultas_inclusas_dia'] * 30 : (int) ($caps['consultas_inclusas_mes'] ?? 0);
    }

    /**
     * A oferta da escada para o seeder: `planos.escada.{codigo}` com a cota diária
     * (`planos.cota_diaria.escada.{codigo}`) junta. `null` = o código não é da escada.
     */
    public static function oferta(string $codigo): ?array
    {
        $oferta = config('planos.escada.'.$codigo);
        if (! is_array($oferta)) {
            return null;
        }

        return $oferta + (array) config('planos.cota_diaria.escada.'.$codigo, []);
    }

    public static function caps(User|int|null $user): array
    {
        $user = is_int($user) ? User::find($user) : $user;

        if ($user === null) {
            return [];
        }
        $owner = $user->accountOwner();
        $ent = app(EntitlementService::class);
        if ($owner->hasActiveTrial() && \App\Support\TrialOferta::ehManual($owner->trial_source) && ! ($owner->subscription?->vigente() && $owner->subscription?->plan?->codigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO)) {
            return (array) $ent->planFor($owner)->capabilities;
        }

        return (array) $ent->planoContratado($owner)->capabilities;
    }

    /**
     * Código do plano que vale para preço e cota — o mesmo plano de onde `caps()` lê.
     *
     * Existe porque "plano contratado" e "plano que vale" divergem no trial manual: a conta em
     * trial de integrador não contratou nada (Gratuito), e quem buscava a taxa pelo código do
     * contratado caía em `planos.integradores.free`, que não existe.
     */
    public static function codigo(User $user): string
    {
        $owner = $user->accountOwner();
        $ent = app(EntitlementService::class);
        if ($owner->hasActiveTrial() && \App\Support\TrialOferta::ehManual($owner->trial_source) && ! ($owner->subscription?->vigente() && $owner->subscription?->plan?->codigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO)) {
            return (string) $ent->planFor($owner)->codigo;
        }

        return (string) $ent->planoContratado($owner)->codigo;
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
     * Cartório ONR gasta a cota do plano?
     *
     * 🔴 **Não — é EXTRAORDINÁRIA desde 2026-10-31 (Felipe), e por isso devolve `false` sempre.**
     *
     * A cota é escolhida por PREÇO: {@see ordinaria()} exige a chave em `planos.ordinarias` E custo
     * ≤ `planos.reserva_ordinaria` (R$ 0,05). Das 350 fontes do registry, 176 passam e 174 ficam de
     * fora; das 174, 143 ficam de fora só por serem caras (`cnd_federal` custa R$ 0,30). As três do
     * ONR nunca passaram nesse teste — são repasse, com emolumento de R$ 10 a R$ 77 — e estavam na
     * cota por uma exceção posta à mão em 15/10/2026. Isto para a exceção, não muda a regra.
     *
     * O plano continua pesando no PREÇO: ele dá a taxa (`planos.onr.taxas_por_degrau`, via
     * {@see degrauCartorio}), em qualquer canal, com a execução por nossa conta.
     *
     * A função fica porque é o ponto único que alimenta `EixoFranquia::de()` nos quatro chamadores
     * (`FranquiaCota`, `CatalogoFontesAvulsas`, `ComparativoEconomia` e o débito do lote) — e é por
     * ela que se religa o desenho antigo se a decisão voltar atrás.
     */
    public static function cartorioNaCota(array $caps): bool
    {
        // Cota diária (08/12/2026): o Escritório e o Comercial ganham atos de cartório por dia sem
        // taxa, num eixo PRÓPRIO (`EixoFranquia::CARTORIO`), que não gasta as consultas.
        return (int) ($caps['cartorio_inclusos_dia'] ?? 0) > 0;
    }

    /**
     * Degrau que dá a taxa do cartório (`planos.onr.taxas_por_degrau`): o maior degrau da escada
     * cuja cota o plano alcança — Comercial, Empresarial e acordo com cota grande ficam no do
     * Escritório; cota menor que a do Essencial fica sem degrau e paga a tabela da tela.
     * `cartorio_na_cota` explícito ainda vence, agora só sobre a TAXA.
     *
     * ⚠️ Não decide mais se o cartório consome cota — isso é {@see cartorioNaCota}, e é `false`.
     */
    public static function degrauCartorio(array $caps): ?string
    {
        if (($caps['escada_ordinarias'] ?? false) !== true) {
            return null;
        }
        $degraus = array_keys(self::taxasPorDegrau());
        if (array_key_exists('cartorio_na_cota', $caps)) {
            return $caps['cartorio_na_cota'] ? (end($degraus) ?: null) : null;
        }

        // Cota diária (08/12/2026): o degrau sai da cota POR DIA, contra a de cada plano da escada.
        $diaria = self::diaria($caps);
        $cota = (int) ($diaria ? $caps['consultas_inclusas_dia'] : ($caps['consultas_inclusas_mes'] ?? 0));
        $degrau = null;
        foreach ($degraus as $codigo) {
            $minimo = $diaria ? config("planos.cota_diaria.escada.{$codigo}.consultas_dia") : config("planos.escada.{$codigo}.consultas");
            if ($minimo !== null && $cota >= (int) $minimo) {
                $degrau = $codigo;
            }
        }

        return $degrau;
    }

    /**
     * Taxas de cartório por degrau: `planos.onr.taxas_por_degrau` e, com a cota diária, o degrau
     * próprio do Comercial (`planos.cota_diaria.taxas_cartorio_corporativo`). Fonte única para quem
     * lê a tabela (preço, texto de guia, vitrine).
     *
     * @return array<string, array<string, float>>
     */
    public static function taxasPorDegrau(): array
    {
        $taxas = (array) config('planos.onr.taxas_por_degrau', []);

        return $taxas + ['corporativo' => (array) config('planos.cota_diaria.taxas_cartorio_corporativo', [])];
    }

    /**
     * A fonte entra na cota de consultas do plano (a do dia, na escada)?
     *
     * Quem decide é o CUSTO (Felipe, 16/12/2026): fonte nova barata nasce na cota. A lista fechada de
     * 09/10/2026 (`planos.ordinarias`) deixou 45 fontes de custo quase zero cobrando à parte de quem já
     * paga o plano; ela segue valendo só para admitir fonte SENSÍVEL (localização, cota de acordo).
     *
     * 🔴 Custo R$ 0 não quer dizer grátis: robô que gasta emolumento também lê R$ 0 em {@see CustoFonte}.
     * Repasse e tela própria de cartório ficam fora por CONTRATO; o resto sai por
     * `planos.fora_da_cota_do_dia`.
     */
    public static function ordinaria(string $chave): bool
    {
        if ($chave === \App\Support\Consultas\CndEstadualAdministrativa::CHAVE) {
            return self::ordinaria('cnd_estadual');
        }
        if (AcordoComercial::ehRepasse($chave)
            || in_array($chave, (array) config('planos.fora_da_cota_do_dia', []), true)
            || ! (in_array($chave, (array) config('planos.ordinarias', []), true) || self::entraPeloCusto($chave))) {
            return false;
        }
        $custo = config("advocacia.custo_maximo.{$chave}") ?? CustoFonte::de($chave);

        return $custo !== null && (float) $custo <= (float) config('planos.reserva_ordinaria', 0.05);
    }

    /**
     * Entra na cota ESPECIAL por mês (16/12/2026)? A fonte fora da cota do dia que custa dinheiro,
     * mas pouco: custo conhecido até `planos.cota_diaria.especial_custo_maximo`, ou listada. Nunca
     * repasse de cartório nem produto de tela própria. Docs: docs/plataforma/camada-consultas/cota-diaria.md
     */
    public static function especial(string $chave): bool
    {
        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($chave);
        if ($fonte === null || AcordoComercial::ehRepasse($chave)
            || $fonte instanceof \App\Services\Consultas\Contracts\FonteDaTelaPropria
            || $fonte instanceof \App\Services\Consultas\Contracts\FontePrecoDinamico) {
            return false;
        }
        // Listada ou da Skynet vem antes da cota do dia: custa 0 no registro e por isso passaria na
        // regra do dia, de onde a cota diária a tira (`EixoFranquia::de`).
        if (self::sempreEspecial($chave)) {
            return true;
        }
        if (self::ordinaria($chave) || in_array($chave, (array) config('planos.fora_da_cota_do_dia', []), true)) {
            return false;
        }
        $custo = config("advocacia.custo_maximo.{$chave}") ?? CustoFonte::de($chave);

        return $custo !== null && (float) $custo > 0.0 && (float) $custo <= (float) config('planos.cota_diaria.especial_custo_maximo', 2.0);
    }

    /**
     * Vai SEMPRE para a cota especial, nunca para a do dia: listada à mão, ou consulta da Skynet
     * (Felipe, 16/12/2026: "todas as consultas do Skynet são cota especial"; na prática custam só a
     * mensalidade fixa, então não gastam o teto de custo do trial).
     */
    public static function sempreEspecial(string $chave): bool
    {
        if (in_array($chave, (array) config('planos.cota_diaria.especiais_listadas', []), true)) {
            return true;
        }
        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($chave);

        return $fonte !== null && in_array($fonte->provider(), (array) config('planos.cota_diaria.provedores_especiais', []), true);
    }

    private static function entraPeloCusto(string $chave): bool
    {
        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($chave);

        return $fonte !== null
            && ! $fonte instanceof \App\Services\Consultas\Contracts\FonteDaTelaPropria
            && ! AcordoComercial::ehSensivel($chave);
    }

    public static function comImpostos(float $valor): float
    {
        $taxa = min(99.0, max(0.0, (float) config('advocacia.custo_impostos_taxas_pct', 15))) / 100;

        return ceil(($valor / (1 - $taxa) - 0.0000001) * 100) / 100;
    }
}
