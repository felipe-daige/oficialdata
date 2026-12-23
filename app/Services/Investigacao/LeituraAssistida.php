<?php

namespace App\Services\Investigacao;

use App\Services\Assistente\ConversaAssistente;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * A leitura com IA do Dossiê do Caso: síntese, hipóteses de trabalho e próximos passos.
 *
 * 🔴 **NUNCA é fonte.** Ela lê só os fatos que o dossiê imprime ({@see DossieCaso::montar()},
 * chave `fatos`), cada um com a referência da folha ou do comprovante, e nunca o banco nem uma
 * origem. Três travas:
 *
 * 1. **Número que não está nos fatos derruba a FRASE**, nunca o dossiê ({@see self::estranhos()}).
 *    A mesma conferência vale para o texto que o usuário edita na revisão.
 * 2. **Toda hipótese diz o que não afirma**: o esquema de saída torna o campo obrigatório.
 * 3. **Falhar não é fatal.** Sem chave, com erro de rede ou fora do esquema, o dossiê sai sem a
 *    folha 4 e com "Pedem Atenção" no lugar da síntese.
 *
 * A citação "(Pág. N)" nunca vem do modelo: ele devolve a referência, e o dossiê numera.
 */
final class LeituraAssistida
{
    public function configurado(): bool
    {
        return trim((string) config('services.gemini.key', '')) !== '';
    }

    /**
     * @param  list<array{ref:string, texto:string}>  $fatos
     * @return array{sintese:list<array>, hipoteses:list<array>, passos:list<array>, conferidos:int, recusadas:int, modelo:string}|null
     */
    public function ler(array $fatos): ?array
    {
        if (! $this->configurado() || $fatos === []) {
            return null;
        }
        $conteudo = $this->chamar(json_encode($fatos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if ($conteudo === null) {
            return null;
        }
        $refs = array_column($fatos, 'ref');
        $recusadas = 0;
        $itens = function (string $campo, array $partes, int $teto) use ($conteudo, $fatos, $refs, &$recusadas) {
            $saida = [];
            foreach (array_filter((array) ($conteudo[$campo] ?? []), 'is_array') as $item) {
                $limpo = array_map(fn ($p) => self::limpar((string) ($item[$p] ?? '')), array_combine($partes, $partes));
                if (in_array('', $limpo, true)) {
                    continue;
                }
                if (self::estranhos(implode(' ', $limpo), $fatos) !== []) {
                    $recusadas++;

                    continue;
                }
                $saida[] = $limpo + ['refs' => array_values(array_intersect(array_filter((array) ($item['refs'] ?? []), 'is_string'), $refs))];
            }

            return array_slice($saida, 0, $teto);
        };
        $leitura = [
            'sintese' => $itens('sintese', ['texto'], 4),
            'hipoteses' => $itens('hipoteses', ['hipotese', 'base', 'nao_afirma'], 3),
            'passos' => $itens('passos', ['passo', 'motivo'], 4),
        ];
        if ($leitura['sintese'] === [] && $leitura['hipoteses'] === [] && $leitura['passos'] === []) {
            return null;
        }

        return $leitura + ['conferidos' => self::contar($leitura['sintese']), 'recusadas' => $recusadas, 'modelo' => (string) config('services.gemini.model')];
    }

    /**
     * Os números do texto que não existem nos fatos. Data, identificador (com barra ou traço),
     * valor e placa são comparados cada um no seu formato, então "R$ 90.000,00" bate com
     * "90000" e "0001234-56.2024" não bate com "1234".
     *
     * @param  list<array{texto:string}>  $fatos
     * @return list<string>
     */
    public static function estranhos(string $texto, array $fatos): array
    {
        $conhecidos = array_flip(self::numeros(implode("\n", array_column($fatos, 'texto')), fatos: true));
        $estranhos = [];
        foreach (self::numeros($texto) as $trecho => $numero) {
            if (! isset($conhecidos[$numero])) {
                $estranhos[] = (string) $trecho;
            }
        }

        return $estranhos;
    }

    /** Quantos números a síntese cita: é o que a folha 1 declara ter conferido. */
    public static function contar(array $sintese): int
    {
        return count(self::numeros(implode(' ', array_column($sintese, 'texto'))));
    }

    /** Texto do modelo sem citação própria, sem travessão e sem espaço repetido. */
    public static function limpar(string $texto): string
    {
        $texto = preg_replace('/\s*\((?:p[áa]g(?:ina)?s?\.?|p\.)\s*[^)]*\)/iu', '', $texto) ?? $texto;

        return trim(preg_replace('/\s+/u', ' ', ConversaAssistente::semTravessao($texto)) ?? $texto);
    }

    /**
     * Cada número do texto, na forma em que é comparado. Nos fatos, a data também vale pelo ano
     * e o identificador também vale por cada bloco de 4 ou mais dígitos ("o processo de 2024").
     *
     * @return array<string,string> trecho como escrito => forma canônica
     */
    private static function numeros(string $texto, bool $fatos = false): array
    {
        $saida = [];
        preg_match_all('/(?<![A-Za-z0-9])(?:[A-Za-z]+\d[A-Za-z0-9]*|\d+[A-Za-z][A-Za-z0-9]*|\d+(?:[.\/\-]\d+)*(?:,\d+)?)(?![A-Za-z0-9])/', $texto, $achados);
        foreach ($achados[0] as $bruto) {
            if (preg_match('/[A-Za-z]/', $bruto)) {
                $saida[$bruto] = 'a'.strtoupper($bruto);
            } elseif (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $bruto, $d)) {
                $saida[$bruto] = 'd'.$d[3].$d[2].$d[1];
                if ($fatos) {
                    $saida[$bruto.'#ano'] = 'n'.$d[3].'.00';
                }
            } elseif (preg_match('#[/\-]#', $bruto)) {
                $saida[$bruto] = 'i'.ltrim((string) preg_replace('/\D/', '', $bruto), '0');
                foreach ($fatos ? (preg_split('/\D+/', $bruto) ?: []) : [] as $i => $parte) {
                    if (strlen(ltrim($parte, '0')) >= 4) {
                        $saida[$bruto.'#'.$i] = 'n'.number_format((float) $parte, 2, '.', '');
                    }
                }
            } else {
                $saida[$bruto] = 'n'.number_format((float) str_replace(',', '.', str_replace('.', '', $bruto)), 2, '.', '');
            }
        }

        return $saida;
    }

    private function chamar(string $fatos): ?array
    {
        $modelo = (string) config('services.gemini.model');
        try {
            // Duas tentativas de até 180 s: o job tem 540 s e ainda monta o caso antes.
            $resposta = Http::timeout((int) config('services.gemini.timeout', 180))
                ->retry(min(2, max(1, (int) config('services.gemini.tentativas', 2))), 4000, throw: false)
                ->withHeaders(['x-goog-api-key' => (string) config('services.gemini.key')])
                ->post(rtrim((string) config('services.gemini.base_url'), '/')."/models/{$modelo}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => self::INSTRUCAO]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => "FATOS DO DOSSIÊ (JSON):\n\n".$fatos]]]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseSchema' => self::ESQUEMA,
                        'thinkingConfig' => ['thinkingLevel' => (string) config('services.gemini.thinking', 'low')],
                        'temperature' => 0.2,
                    ],
                ]);
            if ($resposta->failed()) {
                Log::warning('Gemini recusou a leitura do dossiê', ['status' => $resposta->status(), 'corpo' => mb_substr($resposta->body(), 0, 400)]);

                return null;
            }
            $conteudo = json_decode((string) data_get($resposta->json(), 'candidates.0.content.parts.0.text', ''), true);

            return is_array($conteudo) ? $conteudo : null;
        } catch (\Throwable $e) {
            Log::warning('Gemini indisponível para a leitura do dossiê', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    private const INSTRUCAO = <<<'TXT'
    Você redige a leitura de um Dossiê do Caso, de cobrança, localização ou análise de risco. O
    leitor é advogado ou analista e o documento pode ir a um processo. Você recebe a lista de
    FATOS que o dossiê imprime; cada fato tem uma "ref". Escreva em português do Brasil, frases
    curtas, sem adjetivo de venda e sem travessão.

    REGRAS QUE NÃO SE QUEBRAM:
    1. Só existe o que está nos fatos. Não complete, não deduza, não invente nome, valor, data,
       matrícula, processo nem documento.
    2. Nunca escreva um número que não esteja escrito nos fatos. A frase com número estranho é
       apagada automaticamente.
    3. Indício não é registro oficial: "consta", "a base aponta", nunca "é dono de" para indício.
    4. "Não procuramos" não é "não achamos": falta de consulta é lacuna, nunca resultado negativo.
    5. Hipótese é hipótese: nada nos fatos prova intenção. Toda hipótese diz o que ela não afirma.
    6. Não escreva número de página. Indique em "refs" as refs dos fatos em que a frase se apoia.

    O QUE DEVOLVER:
    - sintese: de 2 a 4 frases sobre o caso, o mais grave primeiro, cada uma com suas refs.
    - hipoteses: de 0 a 3, com a hipótese, a base (os fatos), o que não afirma e as refs.
    - passos: de 2 a 4 passos concretos para confirmar ou descartar, cada um com o motivo.
    TXT;

    private const ESQUEMA = [
        'type' => 'OBJECT',
        'properties' => [
            'sintese' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'texto' => ['type' => 'STRING'], 'refs' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            ], 'required' => ['texto', 'refs']]],
            'hipoteses' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'hipotese' => ['type' => 'STRING'], 'base' => ['type' => 'STRING'], 'nao_afirma' => ['type' => 'STRING'],
                'refs' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            ], 'required' => ['hipotese', 'base', 'nao_afirma', 'refs']]],
            'passos' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'passo' => ['type' => 'STRING'], 'motivo' => ['type' => 'STRING'],
            ], 'required' => ['passo', 'motivo']]],
        ],
        'required' => ['sintese', 'hipoteses', 'passos'],
    ];
}
