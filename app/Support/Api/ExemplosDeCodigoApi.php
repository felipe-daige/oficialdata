<?php

namespace App\Support\Api;

use App\Services\Publico\CatalogoApiService;

/**
 * Um exemplo de resposta para CADA código que a API devolve (21/11/2026).
 *
 * A InfoSimples publica um envelope genérico por código (6xx e 2xx), e o Felipe pediu o mesmo na
 * documentação de cada endpoint: o integrador escreve o `switch` olhando o corpo que vai receber,
 * não lendo uma tabela.
 *
 * 🔴 **Mensagem GENÉRICA, não o texto da origem.** Em produção o `code_message` de um 6xx é a
 * mensagem que a origem mandou (neutralizada por `MensagemPublica`); aqui é a frase-padrão do
 * código, para o exemplo ser o mesmo em toda API. A legenda da página diz isso.
 *
 * 🔴 **Quem decide se cobra é o mapa de classes, não esta classe.** `CatalogoApiService::codigos()`
 * lê `config('consultas.codigos')`, o MESMO mapa do motor; daqui só sai o rótulo e o envelope de
 * exemplo. As frases de 612, 422 e 402 são as que os controllers realmente devolvem.
 */
final class ExemplosDeCodigoApi
{
    public const DEVOLVIDO = 'O valor debitado na aceitação já foi devolvido ao seu saldo.';

    public const REQUEST_ID_EXEMPLO = '7c9e6679-7425-40de-944b-e07fc1f90ae7';

    /** Frase-padrão por código de resultado (2xx e 6xx). */
    public const MENSAGENS = [
        200 => 'OK',
        202 => 'Consulta aceita e em execução.',
        600 => 'Um erro inesperado ocorreu e será analisado.',
        601 => 'A consulta falhou ao iniciar.',
        602 => 'O serviço informado não é válido.',
        603 => 'O acesso ao serviço na origem não está autorizado.',
        604 => 'A consulta não foi validada antes de pesquisar a origem.',
        605 => 'A consulta excedeu o tempo limite.',
        606 => 'Parâmetros obrigatórios não chegaram à origem.',
        607 => 'Parâmetro inválido na origem.',
        608 => 'Os parâmetros foram recusados pela origem.',
        609 => 'Tentativas de consultar a origem excedidas.',
        610 => 'Falha ao resolver o CAPTCHA da origem.',
        611 => 'Os dados estão incompletos na origem e não puderam ser retornados.',
        612 => 'Nada consta para o alvo consultado.',
        613 => 'A consulta foi bloqueada pela origem. Tente novamente.',
        614 => 'Erro inesperado na origem. Tente novamente.',
        615 => 'A origem parece estar indisponível.',
        617 => 'Sobrecarga de uso do serviço.',
        618 => 'A origem está sobrecarregada. Tente novamente em alguns instantes.',
        619 => 'O parâmetro enviado sofreu alterações na origem.',
        620 => 'A origem emitiu um erro que provavelmente não mudará em breve para esta consulta.',
        621 => 'Erro ao gerar o arquivo de visualização.',
        622 => 'A mesma consulta foi repetida várias vezes seguidas.',
    ];

    /**
     * Recusas na porta: `code` espelha o status HTTP (`RespostaApi::erroTransporte`). Mensagem e
     * `errors` copiados de `ExecutarConsultaController` e `ExigeEscopoApi`.
     */
    public const TRANSPORTE = [
        401 => ['Não autenticado.', []],
        402 => ['Saldo insuficiente.', ['Adicione saldo e repita o pedido.']],
        403 => ['Escopo insuficiente.', ['O token não tem acesso a esta API.']],
        422 => ['Documento inválido.', ['O `cpf_cnpj` precisa ser um CPF (11 dígitos) ou CNPJ (14 dígitos) válido.']],
        429 => ['Limite de consultas simultâneas da conta.', ['Aguarde o tempo de Retry-After e tente de novo.']],
    ];

    /** @var list<array<string, mixed>>|null */
    private ?array $classes = null;

    public function __construct(private readonly CatalogoApiService $catalogo) {}

    /**
     * Linhas da tabela de erros: as classes do motor, o 202 junto do sucesso e as recusas na porta.
     *
     * @return list<array{classe: string, significa: string, codigos: list<int>, cobra: string, repetir: string, antes_de_executar: bool}>
     */
    public function classes(): array
    {
        if ($this->classes !== null) {
            return $this->classes;
        }

        $linhas = [];
        foreach ($this->catalogo->codigos() as $linha) {
            $codigos = $linha['codigos'];
            if ($linha['classe'] === 'sucesso' && ! in_array(202, $codigos, true)) {
                $codigos[] = 202;
            }

            $linhas[] = [
                'classe' => $linha['classe'],
                'significa' => $linha['significa'],
                'codigos' => $codigos,
                // `estorna` é a verdade do motor: Sim devolve, Não fica cobrado. O sucesso cobra.
                'cobra' => $linha['estorna'] === 'Sim' ? 'devolve' : 'cobra',
                'repetir' => match (true) {
                    $linha['classe'] === 'erro_participante' => 'depois de corrigir',
                    $linha['retenta'] === 'Sim' => 'sim',
                    $linha['retenta'] === 'Não' => 'não',
                    default => '',
                },
                'antes_de_executar' => false,
            ];
        }

        $linhas[] = [
            'classe' => 'transporte',
            'significa' => 'Recusado na porta, antes de executar.',
            'codigos' => array_keys(self::TRANSPORTE),
            'cobra' => 'não cobra',
            'repetir' => 'depois de corrigir',
            'antes_de_executar' => true,
        ];

        return $this->classes = $linhas;
    }

    /**
     * Envelope de exemplo de um código, com a legenda que explica cobrança e o que fazer.
     *
     * @param  array<string, mixed>  $dadosSucesso  `data[0]` resumido do 200
     * @param  array<string, mixed>  $dadosAceito  `data[0]` do 202
     * @return array{classe: string, json: array<string, mixed>, legenda: string}
     */
    public function exemplo(int $codigo, float $preco, array $dadosSucesso, array $dadosAceito): array
    {
        $classe = $this->classeDe($codigo);

        if ($codigo === 200) {
            return ['classe' => $classe, 'json' => self::envelope(200, 'OK', [$dadosSucesso], billable: true, price: $preco),
                'legenda' => '`data` resumido; o exemplo completo está em Resposta.'];
        }

        if ($codigo === 202) {
            return ['classe' => $classe, 'json' => self::envelope(202, self::MENSAGENS[202], [$dadosAceito], billable: true, price: $preco),
                'legenda' => 'No POST e em todo GET enquanto processa. Repita o GET no intervalo indicado, sem novo POST.'];
        }

        if (isset(self::TRANSPORTE[$codigo])) {
            [$mensagem, $erros] = self::TRANSPORTE[$codigo];

            return ['classe' => $classe, 'json' => self::envelope($codigo, $mensagem, [], $erros === [] ? [$mensagem] : $erros),
                'legenda' => "HTTP {$codigo}. `code` espelha o status; nada foi executado nem cobrado."];
        }

        $cobra = in_array($classe, ['nao_encontrado', 'indeterminado', 'erro_participante'], true);
        $mensagem = self::MENSAGENS[$codigo] ?? 'A consulta não pôde ser concluída.';
        $erros = $codigo === 612
            ? ['A consulta rodou e a origem não devolveu ocorrência para este documento.']
            : [$mensagem];
        if (! $cobra) {
            $erros[] = self::DEVOLVIDO;
        }

        $legenda = $cobra
            ? 'HTTP 200. A origem respondeu, então o pedido fica cobrado.'.($classe === 'erro_participante' ? ' Corrija os dados antes de repetir.' : '')
            : 'HTTP 200. O valor volta ao saldo.'.($classe === 'retry' ? ' Pode repetir o POST.' : ' Não repita; avise o suporte com o `request_id`.');

        return ['classe' => $classe, 'json' => self::envelope($codigo, $mensagem, [], $erros, $cobra, $cobra ? $preco : 0.0), 'legenda' => $legenda];
    }

    /** Código que abre o exemplo: o primeiro de instabilidade, que é o que mais aparece. */
    public function codigoInicial(): int
    {
        foreach ($this->classes() as $linha) {
            if ($linha['classe'] === 'retry' && $linha['codigos'] !== []) {
                return (int) $linha['codigos'][0];
            }
        }

        return 200;
    }

    /**
     * O MESMO formato de `RespostaApi::envelope()`, sem depender de request.
     *
     * @param  list<array<string, mixed>>  $data
     * @param  list<string>  $erros
     * @param  list<string>  $recibos
     * @return array<string, mixed>
     */
    public static function envelope(int $codigo, string $mensagem, array $data = [], array $erros = [], bool $billable = false, float $price = 0.0, array $recibos = []): array
    {
        return [
            'code' => $codigo,
            'code_message' => $mensagem,
            'header' => [
                'billable' => $billable,
                'price' => $price,
                'api_version' => (string) config('api.versao', 'v1'),
                'request_id' => self::REQUEST_ID_EXEMPLO,
            ],
            'data_count' => count($data),
            'data' => array_values($data),
            'site_receipts' => array_values($recibos),
            'errors' => array_values($erros),
        ];
    }

    private function classeDe(int $codigo): string
    {
        foreach ($this->classes() as $linha) {
            if (in_array($codigo, $linha['codigos'], true)) {
                return $linha['classe'];
            }
        }

        return 'fatal';
    }
}
