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
 * Sonda das filas da API, do parceiro e do assistente: a idade do job DISPONÍVEL mais velho.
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
        $falhou = false;
        $padrao = (int) config('api.sonda.idade_maxima_minutos', 10);
        $filas = [
            (string) config('api.fila', 'api') => $padrao,
            (string) config('api.relatorios.fila', 'parceiro') => (int) config('api.relatorios.sonda_idade_maxima_minutos', 10),
            (string) config('assistente.fila', 'assistente') => $padrao,
            // A busca nacional enfileira todas as fatias de uma vez e o único processo as consome em
            // série: a última espera a busca inteira. Limite próprio, senão toda busca avisaria.
            (string) config('api.busca_nacional.fila', 'api-busca') => (int) config('api.busca_nacional.sonda_idade_maxima_minutos', 30),
        ];
        foreach ($filas as $fila => $limite) {
            $falhou = $this->sondar((string) $fila, $limite) === self::FAILURE || $falhou;
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }

    private function sondar(string $fila, int $limite): int
    {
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
        $chave = $fila === 'api' ? 'api:sonda-fila:aviso' : 'api:sonda-fila:aviso:'.$fila;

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
