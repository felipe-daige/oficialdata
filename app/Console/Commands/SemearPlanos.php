<?php

namespace App\Console\Commands;

use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Console\Command;

/**
 * Grava SÓ os planos pedidos a partir do seeder. Existe porque rodar o seeder inteiro em produção
 * sobrescreve o que o admin editou nos outros planos (preço, assentos, capabilities).
 */
class SemearPlanos extends Command
{
    protected $signature = 'planos:semear {codigos* : códigos do SubscriptionPlanSeeder}';

    protected $description = 'Cria ou atualiza apenas os planos informados, a partir do seeder';

    public function handle(): int
    {
        $definicoes = collect(SubscriptionPlanSeeder::definitions())->keyBy('codigo');
        $pedidos = (array) $this->argument('codigos');
        $faltando = array_values(array_diff($pedidos, $definicoes->keys()->all()));
        if ($faltando !== []) {
            $this->error('Código sem definição no seeder: '.implode(', ', $faltando));

            return self::FAILURE;
        }
        foreach ($pedidos as $codigo) {
            SubscriptionPlan::updateOrCreate(['codigo' => $codigo], $definicoes[$codigo]);
            $this->info("· {$codigo} gravado");
        }

        return self::SUCCESS;
    }
}
