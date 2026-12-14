<?php

namespace App\Jobs\Relatorios;

use App\Models\RelatorioPedido;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Services\Relatorios\ProcessoDoOnus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Lê, uma vez, o processo de cada ônus judicial que o Posso comprar? achou na matrícula
 * (`composicao.processos_onus`, itens com `pendente`). Grava um por um e, no fim, marca
 * `processos_onus_status = pronto`; quem espera é `ExecutarRelatorioImovel::esperarPessoas()`, que
 * também corta pelo teto (`relatorios.imovel.processos_onus_timeout_min`) se este job morrer no meio.
 *
 * Idempotente: item já respondido (sem `pendente`) não é consultado de novo. Uma tentativa só, porque o
 * teto da espera já cobre a falha e repetir chamaria a origem de novo.
 */
class ConsultarProcessosOnusJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public int $pedidoId) {}

    public function handle(ProcessoDoOnus $processos): void
    {
        $pedido = RelatorioPedido::find($this->pedidoId);
        if ($pedido === null) {
            return;
        }

        $conta = $pedido->account_id ? (int) $pedido->account_id : RegistroCustoProvedor::contaDoUsuario((int) $pedido->user_id);
        app(RegistroCustoProvedor::class)->comTitular('relatorio_imovel', $conta, function () use ($pedido, $processos) {
            foreach ((array) data_get($pedido->composicao, 'processos_onus', []) as $item) {
                if (empty($item['pendente']) || ! $this->aindaPendente($pedido->id, (string) $item['numero'])) {
                    continue;
                }
                $resultado = $processos->consultar((string) $item['numero']);
                $this->gravar($pedido->id, (string) $item['numero'], $resultado);
            }
        });

        DB::transaction(function () use ($pedido) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->first();
            $comp = (array) $linha->composicao;
            if (($comp['processos_onus_status'] ?? null) === 'pendente') {
                $comp['processos_onus_status'] = 'pronto';
                $linha->update(['composicao' => $comp]);
            }
        });
    }

    private function aindaPendente(int $pedidoId, string $numero): bool
    {
        $comp = (array) RelatorioPedido::find($pedidoId)?->composicao;

        return collect((array) ($comp['processos_onus'] ?? []))->contains(fn ($i) => ($i['numero'] ?? null) === $numero && ! empty($i['pendente']));
    }

    /** @param array<string,mixed> $resultado */
    private function gravar(int $pedidoId, string $numero, array $resultado): void
    {
        DB::transaction(function () use ($pedidoId, $numero, $resultado) {
            $linha = RelatorioPedido::whereKey($pedidoId)->lockForUpdate()->first();
            $comp = (array) $linha->composicao;
            foreach ((array) ($comp['processos_onus'] ?? []) as $i => $item) {
                // O teto da espera pode ter fechado o item no meio: o que ele gravou vale.
                if (($item['numero'] ?? null) === $numero && ! empty($item['pendente'])) {
                    unset($item['pendente']);
                    $comp['processos_onus'][$i] = array_replace($item, $resultado);
                }
            }
            $linha->update(['composicao' => $comp]);
        });
    }
}
