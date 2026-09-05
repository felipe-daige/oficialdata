<?php

namespace App\Http\Middleware\Api;

use App\Models\Account;
use App\Models\ApiToken;
use App\Services\Entitlements\EntitlementService;
use App\Support\AcessoApi;
use App\Support\Api\RespostaApi;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * A porta da API pública: `Authorization: Bearer <token>`, e só.
 *
 * Passo 1 da ordem obrigatória da §1.3 — token válido e com escopo → 401/403. Roda ANTES de
 * qualquer validação de payload, porque quem não se identificou não merece nem a mensagem de
 * campo faltando.
 *
 * Ver docs/plataforma/api/padrao-de-implementacao.md §1.1 e §1.3.
 */
class AutenticaTokenApi
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    /**
     * Nomes por onde clientes tentam mandar token na URL. Recusar EXPLICITAMENTE é diferente de
     * ignorar: ignorado, o cliente recebe 401 e passa a tarde achando que o token está errado —
     * e continua repetindo a chamada com o segredo na URL, que é o problema real.
     */
    private const PARAMS_PROIBIDOS = ['token', 'api_token', 'access_token', 'apikey', 'api_key'];

    public function handle(Request $request, Closure $next): Response
    {
        // Um id por requisição: a resposta de erro que sai deste middleware cita o mesmo número
        // que o log da chamada (Fase 7).
        //
        // 🔴 `requestId()` REAPROVEITA o que já existir, e o `set()` direto que estava aqui não:
        // com o `api.log` na frente (ele mede a chamada inteira, então é o primeiro da pilha), o
        // id era criado lá, sobrescrito aqui, e a resposta saía com um número que não estava em
        // log nenhum — o cliente citaria no chamado um id que não existe.
        RespostaApi::requestId($request);

        // 🔴 Token em query string vaza em log de proxy, em Referer e no histórico do
        // navegador — e o cliente não tem como apagar de lá. Recusar é o que o GitHub fez ao
        // remover a autenticação por query param.
        foreach (self::PARAMS_PROIBIDOS as $param) {
            if ($request->query->has($param)) {
                return RespostaApi::erroTransporte(
                    401,
                    'Token não pode viajar na URL.',
                    ["O parâmetro `{$param}` foi recusado: a URL fica em log de proxy e no Referer. Use o cabeçalho `Authorization: Bearer <token>`."],
                    $request,
                );
            }
        }

        $autorizacao = (string) $request->header('Authorization', '');
        if ($autorizacao === '') {
            return $this->naoAutenticado($request, 'Cabeçalho `Authorization` ausente.');
        }

        // Só o esquema Bearer (RFC 6750). `Basic` com o token na senha é o atalho que aparece
        // sozinho quando a mensagem não diz qual esquema usar.
        if (! Str::startsWith($autorizacao, 'Bearer ')) {
            return $this->naoAutenticado($request, 'Use o esquema `Bearer`: `Authorization: Bearer <token>`.');
        }

        /** @var Account|null $conta */
        $conta = Auth::guard('sanctum')->user();
        if (! $conta instanceof Account) {
            // Cobre as três causas de uma vez — token inexistente, revogado e expirado — e de
            // propósito não diz qual: distinguir "não existe" de "expirou" para quem NÃO se
            // autenticou é oráculo para quem está testando token aos montes.
            return $this->naoAutenticado($request, 'Token inválido, expirado ou revogado.');
        }

        /** @var ApiToken|null $token */
        $token = $conta->currentAccessToken();
        if (! $token instanceof ApiToken) {
            return $this->naoAutenticado($request, 'Token inválido, expirado ou revogado.');
        }

        // Defesa em profundidade: o curinga do Sanctum concede QUALQUER escopo no `tokenCan()`.
        // O `TokenApiService` nunca o grava, mas um token criado por tinker, seeder ou por um
        // caminho futuro que chame `createToken()` direto passaria por todo gate de escopo sem
        // que nada acusasse. Aqui ele morre na porta.
        if (in_array('*', (array) $token->abilities, true)) {
            return $this->naoAutenticado(
                $request,
                'Token com escopo irrestrito não é aceito. Emita um token com escopo por fonte.',
            );
        }

        // Bloqueio do dono vale para a integração também: conta suspensa que continua
        // consultando por API é dinheiro saindo de um caixa que não deveria se mover.
        if ($conta->owner?->bloqueado_em !== null) {
            return RespostaApi::erroTransporte(
                403,
                'Conta suspensa.',
                ['Esta conta está temporariamente suspensa. Fale com o suporte para regularizar.'],
                $request,
            );
        }

        // Token emitido num plano pago fica dormente após downgrade/cancelamento — e o mesmo vale
        // para a liberação manual retirada. Não apagamos a credencial: ela volta a funcionar
        // quando a conta se regulariza, mas nenhuma chamada atravessa a porta enquanto isso não
        // acontece. Os dois motivos vivem em `AcessoApi`, que é o mesmo gate da tela.
        //
        // 🔴 Antes de qualquer efeito: este 403 não chama origem, não debita e não protocola.
        if (($bloqueio = AcessoApi::bloqueio($conta)) !== null) {
            return RespostaApi::erroTransporte(
                403,
                $bloqueio === AcessoApi::BLOQUEIO_PLANO ? 'Plano sem acesso à API.' : 'Acesso à API ainda não liberado para esta conta.',
                [AcessoApi::mensagem($bloqueio)],
                $request,
            );
        }

        return $next($request);
    }

    private function naoAutenticado(Request $request, string $detalhe): Response
    {
        return RespostaApi::erroTransporte(
            401,
            'Não autenticado.',
            [$detalhe],
            $request,
            // RFC 6750 §3: um 401 declara o esquema esperado. É o que faz cliente HTTP e
            // ferramenta (curl, Postman, Insomnia) saberem o que oferecer.
            ['WWW-Authenticate' => 'Bearer realm="OficialData API"'],
        );
    }
}
