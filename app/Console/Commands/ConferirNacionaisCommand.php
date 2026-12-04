<?php

namespace App\Console\Commands;

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\PesquisaNacional as N;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Andamento da pesquisa prévia nacional (docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md): abre o lote
 * do estado que faltou, devolve o estado com prova de que nada foi pago e fecha o pedido quando todos
 * terminaram. Nenhum passo aqui paga. Ignora o portão de propósito: fechar a venda não pode abandonar
 * quem já pagou.
 */
class ConferirNacionaisCommand extends Command
{
    protected $signature = 'onr:conferir-nacionais';

    protected $description = 'Pesquisa prévia nacional: abre o estado sem lote, devolve o que não foi pesquisado e fecha o pedido';

    public function handle(N $pedidos): int
    {
        CertidaoPedido::where('tipo', N::TIPO)->where('estado', N::PROCESSANDO)->orderBy('id')
            ->each(function (CertidaoPedido $p) use ($pedidos) {
                try {
                    $pedidos->conferir($p);
                } catch (\Throwable $e) {
                    Log::warning('previa-nacional: conferência falhou', ['pedido' => $p->id, 'erro' => $e->getMessage()]);
                }
            });

        return self::SUCCESS;
    }
}
