<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Services\Admin\TrilhaConsultasService;
use Illuminate\Http\Request;

/**
 * Trilha global das consultas — uma linha por FONTE, de todos os usuários. Gate: EnsureAdmin.
 *
 * Read-only de propósito. O caminho que já existia para ver a conta de alguém era a impersonação,
 * que troca a sessão e ainda assim mostra a tela DO CLIENTE — onde o código do provedor não
 * aparece. Aqui o suporte responde "a CND Estadual voltou 620 às 16h41" sem entrar na conta.
 */
class AdminTrilhaConsultasController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(private TrilhaConsultasService $trilha) {}

    public function index(Request $request)
    {
        $view = 'autenticado.admin.consultas.index';

        $filtros = [
            'user' => $request->input('user'),
            'lote' => $request->input('lote'),
            'fonte' => $request->input('fonte'),
            'status' => $request->input('status'),
            'codigo' => $request->input('codigo'),
            'de' => $request->input('de'),
            'ate' => $request->input('ate'),
            'q' => trim((string) $request->input('q')),
        ];

        $data = [
            'linhas' => $this->trilha->linhas($filtros)->withQueryString(),
            'resumo' => $this->trilha->resumo($filtros),
            // O que já cobrou e ainda não fechou: sem isto a tela nega um pedido que existe.
            'emAndamento' => $this->trilha->emAndamento($filtros),
            'filtros' => $filtros,
            'usuarios' => $this->trilha->usuariosComConsulta(),
            'fontes' => $this->trilha->fontesComConsulta(),
            'tab' => 'trilha-consultas',
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }
}
