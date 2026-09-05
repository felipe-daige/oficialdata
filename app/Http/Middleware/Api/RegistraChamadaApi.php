<?php

namespace App\Http\Middleware\Api;

use App\Models\Account;
use App\Support\Api\RespostaApi;
use App\Support\Documento;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uma linha de log por chamada da API — Fase 7 de docs/plataforma/api/padrao-de-implementacao.md.
 *
 * Sem isto todo suporte vira "reproduz aí que eu olho": o cliente cita o `request_id` e não há
 * onde procurar. A linha carrega conta, endpoint, `code`, `billable`, `price` e `duracao_ms`.
 *
 * 🔴 `duracao_ms` é gravado DESDE A PRIMEIRA CHAMADA, e não quando alguém pedir p95. É por não
 * existir número gravado que a documentação de hoje publica "p95 não medido" — e um p95 chutado
 * é SLA que ninguém verificou.
 *
 * 🔴 Documento pessoal nunca inteiro no log: entra pelos 4 últimos dígitos, como o
 * `InfoSimplesProvider` já faz. O log é lido por quem dá suporte, não por quem é titular do dado.
 */
class RegistraChamadaApi
{
    /** Campos de entrada que carregam documento e por isso são mascarados. */
    private const CAMPOS_DOCUMENTO = ['cpf_cnpj', 'documento', 'cpf', 'cnpj'];

    public function handle(Request $request, Closure $next): Response
    {
        // Fixa o id ANTES de executar: é o mesmo número que sai na resposta e no cabeçalho
        // `Request-Id`. Gerar depois faria log e resposta discordarem, que é o mesmo que não ter.
        $requestId = RespostaApi::requestId($request);
        $inicio = microtime(true);

        /** @var Response $resposta */
        $resposta = $next($request);

        $duracaoMs = (int) round((microtime(true) - $inicio) * 1000);
        $envelope = $resposta instanceof JsonResponse ? (array) $resposta->getData(true) : [];
        $cabecalho = (array) ($envelope['header'] ?? []);

        /** @var Account|null $conta */
        $conta = Auth::guard('sanctum')->user();

        Log::info('API pública · chamada', [
            'request_id' => $requestId,
            'conta_id' => $conta?->id,
            'token_id' => $conta?->currentAccessToken()?->getKey(),
            'endpoint' => $request->route()?->getName() ?? $request->path(),
            'metodo' => $request->method(),
            'status_http' => $resposta->getStatusCode(),
            'code' => $envelope['code'] ?? null,
            // `null` aqui significa envelope malformado, e a camada de saúde lê `null` como NÃO
            // faturado. Não trocar por `false`: seriam duas coisas diferentes com a mesma cara.
            'billable' => $cabecalho['billable'] ?? null,
            'price' => $cabecalho['price'] ?? null,
            'duracao_ms' => $duracaoMs,
            'alvo' => $this->alvoMascarado($request),
            'replay' => $resposta->headers->get('Idempotent-Replayed') === 'true',
        ]);

        return $resposta;
    }

    /** `***7890` — o suficiente para casar com o pedido do cliente, insuficiente para identificar. */
    private function alvoMascarado(Request $request): ?string
    {
        foreach (self::CAMPOS_DOCUMENTO as $campo) {
            $valor = $request->input($campo);
            if (! is_string($valor) && ! is_int($valor)) {
                continue;
            }

            $digitos = Documento::normalizar((string) $valor) ?? '';
            if ($digitos === '') {
                continue;
            }

            return '***'.mb_substr($digitos, -4);
        }

        return null;
    }
}
