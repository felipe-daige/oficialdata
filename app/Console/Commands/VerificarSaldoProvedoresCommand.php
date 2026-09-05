<?php

namespace App\Console\Commands;

use App\Models\ProvedorCusto;
use App\Models\User;
use App\Notifications\SaldoProvedorBaixoAdmin;
use App\Services\Provedores\SaldoProvedorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Avisa o operador quando o caixa em um provedor cruza o limiar — antes de acabar.
 *
 * Roda no scheduler. Não bloqueia venda nem tira fonte do ar: a decisão de produto é avisar e
 * continuar vendendo, porque saldo baixo ainda entrega os próximos pedidos.
 */
class VerificarSaldoProvedoresCommand extends Command
{
    protected $signature = 'provedores:verificar-saldo
                            {--forcar : reenvia mesmo que já tenha avisado na janela}';

    protected $description = 'Confere o caixa nos provedores externos e avisa os admins quando está acabando';

    public function handle(SaldoProvedorService $saldos): int
    {
        foreach ($saldos->provedoresComCaixa() as $provedor) {
            // Sem `lerOrigem`: o scheduler não dispara corrida de browser no portal. Para o ONR
            // isso significa usar o último valor lido ou cair no derivado — suficiente para
            // decidir se avisa, e o e-mail diz de onde veio o número.
            $situacao = $saldos->situacao($provedor);

            if ($situacao['saldo'] === null) {
                $this->line("· {$provedor}: sem marco de saldo, nada a verificar.");

                continue;
            }

            $valor = number_format($situacao['saldo'], 2, ',', '.');

            if (! $situacao['baixo']) {
                $this->info("✓ {$provedor}: R$ {$valor}");

                // Saldo voltou ao normal: limpa a trava para que a PRÓXIMA queda avise de novo.
                // Sem isto, recarregar dentro da janela silenciaria o alerta seguinte.
                Cache::forget($this->chaveAviso($provedor));

                continue;
            }

            $this->warn("⚠ {$provedor}: R$ {$valor} (abaixo do limiar)");
            $this->avisar($provedor, $situacao);
        }

        return self::SUCCESS;
    }

    private function avisar(string $provedor, array $situacao): void
    {
        $chave = $this->chaveAviso($provedor);

        // Uma vez a cada 12 h. O scheduler roda de hora em hora e o saldo continua baixo até
        // alguém recarregar — sem trava, o mesmo aviso chegaria 12 vezes por dia e viraria ruído
        // que ninguém abre, inclusive no dia em que o caixa acabar de verdade.
        if (! $this->option('forcar') && Cache::get($chave)) {
            $this->line('  (já avisado nas últimas 12h)');

            return;
        }

        try {
            $admins = User::query()->where('is_admin', true)->get();

            if ($admins->isEmpty()) {
                Log::warning('Saldo baixo em provedor e nenhum admin para avisar', ['provedor' => $provedor]);

                return;
            }

            Notification::send($admins, new SaldoProvedorBaixoAdmin(
                provedor: $provedor,
                saldo: (float) $situacao['saldo'],
                limiar: (float) $situacao['limiar'],
                origemDoNumero: (string) $situacao['origem'],
                gastoDiario: $this->gastoDiarioMedio($provedor),
            ));

            Cache::put($chave, true, now()->addHours(12));
            $this->info('  aviso enviado a '.$admins->count().' admin(s)');
        } catch (\Throwable $e) {
            // Best-effort: falha de e-mail não pode derrubar o scheduler nem mascarar o resto.
            Log::warning('Falha ao avisar saldo baixo', ['provedor' => $provedor, 'erro' => $e->getMessage()]);
        }
    }

    /**
     * Consumo médio dos últimos 7 dias, para o e-mail dizer quantos dias o saldo ainda dura.
     *
     * `null` quando não houve gasto: dividir por zero viraria "dura infinitos dias", e o e-mail
     * prefere omitir a linha a publicar um número inventado.
     */
    private function gastoDiarioMedio(string $provedor): ?float
    {
        $total = ProvedorCusto::totalDesde($provedor, now()->subDays(7));

        return $total > 0 ? round($total / 7, 2) : null;
    }

    private function chaveAviso(string $provedor): string
    {
        return "provedor-saldo-baixo-avisado:{$provedor}";
    }
}
