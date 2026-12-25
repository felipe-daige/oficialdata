<?php

namespace App\Http\Controllers\Dashboard\Admin;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\AssistentePedido;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Corpus de pedidos do assistente (admin): o que as pessoas pedem, agrupado por intenção, com conversão
 * e as lacunas mais frequentes. Gate: `EnsureAdmin` na rota. Texto já mascarado na gravação.
 */
class AssistentePedidosController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    private const JANELAS = [7, 30, 90];

    private const POR_GRUPO = 15;

    /** Minutos sem pedido novo depois do último que não entregou: a pessoa foi embora sem resultado. */
    private const PARADA_MINUTOS = 30;

    public function index(Request $request)
    {
        $data = $this->dados($request);

        if ($this->isAjaxRequest($request)) {
            return response(view('autenticado.admin.assistente-pedidos.index', $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => 'autenticado.admin.assistente-pedidos.index'], $data));
    }

    /** Corpus da janela, também lido pela gaveta "Pedidos e lacunas" do Sistema novo. */
    public function dados(Request $request): array
    {
        $dias = in_array((int) $request->query('dias'), self::JANELAS, true) ? (int) $request->query('dias') : 30;
        $desde = now()->subDays($dias);
        $equipe = $request->boolean('equipe');
        $base = fn () => AssistentePedido::where('created_at', '>=', $desde)->when(! $equipe, fn ($q) => $q->semEquipe());

        $grupos = $base()
            ->selectRaw("coalesce(intencao, 'sem_intencao') as intencao, count(*) as total, sum(case when converteu then 1 else 0 end) as convertidos, sum(case when desistiu then 1 else 0 end) as desistencias")
            ->groupBy(DB::raw("coalesce(intencao, 'sem_intencao')"))->orderByDesc('total')->orderBy('intencao')->get()
            ->map(function ($g) use ($base) {
                $filtro = $g->intencao === 'sem_intencao' ? fn ($q) => $q->whereNull('intencao') : fn ($q) => $q->where('intencao', $g->intencao);

                return [
                    'intencao' => $g->intencao,
                    'total' => (int) $g->total,
                    'convertidos' => (int) $g->convertidos,
                    'desistencias' => (int) $g->desistencias,
                    'conversao' => $g->total > 0 ? (int) round($g->convertidos / $g->total * 100) : 0,
                    'pedidos' => $base()->tap($filtro)->orderByDesc('id')->limit(self::POR_GRUPO)->with('ator:id,name,email,is_admin')
                        ->get(['id', 'conversa_id', 'ator_id', 'user_id', 'texto_mascarado', 'produto', 'lacunas', 'converteu', 'desistiu', 'created_at']),
                ];
            });

        return [
            'dias' => $dias,
            'janelas' => self::JANELAS,
            'equipe' => $equipe,
            'pessoas' => $base()->distinct()->count('ator_id'),
            'grupos' => $grupos,
            'total' => $grupos->sum('total'),
            'lacunas' => $this->lacunasMaisFrequentes($base),
        ];
    }

    /**
     * As gravadas em cada pedido mais `parou_sem_resultado`, que só se sabe DEPOIS: a lacuna do turno não vê
     * se a pessoa voltou. Na conversa 46 (25/11/2026) o último turno saiu como conversão e a pessoa sumiu.
     *
     * @return list<array{lacuna: string, total: int}>
     */
    private function lacunasMaisFrequentes(callable $base): array
    {
        $lacunas = $base()->whereNotNull('lacunas')
            ->selectRaw('l.valor as lacuna, count(*) as total')
            ->crossJoin(DB::raw('jsonb_array_elements_text(assistente_pedidos.lacunas) as l(valor)'))
            ->groupBy('l.valor')->orderByDesc('total')->orderBy('l.valor')->limit(10)->get()
            ->map(fn ($l) => ['lacuna' => $l->lacuna, 'total' => (int) $l->total]);

        $pararam = $this->pararamSemResultado($base);
        if ($pararam > 0) {
            $lacunas->push(['lacuna' => 'parou_sem_resultado', 'total' => $pararam]);
        }

        return $lacunas->sortBy([['total', 'desc'], ['lacuna', 'asc']])->take(10)->values()->all();
    }

    /** Conversas cujo ÚLTIMO pedido da janela não entregou e já ficou parado. Limite calculado no PHP (coluna sem fuso). */
    private function pararamSemResultado(callable $base): int
    {
        $ultimos = $base()->whereNotNull('conversa_id')->selectRaw('max(id)')->groupBy('conversa_id')->toBase();

        return AssistentePedido::whereIn('id', $ultimos)->where('converteu', false)
            ->where('created_at', '<', now()->subMinutes(self::PARADA_MINUTOS))->count();
    }
}
