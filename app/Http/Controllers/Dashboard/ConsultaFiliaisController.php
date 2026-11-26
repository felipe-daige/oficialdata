<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Consultas\GuardarFiliais;
use App\Http\Controllers\Controller;
use App\Services\Consultas\Filiais\LocalizarFiliais;
use App\Services\Rfb\EstabelecimentosDaRaiz;
use App\Support\ConsultaPorAlvo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Buscar filiais de uma empresa e pô-las na relação. docs/produtos/consulta-cnpj/filiais.md */
class ConsultaFiliaisController extends Controller
{
    /** Uma página da carteira: 20 clientes/participantes, 50 na aba "Pedem atenção". */
    public const MAX_RAIZES = 50;

    public function index(Request $request, LocalizarFiliais $localizar): JsonResponse
    {
        abort_unless(ConsultaPorAlvo::liberada(), 403);
        $dados = $request->validate(['documento' => 'required|string|max:20', 'pagina' => 'nullable|integer|min:1|max:1000']);

        try {
            return response()->json(['success' => true] + $localizar->buscar(Auth::user(), $dados['documento'], (int) ($dados['pagina'] ?? 1)));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * Selo "N filiais" nos cartões da carteira (25/11/2026). Só a base local, sem completar lacuna:
     * o número é um piso e a janela de filiais é quem mostra a lista inteira. Volta só quem tem mais
     * de um estabelecimento; base fora do ar responde 503, para o cartão não concluir "sem filial".
     */
    public function contagem(Request $request, EstabelecimentosDaRaiz $base): JsonResponse
    {
        abort_unless(ConsultaPorAlvo::liberada(), 403);
        $dados = $request->validate([
            'raizes' => 'required|array|min:1|max:'.self::MAX_RAIZES,
            'raizes.*' => ['required', 'string', 'regex:/^[0-9A-Za-z]{8}$/'],
        ]);

        $totais = $base->totaisDe(array_values(array_unique(array_map('strtoupper', $dados['raizes']))));
        if ($totais === null) {
            return response()->json(['success' => false, 'error' => 'A base da Receita não respondeu agora.'], 503);
        }

        return response()->json([
            'success' => true,
            'totais' => (object) array_filter($totais, static fn (int $n) => $n > 1),
            'teto' => EstabelecimentosDaRaiz::TETO_CONTAGEM,
        ]);
    }

    public function store(Request $request, GuardarFiliais $guardar): JsonResponse
    {
        abort_unless(ConsultaPorAlvo::liberada(), 403);
        $dados = $request->validate([
            'documentos' => 'required|array|min:1|max:'.GuardarFiliais::MAX_POR_CHAMADA,
            'documentos.*' => 'required|string|max:20',
        ]);

        try {
            return response()->json(['success' => true, 'resultados' => $guardar->execute(Auth::user(), $dados['documentos'])]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }
}
