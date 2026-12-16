<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    /** Tier sem assinatura. É o fallback de `planFor()` — "não assina", não "assina o grátis". */
    public const CODIGO_FREE = 'free';

    public const CODIGO_PERSONALIZADO = 'personalizado';

    /** Códigos da oferta vigente; registros de trial, acordo e históricos ficam fora da vitrine. */
    public const CODIGOS_VITRINE = ['free', 'essencial', 'profissional', 'escritorio', 'corporativo', 'investigacao_50', 'investigacao_100', 'investigacao_ilimitado', 'integrador'];

    public const CATEGORIA_JURIDICO = 'juridico';

    public const CATEGORIA_INVESTIGATIVO = 'investigativo';

    /** Quem revende cartório pela API: mensalidade sem crédito de saldo e taxa de atacado. */
    public const CATEGORIA_INTEGRADOR = 'integrador';

    /** Assinatura da Ficha do Imóvel: o crédito do mês não paga cartório ({@see \App\Services\Ficha\AssinaturaFicha}). */
    public const CATEGORIA_FICHA = 'ficha';

    /** Categoria de vitrine. Ausência = jurídico (todo plano anterior a 2026-10-14). */
    public function categoria(): string
    {
        return (string) ($this->capabilities['categoria'] ?? self::CATEGORIA_JURIDICO);
    }

    protected $table = 'subscription_plans';

    protected $fillable = [
        'codigo', 'nome', 'preco_mensal_centavos', 'preco_anual_centavos',
        'creditos_inclusos', 'faixa_slug', 'limite_clientes', 'limite_cnpjs_monitorados',
        'frequencia_padrao_dias', 'profundidade_auto_monitor', 'assentos_inclusos',
        'preco_assento_extra_centavos', 'rollover_cap_multiplicador', 'capabilities', 'is_active', 'ordem',
        'mp_preapproval_plan_id_mensal', 'mp_preapproval_plan_id_anual',
    ];

    protected $casts = [
        'preco_mensal_centavos' => 'integer',
        'preco_anual_centavos' => 'integer',
        'creditos_inclusos' => 'float',
        'limite_clientes' => 'integer',
        'limite_cnpjs_monitorados' => 'integer',
        'frequencia_padrao_dias' => 'integer',
        'assentos_inclusos' => 'integer',
        'preco_assento_extra_centavos' => 'integer',
        'rollover_cap_multiplicador' => 'float',
        'capabilities' => 'array',
        'is_active' => 'boolean',
        'ordem' => 'integer',
    ];

    public function subscriptions(): HasMany
    {
        return $this->hasMany(AccountSubscription::class);
    }

    /**
     * Plano padrão (Free) — fallback quando a conta não tem assinatura.
     *
     * Resiliente: se a linha 'free' não existir no banco (ex.: seed ausente),
     * devolve um Free em memória a partir da definição canônica do seeder, em vez
     * de estourar ModelNotFoundException nos hot paths (getTierForUser/planFor).
     */
    public static function free(): self
    {
        $plan = static::where('codigo', self::CODIGO_FREE)->first();

        if ($plan !== null) {
            return $plan;
        }

        $definicao = collect(\Database\Seeders\SubscriptionPlanSeeder::definitions())
            ->firstWhere('codigo', self::CODIGO_FREE);

        return new self($definicao);
    }

    /**
     * Planos ativos ordenados — resiliente igual ao free(): se a tabela estiver
     * vazia (seed ausente em prod), devolve os tiers em memória a partir da
     * definição canônica do seeder, pra UI nunca renderizar vazio.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function allActive(): \Illuminate\Support\Collection
    {
        $rows = static::where('is_active', true)->whereIn('codigo', self::CODIGOS_VITRINE)->orderBy('ordem')->get();

        if ($rows->isNotEmpty()) {
            return $rows->toBase();
        }

        return collect(\Database\Seeders\SubscriptionPlanSeeder::definitions())
            ->filter(fn ($def) => ($def['is_active'] ?? true) === true)
            ->map(fn ($def) => new self($def))
            ->sortBy('ordem')
            ->values();
    }

    public function capability(string $key, mixed $default = null): mixed
    {
        return $this->capabilities[$key] ?? $default;
    }

    public function margemRelatorios(): mixed
    {
        $margem = $this->capability('margem_avulsa');
        $desconto = $this->capability('desconto_relatorios_pct');
        if ($this->categoria() === self::CATEGORIA_INVESTIGATIVO && $desconto !== null) {
            return ['tipo' => 'desconto', 'valor' => $desconto];
        }

        return $margem;
    }

    public function precoCentavos(string $ciclo): int
    {
        return $ciclo === 'anual' ? (int) $this->preco_anual_centavos : (int) $this->preco_mensal_centavos;
    }
}
