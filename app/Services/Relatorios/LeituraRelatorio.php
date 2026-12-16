<?php

namespace App\Services\Relatorios;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * A leitura escrita do relatório: dois ou três parágrafos que dizem, em português de gente, o que
 * os achados significam para quem vai fazer negócio com o alvo.
 *
 * 🔴 A IA só REDIGE. O semáforo é regra (§6) e chega pronto; os fatos chegam prontos. Três travas,
 * as mesmas do dossiê investigativo (`LeituraAssistida`, que não é tocada aqui):
 *
 * 1. escreve sobre o resumo já montado, nunca sobre o banco nem chamando fonte;
 * 2. texto que cite número longo (documento, processo, valor) que não esteja nos fatos é descartado;
 * 3. falhar é silencioso: sem chave, com erro ou fora do esquema, sai a leitura por REGRA, escrita
 *    aqui mesmo a partir dos gatilhos — o relatório nunca depende do modelo para existir.
 */
class LeituraRelatorio
{
    private array $medicao = [];

    private const DIGITOS_MINIMOS = 4;

    /**
     * @param  array<string, mixed>  $fatos  resumo montado por `MontarRelatorio::fatosParaLeitura()`
     * @param  ?string  $guardada  o texto do relatório já entregue, quando ele é montado de novo com a marca da imobiliária
     *                             (`RelatorioComMarca`): sai igual e sem chamar o modelo; vazio, sai a leitura por regra
     * @return array{texto: string, origem: string}
     */
    public function escrever(array $fatos, ?string $guardada = null): array
    {
        $this->medicao = ['solicitada' => false, 'tokens_entrada' => 0, 'tokens_saida' => 0, 'custo_reais' => 0.0];
        if ($guardada !== null) {
            return ['texto' => trim($guardada) !== '' ? $guardada : $this->porRegra($fatos), 'origem' => 'guardada', 'medicao' => $this->medicao + ['segundos' => 0.0]];
        }
        $inicioIa = hrtime(true);
        $porIa = $this->porIa($fatos);
        $this->medicao['segundos'] = $this->medicao['solicitada']
            ? (hrtime(true) - $inicioIa) / 1000000000 : 0.0;
        // R2: texto que chame o imóvel de "livre" cai — a regra escreve no lugar.
        if ($porIa !== null && ($fatos['tipo'] ?? null) === 'imovel' && preg_match('/\blivre/iu', $porIa)) {
            $porIa = null;
        }
        if ($porIa !== null) {
            return ['texto' => $porIa, 'origem' => 'ia', 'medicao' => $this->medicao];
        }

        return ['texto' => $this->porRegra($fatos), 'origem' => 'regra', 'medicao' => $this->medicao];
    }

    public function porRegra(array $fatos): string
    {
        $nome = (string) ($fatos['alvo']['nome'] ?? 'O alvo');
        if (($fatos['tipo'] ?? null) === 'bens') {
            return $nome.': '.($fatos['termometro']['rotulo'] ?? 'Inconclusivo').'. '
                .'O levantamento indica onde aprofundar a pesquisa patrimonial, sem garantir propriedade atual ou penhorabilidade. '
                .'Dados já vistos na base própria são indícios históricos. Só a certidão do cartório tem fé pública. '
                .'Ausência de registro se limita às bases consultadas e à data da consulta. Consulte as fontes não respondidas e não consultadas.';
        }
        if (($fatos['tipo'] ?? null) === 'inquilino') {
            return $this->porRegraInquilino($fatos, $nome);
        }
        if (($fatos['tipo'] ?? null) === 'imovel') {
            return $this->porRegraImovel($fatos);
        }
        $cor = (string) ($fatos['semaforo']['cor'] ?? '');
        $gatilhos = array_column((array) ($fatos['semaforo']['gatilhos'] ?? []), 'texto');
        $consultadas = (int) ($fatos['totais']['consultadas'] ?? 0);
        $semResposta = (int) ($fatos['totais']['nao_responderam'] ?? 0);

        $abertura = match ($cor) {
            'vermelho' => "{$nome} tem apontamentos graves nas bases oficiais consultadas.",
            'amarelo' => "{$nome} tem pontos que pedem atenção antes de fechar negócio.",
            default => "Não encontramos apontamentos sobre {$nome} nas bases oficiais consultadas.",
        };

        $partes = [$abertura];

        if ($gatilhos !== []) {
            $lista = array_slice($gatilhos, 0, 5);
            $partes[] = 'Os pontos que definiram a classificação: '.implode('; ', array_map(fn ($g) => mb_strtolower(mb_substr((string) $g, 0, 1)).mb_substr((string) $g, 1), $lista))
                .(count($gatilhos) > 5 ? '; entre outros listados adiante.' : '.');
        }

        $partes[] = "Foram consultadas {$consultadas} fontes"
            .($semResposta > 0 ? ", e {$semResposta} não responderam a tempo, o que elas cobrem não está avaliado neste relatório." : '.');

        $partes[] = 'Ausência de registro significa ausência na base consultada na data da consulta, não prova de inexistência. '
            .'Dados da base privada aparecem em seção própria, como indício, e não pesam na classificação.';

        if (($fatos['tipo'] ?? null) === 'completo') {
            $c = (array) ($fatos['credito'] ?? []);
            $partes[] = 'Crédito (base privada): '.($c['negativacoes'] ?? 'indeterminado').'. Score: '.($c['score'] ?? 'não informado').'. Renda presumida: '.($c['renda'] ?? 'não informada').'. Score baixo não significa negativação; renda estimada não comprova capacidade de pagamento. Esses dados não alteram o semáforo da diligência oficial.';
        }

        return implode("\n\n", $partes);
    }

    /**
     * R2: o semáforo da compra em texto. 🔴 Nunca "imóvel livre": o verde diz o que foi consultado e
     * manda conferir o checklist.
     */
    public function porRegraImovel(array $fatos): string
    {
        $sem = (array) ($fatos['semaforo'] ?? []);
        $gatilhos = array_column((array) ($sem['gatilhos'] ?? []), 'texto');
        $partes = [match ($sem['cor'] ?? '') {
            'vermelho' => 'Há impedimento para a compra que precisa ser resolvido antes de assinar qualquer compromisso.',
            'amarelo' => 'Encontramos pontos que condicionam a compra e precisam de conferência antes da assinatura.',
            default => \App\Services\Relatorios\SemaforoImovel::TEXTO_VERDE,
        }];
        if ($gatilhos !== []) {
            $partes[] = 'O que definiu a classificação: '.implode('; ', array_map(fn ($g) => mb_strtolower(mb_substr((string) $g, 0, 1)).rtrim(mb_substr((string) $g, 1), '.'), array_slice($gatilhos, 0, 6)))
                .(count($gatilhos) > 6 ? '; entre outros listados adiante.' : '.');
        }
        $partes[] = 'A leitura da matrícula é automática e cada item traz o ato do registro para conferência; só a certidão de inteiro teor tem fé pública. '
            .'Ausência de registro é ausência na base consultada, na data da consulta. Confira o checklist do fim antes de assinar.';

        return implode("\n\n", $partes);
    }

    /** R4: o parecer de locação em texto, com a garantia sugerida e os limites do bureau. */
    private function porRegraInquilino(array $fatos, string $nome): string
    {
        $parecer = (array) ($fatos['parecer'] ?? []);
        $gatilhos = array_column((array) ($parecer['gatilhos'] ?? []), 'texto');
        $partes = [match ($parecer['cor'] ?? '') {
            'vermelho' => "Parecer para locação: Alto risco. {$nome} tem apontamentos graves para assumir o aluguel pretendido.",
            'amarelo' => "Parecer para locação: Aprovar com garantia. {$nome} tem pontos que pedem garantia antes de fechar o contrato.",
            default => "Parecer para locação: Aprovar. Não encontramos impedimento para {$nome} nas bases consultadas.",
        }];
        if ($gatilhos !== []) {
            $partes[] = 'O que definiu o parecer: '.implode('; ', array_map(fn ($g) => mb_strtolower(mb_substr((string) $g, 0, 1)).mb_substr((string) $g, 1), array_slice($gatilhos, 0, 6)))
                .(count($gatilhos) > 6 ? '; entre outros listados adiante.' : '.');
        }
        if (($parecer['cor'] ?? '') === 'amarelo') {
            $partes[] = 'Garantias usuais: fiador, seguro-fiança ou caução. Nenhum dado isolado de bureau justifica recusar o pretendente.';
        }
        if (filled($fatos['fiador']['rotulo'] ?? null)) {
            $partes[] = 'Fiador: '.$fatos['fiador']['rotulo'].'.';
        }
        $partes[] = 'Score, negativações e renda presumida são estimativas de bureau de crédito, não comprovação: peça holerite ou extrato. '
            .'Ausência de registro é ausência na base consultada, na data da consulta.';

        return implode("\n\n", $partes);
    }

    private function porIa(array $fatos): ?string
    {
        if (trim((string) config('services.gemini.key', '')) === '') {
            return null;
        }

        $json = json_encode($fatos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            return null;
        }

        $modelo = (string) config('services.gemini.model', 'gemini-3.6-flash');
        $base = rtrim((string) config('services.gemini.base_url'), '/');

        try {
            $this->medicao = ['solicitada' => true, 'modelo' => $modelo, 'tokens_entrada' => null, 'tokens_saida' => null, 'custo_reais' => null];
            $resposta = Http::timeout(min(90, (int) config('services.gemini.timeout', 180)))
                ->withHeaders(['x-goog-api-key' => (string) config('services.gemini.key')])
                ->post("{$base}/models/{$modelo}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $this->instrucao().(($fatos['tipo'] ?? null) === 'inquilino' ? "\nEste é o R4, análise de pretendente a locação: explique apenas o parecer de locação fornecido (Aprovar, Aprovar com garantia ou Alto risco) e os gatilhos dele. Score, negativação e renda são estimativas de bureau, não comprovação. Nunca recomende recusar por dado isolado de bureau; no amarelo, cite fiador, seguro-fiança ou caução." : '').(($fatos['tipo'] ?? null) === 'imovel' ? "\nEste é o R2, compra de imóvel: explique apenas o semáforo fornecido e os gatilhos dele (vendedor × matrícula, ônus em vigor, prefeitura, processos de vendedores e donos anteriores). Nunca escreva que o imóvel está livre de ônus nem que a compra é segura; a leitura da matrícula é automática e só a certidão de inteiro teor tem fé pública. Mande conferir o checklist." : '').(($fatos['tipo'] ?? null) === 'bens' ? '\nEste é o R3 de busca de bens para execução: ignore semáforo de risco; explique apenas o termômetro patrimonial fornecido. Nunca garanta propriedade ou penhorabilidade. Base própria é indício histórico e só a certidão do cartório tem fé pública. Não confunda capital social com bens penhoráveis.' : '')]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => "FATOS DO RELATÓRIO (JSON):\n\n".$json]]]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseSchema' => [
                            'type' => 'OBJECT',
                            'properties' => ['texto' => ['type' => 'STRING']],
                            'required' => ['texto'],
                        ],
                        'thinkingConfig' => ['thinkingLevel' => (string) config('services.gemini.thinking', 'low')],
                        'temperature' => 0.2,
                        'maxOutputTokens' => 2048,
                    ],
                ]);

            $uso = $resposta->json('usageMetadata');
            if (is_array($uso) && isset($uso['promptTokenCount'], $uso['candidatesTokenCount'])) {
                $entrada = (int) $uso['promptTokenCount'];
                $saida = (int) $uso['candidatesTokenCount'] + (int) ($uso['thoughtsTokenCount'] ?? 0);
                $cfg = (array) config('cartorio.leitura_matricula');
                $precos = null;
                foreach ((array) ($cfg['precos_usd'] ?? []) as $prefixo => $par) {
                    if (str_contains($modelo, (string) $prefixo)) {
                        $precos = $par;
                        break;
                    }
                }
                $this->medicao += ['tarifa_origem' => 'cartorio.leitura_matricula.precos_usd', 'cambio' => $cfg['cambio_usd_brl'] ?? null];
                $this->medicao['tokens_entrada'] = $entrada;
                $this->medicao['tokens_saida'] = $saida;
                $this->medicao['custo_reais'] = $precos !== null && isset($cfg['cambio_usd_brl'])
                    ? round(($entrada * $precos[0] + $saida * $precos[1]) / 1000000 * $cfg['cambio_usd_brl'], 6) : null;
            }

            if ($resposta->failed()) {
                Log::warning('relatorio: Gemini recusou a leitura', ['status' => $resposta->status()]);

                return null;
            }

            $conteudo = json_decode((string) data_get($resposta->json(), 'candidates.0.content.parts.0.text', ''), true);
            $texto = trim((string) ($conteudo['texto'] ?? ''));

            if ($texto === '' || ! $this->numerosConferem($texto, $json)) {
                return null;
            }

            return $texto;
        } catch (\Throwable $e) {
            Log::warning('relatorio: Gemini indisponível', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    private function instrucao(): string
    {
        return <<<'TXT'
Você redige a leitura de um relatório de due diligence de pessoa ou empresa, para um advogado ou corretor que vai decidir se faz negócio com o alvo.

Regras:
- Escreva em português do Brasil, 2 ou 3 parágrafos curtos, tom profissional e direto, sem jargão de TI e sem emoji.
- Use SOMENTE os fatos do JSON. Não invente fonte, processo, valor, data nem documento.
- A cor do semáforo e os gatilhos já foram decididos por regra: explique-os, não os altere nem discorde deles.
- Não cite nenhum número com 4 dígitos ou mais que não esteja escrito igual no JSON.
- Itens da base privada são indício, não registro oficial: se mencionar, diga isso.
- No Relatório Completo, explique o crédito separado do semáforo oficial. Score baixo não significa negativação, renda presumida não comprova capacidade e renda ausente nunca é zero. Nenhum dado do bureau altera a classificação fornecida.
- Termine lembrando que ausência de registro é ausência na base consultada, na data da consulta.
Devolva JSON {"texto": "..."} com os parágrafos separados por linha em branco.
TXT;
    }

    private function numerosConferem(string $texto, string $fatos): bool
    {
        $normalizar = fn (string $s) => preg_replace('/\D/', '', $s);
        $doPayload = [];
        preg_match_all('/[\d][\d.,\/-]*[\d]/', $fatos, $m);
        foreach ($m[0] as $n) {
            $doPayload[$normalizar($n)] = true;
        }

        preg_match_all('/[\d][\d.,\/-]*[\d]/', $texto, $m);
        foreach ($m[0] as $n) {
            $digitos = $normalizar($n);
            if (strlen($digitos) >= self::DIGITOS_MINIMOS && ! isset($doPayload[$digitos])) {
                return false;
            }
        }

        return true;
    }
}
