<?php

namespace App\Http\Middleware\Api;

use App\Models\Account;
use App\Support\Api\EscoposApi;
use App\Support\Api\RespostaApi;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Escopo por FONTE. Roda depois de {@see AutenticaTokenApi} e responde 403 — que é diferente
 * do 401: o cliente se identificou, mas aquele token não compra esta consulta.
 *
 * Uso na rota: `->middleware('api.escopo:pesquisa-previa-bens')`. O slug é escrito na rota, e
 * não lido de um parâmetro de URL de propósito: escopo derivado do que o cliente mandou é
 * escopo que o cliente escolhe.
 *
 * §1.1 e §1.3 de docs/plataforma/api/padrao-de-implementacao.md.
 */
class ExigeEscopoApi
{
    public function __construct(private readonly EscoposApi $escopos) {}

    public function handle(Request $request, Closure $next, string $slug): Response
    {
        /** @var Account|null $conta */
        $conta = Auth::guard('sanctum')->user();
        $token = $conta?->currentAccessToken();

        if ($conta === null || $token === null) {
            // Rota mal montada (escopo sem autenticação antes). Falhar fechado em vez de deixar
            // passar: um `next()` aqui entregaria a consulta paga sem token nenhum.
            return RespostaApi::erroTransporte(401, 'Não autenticado.', [], $request);
        }

        $escopo = $this->escopos->paraSlug($slug);

        // `consultas:todas` (todo token desde 2026-10-16) ou o escopo da fonte (token antigo).
        if (! $this->escopos->permite($token, $slug)) {
            return RespostaApi::erroTransporte(
                403,
                'Escopo insuficiente.',
                [
                    "Este token não tem o escopo `{$escopo}`.",
                    'Escopos deste token: '.(implode(', ', (array) $token->abilities) ?: 'nenhum').'.',
                ],
                $request,
            );
        }

        return $next($request);
    }
}
