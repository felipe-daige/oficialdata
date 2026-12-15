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
 * Lê, uma vez, o processo de cada ônus judicial que a leitura achou na matrícula (itens com `pendente`
 * na lista em `$caminho`: `processos_onus` no Posso comprar?, `fiador.processos_onus` no fiador do
 * Posso alugar?). Grava um por um e, no fim, marca `{caminho}_status = pronto`; quem espera também corta
 * pelo teto (`relatorios.imovel.processos_onus_timeout_min`, {@see fecharSemResposta()}) se este job
 * morrer no meio.
 *
 * Idempotente: item já respondido (sem `pendente`) não é consultado de novo. Uma tentativa só, porque o
 * teto da espera já cobre a falha e repetir chamaria a origem de novo.
 */
class ConsultarProcessosOnusJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    /** Fora do construtor de propósito: job enfileirado antes do campo existir volta com o padrão. */
    public string $caminho = 'processos_onus';

    public function __construct(public int $pedidoId, string $caminho = 'processos_onus')
    {
        $this->caminho = $caminho;
    }

    public function handle(ProcessoDoOnus $processos): void
    {
        $pedido = RelatorioPedido::find($this->pedidoId);
        if ($pedido === null) {
            return;
        }

        $conta = $pedido->account_id ? (int) $pedido->account_id : RegistroCustoProvedor::contaDoUsuario((int) $pedido->user_id);
        app(RegistroCustoProvedor::class)->comTitular('relatorio_imovel', $conta, function () use ($pedido, $processos) {
            foreach ((array) data_get($pedido->composicao, $this->caminho, []) as $item) {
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
            if (data_get($comp, $this->caminho.'_status') === 'pendente') {
                data_set($comp, $this->caminho.'_status', 'pronto');
                $linha->update(['composicao' => $comp]);
            }
        });
    }

    /**
     * O teto da espera: o que ainda está pendente sai "não consultado, sem resposta" e a lista fica pronta.
     * Sob lock, então não pisa no que o job gravou no mesmo instante.
     */
    public static function fecharSemResposta(int $pedidoId, string $caminho = 'processos_onus'): void
    {
        DB::transaction(function () use ($pedidoId, $caminho) {
            $linha = RelatorioPedido::whereKey($pedidoId)->lockForUpdate()->first();
            $comp = (array) $linha->composicao;
            $lista = (array) data_get($comp, $caminho, []);
            foreach ($lista as $i => $item) {
                if (! empty($item['pendente'])) {
                    unset($item['pendente']);
                    $lista[$i] = ['consultado' => false, 'motivo' => 'sem_resposta'] + $item;
                }
            }
            data_set($comp, $caminho, $lista);
            data_set($comp, $caminho.'_status', 'pronto');
            $linha->update(['composicao' => $comp]);
        });
    }

    private function aindaPendente(int $pedidoId, string $numero): bool
    {
        $comp = (array) RelatorioPedido::find($pedidoId)?->composicao;

        return collect((array) data_get($comp, $this->caminho, []))->contains(fn ($i) => ($i['numero'] ?? null) === $numero && ! empty($i['pendente']));
    }

    /** @param array<string,mixed> $resultado */
    private function gravar(int $pedidoId, string $numero, array $resultado): void
    {
        DB::transaction(function () use ($pedidoId, $numero, $resultado) {
            $linha = RelatorioPedido::whereKey($pedidoId)->lockForUpdate()->first();
            $comp = (array) $linha->composicao;
            $lista = (array) data_get($comp, $this->caminho, []);
            foreach ($lista as $i => $item) {
                // O teto da espera pode ter fechado o item no meio: o que ele gravou vale.
                if (($item['numero'] ?? null) === $numero && ! empty($item['pendente'])) {
                    unset($item['pendente']);
                    $lista[$i] = array_replace($item, $resultado);
                }
            }
            data_set($comp, $this->caminho, $lista);
            $linha->update(['composicao' => $comp]);
        });
    }
}
