<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * AppConsultaAi — bureau veicular e de crédito (Serasa e afins).
 *
 * Contrato: docs/provedores/appconsultaai/README.md · catálogo: catalogo.md · ledger: smokes.md.
 * O `slug` é o fim do caminho (`veicular/auto-recall`): `POST {base_url}/{slug}` com corpo JSON
 * `{documento, include_pdf}` e `Authorization: Bearer`. Envelope: `{query_id, cost_cents,
 * pdf_base64, data}`; sucesso = HTTP 200 com `data` presente, e `cost_cents` é o valor cobrado.
 * Token só em `.env` (`APPCONSULTAAI_TOKEN`) — nunca em URL, doc ou log.
 */
class AppConsultaAiProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'appconsultaai';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $token = (string) config('consultas.providers.appconsultaai.token');
        if ($token === '') {
            return new RespostaProvider('fatal', 0, [], 'AppConsultaAi sem token configurado.', billable: false);
        }

        $base = rtrim((string) config('consultas.providers.appconsultaai.base_url'), '/');
        $timeout = max(15, min((int) config('consultas.providers.appconsultaai.timeout', 60), 300));
        $slug = ltrim($slug, '/');

        $http = Http::timeout($timeout)->acceptJson()->asJson()->withToken($token);

        try {
            $resp = $http->post("{$base}/{$slug}", $params);
        } catch (\Throwable $e) {
            Log::warning('AppConsultaAi transporte', ['consulta' => $slug, 'erro' => $e->getMessage()]);

            return new RespostaProvider('retry', 0, [], 'Falha de transporte: '.$e->getMessage());
        }

        $codigo = $resp->status();
        $body = is_array($resp->json()) ? $resp->json() : [];

        // Assíncrona: 202 com `query_id`. Busca-se o resultado POR ID — nunca se repete o POST,
        // que cobraria de novo. Sem conclusão no orçamento, devolve `retry` com o id no corpo.
        if (($codigo === 202 || ($body['status'] ?? null) === 'PENDING') && ! empty($body['query_id'])) {
            [$codigo, $body] = $this->aguardar($http, $base, (string) $body['query_id'], $codigo, $body);
        }

        $sucesso = $codigo === 200 && isset($body['data']) && $body['data'] !== null;

        $status = $sucesso ? 'sucesso' : match (true) {
            $codigo === 202, $codigo === 408, $codigo === 429, $codigo === 504, $codigo >= 500 => 'retry',
            $codigo === 400, $codigo === 422 => 'erro_participante',
            default => 'fatal', // 401/403/404: credencial, permissão, saldo ou módulo inexistente
        };

        if ($codigo === 401 || $codigo === 403) {
            Log::critical('AppConsultaAi recusou a credencial', ['consulta' => $slug, 'http' => $codigo]);
        }

        Log::info('AppConsultaAi consulta', [
            'consulta' => $slug,
            'http' => $codigo,
            'status' => $status,
            'query_id' => $body['query_id'] ?? null,
            'cost_cents' => $body['cost_cents'] ?? null,
            'documento_final' => $this->finalDoDocumento($params),
        ]);

        return new RespostaProvider(
            $status,
            $codigo,
            $body,
            $sucesso ? null : $this->mensagemDe($body, $codigo),
            // Pendente com id: não sabemos se foi faturada (null); reconcilia-se por `query_id`.
            $sucesso ? true : ($status === 'retry' && ! empty($body['query_id']) ? null : false),
            $sucesso ? $this->preco($body, $slug) : null,
        );
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function aguardar($http, string $base, string $queryId, int $codigo, array $body): array
    {
        $tentativas = max(1, (int) config('consultas.providers.appconsultaai.polling_tentativas', 15));
        $intervalo = max(0, (int) ($body['poll_interval_seconds'] ?? 0));
        $intervalo = $intervalo > 0
            ? min($intervalo, 5)
            : max(0, (int) config('consultas.providers.appconsultaai.polling_segundos', 2));

        for ($i = 0; $i < $tentativas; $i++) {
            if ($intervalo > 0) {
                sleep($intervalo);
            }
            try {
                $resp = $http->get("{$base}/queries/{$queryId}");
            } catch (\Throwable) {
                continue;
            }
            $novo = is_array($resp->json()) ? $resp->json() : [];
            if ($resp->status() !== 202 && ($novo['status'] ?? null) !== 'PENDING') {
                return [$resp->status(), $novo + ['query_id' => $queryId]];
            }
        }

        return [202, $body + ['query_id' => $queryId]];
    }

    /** `cost_cents` é o cobrado; sem ele, cai no preço de tabela (`precos` em centavos). */
    private function preco(array $body, string $slug): ?float
    {
        if (isset($body['cost_cents']) && is_numeric($body['cost_cents'])) {
            return round(((int) $body['cost_cents']) / 100, 2);
        }
        $tabela = config('consultas.providers.appconsultaai.precos.'.$slug);

        return is_numeric($tabela) ? round(((int) $tabela) / 100, 2) : null;
    }

    private function mensagemDe(array $body, int $codigo): string
    {
        foreach (['message', 'error', 'detail'] as $chave) {
            if (isset($body[$chave]) && is_string($body[$chave]) && trim($body[$chave]) !== '') {
                return trim($body[$chave]);
            }
        }

        return 'AppConsultaAi respondeu HTTP '.$codigo.'.';
    }

    /** CPF/CNPJ é dado pessoal: o log guarda só o final. */
    private function finalDoDocumento(array $params): ?string
    {
        $valor = preg_replace('/\W/', '', (string) ($params['documento'] ?? ''));

        return $valor !== null && $valor !== '' ? substr($valor, -4) : null;
    }
}
