<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\CartaoSalvo;
use App\Services\Pagamentos\CarteiraCartoes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Ações da janela "Meios de pagamento" de `/app/saldo` (cartão salvo único, 2026-10-21). A lista é
 * desenhada pela própria view; adicionar/trocar cartão é um depósito no cartão
 * (`app.pagamento.asaas.criar`), e pagar a assinatura com o cartão é `app.assinatura.cartao`.
 * Nome sob `app.pagamento.` de propósito: só o dono da conta passa (`EnforceAccountAccess`).
 */
class MeiosPagamentoController extends Controller
{
    public function remover(Request $request, CarteiraCartoes $carteira): JsonResponse
    {
        try {
            $cartao = $carteira->remover($request->user());
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'removido', 'mensagem' => 'Cartão '.$cartao->rotulo().' removido.']);
    }

    /** Volta a usar um cartão já salvo (trocado antes): vira o ativo, e recarga e assinatura vão junto. */
    public function selecionar(Request $request, CarteiraCartoes $carteira, int $cartao): JsonResponse
    {
        $alvo = CartaoSalvo::where('user_id', $request->user()->id)->findOrFail($cartao);

        try {
            $ativo = $carteira->selecionar($request->user(), $alvo);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
        $carteira->depoisDoCommit();

        return response()->json(['status' => 'ativo', 'mensagem' => 'Agora o cartão em uso é '.$ativo->rotulo().'.']);
    }
}
