<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\AssistenteGastoAcimaDoTetoAdmin;
use App\Services\Assistente\PoliticaUso;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Vigia do gasto do assistente: lista contas acima do teto do dia comercial que gastaram nas últimas
 * horas. Os tetos já barram antes de gastar; o vigia acusa o que mesmo assim passou (teto mexido,
 * corrida, bug). Saída 1 quando acusa, para o scheduler registrar; nada acusado = silêncio com saída 0.
 */
class VigiarGastoAssistenteCommand extends Command
{
    protected $signature = 'assistente:vigiar-gasto {--horas= : Janela em horas (padrão: assistente.vigia_horas)}';

    protected $description = 'Acusa contas do assistente acima do teto de gasto do dia';

    public function handle(PoliticaUso $politica): int
    {
        $horas = (int) ($this->option('horas') ?: config('assistente.vigia_horas', 6));
        $achados = $politica->contasAcimaDoTeto($horas);

        if ($achados === []) {
            $this->line("Assistente: nenhuma conta acima do teto nas últimas {$horas} h.");

            return self::SUCCESS;
        }

        foreach ($achados as $a) {
            $linha = sprintf('Conta %d acima do teto da faixa %d: R$ %s gastos de R$ %s no dia.',
                $a['dono'], $a['faixa'], number_format($a['gasto'], 2, ',', '.'), number_format($a['teto'], 2, ',', '.'));
            $this->error($linha);
            Log::warning('Assistente IA: '.$linha, $a);
        }

        $this->avisar($achados);

        return self::FAILURE;
    }

    /** Um aviso por janela: condição sustentada não vira e-mail a cada 15 min. */
    private function avisar(array $achados): void
    {
        $janela = (int) config('assistente.vigia_janela_aviso_minutos', 60);
        $chave = 'assistente:vigia:aviso';
        if ($janela > 0 && Cache::has($chave)) {
            $this->comment('Aviso suprimido: já houve um nas últimas '.$janela.' min.');

            return;
        }
        try {
            $admins = User::where('is_admin', true)->get();
            if ($admins->isNotEmpty()) {
                Notification::send($admins, new AssistenteGastoAcimaDoTetoAdmin($achados));
            }
            if ($janela > 0) {
                Cache::put($chave, true, $janela * 60);
            }
        } catch (\Throwable $e) {
            Log::warning('Falha ao avisar admin sobre gasto do assistente', ['erro' => $e->getMessage()]);
        }
    }
}
