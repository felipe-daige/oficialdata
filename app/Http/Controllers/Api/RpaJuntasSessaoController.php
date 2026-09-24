<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Rpa\JuntasSessaoVigia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Relato do keep-alive das juntas (`docker/rpa/ferramentas/govbr-manter.mjs`), a cada ciclo.
 *
 * Canal INTERNO: o `rpa-1` chama `http://app/api/rpa/juntas/sessao` pela rede do compose, com o mesmo
 * `RPA_TOKEN` que o Laravel usa para falar com o RPA. Sem sessão, sem CSRF (grupo `api`). Token vazio
 * no config nunca autentica — senão um `Bearer ` vazio passaria.
 */
class RpaJuntasSessaoController extends Controller
{
    public function __construct(private readonly JuntasSessaoVigia $vigia) {}

    public function __invoke(Request $request): JsonResponse
    {
        $esperado = (string) config('rpa.token');
        if ($esperado === '' || ! hash_equals($esperado, (string) $request->bearerToken())) {
            return response()->json(['erro' => 'nao_autorizado'], 401);
        }

        $dados = $request->validate([
            'alvos' => ['required', 'array', 'min:1', 'max:'.count(JuntasSessaoVigia::JUNTAS)],
            'alvos.*.estado' => ['required', 'string', Rule::in(JuntasSessaoVigia::ESTADOS)],
            'alvos.*.reentrou' => ['sometimes', 'boolean'],
        ]);

        $desconhecidas = array_diff(array_keys($dados['alvos']), array_keys(JuntasSessaoVigia::JUNTAS));
        if ($desconhecidas !== []) {
            return response()->json(['erro' => 'junta_desconhecida', 'juntas' => array_values($desconhecidas)], 422);
        }

        return response()->json(['ok' => true, 'caidas' => $this->vigia->registrar($dados['alvos'])]);
    }
}
