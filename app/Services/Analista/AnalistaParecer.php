<?php

namespace App\Services\Analista;

use App\Models\ParecerUso;
use App\Models\User;
use App\Models\UsuarioEstado;
use App\Services\Cartorio\LeituraMatricula;
use Closure;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Lê o dossiê de UMA pessoa e propõe o que fazer com ela: diagnóstico curto, ação, valor e mensagem.
 * Quem decide é o dono do produto; nada é enviado nem creditado daqui.
 *
 * Transporte, tabela de preço e câmbio são os da leitura de matrícula (OpenAI Responses,
 * `config/cartorio.php`): `LeituraMatricula::custo()` converte tokens em reais. O transporte é
 * injetável (`$chamador`) para a suíte nunca tocar provedor pago.
 *
 * 🔴 `ativo` não gera parecer: a ação daquele estado é "não mexer", e parecer gasta token e a
 * atenção do dono, que é o recurso escasso. 🔴 "Sem crédito" é ação válida (`conversa`, `conserto`,
 * `nenhuma`), e a correta para `parou_pos_falha` e `pagou_saldo_parado`.
 */
class AnalistaParecer
{
    /** Instrução ao modelo. A regra do titular lendo o texto vai aqui, não só no docblock. */
    public const INSTRUCAO = <<<'TXT'
Você é o analista de uso da OficialData, plataforma de consultas jurídicas e fiscais. Recebe o resumo do uso de UMA pessoa e o estado em que ela foi classificada, e propõe o que o dono do produto deve fazer com ela.

Regras:
- Diagnóstico curto (até 3 frases): o que a pessoa fez, onde parou e a provável causa.
- Ação, uma só: "credito" (crédito de campanha), "conversa" (falar com ela, sem crédito), "conserto" (o problema é nosso e deve ser corrigido antes de qualquer contato), "nenhuma".
- Crédito de campanha é gasto nosso; proponha só quando houver chance real de a pessoa rodar uma consulta nova por causa dele. Quem já tem saldo parado ou parou depois de falha nossa não precisa de crédito: use "conversa" ou "conserto" com valor 0.
- Nunca proponha de novo o que o histórico de contatos e de crédito já mostra ter sido feito.
- Mensagem: texto curto, em português, direto, que o dono poderá enviar a ela. Sem emoji, sem promessa que não possamos cumprir, sem citar dados que a pessoa não conheça.
- Esta redação é sobre uma pessoa identificada e ela tem direito de lê-la. Escreva de modo que possa ler sem constrangimento: factual, respeitoso, sem julgamento de caráter.
- Não invente fatos fora do resumo.
Responda somente o JSON pedido.
TXT;

    /** @var Closure(string,string,string):array{texto:string,tokens_entrada:int,tokens_saida:int} */
    private Closure $chamador;

    public function __construct(?Closure $chamador = null)
    {
        $this->chamador = $chamador ?? Closure::fromCallable([$this, 'chamarOpenAi']);
    }

    public function gerar(User $user, string $estado): ParecerUso
    {
        if ($estado === UsuarioEstado::ATIVO) {
            throw new InvalidArgumentException('Estado ativo não gera parecer: a ação é não mexer.');
        }

        $pendente = ParecerUso::where('user_id', $user->id)->where('estado', $estado)->where('decisao', ParecerUso::PENDENTE)->first();
        if ($pendente !== null) {
            return $pendente;
        }

        $modelo = (string) config('analista.modelo');
        $entrada = json_encode([
            'estado' => $estado,
            'credito_padrao' => (float) config('analista.credito_valor'),
            'dossie' => DossieUsuario::montar($user),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        $resposta = ($this->chamador)($modelo, self::INSTRUCAO, (string) $entrada);
        $conteudo = json_decode((string) ($resposta['texto'] ?? ''), true);
        $tIn = (int) ($resposta['tokens_entrada'] ?? 0);
        $tOut = (int) ($resposta['tokens_saida'] ?? 0);
        // 🔴 Parecer sem diagnóstico ou sem ação (recusa, resposta cortada, `{}`) não vai para a fila do
        // dono: gastaria uma das recomendações do dia com um item vazio. Mas a chamada FOI paga, então
        // o descarte deixa o custo no log — chamada paga nunca fica invisível.
        $diagnostico = is_array($conteudo) ? trim((string) ($conteudo['diagnostico'] ?? '')) : '';
        $acaoBruta = is_array($conteudo) ? trim((string) ($conteudo['acao'] ?? '')) : '';
        if ($diagnostico === '' || $acaoBruta === '') {
            Log::warning('Analista: parecer descartado (resposta vazia ou incompleta), chamada paga', [
                'user_id' => $user->id, 'estado' => $estado, 'modelo' => $modelo,
                'tokens_entrada' => $tIn, 'tokens_saida' => $tOut,
                'custo_brl' => (new LeituraMatricula)->comModelo($modelo)->custo($tIn, $tOut),
            ]);

            throw new RuntimeException('O analista devolveu um parecer vazio ou incompleto.');
        }

        $acao = in_array($conteudo['acao'] ?? null, ParecerUso::ACOES, true) ? $conteudo['acao'] : ParecerUso::ACAO_NENHUMA;
        // Crédito é o único que carrega valor, e nunca acima do padrão: o teto é decisão comercial.
        $valor = $acao === ParecerUso::ACAO_CREDITO
            ? min(max(0.0, round((float) ($conteudo['valor'] ?? 0), 2)), (float) config('analista.credito_valor'))
            : 0.0;

        return ParecerUso::create([
            'user_id' => $user->id,
            'estado' => $estado,
            'modelo' => $modelo,
            'tokens_entrada' => $tIn,
            'tokens_saida' => $tOut,
            'custo_brl' => (new LeituraMatricula)->comModelo($modelo)->custo($tIn, $tOut),
            'texto' => $diagnostico,
            'acao_proposta' => $acao,
            'valor_proposto' => $valor,
            'mensagem_proposta' => self::semEmoji((string) ($conteudo['mensagem'] ?? '')),
            'decisao' => ParecerUso::PENDENTE,
        ]);
    }

    /** Texto que pode chegar ao cliente não leva emoji nem pictograma, venha o que vier do modelo. */
    public static function semEmoji(string $texto): string
    {
        $limpo = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2190}-\x{21FF}\x{2300}-\x{23FF}\x{2460}-\x{27BF}\x{2900}-\x{2BFF}\x{FE0F}\x{200D}\x{20E3}]/u', '', $texto);

        return trim((string) preg_replace('/[ \t]{2,}/', ' ', (string) $limpo));
    }

    /** @return array{texto:string,tokens_entrada:int,tokens_saida:int} */
    private function chamarOpenAi(string $modelo, string $instrucao, string $entrada): array
    {
        $base = rtrim((string) config('services.openai.base_url', 'https://api.openai.com/v1'), '/');
        $esquema = [
            'type' => 'object', 'additionalProperties' => false,
            'required' => ['diagnostico', 'acao', 'valor', 'mensagem'],
            'properties' => [
                'diagnostico' => ['type' => 'string'],
                'acao' => ['type' => 'string', 'enum' => ParecerUso::ACOES],
                'valor' => ['type' => 'number'],
                'mensagem' => ['type' => 'string'],
            ],
        ];

        $resposta = Http::timeout((int) config('services.openai.timeout', 240))
            ->retry((int) config('services.openai.tentativas', 2), 4000, throw: false)
            ->withToken((string) config('services.openai.key'))
            ->post("{$base}/responses", [
                'model' => $modelo,
                'instructions' => $instrucao,
                'input' => $entrada,
                'text' => ['format' => ['type' => 'json_schema', 'name' => 'parecer_uso', 'strict' => true, 'schema' => $esquema]],
            ]);

        if ($resposta->failed()) {
            throw new RuntimeException('OpenAI recusou o parecer (HTTP '.$resposta->status().').');
        }

        $json = (array) $resposta->json();
        $texto = '';
        foreach ((array) ($json['output'] ?? []) as $item) {
            foreach ((array) ($item['content'] ?? []) as $parte) {
                if (($parte['type'] ?? null) === 'output_text') {
                    $texto .= (string) $parte['text'];
                }
            }
        }

        return [
            'texto' => $texto,
            'tokens_entrada' => (int) data_get($json, 'usage.input_tokens', 0),
            'tokens_saida' => (int) data_get($json, 'usage.output_tokens', 0),
        ];
    }
}
