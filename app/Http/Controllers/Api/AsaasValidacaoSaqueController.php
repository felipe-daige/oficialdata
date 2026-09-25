<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Webhook de VALIDAÇÃO DE SAQUE da Asaas: antes de qualquer dinheiro sair da conta PJ, a Asaas
 * pergunta aqui se a operação é legítima (~5 s depois de criada; 3 falhas = operação cancelada).
 *
 * 🔴 Default é RECUSAR. Só aprova `PIX_QR_CODE` que o `PagadorGuiaPix` autorizou, com o mesmo valor.
 * Transferência, boleto e recarga — nada disso o robô faz hoje, então nada disso passa. É o que faz
 * uma chave de API vazada não pagar nada.
 *
 * Token: header `asaas-access-token`, comparado com `services.asaas.token_validacao` (produção) e
 * `token_validacao_sandbox`. Token vazio no config nunca autentica.
 */
class AsaasValidacaoSaqueController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $recebido = (string) $request->header('asaas-access-token');
        $valido = collect([config('services.asaas.token_validacao'), config('services.asaas.token_validacao_sandbox')])
            ->map(fn ($t) => (string) $t)
            ->filter(fn (string $t) => $t !== '')
            ->contains(fn (string $t) => hash_equals($t, $recebido));
        if (! $valido) {
            return response()->json(['erro' => 'nao_autorizado'], 401);
        }

        $tipo = (string) $request->input('type');
        if ($tipo !== 'PIX_QR_CODE') {
            return $this->recusar("Tipo {$tipo} não é feito pelo OficialData.", $request);
        }

        $id = (string) $request->input('pixQrCode.id');
        $valor = (float) $request->input('pixQrCode.value');
        $autorizada = $id !== '' ? Cache::get("asaas:guia:autorizada:{$id}") : null;

        if (! is_array($autorizada)) {
            return $this->recusar('Pagamento não autorizado pelo OficialData.', $request);
        }

        if ((int) round($valor * 100) !== (int) round(((float) $autorizada['valor']) * 100)) {
            return $this->recusar('Valor diverge do autorizado.', $request);
        }

        Log::info('Asaas: saque aprovado', ['transacao' => $id, 'valor' => $valor, 'referencia' => $autorizada['referencia'] ?? null]);

        return response()->json(['status' => 'APPROVED']);
    }

    private function recusar(string $motivo, Request $request): JsonResponse
    {
        // Recusa é evento de segurança: fica no log com o tipo e o id, nunca com o corpo inteiro.
        Log::warning('Asaas: saque RECUSADO', [
            'motivo' => $motivo, 'tipo' => $request->input('type'),
            'id' => $request->input('pixQrCode.id') ?? $request->input('transfer.id') ?? $request->input('bill.id'),
        ]);

        return response()->json(['status' => 'REFUSED', 'refuseReason' => $motivo]);
    }
}
