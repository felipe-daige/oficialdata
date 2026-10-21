<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Asaas\AtivarRecargaAsaas;
use App\Actions\Recarga\CancelarRecarga;
use App\Actions\Recarga\EditarRecargaSaldo;
use App\Actions\Recarga\LigarRecargaComCartao;
use App\Http\Controllers\Controller;
use App\Models\RecargaAutomatica;
use App\Services\MercadoPago\AutoTopUpTrigger;
use App\Services\Pagamentos\CarteiraCartoes;
use App\Support\Pagamentos\RespostaPagamento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Recarga automática por saldo baixo, só no Asaas desde 2026-10-20: o cartão é registrado pagando
 * a 1ª recarga na página do Asaas (ativar ou trocar), e as seguintes saem pelo token salvo.
 * Contrato: docs/provedores/asaas/recarga-automatica.md.
 */
class RecargaController extends Controller
{
    public function __construct(private AutoTopUpTrigger $gatilho) {}

    public function criarPorSaldo(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'valor' => ['required', 'numeric'],
            'limite_creditos' => ['required', 'numeric', 'min:0.01'],
            'documento' => ['nullable', 'string', 'max:32'],
        ]);

        // Cartão já na carteira: liga na hora, sem fatura. Sem cartão, a 1ª recarga paga no cartão o registra.
        $cartao = app(CarteiraCartoes::class)->ativo($request->user());
        if ($cartao !== null) {
            try {
                $recarga = app(LigarRecargaComCartao::class)->execute($request->user(), (float) $dados['valor'], (float) $dados['limite_creditos'], $cartao);
            } catch (RuntimeException $e) {
                return response()->json(['error' => $e->getMessage()], 422);
            }

            return response()->json([
                'status' => $recarga->status,
                'mensagem' => 'Recarga automática ligada no cartão '.$cartao->rotulo().'.',
            ]);
        }

        return $this->primeiraRecargaAsaas($request, (float) $dados['valor'], (float) $dados['limite_creditos'], $dados['documento'] ?? null);
    }

    public function cancelar(CancelarRecarga $action): JsonResponse
    {
        try {
            $action->execute(Auth::user());
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'cancelada', 'mensagem' => 'Recarga automática cancelada.']);
    }

    public function trocarCartao(Request $request): JsonResponse
    {
        // O cartão só chega por uma 1ª recarga paga na fatura: trocar = nova 1ª recarga com a regra
        // atual. A recarga de hoje só muda quando ela for paga.
        $recarga = RecargaAutomatica::where('user_id', Auth::id())
            ->where('gatilho', RecargaAutomatica::GATILHO_SALDO)
            ->whereIn('status', [RecargaAutomatica::STATUS_ATIVA, RecargaAutomatica::STATUS_INADIMPLENTE])
            ->first();

        if ($recarga === null) {
            return response()->json(['error' => 'Nenhuma recarga automática com cartão para trocar.'], 422);
        }

        return $this->primeiraRecargaAsaas($request, (float) $recarga->valor, (float) $recarga->limite_creditos, $request->input('documento'));
    }

    public function editarValores(Request $request, EditarRecargaSaldo $action): JsonResponse
    {
        $dados = $request->validate([
            'valor' => ['required', 'numeric'],
            'limite_creditos' => ['required', 'numeric', 'min:0.01'],
        ]);

        try {
            $recarga = $action->execute(Auth::user(), (float) $dados['valor'], (float) $dados['limite_creditos']);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $this->gatilho->aposConfigurar(Auth::user());

        return response()->json(['status' => $recarga->status, 'mensagem' => 'Recarga automática atualizada.']);
    }

    /** A fatura da 1ª recarga no Asaas; a tela abre o `invoice_url` e acompanha pelo `status_url`. */
    private function primeiraRecargaAsaas(Request $request, float $valor, float $limite, ?string $documento): JsonResponse
    {
        try {
            $payment = app(AtivarRecargaAsaas::class)->execute($request->user(), $valor, $limite, is_string($documento) ? $documento : null);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            ...RespostaPagamento::de($payment),
            'mensagem' => 'Pague esta 1ª recarga com cartão de crédito na página do Asaas. A recarga automática liga quando o pagamento for confirmado.',
        ]);
    }
}
