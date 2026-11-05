<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\EventoUso;
use App\Services\Analista\RegistrarEventoUso;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Recebe do navegador as telas vistas e o tempo em cada uma.
 *
 * `/app/*` é um SPA que troca só o `#app`: o servidor nunca vê a mudança de tela, então contar
 * requisição não mede tela nem tempo de tela. O evento nasce no cliente (`analista-eventos.js`).
 *
 * 🔴 CSRF: a rota NÃO é exceção. `navigator.sendBeacon` não leva cabeçalho, então o coletor manda
 * o token no corpo (`_token`), que o VerifyCsrfToken também lê. Exceção de CSRF aqui deixaria
 * qualquer página de terceiros semear telemetria falsa na conta de quem estiver logado.
 *
 * `tela` precisa começar com `/app`: guarda de DADO, não de permissão — impede que a tabela vire
 * depósito de URL arbitrária vinda do navegador.
 */
class EventoUsoController extends Controller
{
    public function __invoke(Request $request, RegistrarEventoUso $registrar): Response
    {
        $dados = $request->validate([
            'eventos' => ['required', 'array', 'max:20'],
            // Só pathname: query e hash carregam busca com CPF/CNPJ (`?termo=`, `?busca=`) e `tela`
            // é coluna, fora da limpeza que o registrador faz no `contexto`. `(/|$)` evita `/apple`.
            'eventos.*.tela' => ['required', 'string', 'max:120', 'regex:#^/app(/[^?\#]*)?$#'],
            'eventos.*.duracao_ms' => ['required', 'integer', 'min:0', 'max:3600000'],
            'eventos.*.sessao_id' => ['nullable', 'string', 'max:64'],
        ]);

        foreach ($dados['eventos'] as $evento) {
            $registrar->registrar(
                $request->user(),
                EventoUso::TELA_VISTA,
                ['tela' => $evento['tela'], 'duracao_ms' => $evento['duracao_ms']],
                null,
                $evento['sessao_id'] ?? null,
            );
        }

        return response()->noContent();
    }
}
