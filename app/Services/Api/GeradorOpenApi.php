<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoApi;
use App\Support\Marca;
use App\Support\RegistroImoveisApresentacao;

/**
 * OpenAPI 3.1 gerado do {@see CatalogoApisProprias} — nunca escrito à mão.
 *
 * 🔴 A razão é a mesma que fez a doc sair da `EspecificacaoApi` e não do Blade: um arquivo
 * `openapi.yaml` versionado é uma SEGUNDA verdade, e a segunda verdade é a que diverge. Aqui o
 * documento é derivado no request a partir das specs, então uma API nova aparece no OpenAPI pelo
 * mesmo ato que a faz aparecer no marketplace — uma linha no catálogo.
 *
 * ⚠️ Só as specs `integravel()` viram `paths`. As demais existem para publicar CARD; anunciá-las
 * num OpenAPI é entregar ao cliente um gerador de SDK que compila um método para uma porta que
 * responde 404. Mesmo corte de `routes/api_publica.php`.
 *
 * O envelope vem do {@see \App\Support\Api\RespostaApi} — §2 do padrão. Ele é descrito uma vez em
 * `components.schemas.Envelope` e referenciado por toda resposta: envelope copiado por endpoint é
 * o jeito de um campo novo chegar em 3 dos 5 lugares.
 */
class GeradorOpenApi
{
    public function __construct(private readonly CatalogoApisProprias $catalogo) {}

    /** @return array<string, mixed> */
    public function documento(): array
    {
        $servidor = Marca::urlApi();

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => Marca::nome().', API de consultas',
                'version' => (string) config('api.versao', 'v1'),
                'summary' => 'Consultas em fontes oficiais com preço conhecido antes da execução.',
                'description' => implode("\n\n", [
                    'Cada consulta tem dois endpoints: `POST /v1/orcamento/{fonte}` diz o preço e a '
                        .'disponibilidade do alvo REAL sem executar e sem cobrar, e '
                        .'`POST /v1/consultas/{fonte}` executa e debita.',
                    'O endpoint que cobra responde `202` com um protocolo, a consulta roda em fila. '
                        .'O resultado se busca em `GET /v1/consultas/{protocolo}`, que não cobra e não '
                        .'chama a origem de novo.',
                    'Toda resposta usa o mesmo envelope, inclusive as de erro. `header.billable` diz se '
                        .'aquela chamada foi faturada e `header.price` o que foi debitado: o valor '
                        .'debitado, não o de tabela.',
                ]),
                'contact' => [
                    'name' => Marca::nome(),
                    'email' => Marca::emailSuporte(),
                    'url' => Marca::url('/apis'),
                ],
            ],
            'servers' => $servidor === ''
                ? []
                : [['url' => $servidor, 'description' => 'Produção']],
            'security' => [['bearerAuth' => []]],
            'tags' => $this->tags(),
            'paths' => $this->paths(),
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'description' => 'Token emitido em `/app/apis/tokens`. Cada token carrega os escopos '
                            .'das fontes que pode chamar (`consultas:{fonte}`). Token na query string é '
                            .'recusado: a URL vive em log de proxy e no `Referer`.',
                    ],
                ],
                'schemas' => $this->schemasBase(),
            ],
        ];
    }

    /** @return list<array<string, string>> */
    private function tags(): array
    {
        $tags = [[
            'name' => 'Token',
            'description' => 'Introspecção da própria credencial. Não cobra e não chama origem.',
        ]];

        foreach ($this->integraveis() as $spec) {
            $tags[] = [
                'name' => $spec->nome(),
                'description' => $spec->resumo(),
            ];
        }

        return $tags;
    }

    /** @return array<string, EspecificacaoApi> */
    private function integraveis(): array
    {
        return array_filter($this->catalogo->publicas(), fn (EspecificacaoApi $s) => $s->integravel());
    }

    /** @return array<string, mixed> */
    private function paths(): array
    {
        $paths = [
            '/v1/token' => [
                'get' => [
                    'tags' => ['Token'],
                    'summary' => 'Quem sou eu, o que posso e até quando',
                    'description' => 'Existe para que a primeira prova de que o token e o escopo estão certos '
                        .'não seja uma consulta PAGA. Não cobra e não chama origem nenhuma.',
                    'operationId' => 'introspecaoToken',
                    'responses' => [
                        '200' => $this->respostaEnvelope('Token válido. `data[0]` traz a conta, os escopos e a validade.'),
                        '401' => $this->respostaEnvelope('Token ausente, malformado, revogado ou expirado.'),
                    ],
                ],
            ],
            // A outra rota gratuita, e aqui "gratuita" é o ponto: as consultas do registro de
            // imóveis são endereçadas à SERVENTIA, o emolumento é do cartório e não estorna, então
            // descobrir o cartório não pode custar uma tentativa paga. Quatro descrições de
            // parâmetro mandam o cliente usá-la; sem estar no OpenAPI ela não existia para quem
            // gera SDK a partir do contrato.
            '/v1/cartorios' => [
                'get' => [
                    'tags' => ['Token'],
                    'summary' => 'Serventias de registro de imóveis, e o que enviar para endereçar o pedido',
                    'description' => 'Lê o catálogo medido do portal do ONR. **Não cobra e não fala com o cartório.** '
                        ."\n\n"
                        .'Cada item de `data[0].cartorios[]` traz `params_pedido` com `imovel_cartorio`, '
                        .'`imovel_municipio` e `imovel_uf` prontos para copiar no POST da consulta, e o '
                        .'`imovel_municipio` é a grafia EXATA da opção do portal, que é o que separa serventias de '
                        .'mesmo número (em Niterói há dois "2º RI"). Serventia sem número de ordem publicado vem '
                        .'com `motivo` e **sem** `params_pedido`: não há pedido a montar para ela.'
                        ."\n\n"
                        .'`data[0].medido_em` é a data da linha mais antiga do conjunto; `null` significa UF nunca '
                        .'medida, que é diferente de UF medida sem serventia naquela cidade.',
                    'operationId' => 'localizarCartorios',
                    'parameters' => [
                        [
                            'name' => 'uf',
                            'in' => 'query',
                            'required' => false,
                            'description' => 'UF da serventia. Obrigatório com `municipio` ou `termo`; ignorado na busca por `cns`/`matricula`, que é nacional.',
                            'schema' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 2],
                        ],
                        [
                            'name' => 'municipio',
                            'in' => 'query',
                            'required' => false,
                            'description' => 'Município DA SERVENTIA, não do imóvel. Acentos e caixa são indiferentes.',
                            'schema' => ['type' => 'string'],
                        ],
                        [
                            'name' => 'cns',
                            'in' => 'query',
                            'required' => false,
                            'description' => 'CNS da serventia (6 dígitos do CNJ). Busca nacional.',
                            'schema' => ['type' => 'string'],
                        ],
                        [
                            'name' => 'matricula',
                            'in' => 'query',
                            'required' => false,
                            'description' => 'CNM completo (`CCCCCC.L.NNNNNNN-DD`), que carrega o CNS do cartório. Número de matrícula sozinho não identifica serventia e é recusado com `422`.',
                            'schema' => ['type' => 'string'],
                        ],
                        [
                            'name' => 'termo',
                            'in' => 'query',
                            'required' => false,
                            'description' => 'Parte do nome da serventia, dentro da `uf`.',
                            'schema' => ['type' => 'string'],
                        ],
                        [
                            'name' => 'servico',
                            'in' => 'query',
                            'required' => false,
                            'description' => 'Qual cobertura consultar, a da visualização de matrícula ou a da certidão de inteiro teor. Elas diferem; omitido, traz as duas.',
                            'schema' => ['type' => 'string', 'enum' => ['matricula', 'certidao']],
                        ],
                    ],
                    'responses' => [
                        '200' => $this->respostaEnvelope('Busca respondida. `data[0].cartorios[]` pode vir vazio, é resposta, não erro.'),
                        '401' => $this->respostaEnvelope('Token ausente, malformado, revogado ou expirado.'),
                        '422' => $this->respostaEnvelope('Sem critério de busca, `uf` ausente em busca por município/termo, ou `matricula` que não é um CNM.'),
                    ],
                ],
            ],
        ];

        foreach ($this->integraveis() as $slug => $spec) {
            $paths["/v1/orcamento/{$slug}"] = ['post' => $this->operacaoOrcamento($slug, $spec)];
            $paths["/v1/consultas/{$slug}"] = ['post' => $this->operacaoConsulta($slug, $spec)];
        }

        // Acompanhamento e documento são genéricos: uma rota só para todas as fontes. O parâmetro é
        // numérico na rota justamente para não capturar o POST `/v1/consultas/{slug}`.
        $paths['/v1/consultas/{protocolo}'] = [
            'get' => [
                'tags' => ['Token'],
                'summary' => 'Resultado de uma consulta já pedida',
                'description' => 'Busca o resultado do pedido existente, sem nova cobrança. Se retornar `202`, aguarde '
                    .'`data[0].intervalo_consulta_segundos` segundos e repita o GET no mesmo protocolo. '
                    .'Não repita o POST para acompanhar.'
                    ."\n\n**HTTP `200` significa que a consulta TERMINOU, não que entregou.** O desfecho está em `code`: "
                    .'`200` = entregue; `6xx` = terminou sem entrega, com o motivo em `errors`. Nesse caso '
                    .'`header.billable` diz se ficou cobrado e, quando o valor debitado no `202` voltou ao saldo, '
                    .'`errors` diz isso com todas as letras.',
                'operationId' => 'consultarProtocolo',
                'parameters' => [$this->parametroProtocolo()],
                'responses' => [
                    // Uma rota, N formatos de `data[0]` — um por fonte. O OpenAPI diz isso com
                    // `examples` nomeados: gerador de SDK e Swagger UI mostram o formato REAL de
                    // cada fonte sem que a rota precise ser duplicada por slug.
                    '200' => $this->respostaEnvelope(
                        'Consulta terminada. Com `code` 200, `data[0]` traz o resultado da fonte, o formato varia por '
                        .'fonte. Com `code` 6xx, terminou sem entrega: `data` vem vazio e `errors` explica.',
                        $this->exemplosPorFonte(),
                    ),
                    '202' => $this->respostaEnvelope('Ainda em execução. Consulte de novo em `data[0].intervalo_consulta_segundos` segundos.'),
                    '401' => $this->respostaEnvelope('Token ausente ou inválido.'),
                    '404' => $this->respostaEnvelope('Protocolo inexistente ou de outra conta.'),
                ],
            ],
        ];

        $paths['/v1/consultas/{protocolo}/documento'] = [
            'get' => [
                'tags' => ['Token'],
                'summary' => 'O documento que a consulta entregou',
                'description' => 'Serve o arquivo que o motor arquivou. Existe porque a URL da ORIGEM expira '
                    .'em ~7 dias: sem esta rota, todo documento pago viraria link morto na semana '
                    .'seguinte. Não cobra.'
                    ."\n\n**Confira o `Content-Type` antes de salvar.** `application/pdf` é o arquivo. Sem documento "
                    .'para servir, a resposta é o envelope em `application/json` com `code` 6xx (ex.: `602` documento '
                    .'ainda não disponível), também em HTTP `200`, pela mesma regra do acompanhamento.',
                'operationId' => 'baixarDocumento',
                'parameters' => [$this->parametroProtocolo(), [
                    'name' => 'remover_tarja_consulta',
                    'in' => 'query',
                    'required' => false,
                    'description' => 'Somente visualização de matrícula. true/1 entrega uma cópia de leitura sem a tarja diagonal conhecida, preservando ONR e rodapé. Padrão false: PDF original. Sem nova cobrança. Formato não reconhecido responde 422.',
                    'schema' => ['type' => 'boolean', 'default' => false],
                ]],
                'responses' => [
                    '200' => [
                        'description' => 'O documento (`application/pdf`), ou o envelope JSON com `code` 6xx quando não há documento.',
                        'content' => [
                            'application/pdf' => ['schema' => ['type' => 'string', 'format' => 'binary']],
                            'application/json' => ['schema' => ['$ref' => '#/components/schemas/Envelope']],
                        ],
                    ],
                    '202' => $this->respostaEnvelope('Documento em emissão pela origem. Volte a consultar o protocolo.'),
                    '422' => $this->respostaEnvelope('Opção inválida, fonte incompatível ou tarja não reconhecida com segurança. O original permanece disponível sem a opção.'),
                    '401' => $this->respostaEnvelope('Token ausente ou inválido.'),
                    '404' => $this->respostaEnvelope('Protocolo inexistente ou de outra conta.'),
                ],
            ],
        ];

        // Leitura da matrícula por IA (docs/plataforma/api/leitura-matricula.md): opcional, à parte,
        // sobre o PDF já entregue. Preço lido do config para a doc nunca divergir da cobrança.
        $avulso = number_format((float) config('api.leitura_matricula.preco_avulso', 2.90), 2, ',', '.');
        $paths['/v1/consultas/{protocolo}/leitura'] = [
            'post' => [
                'tags' => ['Token'],
                'summary' => 'Ler a matrícula com IA (opcional, cobra à parte)',
                'description' => 'Lê o PDF de Visualização de Matrícula ou Certidão de Inteiro Teor JÁ entregue pelo '
                    .'protocolo e devolve imóvel, dono atual, cadeia de donos, ônus e alertas em JSON. Não fala com o '
                    ."cartório de novo. Cobra R\$ {$avulso} por documento, preço fixo; pedir "
                    .'de novo o mesmo documento devolve a mesma leitura sem cobrar. Sem corpo.'
                    ."\n\nResponde `202` e leva de 15 a 75 s: acompanhe pelo GET no mesmo endereço. Documento ilegível "
                    .'(`611`) ou falha nossa (`615`) devolvem o valor ao saldo. A leitura é automatizada e não '
                    .'substitui a certidão nem a conferência profissional.',
                'operationId' => 'pedirLeituraMatricula',
                'parameters' => [$this->parametroProtocolo()],
                'responses' => [
                    '202' => $this->respostaEnvelope('Leitura aceita e em andamento. `header.price` é o valor debitado agora (0 no reuso).'),
                    '200' => $this->respostaEnvelope('Leitura já concluída (reuso, sem cobrança), ou `code` 611/615 sem leitura e com o valor devolvido.'),
                    '402' => $this->respostaEnvelope('Saldo insuficiente. Nada foi cobrado.'),
                    '409' => $this->respostaEnvelope('Certidão ainda em emissão. Peça a leitura depois da entrega; nada foi cobrado.'),
                    '422' => $this->respostaEnvelope('O protocolo não é de matrícula nem de inteiro teor.'),
                    '401' => $this->respostaEnvelope('Token ausente ou inválido.'),
                    '403' => $this->respostaEnvelope('Token sem o escopo da consulta deste protocolo.'),
                    '404' => $this->respostaEnvelope('Protocolo inexistente ou de outra conta.'),
                    '503' => $this->respostaEnvelope('Leitura pausada temporariamente. Nada foi cobrado.'),
                ],
            ],
            'get' => [
                'tags' => ['Token'],
                'summary' => 'Resultado da leitura da matrícula',
                'description' => 'Acompanha a leitura pedida no POST. Não cobra. `202` = em andamento (repita após '
                    .'`data[0].intervalo_consulta_segundos`); `200` com `code` 200 traz `data[0].leitura`; `code` 611 ou '
                    .'615 = sem leitura, valor devolvido.',
                'operationId' => 'consultarLeituraMatricula',
                'parameters' => [$this->parametroProtocolo()],
                'responses' => [
                    '200' => $this->respostaEnvelope('Leitura concluída (`code` 200) ou terminada sem leitura (`code` 611/615).'),
                    '202' => $this->respostaEnvelope('Leitura em andamento.'),
                    '401' => $this->respostaEnvelope('Token ausente ou inválido.'),
                    '404' => $this->respostaEnvelope('Protocolo inexistente, de outra conta, ou leitura ainda não pedida.'),
                ],
            ],
        ];

        return $paths;
    }

    /** @return array<string, mixed> */
    private function parametroProtocolo(): array
    {
        return [
            'name' => 'protocolo',
            'in' => 'path',
            'required' => true,
            'description' => 'O `data[0].protocolo` devolvido pelo `202` da consulta.',
            'schema' => ['type' => 'string', 'pattern' => '^[0-9]+$'],
        ];
    }

    /** @return array<string, mixed> */
    private function operacaoOrcamento(string $slug, EspecificacaoApi $spec): array
    {
        return [
            'tags' => [$spec->nome()],
            'summary' => 'Preço e disponibilidade, sem executar e sem cobrar',
            'description' => 'Recomendado antes de toda consulta paga: o emolumento de fonte de repasse varia por UF, '
                .'e sem orçar o cliente só descobriria o custo na fatura. A consulta não exige orçamento prévio '
                .'(as rotas são independentes), o preço cobrado é o de `header.price` do `202`. '
                .'`preco.motivo` e `preco.justificativa` explicam o valor; `cota` informa a situação atual, '
                .'sem reservar unidades. Preço e cota são revalidados na execução.',
            'operationId' => 'orcamento_'.str_replace('-', '_', $slug),
            'security' => [['bearerAuth' => []]],
            'requestBody' => $this->corpoRequisicao($spec),
            'responses' => [
                '200' => $this->respostaOrcamento(),
                '401' => $this->respostaEnvelope('Token ausente ou inválido.'),
                '403' => $this->respostaEnvelope("Token sem o escopo `consultas:{$slug}`."),
                '422' => $this->respostaEnvelope('Payload inválido. `errors` lista campo a campo.'),
                '429' => $this->respostaEnvelope('Limite de requisições. Respeite o `Retry-After`.'),
            ],
        ];
    }

    private function respostaOrcamento(): array
    {
        $resposta = $this->respostaEnvelope('Orçamento. `header.price` é 0,00, orçar não cobra; o valor da consulta vem em `data[0].preco.total`.');
        $resposta['content']['application/json']['schema'] = [
            'allOf' => [
                ['$ref' => '#/components/schemas/Envelope'],
                ['properties' => ['data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Orcamento']]]],
            ],
        ];

        return $resposta;
    }

    /** @return array<string, mixed> */
    private function operacaoConsulta(string $slug, EspecificacaoApi $spec): array
    {
        $limites = $spec->limites();

        $chave = $spec->chaveFonte();
        $descricao = $chave !== null && RegistroImoveisApresentacao::fonte($chave)
            ? $spec->descricao()
            : ['🔴 **Este endpoint COBRA.** Responde `202` com protocolo; o resultado sai em '
                .'`GET /v1/consultas/{protocolo}`.'];

        if (($limites['latencia_p50_s'] ?? null) !== null) {
            $descricao[] = 'Latência medida: p50 '.$limites['latencia_p50_s'].'s'
                .(($limites['latencia_p95_s'] ?? null) !== null ? ', p95 '.$limites['latencia_p95_s'].'s' : '').'.';
        }

        return [
            'tags' => [$spec->nome()],
            'summary' => 'Executar a consulta (cobra)',
            'description' => implode("\n\n", $descricao),
            'operationId' => 'consultar_'.str_replace('-', '_', $slug),
            'security' => [['bearerAuth' => []]],
            'parameters' => $this->parametrosHeader($spec),
            'requestBody' => $this->corpoRequisicao($spec),
            'responses' => [
                '200' => $this->respostaEnvelope('Recusada SEM cobrar e sem protocolo: `code` 6xx diz o motivo '
                    .'(ex.: `602` consulta inaplicável ao alvo, com o campo que falta em `errors`).'),
                '202' => $this->comExemplo($this->respostaEnvelope('Aceita e faturada. `data[0].protocolo` é o número do acompanhamento. '
                    .'Se a consulta terminar sem entrega por falha nossa ou da origem, o valor volta ao saldo.'), $this->exemploAceite($spec)),
                '401' => $this->respostaEnvelope('Token ausente ou inválido.'),
                '402' => $this->respostaEnvelope('Saldo insuficiente (ou limite de consultas gratuitas atingido), '
                    .'recusada SEM cobrar. `errors` traz o valor necessário e o disponível.'),
                '403' => $this->respostaEnvelope("Token sem o escopo `consultas:{$slug}`."),
                '422' => $this->respostaEnvelope('Payload inválido, recusada SEM cobrar.'),
                '429' => $this->respostaEnvelope('Limite de requisições. Respeite o `Retry-After`.'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function corpoRequisicao(EspecificacaoApi $spec): array
    {
        $propriedades = [];
        $obrigatorios = [];

        foreach ($spec->parametros() as $param) {
            // 🔴 `parametros()` é a lista da DOC, e ela mistura corpo e cabeçalho — a
            // `Idempotency-Key` mora ali com `'tipo' => 'header (UUID)'`. Publicá-la como campo de
            // corpo faria o SDK gerado mandar a chave dentro do JSON, onde o middleware não a lê:
            // a requisição sairia sem idempotência e o retry pagaria duas vezes.
            if ($this->ehCabecalho((string) $param['tipo'])) {
                continue;
            }

            $nome = (string) $param['nome'];

            $campo = [
                'type' => $this->tipoJson((string) $param['tipo']),
                'description' => (string) $param['descricao'],
            ];

            if (array_key_exists('exemplo', $param)) {
                $campo['examples'] = [$param['exemplo']];
            }

            $propriedades[$nome] = $campo;

            if (($param['obrigatorio'] ?? false) === true) {
                $obrigatorios[] = $nome;
            }
        }

        $schema = ['type' => 'object', 'properties' => $propriedades];

        if ($obrigatorios !== []) {
            $schema['required'] = $obrigatorios;
        }

        return [
            'required' => true,
            'content' => [
                'application/json' => [
                    'schema' => $schema,
                    'example' => $spec->exemploRequisicao(),
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $exemplos
     * @return array<string, mixed>
     */
    /** Anexa um exemplo único (`example`) à resposta, quando a spec o tem. */
    private function comExemplo(array $resposta, ?array $exemplo): array
    {
        if ($exemplo !== null) {
            $resposta['content']['application/json']['example'] = $exemplo;
        }

        return $resposta;
    }

    private function respostaEnvelope(string $descricao, array $exemplos = []): array
    {
        $midia = ['schema' => ['$ref' => '#/components/schemas/Envelope']];

        if ($exemplos !== []) {
            $midia['examples'] = $exemplos;
        }

        return [
            'description' => $descricao,
            'content' => ['application/json' => $midia],
        ];
    }

    /**
     * Um exemplo de resposta CONCLUÍDA por fonte, montado com o envelope real por volta do
     * `exemploResposta()` da spec — que é o mesmo texto que a página de doc mostra.
     *
     * @return array<string, mixed>
     */
    private function exemplosPorFonte(): array
    {
        $exemplos = [];

        foreach ($this->integraveis() as $slug => $spec) {
            // Spec sem exemplo CONCLUÍDO não publica exemplo: o `exemploResposta()` das APIs
            // assíncronas é o `202` do aceite, e embrulhá-lo aqui era um envelope dentro do outro.
            $concluido = $this->exemploConcluido($spec);
            if ($concluido === null) {
                continue;
            }
            $exemplos[$slug] = [
                'summary' => $spec->nome(),
                'value' => [
                    'code' => 200,
                    'code_message' => 'OK',
                    'header' => [
                        'billable' => true,
                        'price' => $this->precoDoExemplo($concluido),
                        'api_version' => (string) config('api.versao', 'v1'),
                        'request_id' => '00000000-0000-0000-0000-000000000000',
                    ],
                    'data_count' => 1,
                    'data' => [$concluido],
                    'site_receipts' => [],
                    'errors' => [],
                ],
            ];
        }

        return $exemplos;
    }

    /** O `header.price` do exemplo é o `dados.total_pago` dele, quando há — o mesmo número nos dois. */
    private function precoDoExemplo(array $concluido): float
    {
        $total = (string) data_get($concluido, 'dados.total_pago', '');

        return preg_match('/(\d+(?:\.\d{3})*),(\d{2})/', $total, $m) === 1
            ? (float) (str_replace('.', '', $m[1]).'.'.$m[2])
            : 1.0;
    }

    /**
     * O `data[0]` de uma consulta concluída. Nem toda spec herda de `EspecificacaoApiBase` (a da
     * Pesquisa Prévia não), então o método é opcional e a regra padrão mora aqui também: envelope
     * completo em `exemploResposta()` é o `202` do aceite, não resultado.
     */
    private function exemploConcluido(EspecificacaoApi $spec): ?array
    {
        if (method_exists($spec, 'exemploConcluido')) {
            return $spec->exemploConcluido();
        }

        $exemplo = $spec->exemploResposta();

        return isset($exemplo['code'], $exemplo['data']) ? null : $exemplo;
    }

    /** O `202` do aceite, quando a spec o publica como `exemploResposta()` (APIs assíncronas). */
    private function exemploAceite(EspecificacaoApi $spec): ?array
    {
        $exemplo = $spec->exemploResposta();

        return ($exemplo['code'] ?? null) === 202 ? $exemplo : null;
    }

    /** A spec marca cabeçalho no próprio tipo: `header (UUID)`. Convenção de `EspecificacaoApi`. */
    private function ehCabecalho(string $tipo): bool
    {
        return str_starts_with(strtolower(trim($tipo)), 'header');
    }

    /**
     * Cabeçalhos declarados pela spec, como `parameters` de OpenAPI.
     *
     * Só os cabeçalhos que a spec declarar. Nenhuma declara hoje — a chamada é Bearer + corpo.
     *
     * @return list<array<string, mixed>>
     */
    private function parametrosHeader(EspecificacaoApi $spec): array
    {
        $headers = [];

        foreach ($spec->parametros() as $param) {
            $tipo = (string) $param['tipo'];

            if (! $this->ehCabecalho($tipo)) {
                continue;
            }

            $schema = ['type' => 'string'];

            if (str_contains(strtolower($tipo), 'uuid')) {
                $schema['format'] = 'uuid';
            }

            if (array_key_exists('exemplo', $param)) {
                $schema['examples'] = [$param['exemplo']];
            }

            $headers[] = [
                'name' => (string) $param['nome'],
                'in' => 'header',
                'required' => ($param['obrigatorio'] ?? false) === true,
                'description' => (string) $param['descricao'],
                'schema' => $schema,
            ];
        }

        // 🔴 `Idempotency-Key` NÃO é publicado (decisão do Felipe, 18 e 27/10/2026): o servidor
        // ainda aceita o header de quem já manda, mas a chamada documentada é Bearer + corpo.
        return $headers;
    }

    /**
     * Tipo declarado na spec para tipo JSON Schema. Desconhecido vira `string` em vez de estourar:
     * um OpenAPI que falha de servir por causa de um campo é pior que um campo mal tipado.
     */
    private function tipoJson(string $tipo): string
    {
        return match (strtolower(trim($tipo))) {
            'integer', 'int' => 'integer',
            'number', 'float', 'decimal' => 'number',
            'boolean', 'bool' => 'boolean',
            'array', 'list' => 'array',
            'object' => 'object',
            default => 'string',
        };
    }

    /** @return array<string, mixed> */
    private function schemasBase(): array
    {
        return [
            'Orcamento' => [
                'type' => 'object',
                'required' => ['disponivel', 'motivo_codigo', 'preco', 'cota'],
                'properties' => [
                    'disponivel' => ['type' => 'boolean'],
                    'motivo' => ['type' => ['string', 'null'], 'description' => 'Explicação de indisponibilidade.'],
                    'motivo_codigo' => ['type' => ['string', 'null'], 'description' => 'Código existente de indisponibilidade, distinto de preco.motivo.'],
                    'preco' => [
                        'type' => 'object',
                        'required' => ['total', 'moeda', 'estimado', 'motivo', 'justificativa', 'piso_minimo_aplicado'],
                        'properties' => [
                            'total' => ['type' => ['number', 'null'], 'description' => 'Valor previsto. null quando indisponível; zero significa ausência de débito de saldo.'],
                            'moeda' => ['type' => 'string', 'const' => 'BRL'],
                            'estimado' => ['type' => 'boolean'],
                            'desconto_plano_percentual' => ['type' => 'number'],
                            'motivo' => ['type' => ['string', 'null'], 'enum' => [...JustificativaOrcamento::MOTIVOS, null]],
                            'justificativa' => ['type' => ['string', 'null'], 'description' => 'Texto para exibição. Integre pelo slug motivo, pois o texto pode evoluir.'],
                            'piso_minimo_aplicado' => ['type' => 'boolean', 'description' => 'O mínimo do canal elevou o preço ou foi cobrado na parte de serviço ao custo. A cota coberta remove esse piso.'],
                        ],
                    ],
                    'volume_mensal' => [
                        'type' => ['object', 'null'],
                        'description' => 'Desconto por volume no mês: quantos pedidos pagos a conta já fez neste mês (contados desde o dia 1º, horário de Brasília), em qual faixa está o próximo e em que número começa a faixa seguinte. O preço acima já é o da faixa. null quando a consulta tem preço fixo, fora das faixas. Fotografia: orçar não conta.',
                        'required' => ['contador', 'no_mes', 'faixa', 'proxima_faixa_em'],
                        'properties' => [
                            'contador' => ['type' => 'string', 'enum' => ['cartorio', 'consultas'], 'description' => 'cartorio = atos de cartório (plataforma e API somadas); consultas = chamadas das demais APIs.'],
                            'no_mes' => ['type' => 'integer', 'minimum' => 0],
                            'faixa' => ['type' => 'string', 'enum' => ['padrao', 'volume', 'atacado']],
                            'proxima_faixa_em' => ['type' => ['integer', 'null'], 'description' => 'Número do pedido em que a faixa seguinte começa; null na faixa Atacado.'],
                        ],
                    ],
                    'cota' => [
                        'type' => ['object', 'null'],
                        'description' => 'Fotografia sem reserva. null quando a consulta está indisponível.',
                        'required' => ['status', 'eixo', 'limite', 'restante', 'unidades_necessarias', 'unidades_previstas', 'origem', 'reservada'],
                        'properties' => [
                            'status' => ['type' => 'string', 'enum' => JustificativaOrcamento::STATUS_COTA],
                            'eixo' => ['type' => ['string', 'null']],
                            'limite' => ['type' => ['integer', 'null'], 'description' => 'Limite do ciclo; null quando ausente ou ilimitado.'],
                            'restante' => ['type' => ['integer', 'null'], 'description' => 'Unidades livres agora; null quando a fonte está fora da cota.'],
                            'unidades_necessarias' => ['type' => 'integer', 'minimum' => 1],
                            'unidades_previstas' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Consumo previsto na execução. Zero se a cota não foi aplicada.'],
                            'origem' => ['type' => 'string', 'enum' => ['plano', 'trial']],
                            'reservada' => ['type' => 'boolean', 'const' => false],
                        ],
                    ],
                ],
            ],
            'Envelope' => [
                'type' => 'object',
                'description' => 'O envelope de TODA resposta, inclusive as de erro. Nada dentro de `data` '
                    .'pode reusar nome do envelope (`code`, `header`, `errors`).',
                'required' => ['code', 'code_message', 'header', 'data_count', 'data', 'errors'],
                'properties' => [
                    'code' => [
                        'type' => 'integer',
                        'description' => 'Erro de TRANSPORTE espelha o status HTTP (401, 403, 422, 429). A faixa '
                            .'6xx é reservada ao RESULTADO da consulta ("nada consta", "origem fora do ar").',
                    ],
                    'code_message' => ['type' => 'string'],
                    'header' => [
                        'type' => 'object',
                        'required' => ['billable', 'price', 'api_version', 'request_id'],
                        'properties' => [
                            'billable' => [
                                'type' => 'boolean',
                                'description' => 'Toda resposta declara se foi faturada, inclusive a que falhou.',
                            ],
                            'price' => [
                                'type' => 'number',
                                'description' => 'O que foi DEBITADO, não o de tabela. Sem cobrança é 0.0.',
                            ],
                            'api_version' => ['type' => 'string'],
                            'request_id' => [
                                'type' => 'string',
                                'format' => 'uuid',
                                'description' => 'É o número a citar no chamado, casa com a linha do nosso log.',
                            ],
                        ],
                    ],
                    'data_count' => ['type' => 'integer'],
                    'data' => [
                        'type' => 'array',
                        'description' => 'SEMPRE lista, mesmo com um item só: parser de objeto quebra no dia '
                            .'do segundo item.',
                        'items' => ['type' => 'object'],
                    ],
                    'site_receipts' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'Comprovantes da origem, quando ela emite.',
                    ],
                    'errors' => ['type' => 'array', 'items' => ['type' => 'string']],
                ],
            ],
        ];
    }
}
