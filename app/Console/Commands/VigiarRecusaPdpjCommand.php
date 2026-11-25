<?php

namespace App\Console\Commands;

use App\Models\FonteChamada;
use App\Models\User;
use App\Notifications\PdpjRecusaAltaAdmin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Vigia da recusa do PDPJ (CNJ): em 22/11/2026 foram 82% de `503` por horas sem aviso nenhum. O sinal
 * vem das chamadas dos clientes (`fonte_chamadas`); não faz pedido nenhum ao CNJ. Saída 1 quando acusa.
 *
 * Só avisa, não pausa: em 23/11, 30 de 48 repetições logo depois da recusa deram certo.
 */
class VigiarRecusaPdpjCommand extends Command
{
    protected $signature = 'pdpj:vigiar-recusa';

    protected $description = 'Avisa os admins quando o PDPJ falha em boa parte dos pedidos';

    public function handle(): int
    {
        $c = (array) config('consultas.providers.pdpj.vigia');
        $minutos = (int) ($c['minutos'] ?? 60);
        $chamadas = FonteChamada::where('provedor', 'pdpj')->where('created_at', '>=', now()->subMinutes($minutos))->get(['slug', 'status']);
        $falhas = $chamadas->where('status', 'retry');
        $total = $chamadas->count();

        if ($total < (int) ($c['minimo'] ?? 10) || $falhas->count() / $total < (float) ($c['taxa'] ?? 0.5)) {
            $this->line("PDPJ: {$falhas->count()} de {$total} pedidos sem resposta nos últimos {$minutos} min.");

            return self::SUCCESS;
        }

        $medida = [
            'total' => $total, 'falhas' => $falhas->count(), 'minutos' => $minutos,
            'tribunais' => $falhas->map(fn ($f) => strtoupper(explode('/', (string) $f->slug)[2] ?? ''))->filter()->unique()->sort()->values()->all(),
        ];
        $linha = 'PDPJ sem responder: '.PdpjRecusaAltaAdmin::taxa($medida)." nos últimos {$minutos} min.";
        $this->error($linha);
        Log::warning($linha, $medida);
        $this->avisar($medida);

        return self::FAILURE;
    }

    /** Um aviso por janela: instabilidade que dura o dia não vira mensagem a cada 15 min. */
    private function avisar(array $medida): void
    {
        $horas = (int) config('consultas.providers.pdpj.vigia.silencio_horas', 6);
        if (Cache::has('pdpj:vigia:recusa')) {
            $this->comment("Aviso suprimido: já houve um nas últimas {$horas} h.");

            return;
        }
        try {
            $admins = User::where('is_admin', true)->get();
            if ($admins->isNotEmpty()) {
                Notification::send($admins, new PdpjRecusaAltaAdmin($medida));
            }
            Cache::put('pdpj:vigia:recusa', true, $horas * 3600);
        } catch (\Throwable $e) {
            Log::warning('Falha ao avisar admin sobre recusa do PDPJ', ['erro' => $e->getMessage()]);
        }
    }
}
