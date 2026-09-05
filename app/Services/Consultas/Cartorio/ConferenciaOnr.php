<?php

namespace App\Services\Consultas\Cartorio;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Confere no ONR, pelo código do validador, se a certidão que entregamos existe e está assinada —
 * e colhe o que a origem publica sobre ela.
 *
 * ```
 * GET https://assinador-web.onr.org.br/api/document-keys/public/{CODIGO}   → 200 JSON
 * ```
 *
 * Público, sem login, sem custo (medido 2026-08-13 com o código do pedido #8). É a mesma chamada
 * que o validador do ONR faz por trás quando alguém abre o link impresso na certidão.
 *
 * Por que existe:
 *
 * 1. **Tira a suposição do meio.** Antes, "a certidão é autêntica" era inferência nossa: achamos um
 *    código no texto do PDF e assumimos. Agora a ORIGEM confirma (`found` + `hasDocument` + a
 *    validação da assinatura). Se o cartório mudar o layout do PDF e o código deixar de ser
 *    extraído, isso deixa de passar silencioso.
 * 2. **Traz a VALIDADE**, que era a maior lacuna funcional do produto: `metadata.validade` diz até
 *    quando o documento vale (30 dias no pedido #8 — emissão 13/08, validade 12/09). O corpo da
 *    certidão é imagem escaneada e essa data parecia depender de OCR. Não depende.
 * 3. **Traz a emissão** (`signingTime`, a hora da assinatura digital) e o **cartório + CNS**.
 *
 * ⚠️ **Não é API contratada.** É a rota interna do validador do ONR: pode mudar sem aviso. Por isso
 * a regra de uso é assimétrica e está no tipo de retorno — `null` significa **"não conferido"**
 * (rede, timeout, formato novo), nunca "documento inválido", e NADA aqui pode segurar a entrega de
 * um documento que já custou emolumento não estornável.
 */
class ConferenciaOnr
{
    private const URL = 'https://assinador-web.onr.org.br/api/document-keys/public/';

    /**
     * Conferência do código, ou `null` quando não foi possível conferir.
     *
     * `confirmado = false` é resposta AFIRMATIVA do ONR de que não conhece o código — coisa bem
     * diferente de não ter conseguido perguntar.
     *
     * @return array{confirmado: bool, emitida_em: ?string, valida_ate: ?string, cartorio: ?string, cns: ?string, erros: int, avisos: int}|null
     */
    public function conferir(string $codigo): ?array
    {
        $codigo = strtoupper(trim($codigo));

        if ($codigo === '') {
            return null;
        }

        // O documento assinado é imutável: uma vez conferido, a resposta não muda. Cache longo para
        // não bater na origem a cada abertura de card — o `availableUntil` medido é de 1 ano.
        $chave = 'onr:conferencia:'.$codigo;
        $cacheada = Cache::get($chave);

        if (is_array($cacheada)) {
            return $cacheada;
        }

        try {
            $resposta = Http::timeout(10)->acceptJson()->get(self::URL.urlencode($codigo));
        } catch (\Throwable $e) {
            Log::warning('ConferenciaOnr: falha ao conferir código', ['codigo' => $codigo, 'erro' => $e->getMessage()]);

            return null;
        }

        if (! $resposta->successful()) {
            Log::warning('ConferenciaOnr: origem respondeu fora do 2xx', [
                'codigo' => $codigo, 'status' => $resposta->status(),
            ]);

            return null;
        }

        $conferencia = $this->interpretar((array) $resposta->json());

        if ($conferencia === null) {
            return null;
        }

        Cache::put($chave, $conferencia, now()->addDays(7));

        return $conferencia;
    }

    /**
     * @param  array<string,mixed>  $corpo
     * @return array{confirmado: bool, emitida_em: ?string, valida_ate: ?string, cartorio: ?string, cns: ?string, erros: int, avisos: int}|null
     */
    private function interpretar(array $corpo): ?array
    {
        // Sem `found` a resposta não é a que conhecemos — formato novo é "não conferido", não
        // "documento inválido".
        if (! array_key_exists('found', $corpo)) {
            Log::warning('ConferenciaOnr: resposta sem o campo `found` — formato pode ter mudado');

            return null;
        }

        $documento = (array) ($corpo['document'] ?? []);

        // 🔴 A resposta traz `signers` em DOIS lugares e eles não são iguais (medido 2026-08-13):
        // o do topo tem `signingTime` e `validationResults`; o de dentro de `document` tem só
        // `certificate` e `date`. Ler o de dentro devolvia emissão nula E — pior — contava zero
        // erro de assinatura por ausência do campo, confirmando o documento por engano.
        $assinante = (array) (($corpo['signers'] ?? [])[0] ?? ($documento['signers'] ?? [])[0] ?? []);
        $validacao = (array) ($assinante['validationResults'] ?? []);
        $metadados = (array) ($documento['metadata'] ?? []);

        $erros = count((array) ($validacao['errors'] ?? []));

        return [
            // Confirmado = o ONR conhece o código, tem o documento e a assinatura não acusou erro.
            'confirmado' => (bool) $corpo['found']
                && (bool) ($corpo['hasDocument'] ?? false)
                && $erros === 0,
            'emitida_em' => $this->texto($assinante['signingTime'] ?? null),
            // `metadata.validade` vem como lista (o ONR permite múltiplos valores por chave).
            'valida_ate' => $this->texto(((array) ($metadados['validade'] ?? []))[0] ?? null),
            'cartorio' => $this->texto(((array) ($metadados['cartorio'] ?? []))[0] ?? null),
            'cns' => $this->texto(((array) ($metadados['cns'] ?? []))[0] ?? null),
            'erros' => $erros,
            'avisos' => count((array) ($validacao['warnings'] ?? [])),
        ];
    }

    private function texto(mixed $valor): ?string
    {
        $texto = trim((string) (is_scalar($valor) ? $valor : ''));

        return $texto === '' ? null : $texto;
    }
}
