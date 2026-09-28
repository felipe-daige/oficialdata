<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Financeiro\RateioPromocional;
use App\Support\Financeiro\TipoSaldo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reproduz o ledger inteiro de cada usuário com a regra de `RateioPromocional` e grava
 * `valor_promocional` / `saldo_promocional_apos` em toda linha.
 *
 * Existe porque as colunas nasceram em 2026-09-27: sem isto a margem da trilha admin só
 * separaria receita de bônus dali em diante, e o histórico — justamente o que mostrava lucro em
 * consulta paga com trial — continuaria mentindo.
 *
 * Idempotente: recalcula do zero, em ordem de `id`, e sobrescreve. Roda sob o lock do usuário
 * (o mesmo que o `SaldoService` segura), então um débito que chegue no meio espera.
 */
class RatearSaldoPromocionalCommand extends Command
{
    protected $signature = 'saldo:ratear-promocional
        {--user= : Restringe a um user_id}
        {--dry-run : Não grava, só relata}';

    protected $description = 'Separa, em cada lançamento do ledger, o saldo promocional (trial, ajuste, plano) do pago (Mercado Pago).';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $usuarios = DB::table('credit_transactions')->distinct()->orderBy('user_id')
            ->when($this->option('user'), fn ($q, $id) => $q->where('user_id', (int) $id))
            ->pluck('user_id');

        $alteradas = 0;
        foreach ($usuarios as $userId) {
            $alteradas += DB::transaction(function () use ($userId, $dryRun) {
                User::whereKey($userId)->lockForUpdate()->first();

                return $this->reproduzir((int) $userId, $dryRun);
            });
        }

        $this->info(($dryRun ? '[dry-run] ' : '')."{$usuarios->count()} usuário(s), {$alteradas} linha(s) alterada(s).");

        return self::SUCCESS;
    }

    private function reproduzir(int $userId, bool $dryRun): int
    {
        $linhas = DB::table('credit_transactions')->where('user_id', $userId)->orderBy('id')->get();

        $promocional = null;
        $debitosPorOrigem = [];
        $alteradas = 0;

        foreach ($linhas as $t) {
            $amount = (float) $t->amount;
            $saldoAntes = round((float) $t->balance_after - $amount, 2);
            // Mesma regra do SaldoService: saldo que nunca passou pelo ledger é promocional.
            $promocional ??= max(0.0, $saldoAntes);

            $chave = $t->source_type !== null ? $t->source_type.'#'.$t->source_id : null;
            $origem = null;
            if ($amount > 0 && $chave !== null && TipoSaldo::natureza($t->type) === TipoSaldo::NATUREZA_ESTORNO
                && ($debitosPorOrigem[$chave]['debitado'] ?? 0) > 0) {
                $origem = $debitosPorOrigem[$chave];
            }

            $valor = RateioPromocional::ratear($amount, $t->type, $t->source_type, $promocional, $saldoAntes, $origem);
            $promocional = RateioPromocional::saldoApos($promocional, $valor, (float) $t->balance_after);

            if ($amount < 0 && $chave !== null) {
                $debitosPorOrigem[$chave]['debitado'] = ($debitosPorOrigem[$chave]['debitado'] ?? 0) - $amount;
                $debitosPorOrigem[$chave]['promocional'] = ($debitosPorOrigem[$chave]['promocional'] ?? 0) - $valor;
            }

            $mudou = $t->valor_promocional === null || $t->saldo_promocional_apos === null
                || abs((float) $t->valor_promocional - $valor) >= 0.005
                || abs((float) $t->saldo_promocional_apos - $promocional) >= 0.005;

            if ($mudou) {
                $alteradas++;
                if (! $dryRun) {
                    DB::table('credit_transactions')->where('id', $t->id)->update([
                        'valor_promocional' => $valor,
                        'saldo_promocional_apos' => $promocional,
                    ]);
                }
            }
        }

        return $alteradas;
    }
}
