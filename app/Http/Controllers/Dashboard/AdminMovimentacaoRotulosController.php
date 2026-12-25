<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\AdminActionLog;
use App\Models\MovimentacaoRotulo;
use App\Models\ProcessoMovimentacao;
use App\Services\Monitoramento\ClassificadorMovimentacao;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Fila de triagem dos rótulos de movimentação processual — somente operador (EnsureAdmin).
 *
 * Existe para desacoplar a expansão de tribunais do time de monitoramento: o vocabulário de
 * movimentação é POR TRIBUNAL (o corpus do TJSP tem 109 rótulos), e cada tribunal novo traz o
 * seu. Sem esta tela, rótulo inédito exigiria deploy para ser classificado.
 *
 * O rótulo desconhecido já chega classificado como RELEVANTE pelo fail-open — ninguém fica cego
 * esperando triagem. Aqui o admin só corrige: promove a CRÍTICO o que gera prazo, rebaixa a RUÍDO
 * o que é administrativo interno.
 *
 * Spec: docs/produtos/monitoramento-processos/filtro-movimentacoes.md
 */
class AdminMovimentacaoRotulosController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(
        private ClassificadorMovimentacao $classificador,
    ) {}

    public function index(Request $request)
    {
        $view = 'autenticado.admin.movimentacao-rotulos';
        $data = $this->dados();

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /** Fila de triagem, também lida pela gaveta "Rótulos processuais" do Sistema novo. */
    public function dados(): array
    {
        $rotulos = MovimentacaoRotulo::query()
            // Desconhecido primeiro, e dentro dele o mais visto — é a ordem do impacto: o rótulo
            // que aparece 500 vezes classificado errado polui 500 alertas.
            ->orderByRaw("CASE WHEN origem = 'desconhecido' THEN 0 ELSE 1 END")
            ->orderByDesc('visto_count')
            ->limit(300)
            ->get();

        return [
            'rotulos' => $rotulos,
            'pendentes' => $rotulos->where('origem', 'desconhecido')->count(),
            'tiers' => [
                ProcessoMovimentacao::TIER_CRITICO => 'Crítico, e-mail no mesmo dia',
                ProcessoMovimentacao::TIER_RELEVANTE => 'Relevante: entra no resumo',
                ProcessoMovimentacao::TIER_RUIDO => 'Ruído: nunca notifica',
            ],
        ];
    }

    /**
     * Classifica um rótulo e RECLASSIFICA as movimentações já gravadas com ele.
     *
     * Reclassificar o passado é o ponto: se um rótulo estava como RELEVANTE e na verdade é ruído,
     * deixar as antigas erradas manteria a timeline poluída e a fila de notificação suja. E o
     * caminho inverso é pior — movimentação crítica que ficou como ruído nunca teria virado alerta.
     */
    public function classificar(Request $request)
    {
        $validado = $request->validate([
            'rotulo' => ['required', 'string', 'max:160'],
            'tier' => ['required', 'in:'.implode(',', [
                ProcessoMovimentacao::TIER_CRITICO,
                ProcessoMovimentacao::TIER_RELEVANTE,
                ProcessoMovimentacao::TIER_RUIDO,
            ])],
        ]);

        $linha = MovimentacaoRotulo::firstWhere('rotulo', $validado['rotulo']);
        $antes = $linha?->tier;

        $afetadas = DB::transaction(function () use ($validado) {
            MovimentacaoRotulo::updateOrCreate(
                ['rotulo' => $validado['rotulo']],
                ['tier' => $validado['tier'], 'origem' => 'triagem'],
            );

            return ProcessoMovimentacao::where('rotulo', $validado['rotulo'])
                ->update(['tier' => $validado['tier']]);
        });

        // O cache do override é invalidado no `saved` do model; sem isso o admin clicaria e não
        // veria efeito por até 5 minutos, concluindo que o botão está quebrado.
        AdminActionLog::create([
            'admin_user_id' => (int) Auth::id(),
            'target_user_id' => null,
            'acao' => 'movimentacao_rotulo_classificar',
            'motivo' => 'Triagem de rótulo de movimentação processual',
            'detalhe' => [
                'rotulo' => $validado['rotulo'],
                'de' => $antes,
                'para' => $validado['tier'],
                'movimentacoes_reclassificadas' => $afetadas,
            ],
        ]);

        // Formulário da gaveta do Sistema novo (página inteira, sem fetch): volta para a gaveta.
        if ($this->daGaveta($request)) {
            return redirect()->route('app.admin.sistema', ['gaveta' => 'rotulos'])->with('status', $afetadas > 0
                ? "Classificação salva. {$afetadas} ".($afetadas === 1 ? 'movimentação corrigida.' : 'movimentações corrigidas.')
                : 'Classificação salva.');
        }

        return response()->json([
            'ok' => true,
            'tier' => $validado['tier'],
            'reclassificadas' => $afetadas,
        ]);
    }

    /**
     * Remove o override e devolve o rótulo ao seed em PHP.
     *
     * Serve para desfazer uma triagem errada sem precisar adivinhar qual era a classificação
     * original — o seed volta a mandar sozinho.
     */
    public function resetar(Request $request)
    {
        $rotulo = (string) $request->input('rotulo');

        MovimentacaoRotulo::where('rotulo', $rotulo)->delete();

        // Recalcula pelo seed e propaga para o histórico, senão as movimentações ficariam com o
        // tier da triagem removida.
        $tier = $this->classificador->classificar($rotulo)['tier'];
        ProcessoMovimentacao::where('rotulo', $rotulo)->update(['tier' => $tier]);

        if ($this->daGaveta($request)) {
            return redirect()->route('app.admin.sistema', ['gaveta' => 'rotulos'])
                ->with('status', 'A frase voltou à classificação automática.');
        }

        return response()->json(['ok' => true, 'tier' => $tier]);
    }

    /** A tela antiga posta por fetch e espera JSON; a gaveta do Sistema novo posta o formulário. */
    private function daGaveta(Request $request): bool
    {
        return $request->input('_gaveta') === 'rotulos' && ! $request->expectsJson();
    }
}
