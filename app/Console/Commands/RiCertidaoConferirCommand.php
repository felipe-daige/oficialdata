<?php

namespace App\Console\Commands;

use App\Services\Consultas\Providers\RpaRiDigitalCertidaoProvider;
use Illuminate\Console\Command;

/**
 * Diagnóstico da conferência própria do RI Digital: lista os anexos de um pedido e a prova de cada
 * um, e diz qual seria entregue. R$ 0 — só lê, não entrega nada a ninguém.
 */
class RiCertidaoConferirCommand extends Command
{
    protected $signature = 'ri:certidao-conferir {protocolo : número do pedido no RI Digital (ex.: P26100250427D)}';

    protected $description = 'Confere um pedido do RI Digital pelo robô próprio, sem entregar (R$ 0)';

    public function handle(RpaRiDigitalCertidaoProvider $provider): int
    {
        $r = $provider->consultar(
            RpaRiDigitalCertidaoProvider::SLUG_CONFERIR,
            ['protocolo' => (string) $this->argument('protocolo')],
        );

        $this->line("status: {$r->status}".($r->mensagem ? " — {$r->mensagem}" : ''));
        $dados = $r->raw['data'][0] ?? null;

        if (is_array($dados)) {
            $this->table(['anexo', 'prova', 'tipo', 'código'], array_map(fn (array $a) => [
                $a['anexo_id'],
                data_get($a, 'prova.achado') ? 'sim' : 'não',
                data_get($a, 'prova.tipo') ?? '—',
                data_get($a, 'prova.codigo') ?? '—',
            ], (array) ($dados['anexos'] ?? [])));
            $this->info("escolhido: {$dados['anexo_id']} → {$dados['arquivo']}");
        }

        return $r->status === 'sucesso' ? self::SUCCESS : self::FAILURE;
    }
}
