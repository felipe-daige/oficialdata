<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\ApiFilaParadaAdmin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Sonda da fila `api` (§9.5 do padrão da API): a idade do job DISPONÍVEL mais velho.
 *
 * Com worker próprio, o modo de falha da API mudou de "atrasa a tela" para "para sozinha em
 * silêncio": `worker-api` morto não gera erro, só protocolos que nunca fecham. Job agendado para o
 * futuro (`available_at` adiante, retry com delay) não conta — ele não está esperando ninguém.
 *
 * Saída 1 quando acusa, para o scheduler registrar a falha no log dele também.
 */
class ApiSondaFilaCommand extends Command
{
    protected $signature = 'api:sonda-fila';

    protected $description = 'Avisa o operador quando a fila da API pública para de andar';

    public function handle(): int
    {
        $fila = (string) config('api.fila', 'api');
        $limite = (int) config('api.sonda.idade_maxima_minutos', 10);
        $agora = now()->getTimestamp();

        $pendentes = DB::table((string) config('queue.connections.database.table', 'jobs'))
            ->where('queue', $fila)
            ->whereNull('reserved_at')
            ->where('available_at', '<=', $agora);

        $total = (clone $pendentes)->count();
        $maisAntigo = (clone $pendentes)->min('available_at');
        $idade = $maisAntigo === null ? 0 : intdiv($agora - (int) $maisAntigo, 60);

        $this->line("Fila {$fila}: {$total} job(s) esperando, o mais antigo há {$idade} min (limite {$limite}).");

        if ($total === 0 || $idade < $limite) {
            return self::SUCCESS;
        }

        $this->avisar($total, $idade, $fila);

        return self::FAILURE;
    }

    private function avisar(int $total, int $idade, string $fila): void
    {
        // Worker morto por uma noite não pode virar 100 e-mails: é assim que o operador aprende a
        // filtrar justamente este canal.
        $janela = (int) config('api.sonda.janela_aviso_minutos', 60);
        $chave = 'api:sonda-fila:aviso';

        if ($janela > 0 && Cache::has($chave)) {
            $this->comment('Aviso suprimido: já houve um nas últimas '.$janela.' min.');

            return;
        }

        try {
            $admins = User::where('is_admin', true)->get();

            if ($admins->isNotEmpty()) {
                Notification::send($admins, new ApiFilaParadaAdmin($total, $idade, $fila));
            }

            if ($janela > 0) {
                Cache::put($chave, true, $janela * 60);
            }
        } catch (\Throwable $e) {
            Log::warning('Falha ao avisar admin sobre a fila da API', ['erro' => $e->getMessage()]);
        }
    }
}
