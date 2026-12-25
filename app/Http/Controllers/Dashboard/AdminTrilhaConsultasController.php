<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Services\Admin\TrilhaAdmin;
use Illuminate\Http\Request;

/**
 * Trilha global das consultas — uma linha por LOTE, de todos os usuários, expansível nas fontes
 * daquele pedido. Gate: EnsureAdmin.
 *
 * Read-only de propósito. O caminho que já existia para ver a conta de alguém era a impersonação,
 * que troca a sessão e ainda assim mostra a tela DO CLIENTE — onde o código do provedor não
 * aparece. Aqui o suporte responde "a CND Estadual voltou 620 às 16h41" sem entrar na conta.
 *
 * Abas (`?aba=`): pedidos (com o que está em andamento), certidões monitoradas (assinaturas e os
 * lotes que elas disparam), processos/partes/OAB monitorados (alvos e verificações) e fora de pedido
 * (chamada a fornecedor que nenhuma outra aba mostra).
 */
class AdminTrilhaConsultasController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public const ABA_PEDIDOS = TrilhaAdmin::ABA_PEDIDOS;

    public const ABA_CERTIDOES = TrilhaAdmin::ABA_CERTIDOES;

    public const ABA_PROCESSOS = TrilhaAdmin::ABA_PROCESSOS;

    public const ABA_FORA = TrilhaAdmin::ABA_FORA;

    public function __construct(private TrilhaAdmin $trilha) {}

    public function index(Request $request)
    {
        $view = 'autenticado.admin.consultas.index';

        $data = $this->trilha->dados($request);

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }
}
