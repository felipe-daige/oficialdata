<?php

namespace App\Services\Rpa;

use App\Models\PesquisaPreviaPedido;
use Illuminate\Support\Facades\Cache;

/**
 * Saldo pré-pago do ONR como RECURSO COMPARTILHADO, não como número lido na hora.
 *
 * 🔴 O problema que isto resolve não aparece com um pedido, aparece com dez: cada um lê "saldo R$
 * 99" e conclui que cabe, e os dez entram. O portal debita até acabar e os últimos falham depois de
 * já terem criado pedido — dinheiro parado e pendências para reconciliar.
 *
 * A conta certa é `saldo do portal − o que já está prometido`: pedidos nossos que ainda vão debitar
 * (enfileirados e criados-não-pagos). Enquanto a linha existe e não foi paga, o valor dela está
 * reservado.
 *
 * O saldo do portal tem cache curto porque cada leitura custa uma corrida de browser; 60 s é menos
 * que o tempo de um pedido e suficiente para não transformar uma fila de 20 em 20 consultas.
 */
class SaldoOnr
{
    private const CHAVE = 'rpa:onr:saldo';

    public function __construct(private RpaClient $rpa) {}

    /** Saldo bruto no portal, com cache curto. `null` quando não deu para ler. */
    public function noPortal(bool $forcar = false): ?float
    {
        if ($forcar) {
            Cache::forget(self::CHAVE);
        }

        return Cache::remember(self::CHAVE, 60, function () {
            $r = $this->rpa->saldo();

            return EstadoLeitura::de($r['estado'] ?? 'FALHA') === EstadoLeitura::FALHA
                ? null
                : (float) ($r['saldo'] ?? 0);
        });
    }

    /** Soma do que já está prometido a pedidos que ainda vão debitar. */
    public function reservado(?string $conta = null): float
    {
        return (float) PesquisaPreviaPedido::query()
            ->whereIn('estado', [PesquisaPreviaPedido::ENFILEIRADO, PesquisaPreviaPedido::CRIADO])
            ->when($conta !== null, fn ($q) => $q->where('conta', $conta))
            ->sum('valor_orcado');
    }

    /** O que sobra de verdade para um pedido novo. `null` = saldo desconhecido (não decidir no escuro). */
    public function disponivel(?string $conta = null): ?float
    {
        $portal = $this->noPortal();

        return $portal === null ? null : round($portal - $this->reservado($conta), 2);
    }

    /**
     * Cabe mais um pedido deste valor?
     *
     * Saldo desconhecido devolve `false`: sem saber quanto tem, protocolar é apostar. O caminho
     * correto nesse caso é represar (a `FilaCreditoService` avisa o admin), não tentar.
     */
    public function comporta(float $valor, ?string $conta = null): bool
    {
        $disponivel = $this->disponivel($conta);

        return $disponivel !== null && $disponivel >= $valor;
    }

    public function esquecer(): void
    {
        Cache::forget(self::CHAVE);
    }
}
