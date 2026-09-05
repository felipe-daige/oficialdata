<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ApiToken;
use App\Services\Api\CatalogoApisProprias;
use App\Support\Api\EscoposApi;
use App\Support\Api\RespostaApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `GET /v1/token` — o cliente pergunta o que a própria credencial é.
 *
 * Devolve identidade, escopos e validade. **Não cobra e não fala com origem nenhuma**, então é
 * o endpoint certo para o cliente fechar a integração antes de gastar: sem ele, a primeira
 * prova de que token e escopo estão corretos seria uma consulta paga, e um escopo faltando só
 * apareceria como 403 dentro da produção dele.
 *
 * Mesma função do `GET /user` do GitHub. §1.1 de docs/plataforma/api/padrao-de-implementacao.md.
 */
class TokenIntrospecaoController extends Controller
{
    public function __construct(
        private readonly EscoposApi $escopos,
        private readonly CatalogoApisProprias $catalogo,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var Account $conta */
        $conta = $request->user('sanctum');
        /** @var ApiToken $token */
        $token = $conta->currentAccessToken();

        $abilities = array_values(array_filter((array) $token->abilities, 'is_string'));

        // O que cada escopo concedido realmente abre. Devolver o caminho e o estado junto é o
        // que evita o cliente descobrir só no deploy que a fonte ainda está em construção.
        $consultas = [];
        foreach ($token->slugsPermitidos() as $slug) {
            $spec = $this->catalogo->porSlug($slug);
            if ($spec === null) {
                // Escopo que não casa com API nenhuma: aconteceu por API despublicada depois da
                // emissão. Aparece como tal em vez de sumir — token com escopo morto é
                // exatamente o que o cliente precisa ver para trocar.
                $consultas[] = ['slug' => $slug, 'nome' => null, 'estado' => 'indisponivel', 'metodo' => null, 'caminho' => null];

                continue;
            }

            $consultas[] = [
                'slug' => $spec->slug(),
                'nome' => $spec->nome(),
                'estado' => $spec->estado(),
                'metodo' => $spec->metodo(),
                'caminho' => $spec->caminho(),
            ];
        }

        return RespostaApi::sucessoSemCobranca([[
            'token' => [
                'nome' => (string) $token->name,
                // Nunca o token inteiro: ele existiu em claro uma vez, na criação. Aqui só a
                // pista que permite ao cliente saber QUAL das suas credenciais respondeu.
                'mascarado' => $token->mascarado(),
                'criado_em' => $token->created_at?->toIso8601String(),
                'expira_em' => $token->expires_at?->toIso8601String(),
                'ultimo_uso_em' => $token->last_used_at?->toIso8601String(),
            ],
            'conta' => [
                'id' => (int) $conta->id,
                'nome' => (string) $conta->nome,
            ],
            'escopos' => $abilities,
            'consultas' => $consultas,
            'escopos_disponiveis' => $this->escopos->chavesEmissiveis(),
        ]], $request);
    }
}
