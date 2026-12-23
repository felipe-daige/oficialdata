<?php

namespace App\Console\Commands;

use App\Jobs\ProcessarPesquisaPreviaRpaJob;
use App\Models\PesquisaPreviaPedido;
use Illuminate\Console\Command;

/**
 * Rede de segurança da fila da Pesquisa Prévia: acorda o pedido ENFILEIRADO que ninguém vai chamar.
 *
 * O job que esbarra na trava da conta é descartado (`dontRelease()`), e quem chama o próximo é o
 * job que termina (`ProcessarPesquisaPreviaRpaJob::chamarProximo`). Se esse elo se perder — worker
 * reiniciado no meio, exceção antes do `finally` —, o pedido ficaria parado para sempre, reservando
 * caixa e com o cliente esperando. Até 2026-10-08 era exatamente o que acontecia, sem elo nenhum.
 *
 * Um pedido por CONTA (a trava é por conta: despachar mais seria só descarte), o mais antigo que
 * nunca rodou e já passou do tempo do próprio dispatch. Adiado (`tentativas > 0`) fica de fora: ele
 * tem o retorno agendado, e cada volta extra gastaria uma tentativa.
 */
class RpaPesquisaPreviaDespacharCommand extends Command
{
    protected $signature = 'rpa:pesquisa-previa-despachar';

    protected $description = 'Acorda, um por conta, o pedido de Pesquisa Prévia que ficou ENFILEIRADO sem job';

    /** Folga para o dispatch da criação chegar ao worker antes de a varredura duplicar. */
    private const ESQUECIDO_APOS_SEGUNDOS = 30;

    public function handle(): int
    {
        $pedidos = PesquisaPreviaPedido::query()
            ->where('estado', PesquisaPreviaPedido::ENFILEIRADO)
            ->where('tentativas', 0)
            ->where('enfileirado_em', '<', now()->subSeconds(self::ESQUECIDO_APOS_SEGUNDOS))
            ->orderBy('enfileirado_em')
            ->orderBy('id')
            ->get(['id', 'conta', 'referencia_tipo', 'referencia_id', 'consulta_lote_id'])
            ->unique('conta');

        foreach ($pedidos as $pedido) {
            ProcessarPesquisaPreviaRpaJob::dispatch($pedido->id)->onQueue($pedido->fila());
        }

        if ($pedidos->isNotEmpty()) {
            $this->info('Despachados: '.$pedidos->pluck('id')->implode(', '));
        }

        return self::SUCCESS;
    }
}
