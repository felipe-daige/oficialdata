<?php

namespace App\Console\Commands;

use App\Jobs\EnviarAvisoProcessualJob;
use App\Models\ProcessoAvisoEntrega;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DespacharAvisosProcessuaisCommand extends Command
{
    protected $signature = 'processos:despachar-avisos {--dry-run} {--limite=100}';

    protected $description = 'Agenda entregas processuais opt-in vencidas, sem consultar tribunais';

    public function handle(): int
    {
        if (! Schema::hasTable('processo_aviso_entregas')) {
            $this->info('Ledger ainda não instalado.');

            return self::SUCCESS;
        }
        $limite = min(1000, max(1, (int) $this->option('limite')));
        if ($this->option('dry-run')) {
            $this->info((string) ProcessoAvisoEntrega::where('estado', 'pendente')
                ->where('disponivel_em', '<=', now())->whereIn('canal', ['email', 'whatsapp'])->limit($limite)->count());

            return self::SUCCESS;
        }
        // Se o worker morreu depois de iniciar o transporte, o resultado pode ser ambíguo:
        // registrar para inspeção humana, sem reenvio automático.
        ProcessoAvisoEntrega::where('estado', 'processando')->where('updated_at', '<', now()->subMinutes(10))
            ->update(['estado' => 'indeterminado', 'erro' => 'Worker interrompido durante envio']);
        // Enfileirado sem job iniciado: recuperação segura. O job trava a linha antes de enviar.
        ProcessoAvisoEntrega::where('estado', 'enfileirado')->where('tentativas', 0)
            ->where('enfileirado_em', '<', now()->subMinutes(15))->orderBy('id')->limit($limite)
            ->get()->pluck('grupo_chave')->unique()->each(function ($chave) {
                $ids = ProcessoAvisoEntrega::where('grupo_chave', $chave)
                    ->where('estado', 'enfileirado')->where('tentativas', 0)
                    ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
                if ($ids === []) {
                    return;
                }
                if (count($ids) === 1) {
                    EnviarAvisoProcessualJob::dispatch($ids[0]);
                } else {
                    \App\Jobs\EnviarResumoProcessualJob::dispatch($ids);
                }
            });
        $ids = DB::transaction(function () use ($limite) {
            $linhas = ProcessoAvisoEntrega::where('estado', 'pendente')
                ->where('disponivel_em', '<=', now())->whereIn('canal', ['email', 'whatsapp'])
                ->with('evento.processo')->orderBy('id')->limit($limite)->lockForUpdate()->get();
            $grupos = $linhas->groupBy(function ($linha) {
                if ($linha->frequencia === 'imediato') {
                    return 'unico:'.$linha->id;
                }

                return implode(':', [$linha->user_id, $linha->canal, $linha->frequencia,
                    $linha->disponivel_em?->format('Y-m-d H:i'), $linha->evento?->processo?->user_id]);
            });
            foreach ($grupos as $grupo) {
                $idsGrupo = $grupo->pluck('id')->all();
                $chave = hash('sha256', implode(':', [$grupo->first()->user_id, $grupo->first()->canal,
                    $grupo->first()->frequencia, $grupo->first()->disponivel_em?->format('Y-m-d H:i'), $grupo->first()->id]));
                ProcessoAvisoEntrega::whereIn('id', $idsGrupo)->update([
                    'estado' => 'enfileirado', 'enfileirado_em' => now(), 'grupo_chave' => $chave,
                ]);
                if (count($idsGrupo) === 1) {
                    EnviarAvisoProcessualJob::dispatch($idsGrupo[0]);
                } else {
                    \App\Jobs\EnviarResumoProcessualJob::dispatch($idsGrupo);
                }
            }

            return $linhas->pluck('id');
        });
        $this->info($ids->count().' entrega(s) agendadas.');

        return self::SUCCESS;
    }
}
