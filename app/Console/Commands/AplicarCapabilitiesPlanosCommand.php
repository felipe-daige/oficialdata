<?php

namespace App\Console\Commands;

use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Console\Command;

/**
 * Aplica as CAPABILITIES do seeder aos planos, sem tocar em saldo nem em assentos.
 *
 * 🔴 Existe porque `db:seed --class=SubscriptionPlanSeeder` escreve a linha INTEIRA, e a escada de
 * 2026-09-14 baixou `creditos_inclusos` em três tiers (Equipe 160→100, Escritório 270→200,
 * Corporativo 750→400) e mexeu em `assentos_inclusos`. Rodar o seeder cheio numa base com
 * assinantes reduz o que eles já contrataram — decisão do Felipe em 2026-09-15: "não muda o saldo
 * de ninguém, nem os assentos".
 *
 * As capabilities são outra coisa: são a franquia, os preços por fonte e a margem de cartório. Elas
 * PRECISAM subir, senão a franquia do topo não existe no banco e `FranquiaConsumo` lê ausência —
 * que por construção significa "sem franquia", e o tier cai no preço de custo.
 *
 * ⚠️ Quando o congelamento de saldo (`account_subscriptions.saldo_mensal_contratado`) estiver
 * preenchido para toda assinatura viva, o seeder cheio volta a ser seguro e este comando perde a
 * razão de existir — porque aí a redução do plano não alcança quem já assinou.
 */
class AplicarCapabilitiesPlanosCommand extends Command
{
    protected $signature = 'planos:aplicar-capabilities
                            {--dry-run : mostra o que mudaria, sem gravar}';

    protected $description = 'Atualiza as capabilities dos planos (franquia, preços, margens) preservando saldo e assentos';

    public function handle(): int
    {
        $seco = (bool) $this->option('dry-run');
        $mudancas = 0;

        foreach (SubscriptionPlanSeeder::definitions() as $def) {
            $plano = SubscriptionPlan::where('codigo', $def['codigo'])->first();

            if ($plano === null) {
                $this->warn("plano {$def['codigo']} não existe nesta base — pulado");

                continue;
            }

            $antes = (array) ($plano->capabilities ?? []);
            $depois = $def['capabilities'];

            // 🔴 `armazenamento_mb` fica FORA: é limite contratado, da mesma natureza de saldo e
            // assentos. Reduzi-lo em quem já guarda arquivo é tirar espaço vendido.
            if (array_key_exists('armazenamento_mb', $antes)) {
                $depois['armazenamento_mb'] = $antes['armazenamento_mb'];
            }

            $diff = [];

            foreach ($depois as $chave => $valor) {
                if (json_encode($antes[$chave] ?? null) !== json_encode($valor)) {
                    $diff[] = sprintf('%s: %s → %s', $chave,
                        json_encode($antes[$chave] ?? null, JSON_UNESCAPED_UNICODE),
                        json_encode($valor, JSON_UNESCAPED_UNICODE));
                }
            }

            if ($diff === []) {
                continue;
            }

            $this->line("<info>{$plano->codigo}</info> ({$plano->nome})");

            foreach ($diff as $linha) {
                $this->line('   '.$linha);
            }

            if (! $seco) {
                $plano->capabilities = $depois;
                $plano->save();
            }

            $mudancas++;
        }

        $this->newLine();
        $this->table(
            ['plano', 'saldo (intocado)', 'assentos (intocado)'],
            SubscriptionPlan::orderBy('ordem')->get()
                ->map(fn ($p) => [$p->codigo, $p->creditos_inclusos, $p->assentos_inclusos])
                ->all(),
        );

        $this->info($seco
            ? "{$mudancas} plano(s) MUDARIAM — nada foi gravado (--dry-run)."
            : "{$mudancas} plano(s) atualizados. Saldo e assentos preservados.");

        if (! $seco && $mudancas > 0) {
            $this->warn('Recicle o worker: ele carrega o container de serviços na memória ao subir.');
            $this->line('  docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan queue:restart');
        }

        return self::SUCCESS;
    }
}
