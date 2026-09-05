<?php

namespace App\Console\Commands;

use App\Models\Participante;
use App\Models\User;
use App\Support\VinculoParticipante;
use Illuminate\Console\Command;

/**
 * Adota os participantes que ficaram sem cliente dono antes de F1 fechar as portas.
 *
 * Idempotente: só toca linha com `cliente_id` nulo. Participante de usuário sem empresa própria é
 * REPORTADO, nunca chutado em um cliente qualquer — ver docs/plataforma/identidade/README.md §F1.
 */
class BackfillParticipantesSemDono extends Command
{
    protected $signature = 'participantes:backfill-sem-dono {--dry-run : Apenas relata, não altera}';

    protected $description = 'Vincula à empresa própria os participantes sem cliente dono';

    public function handle(): int
    {
        $orfaos = Participante::whereNull('cliente_id')->get(['id', 'user_id', 'documento']);

        if ($orfaos->isEmpty()) {
            $this->info('Nenhum participante sem dono.');

            return self::SUCCESS;
        }

        $adotados = 0;
        $semEmpresa = [];

        foreach ($orfaos->groupBy('user_id') as $userId => $doUsuario) {
            $user = User::find($userId);
            $donoId = $user ? VinculoParticipante::donoPadrao($user) : null;

            if ($donoId === null) {
                foreach ($doUsuario as $p) {
                    $semEmpresa[] = "user {$userId} · participante {$p->id} · {$p->documento}";
                }

                continue;
            }

            if ($this->option('dry-run')) {
                $adotados += $doUsuario->count();

                continue;
            }

            $adotados += Participante::whereIn('id', $doUsuario->pluck('id'))
                ->update(['cliente_id' => $donoId]);
        }

        $this->info(($this->option('dry-run') ? '[dry-run] ' : '')."Adotados: {$adotados}");

        if ($semEmpresa !== []) {
            $this->warn('Sem empresa própria (não alterados):');
            foreach ($semEmpresa as $linha) {
                $this->warn("  {$linha}");
            }
        }

        return self::SUCCESS;
    }
}
