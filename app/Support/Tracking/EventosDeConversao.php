<?php

namespace App\Support\Tracking;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Fila de eventos de conversão esperando um navegador.
 *
 * O `trial_start` nasce numa requisição do próprio usuário, então `session()->flash()` basta. A
 * COMPRA não: quem a confirma é o webhook do Asaas, num processo sem sessão, sem navegador e
 * possivelmente horas depois — o cliente pagou um boleto e foi almoçar. Sem esta fila, o
 * `purchase` simplesmente nunca dispararia, que é a razão de ele constar como pendência desde a
 * primeira versão da instrumentação.
 *
 * Então a compra fica guardada POR CONTA e é consumida na próxima página que aquela pessoa abrir.
 * Sete dias de prazo: quem pagou e não voltou na semana não deve ser contado como conversão
 * daquela visita.
 *
 * 🔴 Guardar no cache e não no banco é deliberado: evento de medição perdido é um número a menos
 * num relatório, nunca um centavo a menos no saldo. Por isso tudo aqui engole exceção — o caminho
 * do dinheiro não pode quebrar porque o Google ficou sem um evento.
 */
final class EventosDeConversao
{
    /** O cliente pagou, não voltou em uma semana: a visita que pagaria por essa conversão já passou. */
    private const PRAZO_DIAS = 7;

    private static function chave(int $contaId): string
    {
        return "tracking:purchase:{$contaId}";
    }

    /** Chamado quando entra dinheiro de verdade (`credit_transactions.type = purchase`). */
    public static function registrarCompra(int $contaId, float $valor): void
    {
        try {
            Cache::put(self::chave($contaId), ['value' => round($valor, 2), 'currency' => 'BRL'],
                now()->addDays(self::PRAZO_DIAS));
        } catch (\Throwable $e) {
            Log::warning('tracking: compra não enfileirada', ['conta' => $contaId, 'erro' => $e->getMessage()]);
        }
    }

    /**
     * O que disparar nesta página: o flash da própria requisição mais a compra que ficou esperando.
     *
     * Consome a fila, então só pode ser chamado de onde o evento REALMENTE vai ao navegador —
     * hoje, `partials/tracking-events`, que só existe dentro do layout completo. Resposta parcial
     * de AJAX não renderiza layout e por isso não consome nada.
     *
     * @return list<array{name:string, params?:array<string,mixed>}>
     */
    public static function pendentes(): array
    {
        $eventos = session('tracking_events');
        $eventos = is_array($eventos) ? array_values(array_filter($eventos, 'is_array')) : [];

        try {
            $conta = Auth::user()?->accountOwner();

            if ($conta !== null) {
                $compra = Cache::pull(self::chave($conta->id));

                if (is_array($compra)) {
                    $eventos[] = ['name' => 'purchase', 'params' => $compra];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('tracking: compra pendente não lida', ['erro' => $e->getMessage()]);
        }

        return $eventos;
    }
}
