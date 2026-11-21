<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Assistente\AcessoAssistente;
use App\Services\Assistente\CalculadorasAssistente;
use App\Services\Assistente\HistoricoConversa;
use App\Support\AccountContext;
use Illuminate\Http\Request;

class AssistenteCalculosController extends Controller
{
    private function conversa(Request $request, int $conversa)
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        $contexto = $request->attributes->get('account_context');
        $ator = $contexto instanceof AccountContext ? $contexto->actor() : $request->user();

        return app(HistoricoConversa::class)->abrirAtiva($ator, $conversa);
    }

    public function preparar(Request $request, CalculadorasAssistente $calculos)
    {
        $in = $request->validate(['conversa_id' => 'required|integer', 'calculadora' => 'required|string']);
        $c = $this->conversa($request, $in['conversa_id']);
        $resultado = $calculos->preparar($c, ['calculadora' => $in['calculadora']]);
        app(HistoricoConversa::class)->registrarAssistente($c, '', [['resultado' => $resultado]]);

        return response()->json($resultado);
    }

    public function guardar(Request $request, int $conversa, string $tipo, CalculadorasAssistente $calculos)
    {
        $c = $this->conversa($request, $conversa);
        $in = $request->validate(['estado' => 'required|array', 'revisao' => 'required|integer|min:0']);

        return response()->json($calculos->guardar($c, $tipo, $in['estado'], $in['revisao']));
    }

    public function editor(Request $request, int $conversa, string $tipo, CalculadorasAssistente $calculos)
    {
        $c = $this->conversa($request, $conversa);
        $snapshot = $calculos->ler($c, $tipo);
        $interno = clone $request;
        $interno->headers->set('X-Requested-With', 'XMLHttpRequest');
        $interno->query->replace(['fluxo' => $tipo]);
        $view = match ($tipo) {
            'custo' => app(CustoProcessoController::class)->create($interno),
            'tributario' => app(CalculosController::class)->regimesTributarios($interno),
            default => app()->call([app(AtualizacaoJudicialController::class), 'create'], ['request' => $interno]),
        };

        return response()->view('autenticado.assistente.calculo-editor', [
            'editorView' => $view->name(), 'editorDados' => $view->getData(),
            'configuracao' => ['tipo' => $tipo, 'conversa' => $conversa, ...$snapshot],
        ])->header('Cache-Control', 'private, no-store');
    }
}
