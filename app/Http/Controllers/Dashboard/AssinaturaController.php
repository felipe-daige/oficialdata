<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Asaas\CancelarAssinaturaAsaas;
use App\Actions\Asaas\CriarAssinaturaAsaas;
use App\Actions\Asaas\UsarCartaoNaAssinatura;
use App\Http\Controllers\Controller;
use App\Services\Pagamentos\CarteiraCartoes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Assinar, trocar e cancelar, só no Asaas desde 2026-10-20. Assinar e trocar abrem a fatura do
 * Asaas (boleto, Pix ou cartão) e o plano só muda quando ela é paga ({@see CriarAssinaturaAsaas}).
 */
class AssinaturaController extends Controller
{
    public function criar(Request $request): JsonResponse
    {
        return $this->checkoutAsaas($request);
    }

    public function trocar(Request $request): JsonResponse
    {
        return $this->checkoutAsaas($request);
    }

    public function cancelar(CancelarAssinaturaAsaas $asaas): JsonResponse
    {
        try {
            $sub = $asaas->execute(Auth::user());
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $ate = $sub->cancelamentoAgendado() ? $sub->cancela_em : null;

        return response()->json([
            'status' => 'cancelada',
            'cancela_em' => $ate?->toDateString(),
            'mensagem' => $ate
                ? 'Assinatura cancelada. Os benefícios do plano seguem até '.$ate->format('d/m/Y').'.'
                : 'Assinatura cancelada.',
        ]);
    }

    /**
     * Passa a assinatura para o cartão salvo. `cobrar_aberta` cobra agora a mensalidade em aberto
     * (o boleto dela deixa de valer); falso = "já paguei o boleto", o cartão vale a partir da próxima.
     */
    public function usarCartao(Request $request, UsarCartaoNaAssinatura $usar): JsonResponse
    {
        $dados = $request->validate(['cobrar_aberta' => ['required', 'boolean']]);

        $cartao = app(CarteiraCartoes::class)->ativo($request->user());
        if ($cartao === null) {
            return response()->json(['error' => 'Nenhum cartão salvo.'], 422);
        }

        try {
            $usar->execute($request->user(), $cartao, (bool) $dados['cobrar_aberta'], (string) $request->ip());
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'ok',
            'mensagem' => $dados['cobrar_aberta']
                ? 'Assinatura no cartão '.$cartao->rotulo().'. A mensalidade em aberto foi cobrada agora.'
                : 'Assinatura no cartão '.$cartao->rotulo().' a partir da próxima mensalidade.',
        ]);
    }

    private function checkoutAsaas(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'plano' => ['required', 'string'],
            'ciclo' => ['required', 'in:mensal,anual'],
            'documento' => ['nullable', 'string', 'max:32'],
            'pagamento' => ['nullable', 'in:fatura,cartao_salvo'],
        ]);

        // Cartão salvo: a 1ª mensalidade é cobrada agora e a conta já sai assinada (sem fatura).
        if (($dados['pagamento'] ?? null) === 'cartao_salvo') {
            $cartao = app(CarteiraCartoes::class)->ativo($request->user());
            if ($cartao === null) {
                return response()->json(['error' => 'Nenhum cartão salvo.'], 422);
            }

            try {
                $r = app(CriarAssinaturaAsaas::class)->comCartaoSalvo(Auth::user(), $dados['plano'], $dados['ciclo'], $cartao, (string) $request->ip());
            } catch (RuntimeException $e) {
                return response()->json(['error' => $e->getMessage()], 422);
            }

            return response()->json([
                'assinada' => $r['assinada'],
                'mensagem' => $r['assinada']
                    ? 'Assinatura feita e paga no cartão '.$cartao->rotulo().'.'
                    : 'Cobrança enviada ao cartão. O plano muda assim que o Asaas confirmar.',
            ]);
        }

        try {
            $fatura = app(CriarAssinaturaAsaas::class)->execute(Auth::user(), $dados['plano'], $dados['ciclo'], $dados['documento'] ?? null);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'invoice_url' => $fatura['invoice_url'],
            'mensagem' => 'Fatura gerada. O plano muda assim que o pagamento for confirmado.',
        ]);
    }
}
