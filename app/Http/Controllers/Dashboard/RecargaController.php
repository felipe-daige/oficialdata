<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Asaas\AtivarRecargaAsaas;
use App\Actions\MercadoPago\CancelarRecargaMercadoPago;
use App\Actions\MercadoPago\CriarRecargaAutomatica;
use App\Actions\MercadoPago\EditarRecargaSaldo;
use App\Actions\MercadoPago\SalvarCartaoVault;
use App\Actions\MercadoPago\TrocarCartaoRecarga;
use App\Http\Controllers\Controller;
use App\Models\RecargaAutomatica;
use App\Services\MercadoPago\AutoTopUpTrigger;
use App\Support\Pagamentos\GatewayRecebimento;
use App\Support\Pagamentos\RespostaPagamento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class RecargaController extends Controller
{
    public function __construct(private AutoTopUpTrigger $gatilho) {}

    public function criar(Request $request, CriarRecargaAutomatica $action): JsonResponse
    {
        // `valor` é depósito livre: o piso é do catálogo e quem barra é a action,
        // com a mensagem que nomeia o mínimo vigente.
        $dados = $request->validate([
            'valor' => ['required', 'numeric'],
            'token' => ['required', 'string'],
        ]);

        try {
            $recarga = $action->execute(Auth::user(), (float) $dados['valor'], $dados['token']);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => $recarga->status,
            'recarga_id' => $recarga->id,
            'mensagem' => 'Recarga automática criada. Aguardando confirmação do pagamento.',
        ]);
    }

    public function criarPorSaldo(Request $request, SalvarCartaoVault $action): JsonResponse
    {
        // Gate de go-live (backend é a verdade): só aceita o setup quando habilitado.
        if (! config('services.mercadopago.auto_topup.habilitado')) {
            return response()->json(['error' => 'Auto top-up por saldo indisponível no momento.'], 503);
        }

        if (GatewayRecebimento::recargaAsaas()) {
            $dados = $request->validate([
                'valor' => ['required', 'numeric'],
                'limite_creditos' => ['required', 'numeric', 'min:0.01'],
                'documento' => ['nullable', 'string', 'max:32'],
            ]);

            return $this->primeiraRecargaAsaas($request, (float) $dados['valor'], (float) $dados['limite_creditos'], $dados['documento'] ?? null);
        }

        $dados = $request->validate([
            'valor' => ['required', 'numeric'],
            'token' => ['required', 'string'],
            'limite_creditos' => ['required', 'numeric', 'min:0.01'],
        ]);

        try {
            $recarga = $action->execute(Auth::user(), $dados['token'], (float) $dados['valor'], round((float) $dados['limite_creditos'], 2));
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $this->gatilho->aposConfigurar(Auth::user());

        return response()->json([
            'status' => $recarga->status,
            'recarga_id' => $recarga->id,
            'mensagem' => 'Auto top-up por saldo ativado.',
        ]);
    }

    public function cancelar(CancelarRecargaMercadoPago $action): JsonResponse
    {
        try {
            $action->execute(Auth::user());
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'cancelada', 'mensagem' => 'Recarga automática cancelada.']);
    }

    public function trocarCartao(Request $request, TrocarCartaoRecarga $action): JsonResponse
    {
        // No Asaas o cartão só chega por uma 1ª recarga paga na fatura: trocar = nova 1ª recarga com a
        // regra atual. A recarga de hoje (inclusive a do Mercado Pago) só muda quando ela for paga.
        if (GatewayRecebimento::recargaAsaas()) {
            $recarga = RecargaAutomatica::where('user_id', Auth::id())
                ->where('gatilho', RecargaAutomatica::GATILHO_SALDO)
                ->whereIn('status', [RecargaAutomatica::STATUS_ATIVA, RecargaAutomatica::STATUS_INADIMPLENTE])
                ->first();

            if ($recarga === null) {
                return response()->json(['error' => 'Nenhuma recarga automática com cartão para trocar.'], 422);
            }

            return $this->primeiraRecargaAsaas($request, (float) $recarga->valor, (float) $recarga->limite_creditos, $request->input('documento'));
        }

        $dados = $request->validate(['token' => ['required', 'string']]);

        try {
            $recarga = $action->execute(Auth::user(), $dados['token']);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $this->gatilho->aposConfigurar(Auth::user());

        return response()->json(['status' => $recarga->status, 'mensagem' => 'Cartão trocado.']);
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
