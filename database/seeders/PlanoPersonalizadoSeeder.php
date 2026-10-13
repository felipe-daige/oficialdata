<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class PlanoPersonalizadoSeeder extends Seeder
{
    /** Plano privado: valores da assinatura são negociados em cada concessão. */
    public function run(): void
    {
        $base = collect(SubscriptionPlanSeeder::definitions())->firstWhere('codigo', 'corporativo');
        $base = array_replace($base, [
            'codigo' => SubscriptionPlan::CODIGO_PERSONALIZADO,
            'nome' => 'Personalizado',
            'ordem' => 99,
            'is_active' => false,
            'preco_mensal_centavos' => 0,
            'preco_anual_centavos' => 0,
            'creditos_inclusos' => 0,
            'capabilities' => array_replace($base['capabilities'], [
                'consumo_gratuito' => true,
                'preco_sob_acordo' => true,
                'margem_onr_pct' => 0,
            ]),
        ]);

        SubscriptionPlan::firstOrCreate(['codigo' => SubscriptionPlan::CODIGO_PERSONALIZADO], $base);
    }
}
