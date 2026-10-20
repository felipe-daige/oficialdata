<?php

namespace App\Console\Commands;

use App\Services\Rpa\AutorizacaoAtoPago;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Aprova os atos pagos no ONR de UM lote de origem interna (smoke, teste...), por poucas horas.
 *
 * 🔴 Só se roda com o "ok" do Felipe para AQUELE lote e AQUELE valor (regra de 20/10/2026, depois de
 * R$ 177,04 gastos por testes que ninguém aprovou). Pedido de cliente não passa por aqui: lote de
 * tela, API ou suporte já é autorizado pela própria produção.
 */
class OnrAprovarAtoCommand extends Command
{
    protected $signature = 'onr:aprovar-ato {lote : id do consulta_lote} {--horas=2 : validade da aprovação}';

    protected $description = 'Aprova ato pago no ONR para um lote interno (só com o ok do Felipe)';

    public function handle(): int
    {
        $loteId = (int) $this->argument('lote');
        $lote = DB::table('consulta_lotes')->where('id', $loteId)->first(['id', 'user_id', 'origem', 'fontes_selecionadas']);
        if ($lote === null) {
            $this->error("Lote {$loteId} não existe.");

            return self::FAILURE;
        }

        $horas = max(1, min(24, (int) $this->option('horas')));
        Cache::put(AutorizacaoAtoPago::chaveAprovacao($loteId), now()->toIso8601String(), now()->addHours($horas));
        $this->warn("Lote {$loteId} (origem ".($lote->origem ?? 'nula').", fontes {$lote->fontes_selecionadas}) APROVADO para ato pago por {$horas} h.");

        return self::SUCCESS;
    }
}
