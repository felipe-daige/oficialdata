<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

class ConsultaCoberturaController extends Controller
{
    public function __invoke(string $painel): Response
    {
        $views = [
            'municipal' => 'cobertura-cnd-municipal',
            'trf' => 'consulta.partials._catalogo-coberturas',
            'ceat' => 'cobertura-ceat',
            'onr' => 'cobertura-onr',
            'previa' => 'cobertura-previa-onr',
            'obito' => 'cobertura-certidao-obito',
            'nacional' => 'cobertura-busca-nacional',
        ];
        abort_unless(isset($views[$painel]), 404);
        $view = $painel === 'trf' ? 'autenticado.'.$views[$painel] : 'autenticado.partials.'.$views[$painel];

        return response(view($view, ['somenteTrf' => true])->render())
            ->header('Cache-Control', 'private, no-store');
    }
}
