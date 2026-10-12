<?php

namespace App\Console\Commands;

use App\Services\Consultas\Providers\RpaRiDigitalCertidaoProvider;
use Illuminate\Console\Command;

/**
 * Diagnóstico da conferência própria do RI Digital: lista os anexos de um pedido e a prova de cada
 * um, e diz qual seria entregue. R$ 0 — só lê, não entrega nada a ninguém.
 *
 * 🔴 A chave do anexo pode valer como link do PDF no portal: a saída (que vai para terminal, log de
 * operação e ledger) só a mostra mascarada, inclusive dentro do caminho do arquivo.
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
            $mascara = fn (mixed $chave) => RpaRiDigitalCertidaoProvider::mascararChave((string) $chave);

            $this->table(['anexo', 'prova', 'tipo', 'código'], array_map(fn (array $a) => [
                $mascara($a['anexo_id']),
                data_get($a, 'prova.achado') ? 'sim' : 'não',
                data_get($a, 'prova.tipo') ?? '—',
                data_get($a, 'prova.codigo') ?? '—',
            ], (array) ($dados['anexos'] ?? [])));

            // O nome do arquivo no disco É a chave (`rpa/ridigital/certidao/<protocolo>/<chave>.pdf`).
            $arquivo = preg_replace_callback('~/([^/]+)\.pdf$~i', fn (array $m) => '/'.$mascara($m[1]).'.pdf', (string) $dados['arquivo']);
            $this->info('escolhido: '.$mascara($dados['anexo_id'])." → {$arquivo}");
        }

        return $r->status === 'sucesso' ? self::SUCCESS : self::FAILURE;
    }
}
