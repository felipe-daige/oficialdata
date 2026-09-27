<?php

namespace App\Services\Juris;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Cliente do nó de jurisprudência. Contrato das rotas: docker/juris/src/servidor-app.js.
 *
 * Indisponibilidade (config ausente, rede, 401, 5xx) é JurisIndisponivel; pedido mal formado (400/413)
 * é InvalidArgumentException com a mensagem do nó — são falhas de natureza diferente para quem chama.
 */
class JurisClient
{
    public function saude(): array
    {
        $resposta = $this->requisitar('get', '/saude');

        // 503 da saúde é RESPOSTA ("banco fora"), não falha de transporte: o corpo diz o que caiu.
        if ($resposta->status() === 503) {
            return $resposta->json() ?? ['ok' => false];
        }

        return $this->interpretar($resposta);
    }

    public function buscar(string $texto, array $filtros = [], int $limite = 20): array
    {
        // (object): array vazio do PHP serializa como lista `[]`, e o contrato exige objeto.
        return $this->interpretar($this->requisitar('post', '/buscar', [
            'texto' => $texto,
            'filtros' => (object) $filtros,
            'limite' => $limite,
        ]));
    }

    private function requisitar(string $metodo, string $rota, array $corpo = []): Response
    {
        $base = trim((string) config('juris.base_url'));
        $token = trim((string) config('juris.token'));

        if ($base === '' || $token === '') {
            throw new JurisIndisponivel('JURIS_BASE_URL ou JURIS_API_TOKEN não configurados');
        }

        try {
            return Http::baseUrl($base)
                ->withToken($token)
                ->acceptJson()
                ->timeout((int) config('juris.timeout', 10))
                ->{$metodo}($rota, $corpo);
        } catch (ConnectionException $e) {
            throw new JurisIndisponivel("nó juris inalcançável: {$e->getMessage()}", previous: $e);
        }
    }

    private function interpretar(Response $resposta): array
    {
        if ($resposta->status() === 401 || $resposta->serverError()) {
            throw new JurisIndisponivel("nó juris respondeu HTTP {$resposta->status()}");
        }

        if ($resposta->failed()) {
            throw new InvalidArgumentException((string) ($resposta->json('erro') ?? "HTTP {$resposta->status()}"));
        }

        return $resposta->json() ?? [];
    }
}
