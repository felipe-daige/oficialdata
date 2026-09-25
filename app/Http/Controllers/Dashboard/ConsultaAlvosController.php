<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\ParticipanteGrupo;
use App\Support\ConsultaPorAlvo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Etapa 1 da consulta pelo alvo (piloto). Só lê: quem cria alvo, casa lista e cobra é o
 * ConsultaController de sempre. docs/produtos/consulta-cnpj/fluxo-por-alvo.md
 */
class ConsultaAlvosController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function index(Request $request)
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }
        if (! ConsultaPorAlvo::liberada()) {
            return redirect('/app/consultas');
        }

        $dados = [
            'limiteRelacao' => ConsultaPorAlvo::LIMITE_RELACAO,
            'grupos' => ParticipanteGrupo::where('user_id', Auth::id())
                ->withCount('participantes')
                ->orderBy('nome')
                ->get(['id', 'nome'])
                ->map(fn ($g) => ['id' => $g->id, 'nome' => $g->nome, 'total' => (int) $g->participantes_count]),
        ];

        $view = 'autenticado.consulta.alvos';
        if ($this->isAjaxRequest($request)) {
            return response(view($view, $dados)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, ['initialView' => $view] + $dados);
    }
}
