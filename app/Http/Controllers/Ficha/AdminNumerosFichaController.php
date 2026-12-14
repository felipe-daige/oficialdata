<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Services\Ficha\AdminDinheiroFicha;
use App\Services\Ficha\AdminOrigemFicha;
use App\Services\Ficha\AdminSistemaFicha;
use App\Support\Ficha\PaginaAdminFicha;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminNumerosFichaController extends Controller
{
    public function __construct(
        private AdminOrigemFicha $origem,
        private AdminDinheiroFicha $dinheiro,
        private AdminSistemaFicha $sistema,
        private PaginaAdminFicha $pagina,
    ) {}

    public function origem(Request $request): Response
    {
        $periodo = $request->query('periodo');
        if (! is_string($periodo) || ! isset(AdminOrigemFicha::PERIODOS[$periodo])) {
            $periodo = '30';
        }

        return $this->pagina->exibir('origem', 'Origem', $this->origem->relatorio($periodo, $request->boolean('sem_compra')));
    }

    public function dinheiro(Request $request): Response
    {
        $periodo = $request->query('periodo');
        if (! is_string($periodo) || ! isset(AdminDinheiroFicha::PERIODOS[$periodo])) {
            $periodo = '7';
        }

        return $this->pagina->exibir('dinheiro', 'Dinheiro', $this->dinheiro->relatorio($periodo));
    }

    public function sistema(): Response
    {
        return $this->pagina->exibir('sistema', 'Sistema', ['verificacoes' => $this->sistema->verificacoes()]);
    }
}
