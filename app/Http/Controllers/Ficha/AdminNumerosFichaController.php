<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Services\Ficha\AdminDinheiroFicha;
use App\Services\Ficha\AdminFontesFicha;
use App\Services\Ficha\AdminOrigemFicha;
use App\Services\Ficha\AdminSistemaFicha;
use App\Services\Ficha\AssinaturaFicha;
use App\Support\Ficha\PaginaAdminFicha;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminNumerosFichaController extends Controller
{
    public function __construct(
        private AdminOrigemFicha $origem,
        private AdminDinheiroFicha $dinheiro,
        private AdminSistemaFicha $sistema,
        private AdminFontesFicha $fontes,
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

    public function margens(AssinaturaFicha $assinaturas): Response
    {
        return $this->pagina->exibir('margens', 'Margens dos planos', [
            'planos' => $assinaturas->planos(),
            'recebimentos' => $this->dinheiro->recebimentosPorPlano(),
        ], 'dinheiro');
    }

    public function dinheiro(Request $request): Response
    {
        $periodo = $request->query('periodo');
        if (! is_string($periodo) || ! isset(AdminDinheiroFicha::PERIODOS[$periodo])) {
            $periodo = '7';
        }

        return $this->pagina->exibir('dinheiro', 'Dinheiro', $this->dinheiro->relatorio($periodo));
    }

    public function fontes(Request $request): Response
    {
        // Por padrão a tabela traz só as fontes com problema: são quase 300 no total.
        $todas = $request->boolean('todas');

        return $this->pagina->exibir('fontes', 'Fontes', $this->fontes->painel(! $todas) + ['todas' => $todas]);
    }

    public function sistema(): Response
    {
        return $this->pagina->exibir('sistema', 'Sistema', ['verificacoes' => $this->sistema->verificacoes()]);
    }
}
