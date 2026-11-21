<?php

namespace App\Services\Assistente;

use App\Models\AssistenteConversa;
use App\Models\AssistentePedido;
use App\Models\User;
use App\Services\Analista\RegistrarEventoUso;
use App\Support\Assistente\MascararDocumento;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Grava o pedido do usuário no corpus e o evento de funil. NUNCA lança, no mesmo contrato de
 * `RegistrarEventoUso`: o corpus que derruba um turno é pior que corpus ausente.
 *
 * 🔴 O texto só entra mascarado. O evento de funil leva a intenção, as lacunas e os números, nunca o
 * texto — quem quer ler o que foi pedido vai ao corpus, que tem retenção e acesso admin.
 */
class RegistrarPedido
{
    /** Teto do texto guardado: o corpus é para ler o pedido, não para arquivar petição colada. */
    private const TEXTO_MAX = 2000;

    /**
     * @param  array{intencao?: ?string, produto?: ?string, lacunas?: array, converteu?: bool, desistiu?: bool, custo_centavos?: ?int, duracao_ms?: ?int}  $dados
     */
    public function registrar(AssistenteConversa $conversa, string $texto, array $dados = []): AssistentePedido
    {
        try {
            $lacunas = array_values(array_map(fn ($l) => mb_substr((string) $l, 0, 80), (array) ($dados['lacunas'] ?? [])));
            $pedido = new AssistentePedido([
                'conversa_id' => $conversa->id,
                'user_id' => $conversa->user_id,
                'ator_id' => $conversa->ator_id,
                'texto_mascarado' => mb_substr(MascararDocumento::aplicar($texto), 0, self::TEXTO_MAX),
                'intencao' => isset($dados['intencao']) ? mb_substr((string) $dados['intencao'], 0, 40) : null,
                'produto' => isset($dados['produto']) ? mb_substr((string) $dados['produto'], 0, 60) : null,
                'lacunas' => $lacunas,
                'converteu' => (bool) ($dados['converteu'] ?? false),
                'desistiu' => (bool) ($dados['desistiu'] ?? false),
                'custo_centavos' => isset($dados['custo_centavos']) ? (int) $dados['custo_centavos'] : null,
                'duracao_ms' => isset($dados['duracao_ms']) ? (int) $dados['duracao_ms'] : null,
            ]);
            $pedido->save();
        } catch (Throwable $e) {
            Log::warning('Pedido do assistente não gravado', ['conversa_id' => $conversa->id, 'erro' => $e->getMessage()]);

            return $pedido ?? new AssistentePedido;
        }

        try {
            app(RegistrarEventoUso::class)->registrar(User::find($conversa->ator_id), 'assistente_pedido', [
                'conversa_id' => $conversa->id,
                'intencao' => $pedido->intencao,
                'produto' => $pedido->produto,
                'lacunas' => $pedido->lacunas,
                'converteu' => $pedido->converteu,
                'desistiu' => $pedido->desistiu,
                'duracao_ms' => $pedido->duracao_ms,
            ]);
        } catch (Throwable $e) {
            Log::warning('Evento de funil do assistente não gravado', ['conversa_id' => $conversa->id, 'erro' => $e->getMessage()]);
        }

        return $pedido;
    }
}
