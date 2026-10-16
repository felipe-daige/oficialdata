<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\MercadoPago\CancelarRecargaMercadoPago;
use App\Actions\MercadoPago\CriarRecargaAutomatica;
use App\Actions\MercadoPago\EditarRecargaSaldo;
use App\Actions\MercadoPago\SalvarCartaoVault;
use App\Actions\MercadoPago\TrocarCartaoRecarga;
use App\Http\Controllers\Controller;
use App\Services\MercadoPago\AutoTopUpTrigger;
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
}
