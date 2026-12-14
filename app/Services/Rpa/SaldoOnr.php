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
    public function __construct(private RpaClient $rpa) {}

    /**
     * Chave do cache de saldo — **por conta**, e é a única forma de escrever isto.
     *
     * 🔴 Enquanto foi `rpa:onr:saldo` seco, virar a conta do ONR deixava até 60 s de saldo da conta
     * VELHA no cache respondendo por uma sessão da conta NOVA. Sessenta segundos bastam: o gate
     * `comporta()` lê esse número e libera um pedido pago contra um saldo que não existe naquela
     * conta. A conta PJ nasceu com R$ 0 — exatamente o caso em que a leitura velha é otimista e o
     * erro custa emolumento.
     *
     * O valor é o MESMO rótulo que o container usa em `RPA_ONR_CONTA` e que vai em
     * `pesquisa_previa_pedidos.conta`: uma palavra só, nos três lugares.
     */
    public function chaveCache(): string
    {
        return 'rpa:onr:saldo:'.$this->conta();
    }

    /** Rótulo da conta ONR corrente. Fonte única — ver `config/rpa.php` → `onr.conta`. */
    public function conta(): string
    {
        return (string) config('rpa.onr.conta', 'principal');
    }

    /** Saldo bruto no portal, com cache curto. `null` quando não deu para ler. */
    public function noPortal(bool $forcar = false, ?int $timeout = null): ?float
    {
        if ($forcar) {
            Cache::forget($this->chaveCache());
        }

        return Cache::remember($this->chaveCache(), 60, function () use ($timeout) {
            $r = $this->rpa->saldo($timeout);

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

    /**
     * O que sobra de verdade. `null` = saldo desconhecido (não decidir no escuro). Com `$para`, o que
     * sobra para um pedido que JÁ está na fila: desconta só quem vem antes dele.
     */
    public function disponivel(?string $conta = null, ?PesquisaPreviaPedido $para = null): ?float
    {
        $portal = $this->noPortal();

        return $portal === null ? null : round($portal - ($para === null ? $this->reservado($conta) : $this->naFrenteDe($para)), 2);
    }

    /**
     * Quem tem o caixa antes deste pedido: o que já está no portal sem pagar e os mais antigos da fila.
     *
     * 🔴 Nunca a fila inteira. Em 03/12/2026, com R$ 116,54 no portal, SE (24,43), SP (7,62) e RJ
     * (122,39) se bloquearam entre si e nenhum saiu. O antigo que a falta de saldo já recusou também não
     * conta: ele não vai debitar agora. Não estoura o caixa porque a conta paga um pedido por vez.
     */
    private function naFrenteDe(PesquisaPreviaPedido $pedido): float
    {
        return (float) PesquisaPreviaPedido::query()
            ->where('conta', $pedido->conta)
            ->whereKeyNot($pedido->id)
            ->where(fn ($q) => $q
                ->where('estado', PesquisaPreviaPedido::CRIADO)
                ->orWhere(fn ($q) => $q
                    ->where('estado', PesquisaPreviaPedido::ENFILEIRADO)
                    ->where('id', '<', $pedido->id)
                    ->whereRaw("coalesce(erro->>'codigo', '') not in ('SEM_SALDO', 'SALDO_ILEGIVEL')")))
            ->sum('valor_orcado');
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
        Cache::forget($this->chaveCache());
    }
}
