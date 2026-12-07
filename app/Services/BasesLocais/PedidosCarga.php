<?php

namespace App\Services\BasesLocais;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Pedidos de "atualizar agora" feitos no painel `/app/admin/bases-locais`.
 *
 * O botão NÃO roda a carga: grava um pedido no cache (`database`, compartilhado por app e
 * scheduler) e o `bases:atender-pedidos`, agendado a cada minuto no SCHEDULER, executa. A carga da
 * PGFN leva ~17 min — no request estouraria o PHP-FPM, e no worker seria morta aos 10
 * (`--timeout=600`) e reentregue aos ~16 (`retry_after`), rodando duas vezes.
 */
class PedidosCarga
{
    public function __construct(private readonly PainelBasesLocais $painel) {}

    /** @return string|null  motivo da recusa, ou null quando o pedido foi gravado */
    public function pedir(string $base, bool $forcar, int $userId): ?string
    {
        $def = $this->painel->definicao($base);

        if ($this->pendente($base) !== null) {
            return "Já há um pedido de atualização de {$def['rotulo']} aguardando o scheduler.";
        }

        if ($this->painel->emAndamento($base)) {
            return "{$def['rotulo']} já está sendo carregada agora.";
        }

        Cache::put($this->chave($base), [
            'forcar' => $forcar,
            'user_id' => $userId,
            'pedido_em' => now()->toIso8601String(),
        ], now()->addHours(6));

        return null;
    }

    /** @return array{forcar:bool, user_id:int, pedido_em:string}|null */
    public function pendente(string $base): ?array
    {
        $pedido = Cache::get($this->chave($base));

        return is_array($pedido) ? $pedido : null;
    }

    /**
     * Executa os pedidos pendentes, um por vez. `Cache::pull` tira o pedido ANTES de rodar: se a
     * carga cair no meio, ela não é repetida sozinha — o erro fica no ledger e o admin decide.
     *
     * @param  (callable(string, array<string,mixed>): array{0:int, 1:string})|null  $executar
     * @return list<string> bases atendidas
     */
    public function atender(?callable $executar = null): array
    {
        $executar ??= function (string $comando, array $opcoes): array {
            $codigo = Artisan::call($comando, $opcoes);

            return [$codigo, Artisan::output()];
        };

        $atendidas = [];

        foreach (array_keys(PainelBasesLocais::BASES) as $base) {
            $pedido = Cache::pull($this->chave($base));

            if (! is_array($pedido)) {
                continue;
            }

            $def = $this->painel->definicao($base);
            // `argumentos`: comando compartilhado por várias bases (`listas:sync {lista}`).
            $opcoes = (array) ($def['argumentos'] ?? []) + (! empty($pedido['forcar']) ? ['--forcar' => true] : []);
            $inicio = now();

            try {
                [$codigo, $saida] = $executar($def['comando'], $opcoes);
            } catch (\Throwable $e) {
                [$codigo, $saida] = [1, $e->getMessage()];
            }

            Log::info('bases-locais: pedido atendido', ['base' => $base, 'codigo' => $codigo, 'user_id' => $pedido['user_id'] ?? null]);

            Cache::put("bases-locais:saida:{$base}", [
                'codigo' => $codigo,
                'saida' => mb_substr(trim((string) $saida), -4000),
                'inicio' => $inicio->toIso8601String(),
                'fim' => now()->toIso8601String(),
                'user_id' => $pedido['user_id'] ?? null,
                'forcar' => ! empty($pedido['forcar']),
            ], now()->addDays(30));

            $atendidas[] = $base;
        }

        return $atendidas;
    }

    /** @return array{codigo:int, saida:string, inicio:string, fim:string, user_id:?int, forcar:bool}|null */
    public function ultimaSaida(string $base): ?array
    {
        $saida = Cache::get("bases-locais:saida:{$base}");

        return is_array($saida) ? $saida : null;
    }

    private function chave(string $base): string
    {
        return "bases-locais:pedido:{$base}";
    }
}
