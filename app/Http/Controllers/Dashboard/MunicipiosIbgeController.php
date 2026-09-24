<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Support\MunicipiosIbge;
use App\Support\Uf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Municípios do IBGE de uma UF, para o "Município da consulta" virar escolha em vez de digitação.
 * Leitura de arquivo estático — sem origem externa, sem custo, então sem throttle próprio.
 * Ver `App\Support\MunicipiosIbge`.
 */
class MunicipiosIbgeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->merge(['uf' => strtoupper(trim((string) $request->query('uf', '')))]);
        $dados = $request->validate(['uf' => ['required', 'string', Uf::regra()]]);

        return response()->json([
            'uf' => $dados['uf'],
            'municipios' => MunicipiosIbge::daUf($dados['uf']),
        ]);
    }
}
