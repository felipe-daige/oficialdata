<?php

namespace App\Services\Investigacao;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * A leitura assistida do dossiê: sumário executivo, leitura da rede, próximos passos e hipóteses.
 *
 * 🔴 **NUNCA é fonte.** O dossiê vende auditabilidade — cada fato com origem, data, confiança e
 * custo. Um modelo escrevendo conclusão dentro das fichas destruiria exatamente isso. Por isso:
 *
 * 1. **Escreve sobre o payload já montado** (`DossieExport::montar()`), nunca sobre o banco e
 *    nunca chamando fonte. O orçamento zero de chamada paga vale para a IA também.
 * 2. **Bloco próprio e carimbado**, fora das fichas e fora da folha de proveniência.
 * 3. 🔴 **Nenhum número que não esteja no payload.** Não é confiança no modelo: `conferirNumeros()`
 *    varre a saída e derruba o campo que citar documento, matrícula, processo ou valor que não
 *    exista nos fatos enviados. Redigir é do modelo; calcular e afirmar é do acervo.
 * 4. **Máscara não se completa** — cai na mesma trava do item 3, porque o CPF cheio não está no
 *    payload.
 * 5. **Toda hipótese termina no que ela não afirma** — o esquema de saída torna o campo
 *    obrigatório, então hipótese sem ressalva nem chega a ser gerada.
 * 6. **Falhar é silencioso e não fatal.** Sem chave, com erro de rede ou com resposta fora do
 *    esquema, o dossiê sai INTEIRO, só sem o bloco de leitura. O relatório nunca depende do modelo
 *    para existir.
 *
 * Contrato completo em `docs/produtos/investigacao/relatorio-investigativo-plano.md` §5.
 */
final class LeituraAssistida
{
    /**
     * Só dígito longo interessa à conferência: documento, matrícula, processo, CEP, valor.
     *
     * Abaixo disso o número é ordinal de prosa ("as 3 empresas", "2 processos") — contá-lo como
     * citação faria a trava derrubar texto correto e ela deixaria de ser levada a sério.
     */
    private const DIGITOS_MINIMOS = 4;

    public function configurado(): bool
    {
        return trim((string) config('services.gemini.key', '')) !== '';
    }

    /**
     * @param  array<string,mixed>  $dados  payload de `DossieExport::montar()`
     * @return array<string,mixed>|null
     */
    public function paraDossie(array $dados): ?array
    {
        if (! $this->configurado()) {
            return null;
        }

        $fatos = $this->fatos($dados);
        $json = json_encode($fatos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        if ($json === false) {
            return null;
        }

        $inicio = microtime(true);
        $resposta = $this->chamar($this->instrucao(), $json);

        if ($resposta === null) {
            return null;
        }

        [$leitura, $recusados] = $this->conferirNumeros($resposta['conteudo'], $json);

        if ($leitura === []) {
            return null;
        }

        return $leitura + [
            'modelo' => $resposta['modelo'],
            'gerado_em' => now()->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'segundos' => round(microtime(true) - $inicio, 1),
            'tokens' => $resposta['tokens'],
            // Aparece no rodapé do bloco. Trava que dispara em silêncio é trava que ninguém audita.
            'recusados' => $recusados,
        ];
    }

    /**
     * O recorte do dossiê que o modelo lê.
     *
     * ⚠️ Sem imagem: `grafo_imagem`, `grafo_mapa`, `ramo` e as fotos de endereço são PNG em base64
     * e sozinhos multiplicariam a conta de tokens por dezenas, sem acrescentar um fato — o que a
     * figura diz já está escrito na legenda das arestas.
     *
     * @param  array<string,mixed>  $dados
     * @return array<string,mixed>
     */
    private function fatos(array $dados): array
    {
        $investigacao = $dados['investigacao'] ?? null;

        return [
            'caso' => [
                'nome' => $investigacao?->nome,
                'alvo_raiz' => $investigacao?->alvo_nome,
                'documento_raiz' => $investigacao?->alvo_documento,
                'finalidade_declarada' => $investigacao?->finalidade_lgpd,
                'emitido_em' => $dados['emitidoEm'] ?? null,
                'totais' => $dados['totais'] ?? [],
            ],
            // A legenda agrupada é a rede em texto: origem, vínculo, confiança, fonte e os itens.
            'rede' => $dados['arestas'] ?? [],
            'fichas' => array_map(fn (array $ficha) => $this->ficha($ficha), $dados['fichas'] ?? []),
        ];
    }

    /**
     * @param  array<string,mixed>  $ficha
     * @return array<string,mixed>
     */
    private function ficha(array $ficha): array
    {
        $lista = fn ($valor) => is_object($valor) && method_exists($valor, 'all') ? $valor->all() : (array) $valor;

        return [
            'documento' => $ficha['documento_formatado'] ?? $ficha['documento'] ?? null,
            'nome' => $ficha['rotulo'] ?? null,
            'raiz' => (bool) ($ficha['raiz'] ?? false),
            'peso' => $ficha['peso'] ?? null,
            'identidade' => $ficha['identidade'] ?? null,
            'ficha_cadastral' => $ficha['ficha_cadastral'] ?? null,
            'totais' => $ficha['totais'] ?? [],
            'gasto' => $ficha['gasto'] ?? null,
            'bens' => $lista($ficha['bens'] ?? []),
            'processos' => $lista($ficha['processos'] ?? []),
            'movimentacoes' => $ficha['movimentacoes'] ?? [],
            'certidoes' => $lista($ficha['certidoes'] ?? []),
            'certidoes_pendentes' => $lista($ficha['certidoes_pendentes'] ?? []),
            'consultas' => $lista($ficha['consultas'] ?? []),
            'correlacoes' => $lista($ficha['correlacoes'] ?? []),
            'sinais' => $ficha['sinais'] ?? null,
            'cobertura' => $ficha['cobertura'] ?? null,
        ];
    }

    private function instrucao(): string
    {
        return <<<'TXT'
        Você redige a leitura assistida de um dossiê de investigação patrimonial brasileiro. O
        leitor é investigador criminal, advogado em investigação defensiva ou perito, e o documento
        pode ser anexado a uma petição.

        Você recebe, em JSON, TODOS os fatos que o dossiê reuniu. Escreva em português do Brasil,
        em prosa direta, sem adjetivo de venda e sem repetir o óbvio.

        REGRAS QUE NÃO SE QUEBRAM:

        1. Só existe o que está no JSON. Não complete, não deduza dado de cadastro, não invente
           nome, valor, data, endereço, matrícula, número de processo nem documento.
        2. Nunca cite um número (documento, matrícula, processo, valor, CEP) que não esteja escrito
           no JSON. Uma conferência automática derruba o texto inteiro que citar número estranho.
        3. CPF de sócio vem mascarado da origem. Ele permanece mascarado — não tente completá-lo e
           não afirme identidade a partir de máscara e nome: isso é repetição de padrão, não
           identificação.
        4. Distinga SEMPRE indício de registro oficial, usando a confiança que cada fato carrega.
           "Consta", "há apontamento de", "a fonte publica" — nunca "é dono de" para um indício.
        5. "Não procuramos" não é "não achamos". Ausência de fonte consultada é lacuna de
           cobertura, jamais resultado negativo.
        6. Toda hipótese termina no que ela NÃO afirma. Padrão de blindagem patrimonial, saída de
           sociedade às vésperas de execução e endereço compartilhado são hipóteses de trabalho,
           nunca conclusões — e nada no JSON prova intenção.

        O QUE ESCREVER:

        - sumario: um parágrafo único (6 a 12 linhas) dizendo o que o levantamento encontrou, na
          ordem que interessa a quem vai executar: quem é o alvo, o que há de patrimônio e com que
          confiança, o que há de processo e restrição, e onde está o peso do caso.
        - rede: um parágrafo (5 a 10 linhas) explicando a FORMA da rede — quem liga a quem, por
          onde ela cresce, que ramo concentra bem, quem aparece em mais de um lugar. É a leitura
          que a figura não dá.
        - diligencia: de 3 a 6 passos concretos do que fazer a seguir, cada um com o porquê. Baseie
          no que NÃO foi consultado e no que uma fonte já consultada deixou em aberto. Se o JSON
          trouxer preço, repita o preço; se não trouxer, não invente.
        - hipoteses: de 0 a 5. Cada uma com a hipótese, a base factual dela no JSON, e o que ela
          não afirma. Se os fatos não sustentarem nenhuma, devolva lista vazia — hipótese fraca
          num documento que vai a juízo custa mais caro que hipótese nenhuma.
        TXT;
    }

    /**
     * @return array{conteudo:array<string,mixed>,modelo:string,tokens:int}|null
     */
    private function chamar(string $instrucao, string $fatos): ?array
    {
        $modelo = (string) config('services.gemini.model', 'gemini-3.7-flash');
        $base = rtrim((string) config('services.gemini.base_url'), '/');

        try {
            $resposta = Http::timeout((int) config('services.gemini.timeout', 180))
                ->retry((int) config('services.gemini.tentativas', 3), 4000, throw: false)
                ->withHeaders(['x-goog-api-key' => (string) config('services.gemini.key')])
                ->post("{$base}/models/{$modelo}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $instrucao]]],
                    'contents' => [[
                        'role' => 'user',
                        'parts' => [['text' => "FATOS DO DOSSIÊ (JSON):\n\n".$fatos]],
                    ]],
                    'generationConfig' => [
                        // Esquema fechado: é ele que torna `nao_afirma` obrigatório em toda
                        // hipótese, em vez de pedir por favor no prompt.
                        'responseMimeType' => 'application/json',
                        'responseSchema' => $this->esquema(),
                        'thinkingConfig' => ['thinkingLevel' => (string) config('services.gemini.thinking', 'low')],
                        'temperature' => 0.2,
                    ],
                ]);

            if ($resposta->failed()) {
                Log::warning('Gemini recusou a leitura do dossiê', [
                    'status' => $resposta->status(),
                    'corpo' => mb_substr($resposta->body(), 0, 400),
                ]);

                return null;
            }

            $texto = (string) data_get($resposta->json(), 'candidates.0.content.parts.0.text', '');
            $conteudo = json_decode($texto, true);

            if (! is_array($conteudo)) {
                Log::warning('Gemini devolveu leitura fora do esquema', ['trecho' => mb_substr($texto, 0, 300)]);

                return null;
            }

            return [
                'conteudo' => $conteudo,
                'modelo' => $modelo,
                'tokens' => (int) data_get($resposta->json(), 'usageMetadata.totalTokenCount', 0),
            ];
        } catch (\Throwable $e) {
            Log::warning('Gemini indisponível para a leitura do dossiê', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    /** @return array<string,mixed> */
    private function esquema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'sumario' => ['type' => 'STRING'],
                'rede' => ['type' => 'STRING'],
                'diligencia' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'passo' => ['type' => 'STRING'],
                            'porque' => ['type' => 'STRING'],
                        ],
                        'required' => ['passo', 'porque'],
                    ],
                ],
                'hipoteses' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'hipotese' => ['type' => 'STRING'],
                            'base' => ['type' => 'STRING'],
                            'nao_afirma' => ['type' => 'STRING'],
                        ],
                        'required' => ['hipotese', 'base', 'nao_afirma'],
                    ],
                ],
            ],
            'required' => ['sumario', 'rede', 'diligencia', 'hipoteses'],
        ];
    }

    /**
     * 🔴 A trava do item 3: derruba o que citar número que não está nos fatos.
     *
     * Compara sequências de dígitos, normalizadas (sem ponto, traço ou barra) — é assim que o
     * mesmo CNPJ aparece formatado no texto e cru no JSON. Campo reprovado não vai ao papel, e o
     * bloco declara quantos caíram: uma trava que dispara em silêncio não é auditável.
     *
     * @param  array<string,mixed>  $conteudo
     * @return array{0:array<string,mixed>,1:list<string>}
     */
    private function conferirNumeros(array $conteudo, string $fatos): array
    {
        $doPayload = [];

        foreach ($this->numeros($fatos) as $numero) {
            $doPayload[$numero] = true;
        }

        $valores = $this->valores($fatos);

        $aprovado = static function (string $texto) use ($doPayload, $valores): bool {
            $reprovado = false;

            // 🔴 Dinheiro primeiro, e por VALOR. "R$ 90.000,00" quebrado por não-dígito vira
            // 90 · 000 · 00 — três pedaços curtos que passariam pela conferência de sequência sem
            // ninguém conferir o número. E capital social inventado é exatamente o tipo de número
            // que decide se vale a pena penhorar.
            $restante = preg_replace_callback(
                '/\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?|\d+,\d{1,2}/',
                function (array $achado) use ($valores, &$reprovado) {
                    $numero = (float) str_replace(',', '.', str_replace('.', '', $achado[0]));

                    if (! isset($valores[number_format($numero, 2, '.', '')])) {
                        $reprovado = true;
                    }

                    return ' ';
                },
                $texto,
            ) ?? $texto;

            if ($reprovado) {
                return false;
            }

            foreach (preg_split('/\D+/', $restante) ?: [] as $pedaco) {
                $pedaco = ltrim($pedaco, '0');

                if (strlen($pedaco) >= self::DIGITOS_MINIMOS && ! isset($doPayload[$pedaco])) {
                    return false;
                }
            }

            return true;
        };

        $leitura = [];
        $recusados = [];

        foreach (['sumario', 'rede'] as $campo) {
            $texto = trim((string) ($conteudo[$campo] ?? ''));

            if ($texto === '') {
                continue;
            }

            $aprovado($texto) ? $leitura[$campo] = $texto : $recusados[] = $campo;
        }

        foreach (['diligencia' => ['passo', 'porque'], 'hipoteses' => ['hipotese', 'base', 'nao_afirma']] as $campo => $partes) {
            foreach ((array) ($conteudo[$campo] ?? []) as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $junto = implode(' ', array_map(fn ($parte) => (string) ($item[$parte] ?? ''), $partes));

                if ($aprovado($junto)) {
                    $leitura[$campo][] = array_map(fn ($parte) => trim((string) ($item[$parte] ?? '')), array_combine($partes, $partes));
                } else {
                    $recusados[] = $campo;
                }
            }
        }

        return [$leitura, array_values(array_unique($recusados))];
    }

    /**
     * Todo VALOR numérico que existe nos fatos, normalizado com duas casas.
     *
     * Duas grafias do mesmo número precisam bater: o JSON traz `90000` ou `90000.0` e o texto
     * escreve `R$ 90.000,00`. Comparar sequência de dígitos reprovaria o texto certo; comparar
     * valor aprova a grafia e continua reprovando o número inventado.
     *
     * @return array<string,true>
     */
    private function valores(string $fatos): array
    {
        $valores = [];

        // Número cru do JSON (inclusive decimal) e número escrito em pt-BR, se o payload trouxer
        // string formatada — as duas formas convivem em `gasto`, `valor_acao` e `capital_social`.
        preg_match_all('/\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?|\d+,\d{1,2}|\d+(?:\.\d+)?/', $fatos, $achados);

        foreach ($achados[0] as $bruto) {
            $numero = str_contains($bruto, ',')
                ? (float) str_replace(',', '.', str_replace('.', '', $bruto))
                : (float) $bruto;

            $valores[number_format($numero, 2, '.', '')] = true;

            // `1.234` no JSON é mil e duzentos e trinta e quatro em pt-BR e é 1,234 em JSON. A
            // ambiguidade é do dado, não do modelo: aceitar as duas leituras evita reprovar texto
            // correto, e nenhuma delas abre espaço para número que não esteja no payload.
            if (str_contains($bruto, '.') && ! str_contains($bruto, ',')) {
                $valores[number_format((float) str_replace('.', '', $bruto), 2, '.', '')] = true;
            }
        }

        return $valores;
    }

    /**
     * Toda sequência de 4+ dígitos que existe nos fatos, normalizada.
     *
     * Inclui os pedaços de um número formatado: "27.758.963/0001-05" no JSON entra como o número
     * inteiro e como cada bloco dele, porque o texto pode citar a raiz do CNPJ sozinha.
     *
     * @return list<string>
     */
    private function numeros(string $fatos): array
    {
        $numeros = [];

        preg_match_all('/[0-9][0-9.\-\/, ]{2,}[0-9]|[0-9]+/', $fatos, $achados);

        foreach ($achados[0] as $bruto) {
            foreach ([preg_replace('/\D/', '', $bruto), ...preg_split('/\D+/', $bruto) ?: []] as $pedaco) {
                $pedaco = ltrim((string) $pedaco, '0');

                if (strlen($pedaco) >= self::DIGITOS_MINIMOS) {
                    $numeros[] = $pedaco;
                }
            }
        }

        return $numeros;
    }
}
