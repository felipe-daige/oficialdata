<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Services\Consultas\Tjgo\ProadPublicoTjgoTransporte;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class ProadTjgoConsultaController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(private readonly ProadPublicoTjgoTransporte $transporte) {}

    public function __invoke(Request $request)
    {
        abort_unless(Auth::check(), 401);
        $resultado = null;
        $numero = '';
        if ($request->has('numero_proad') || $request->boolean('resultado')) {
            $dados = $request->validate(['numero_proad' => ['required', 'string', 'regex:/^[0-9]{15}$/']]);
            $numero = $dados['numero_proad'];
            $resultado = $this->transporte->consultar($numero);
            unset($resultado['evidencia']);
        }
        $data = compact('numero', 'resultado');
        $view = $request->boolean('resultado')
            ? 'autenticado.processos._proad-tjgo-resultado' : 'autenticado.processos.proad-tjgo';
        if (! $request->boolean('resultado') && ! $this->isAjaxRequest($request)) {
            $data['initialView'] = $view;
            $view = self::AUTH_LAYOUT_VIEW;
        }

        return response()->view($view, $data)->header('Cache-Control', 'private, no-store');
    }
}
