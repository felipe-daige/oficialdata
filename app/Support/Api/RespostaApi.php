<?php

namespace App\Support\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * O envelope da API pública — §2 de docs/plataforma/api/padrao-de-implementacao.md.
 *
 * Compatível campo a campo com a InfoSimples, e não por admiração: 83 das 93 fontes já são
 * deles e o motor já implementa este envelope ({@see \App\Services\Consultas\Providers\InfoSimplesProvider}).
 * Cliente que integra lá troca base URL e token, e nada mais.
 *
 * A Fase 1 usa a parte de transporte (401/403/429) e a resposta sem cobrança. Cobrança,
 * `site_receipts` de consulta real e códigos 6xx entram nas fases seguintes — este arquivo já
 * nasce com os campos porque envelope que cresce depois é cliente que quebra depois.
 *
 * 🔴 Nada dentro de `data` pode reusar nome do envelope (`code`, `header`, `errors`). O campo
 * `estado` de uma fonte já colidiu com o `estado` do transporte e fez toda impressão
 * bem-sucedida chegar marcada como falha — playbook §3.1.
 */
class RespostaApi
{
    /** Onde o id da requisição vive dentro do `Request`, para uma chamada ter UM id só. */
    public const ATRIBUTO_REQUEST_ID = 'api_request_id';

    /**
     * Id desta requisição. Estável dentro do request: é o número que o cliente cita no chamado
     * e que casa com a linha do log (Fase 7). Gerar um novo a cada chamada faria a resposta e o
     * log discordarem — que é o mesmo que não ter id.
     */
    public static function requestId(?Request $request = null): string
    {
        $request ??= request();

        $id = $request?->attributes->get(self::ATRIBUTO_REQUEST_ID);
        if (is_string($id) && $id !== '') {
            return $id;
        }

        $id = (string) Str::uuid();
        $request?->attributes->set(self::ATRIBUTO_REQUEST_ID, $id);

        return $id;
    }

    /**
     * Monta o envelope. `data` é SEMPRE lista, mesmo com um item — cliente que fez parser de
     * objeto quebra no dia do segundo item.
     *
     * @param  list<array<string, mixed>>  $data
     * @param  list<string>  $errors
     * @param  list<string>  $siteReceipts
     * @return array<string, mixed>
     */
    public static function envelope(
        int $code,
        string $codeMessage,
        array $data = [],
        array $errors = [],
        bool $billable = false,
        float $price = 0.0,
        array $siteReceipts = [],
        ?Request $request = null,
    ): array {
        $data = array_values($data);

        return [
            'code' => $code,
            'code_message' => \App\Support\MensagemPublica::neutralizar($codeMessage),
            'header' => [
                // Invariante 4: toda resposta declara se foi faturada — inclusive a que falhou.
                // `false` estrito, nunca `null`: a camada de saúde lê `null` como NÃO faturado, e
                // um `null` por descuido viraria cobrança invisível.
                'billable' => $billable,
                // O que foi DEBITADO, não o de tabela. Sem cobrança é 0.0 — e isso é diferente do
                // "R$ 0,00 = preço desconhecido" da Fase 3, que fala do preço de uma FONTE.
                'price' => $price,
                // Invariante 6: a versão viaja na resposta, sempre. O caminho roteia; o header
                // audita.
                'api_version' => (string) config('api.versao', 'v1'),
                // Fase 7: é o que o cliente cita no chamado.
                'request_id' => self::requestId($request),
            ],
            'data_count' => count($data),
            'data' => $data,
            'site_receipts' => array_values($siteReceipts),
            'errors' => array_values(array_map(\App\Support\MensagemPublica::neutralizar(...), $errors)),
        ];
    }

    /**
     * Erro de TRANSPORTE: 401, 403, 404 de rota, 422 de payload malformado, 429.
     *
     * 🔴 `code` espelha o status HTTP em vez de inventar um 6xx. A invariante 2 reserva o 6xx
     * para RESULTADO da consulta ("nada consta", "origem fora do ar"), e o catálogo de códigos
     * é único: um `code` novo por endpoint é cliente com `switch` incompleto. Espelhar o status
     * mantém o `switch` do cliente completo sem poluir o catálogo de negócio.
     *
     * @param  list<string>  $errors
     */
    public static function erroTransporte(
        int $status,
        string $mensagem,
        array $errors = [],
        ?Request $request = null,
        array $cabecalhos = [],
    ): JsonResponse {
        return self::json(
            $status,
            self::envelope(
                code: $status,
                codeMessage: $mensagem,
                errors: $errors === [] ? [$mensagem] : $errors,
                billable: false,
                request: $request,
            ),
            $request,
            $cabecalhos,
        );
    }

    /**
     * Resposta bem-sucedida que não cobra (introspecção, orçamento). `code` 200 é o `sucesso`
     * do catálogo.
     *
     * @param  list<array<string, mixed>>  $data
     */
    public static function sucessoSemCobranca(array $data, ?Request $request = null): JsonResponse
    {
        return self::json(
            200,
            self::envelope(
                code: 200,
                codeMessage: 'OK',
                data: $data,
                billable: false,
                request: $request,
            ),
            $request,
        );
    }

    /**
     * RESULTADO da consulta que não é sucesso: 6xx do catálogo, em HTTP **200**.
     *
     * 🔴 Invariante 2: o status HTTP fala de transporte, e o desfecho do negócio vive em `code`.
     * Devolver `404` para "nada consta" faria o cliente confundir rota errada com resposta da
     * origem — e o `switch` dele trataria as duas do mesmo jeito.
     *
     * `billable` continua obrigatório: falha que NÃO cobrou precisa dizer isso com todas as
     * letras, senão a conciliação do cliente conta consulta que não saiu.
     *
     * @param  list<string>  $errors
     */
    public static function resultado6xx(
        int $code,
        string $mensagem,
        array $errors = [],
        ?Request $request = null,
        bool $billable = false,
        float $price = 0.0,
    ): JsonResponse {
        return self::json(
            200,
            self::envelope(
                code: $code,
                codeMessage: $mensagem,
                errors: $errors === [] ? [$mensagem] : $errors,
                billable: $billable,
                price: $price,
                request: $request,
            ),
            $request,
        );
    }

    /** @param  array<string, mixed>  $envelope */
    public static function json(int $status, array $envelope, ?Request $request = null, array $cabecalhos = []): JsonResponse
    {
        // `Request-Id` no cabeçalho HTTP além do corpo: é onde o cliente acha o id quando o
        // corpo não pôde ser lido (timeout, proxy, curl -I). É o que a Stripe faz.
        $cabecalhos['Request-Id'] = $envelope['header']['request_id'] ?? self::requestId($request);

        // 🔴 `JSON_PRESERVE_ZERO_FRACTION`: sem ele o PHP serializa `0.0` como `0`, e o mesmo
        // campo `header.price` chega ora inteiro ora decimal. Cliente de linguagem tipada
        // (Kotlin, Swift, Go com struct) quebra ao decodificar a resposta grátis depois de
        // ter modelado a paga — e o campo em que isso acontece é justamente o do dinheiro.
        return response()->json(
            $envelope,
            $status,
            $cabecalhos,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
        );
    }
}
