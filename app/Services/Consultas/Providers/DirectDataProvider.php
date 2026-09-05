<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Documento;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Direct Data v3 — segundo provedor de consultas, ao lado da InfoSimples.
 *
 * Contrato: docs/provedores/directdata/README.md (levantado do OpenAPI de homologação em
 * 2026-08-15 — 146 endpoints, 721 schemas). Catálogo e preço:
 * docs/provedores/directdata/catalogo.md.
 *
 * Entra porque cobre três classes que a InfoSimples não tem: veículo por CPF nacional, varredura
 * processual por parte, e vínculo societário com data de entrada E SAÍDA. A camada `Fonte` não
 * muda — o que muda é o mapeamento de erro.
 *
 * Quatro diferenças em relação à InfoSimples, e todas viram código:
 *
 * 1. **O resultado vem no HTTP**, não num `code` dentro de um 200 sempre-OK. Aqui `403` é HTTP 403.
 * 2. **`GET` com query string**, não `POST` form.
 * 3. 🔴 **O token vai NA QUERY** (`apiKey`, `in: query`). Cai em log de acesso, proxy e APM — por
 *    isso nada aqui loga a URL, só o endpoint e os params já redigidos.
 * 4. 🔴 **`403` = saldo do PROVEDOR zerado**, não do cliente. É falha CORRELACIONADA: derruba toda
 *    fonte Direct Data de uma vez, e o breaker por fonte não pega. Vira `fatal` + log de alerta.
 *
 * ⚠️ **Billable é suposição informada, não contrato.** O envelope da Direct Data **não tem** campo
 * de cobrança — diferente do `header.billable` da InfoSimples. Enquanto não houver medição paga,
 * assume-se faturado só no `200`. Ver `billableDe()`.
 */
class DirectDataProvider implements ConsultaProvider
{
    /**
     * HTTP → status do motor. Descrições verbatim do OpenAPI em `docs/provedores/directdata/README.md` §3.
     *
     * `404` é **nada consta**, não falha: numa busca de bens é o retorno mais comum, e tratá-lo
     * como erro faria o alvo sem patrimônio parecer consulta quebrada.
     */
    private const STATUS_POR_HTTP = [
        200 => 'sucesso',
        201 => 'retry',              // async criada — o resgate é por consultaUid
        202 => 'retry',              // async em processamento
        400 => 'erro_participante',  // parâmetro inválido: é do alvo/entrada, não da origem
        401 => 'fatal',              // credencial errada — nenhum retry conserta
        403 => 'fatal',              // saldo do PROVEDOR (ver alertaSaldo)
        404 => 'nao_encontrado',
        408 => 'retry',
        500 => 'retry',
        503 => 'indeterminado',      // "Consulta em Manutenção": origem fora, não acuse ninguém
    ];

    public function nome(): string
    {
        return 'directdata';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if (! $this->documentoPermitido($params)) {
            return new RespostaProvider(
                'nao_aplicavel', 0, [],
                'Modo teste Direct Data: documento fora da allowlist — não consultado (sem cobrança).'
            );
        }

        $token = (string) config('consultas.providers.directdata.token');
        if ($token === '') {
            return new RespostaProvider(
                'fatal', 0, [], 'Direct Data sem token configurado.'
            );
        }

        $base = rtrim((string) config('consultas.providers.directdata.base_url'), '/');
        $timeout = max(15, min(
            (int) config('consultas.providers.directdata.timeout_por_slug.'.$slug,
                (int) config('consultas.providers.directdata.timeout', 60)),
            580,
        ));

        try {
            // O token entra aqui e em nenhum log. `Http::get` monta a query.
            $resp = Http::timeout($timeout)->get("{$base}/api/{$slug}", $params + ['TOKEN' => $token]);
        } catch (\Throwable $e) {
            Log::warning('DirectData transporte', ['slug' => $slug, 'erro' => $e->getMessage()]);

            return new RespostaProvider('retry', 0, [], 'Falha de transporte: '.$e->getMessage());
        }

        $http = $resp->status();
        $body = is_array($resp->json()) ? $resp->json() : [];
        $status = self::STATUS_POR_HTTP[$http] ?? 'fatal';
        $meta = is_array($body['metaDados'] ?? null) ? $body['metaDados'] : [];

        // 🔴 Saldo do provedor derruba TODAS as fontes de uma vez. O breaker é por fonte e não
        // enxerga isso; sem este alerta, o sintoma chega como "várias fontes quebraram" e o
        // diagnóstico começa do lugar errado.
        if ($http === 403) {
            Log::critical('DirectData SEM SALDO — todas as fontes do provedor estão fora', [
                'slug' => $slug,
                'mensagem' => $meta['mensagem'] ?? null,
            ]);
        }

        Log::info('DirectData consulta', [
            'slug' => $slug,
            // Nunca a URL: o token viaja nela.
            'http' => $http,
            'status' => $status,
            'consulta_uid' => $meta['consultaUid'] ?? null,
            'resultado_id' => $meta['resultadoId'] ?? null,
            'tempo_ms' => $meta['tempoExecucaoMs'] ?? null,
            'documento_final' => $this->finalDoDocumento($params),
            'mensagem' => $http === 200 ? null : ($meta['mensagem'] ?? null),
        ]);

        return new RespostaProvider(
            $status,
            $http,
            $body,
            $this->mensagemDe($meta, $http),
            $this->billableDe($http),
            null, // o envelope não informa preço; o do catálogo é de tabela, não do que rodou
        );
    }

    /**
     * ⚠️ Suposição declarada, não contrato. O envelope da Direct Data não traz campo de cobrança,
     * então só o `200` é assumido faturado. **É a pergunta que o primeiro smoke pago tem de
     * responder** — se o `404` (nada consta) cobrar, a economia da busca de bens muda, porque alvo
     * sem patrimônio passa a custar igual a alvo com patrimônio.
     *
     * Conservador para o lado certo: assumir "não faturado" onde não se sabe faz a camada de saúde
     * tratar a falha como origem caída (e não cobrar o cliente), que é o erro barato.
     */
    private function billableDe(int $http): ?bool
    {
        return $http === 200 ? true : null;
    }

    private function mensagemDe(array $meta, int $http): ?string
    {
        $mensagem = trim((string) ($meta['mensagem'] ?? ''));
        if ($mensagem !== '') {
            return $mensagem;
        }

        return $http === 200 ? null : 'Direct Data respondeu HTTP '.$http.'.';
    }

    /** CPF/CNPJ é dado pessoal: o log operacional guarda só o final, suficiente para correlação. */
    private function finalDoDocumento(array $params): ?string
    {
        foreach (['CPF', 'CNPJ', 'PLACA'] as $chave) {
            $valor = preg_replace('/\W/', '', (string) ($params[$chave] ?? ''));
            if ($valor !== null && $valor !== '') {
                return substr($valor, -4);
            }
        }

        return null;
    }

    /** Mesma proteção de saldo da InfoSimples: allowlist vazia libera. */
    private function documentoPermitido(array $params): bool
    {
        foreach ([['CPF', 'directdata_teste_cpfs'], ['CNPJ', 'directdata_teste_cnpjs']] as [$param, $chave]) {
            if (! array_key_exists($param, $params)) {
                continue;
            }

            $allowlist = (array) config('consultas.'.$chave, []);
            if ($allowlist === []) {
                return true;
            }

            $documento = Documento::normalizar((string) $params[$param]);

            return in_array($documento, $allowlist, true);
        }

        return true;
    }
}
