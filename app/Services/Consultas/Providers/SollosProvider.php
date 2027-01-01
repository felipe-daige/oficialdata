<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Fontes\Credito\SerasaFonte;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sollos Consultas — bureau de crédito, protesto nacional, cadastral licenciado e afins.
 *
 * Contrato: docs/provedores/sollos/README.md · catálogo: docs/provedores/sollos/catalogo.md ·
 * ledger: docs/provedores/sollos/smokes.md. O `slug` aqui é o **id numérico** da consulta
 * (`POST /consultas/executar/{id}`), e os `params` vão no corpo JSON com a grafia que
 * `GET /consultas` publica em `parametros` (`cpf`, `cnpj`, `cpfCnpj`...).
 *
 * O que foi MEDIDO (smoke de protestos, 2026-10-07) e virou código:
 *
 * 1. 🔴 **Decidir pelo `success`, nunca pelo `status`.** Erro do provedor volta HTTP 500 com
 *    `status: "completed"` e `success: false`. Ler `status` daria sucesso para uma falha.
 * 2. **Cobrança = `success: true`, inclusive nada consta.** Erro não é cobrado
 *    (`/consultas/faturamento` → `nao_cobradas.com_erro`). Daí o `billable`.
 * 3. **Execução híbrida:** responde na hora (medido 4–28 s) ou devolve `consultaId` para buscar em
 *    `GET /consultas/resultado/{id}`. O polling mora aqui, dentro do teto de tempo; se não fechar,
 *    sai `retry` com o `consultaId` no raw para reconciliar pelo log, sem pagar de novo.
 * 4. **Token fixo** (`sk_…`) no header `x-access-token` — nunca em URL nem em log.
 */
class SollosProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'sollos';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        // O endpoint aceita apenas IDs numéricos. Jobs ou comandos antigos podem chegar
        // diretamente ao provedor, sem passar pelo catálogo de fontes.
        if (! ctype_digit($slug) || in_array(ltrim($slug, '0'), ['39', '40'], true)) {
            return new RespostaProvider('fatal', 0, [], 'Consulta indisponível.', billable: false);
        }

        $token = (string) config('consultas.providers.sollos.token');
        if ($token === '') {
            return new RespostaProvider('fatal', 0, [], 'Consulta sem credencial configurada.', billable: false);
        }

        $base = rtrim((string) config('consultas.providers.sollos.base_url'), '/');
        $timeout = max(15, min((int) config('consultas.providers.sollos.timeout', 60), 300));
        $http = Http::timeout($timeout)->acceptJson()->withHeaders(['x-access-token' => $token]);

        $serasa = in_array($slug, [
            (string) config('consultas.providers.sollos.consultas.serasa_pf'),
            (string) config('consultas.providers.sollos.consultas.serasa_pj'),
        ], true);

        try {
            $resp = $http->post("{$base}/consultas/executar/{$slug}", $params);
        } catch (\Throwable $e) {
            Log::warning('Sollos transporte', ['consulta' => $slug, 'erro' => $serasa ? null : $e->getMessage()]);

            return new RespostaProvider('retry', 0, [], $serasa ? 'A Serasa não concluiu a consulta.' : 'Falha de transporte: '.$e->getMessage());
        }

        $codigo = $resp->status();
        $body = is_array($resp->json()) ? $resp->json() : [];

        // Assíncrona: a origem passou do tempo da requisição e devolveu um id para buscar depois.
        if (isset($body['consultaId']) && ! isset($body['resultados'])) {
            [$codigo, $body] = $this->aguardar($http, $base, (string) $body['consultaId'], $codigo, $body);
        }

        $sucesso = ($body['success'] ?? null) === true
            || ($codigo === 200 && ($body['success'] ?? null) === null && isset($body['resultados']));
        $status = $this->status($codigo, $sucesso, $body);

        if ($codigo === 403) {
            // Limite diário/mensal da consulta ou permissão: derruba a fonte inteira, não o alvo.
            Log::critical('Sollos recusou (403): limite ou permissão da conta', [
                'consulta' => $slug, 'mensagem' => $serasa ? null : ($body['message'] ?? null),
            ]);
        }

        Log::info('Sollos consulta', [
            'consulta' => $slug,
            'http' => $codigo,
            'status' => $status,
            'success' => $body['success'] ?? null,
            'query_execution' => $body['query_execution'] ?? null,
            'consulta_id' => $body['consultaId'] ?? null,
            'documento_final' => $serasa ? null : $this->finalDoDocumento($params),
        ]);

        return new RespostaProvider(
            $status,
            $codigo,
            $serasa ? SerasaFonte::minimizarResposta($body) : $body,
            $sucesso ? null : ($serasa ? 'A Serasa não concluiu a consulta.' : $this->mensagemDe($body, $codigo)),
            // Medido: `success` é cobrado (nada consta incluso); falha não. Assíncrona ainda
            // pendente fica `null` — não sabemos, e o motor trata como não faturada.
            $sucesso ? true : ($status === 'retry' && isset($body['consultaId']) ? null : false),
            $sucesso ? $this->preco($slug) : null,
        );
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function aguardar($http, string $base, string $consultaId, int $codigo, array $body): array
    {
        $tentativas = max(1, (int) config('consultas.providers.sollos.polling_tentativas', 15));
        $intervalo = max(1, (int) config('consultas.providers.sollos.polling_segundos', 2));

        for ($i = 0; $i < $tentativas; $i++) {
            sleep($intervalo);
            try {
                $resp = $http->get("{$base}/consultas/resultado/{$consultaId}");
            } catch (\Throwable) {
                continue;
            }
            if ($resp->status() !== 202) {
                $novo = is_array($resp->json()) ? $resp->json() : [];

                return [$resp->status(), $novo + ['consultaId' => $consultaId]];
            }
        }

        return [202, $body + ['consultaId' => $consultaId]];
    }

    private function status(int $codigo, bool $sucesso, array $body): string
    {
        if ($sucesso) {
            return 'sucesso';
        }

        return match (true) {
            $codigo === 202, $codigo === 504, $codigo >= 500 => 'retry',
            // 🔴 `400` tem dois significados opostos na mesma origem: erro do ALVO (cobra, porque
            // alguém respondeu recusando os dados) e consulta desligada/sem saldo na NOSSA conta
            // (estorna, porque nada foi perguntado sobre o alvo). Ver `falha_nossa_400`.
            $codigo === 400 => $this->falhaNossa($body) ? 'fatal' : 'erro_participante',
            default => 'fatal', // 401, 403, 404: credencial, limite ou consulta inexistente
        };
    }

    /**
     * O corpo deste `400` descreve a NOSSA conta (consulta desligada, sem saldo) em vez do alvo?
     *
     * Medido no lote #1110 (2026-11-11): id #39 devolveu `400` com "Esta consulta está desativada."
     * e o cliente pagou R$ 1,49 por uma chamada que nunca passou da porta da Sollos. As assinaturas
     * moram em `consultas.providers.sollos.falha_nossa_400` para que um recado novo seja coberto
     * sem deploy — mesma escolha de `consultas.falha_tecnica_612`, e mesma direção: allowlist de
     * falha nossa, nunca denylist de erro do alvo.
     *
     * @param  array<string, mixed>  $body
     */
    private function falhaNossa(array $body): bool
    {
        // `data_get` e o filtro de escalar porque o corpo é de FORA: `resultados` já veio string
        // em erro de transporte, e `message` pode vir como lista de validação.
        $partes = [];
        foreach ([data_get($body, 'resultados.error'), $body['message'] ?? null, $body['error'] ?? null] as $valor) {
            if (is_string($valor) || is_numeric($valor)) {
                $partes[] = (string) $valor;
            }
        }

        $texto = $this->semAcento(implode(' ', $partes));

        foreach ((array) config('consultas.providers.sollos.falha_nossa_400', []) as $assinatura) {
            if ($assinatura !== '' && str_contains($texto, $this->semAcento((string) $assinatura))) {
                return true;
            }
        }

        return false;
    }

    private function semAcento(string $texto): string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $texto);

        return mb_strtolower($ascii === false ? $texto : $ascii);
    }

    private function mensagemDe(array $body, int $codigo): string
    {
        $texto = trim((string) ($body['resultados']['error'] ?? $body['message'] ?? $body['error'] ?? ''));

        return $texto !== '' ? $texto : 'A origem respondeu HTTP '.$codigo.'.';
    }

    /** Preço de tabela da consulta na conta (`consultas.providers.sollos.precos`), em R$. */
    private function preco(string $slug): ?float
    {
        $preco = config('consultas.providers.sollos.precos.'.$slug);

        return is_numeric($preco) ? (float) $preco : null;
    }

    /** CPF/CNPJ é dado pessoal: o log guarda só o final. */
    private function finalDoDocumento(array $params): ?string
    {
        foreach (['cpf', 'cnpj', 'cpfCnpj'] as $chave) {
            $valor = preg_replace('/\D/', '', (string) ($params[$chave] ?? ''));
            if ($valor !== null && $valor !== '') {
                return substr($valor, -4);
            }
        }

        return null;
    }
}
