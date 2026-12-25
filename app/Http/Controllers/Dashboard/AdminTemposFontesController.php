<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Services\Admin\TemposFontesService;
use Illuminate\Http\Request;

/**
 * Admin — tempo por fonte: quanto cada chamada à origem demora e, nas fontes de duas etapas,
 * quanto leva do pedido ao documento. Read-only.
 */
class AdminTemposFontesController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    /** Períodos oferecidos, em dias. Fora da lista cai no padrão — a URL não escolhe janela arbitrária. */
    public const PERIODOS = [7, 30, 90];

    private const PERIODO_PADRAO = 30;

    public function __construct(private TemposFontesService $tempos) {}

    public function __invoke(Request $request)
    {
        $view = 'autenticado.admin.tempos-fontes';

        $data = $this->dados($request);

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    public function dados(Request $request): array
    {
        $dias = (int) $request->query('dias', self::PERIODO_PADRAO);
        $dias = in_array($dias, self::PERIODOS, true) ? $dias : self::PERIODO_PADRAO;

        return [
            'dias' => $dias,
            'periodos' => self::PERIODOS,
            'chamadas' => $this->tempos->porFonte($dias),
            'entregas' => $this->tempos->entregas($dias),
            'matriculas_uf' => $this->tempos->matriculasPorUf(),
            'servicos_matricula' => TemposFontesService::SERVICOS_MATRICULA,
        ];
    }
}
