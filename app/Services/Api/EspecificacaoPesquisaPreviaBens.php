<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Consultas\FonteRegistry;

/**
 * Pesquisa Prévia de Bens (ONR) — a PRIMEIRA API própria, e por enquanto a única.
 *
 * 🔴 **É 100% nossa.** Não é InfoSimples revendida: o RPA fala direto com o portal do ONR usando
 * a nossa conta PJ e o nosso saldo pré-pago de emolumento. É o que dá margem e é o que justifica
 * documentar neste nível.
 *
 * Todo número aqui é MEDIDO, e o docblock diz onde. Onde não foi medido, o campo é `null` e a
 * página escreve "não medido" — inventar latência é prometer SLA que ninguém verificou.
 *
 * Contrato de origem: `docs/provedores/onr/onr-ridigital.md` §1.3 (`ConsultaPesquisaPrevia_v4`).
 * Desenho ponta a ponta: `docs/provedores/onr/pesquisa-previa-arquitetura.md`.
 */
class EspecificacaoPesquisaPreviaBens implements EspecificacaoApi
{
    public function __construct(private readonly FonteRegistry $registry) {}

    public function slug(): string
    {
        return 'pesquisa-previa-bens';
    }

    public function chaveFonte(): ?string
    {
        return 'pesquisa_previa_bens';
    }

    public function nome(): string
    {
        return 'Pesquisa Prévia de Bens';
    }

    public function versao(): string
    {
        return 'v1';
    }

    public function resumo(): string
    {
        return 'Busca reversa de imóveis por CPF/CNPJ nos cartórios de registro de imóveis de um estado.';
    }

    public function descricao(): array
    {
        return [
            'Busca matrículas em que um CPF ou CNPJ aparece nos cartórios de registro de imóveis do estado escolhido.',
            'A pesquisa roda em segundo plano: o POST devolve um protocolo e o GET busca o resultado por ele. Acompanhar não cobra de novo.',
            'Achar o documento em uma matrícula não confirma propriedade atual. O resultado também diz quais cartórios responderam e quais têm acervo incompleto.',
        ];
    }

    public function orgao(): array
    {
        $marca = (array) config('orgaos.marcas.onr', []);

        return [
            'nome' => (string) ($marca['nome'] ?? 'Operador Nacional do Registro (ONR)'),
            'site' => is_string($marca['site'] ?? null) ? $marca['site'] : null,
            'logo' => is_string($marca['logo'] ?? null) ? $marca['logo'] : null,
        ];
    }

    /**
     * BETA desde 2026-08-31.
     *
     * Ficou `em-construcao` até aqui por um motivo que deixou de existir: `/v1/*` respondia `500`
     * em produção (`bootstrap/app.php` não era bind-mount, então o alias `api.log` não existia no
     * container). Com a porta no ar e o caminho provado ponta a ponta, manter o selo faria a tela
     * de emissão desabilitar a única API que já cobra desde 2026-08-22.
     */
    public function estado(): string
    {
        return self::BETA;
    }

    public function integravel(): bool
    {
        return true;
    }

    public function metodo(): string
    {
        return 'POST';
    }

    public function caminho(): string
    {
        return '/v1/consultas/pesquisa-previa-bens';
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) da pessoa ou empresa pesquisada. Aceita com ou sem pontuação.',
                'exemplo' => '12345678000190',
            ],
            [
                'nome' => 'uf',
                'tipo' => 'string(2)',
                'obrigatorio' => true,
                'descricao' => 'Informe um estado por pedido, por exemplo SP. Cada estado pesquisado tem uma cobrança separada.',
                'exemplo' => 'SP',
            ],
            [
                'nome' => 'nome',
                'tipo' => 'string',
                'obrigatorio' => false,
                // A origem (ONR) exige o nome do pesquisado. Para CNPJ, a razão social da Receita
                // supre (`PesquisaPreviaBensFonte::nomeDoAlvo`); para CPF não há fonte grátis, então
                // a API recusa na entrada sem ele (`ExecutarConsultaController`).
                'obrigatorio_pf' => true,
                'descricao' => 'Nome do alvo. **Obrigatório quando `cpf_cnpj` é um CPF** (a origem não aceita o '
                    .'pedido sem ele) — a chamada sem nome é recusada com 422, sem cobrança. Para CNPJ é opcional: '
                    .'usamos a razão social da Receita Federal. Volta na resposta como `pesquisado_nome`, para conferência.',
                'exemplo' => 'EMPRESA EXEMPLO LTDA',
            ],
            [
                // 🔴 `imovel_finalidade`, e NÃO `finalidade`, pelo mesmo motivo das duas do RI Digital:
                // `finalidade` já é nome próprio do controller — a declaração de LGPD do cadastro de
                // pessoa física, um texto livre. Publicar um integer com esse nome fazia a chamada do
                // exemplo desta spec morrer em `422` ("The finalidade field must be a string") e, quando
                // enviada como texto, ser lida como LGPD e nunca chegar ao cartório. Ver
                // {@see \App\Support\Api\CamposDeAlvo::PROPRIOS}.
                'nome' => 'imovel_finalidade',
                'tipo' => 'integer',
                'obrigatorio' => false,
                'descricao' => 'Declaração AO CARTÓRIO, não preferência técnica. `1` = avaliação de crédito · '
                    .'`2` = investigação jurídica sobre o imóvel e sua titularidade (padrão) · `3` = o '
                    .'solicitante É titular de direito real. Ver a nota "Finalidade é declaração legal".',
                'exemplo' => 2,
            ],
            [
                'nome' => 'Idempotency-Key',
                'tipo' => 'header (UUID)',
                'obrigatorio' => true,
                'descricao' => 'Cabeçalho obrigatório. Use um UUID por pedido e mantenha a mesma chave ao repetir o mesmo POST por falha de conexão. A proteção vale por '
                    .(int) config('api.idempotencia.janela_horas', 24).' horas. Não use CPF/CNPJ como chave.',
                'exemplo' => 'a3f1c9e2-7b40-4c11-9d8e-2f6b5a0c1d33',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Positiva` quando houve achado, `Negativa` quando não houve.'],
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => '`true` quando a busca terminou sem registros encontrados. Confira também as limitações de cobertura.'],
            ['caminho' => 'provisorio', 'tipo' => 'boolean', 'descricao' => '`true` quando ainda há respostas pendentes na origem. O resultado pode mudar.'],
            ['caminho' => 'confianca', 'tipo' => 'string', 'descricao' => 'Sempre `INDICIO`. A prévia não confirma titularidade.'],
            ['caminho' => 'total_registros', 'tipo' => 'integer', 'descricao' => 'Quantidade de ocorrências encontradas nas matrículas.'],
            ['caminho' => 'protocolo', 'tipo' => 'string', 'descricao' => 'Protocolo do ONR. Pode ser diferente do protocolo de acompanhamento recebido no POST.', 'nulo' => true],
            ['caminho' => 'data_pesquisa', 'tipo' => 'string (ISO 8601)', 'descricao' => 'Quando a origem executou a busca.', 'nulo' => true],
            ['caminho' => 'uf', 'tipo' => 'string(2)', 'descricao' => 'UF efetivamente pesquisada.', 'nulo' => true],

            ['caminho' => 'pesquisado_nome', 'tipo' => 'string', 'descricao' => 'Nome retornado pela origem. Confira junto com o documento.', 'nulo' => true],
            ['caminho' => 'pesquisado_documento', 'tipo' => 'string', 'descricao' => 'CPF/CNPJ pesquisado, com pontuação. Compare com o documento enviado.', 'nulo' => true],
            ['caminho' => 'nome_digitado_manualmente', 'tipo' => 'boolean', 'descricao' => '`true` quando a origem apenas repetiu o nome informado no pedido, sem confirmar a identidade.'],

            ['caminho' => 'imoveis[]', 'tipo' => 'array', 'descricao' => 'Matrículas em que o documento aparece. A lista não confirma que a pessoa seja proprietária atual.'],
            ['caminho' => 'imoveis[].matricula', 'tipo' => 'string', 'descricao' => 'Número da matrícula. `null` significa que o cartório não informou o número.', 'nulo' => true],
            ['caminho' => 'imoveis[].cartorio', 'tipo' => 'string', 'descricao' => 'Nome do cartório onde o registro foi encontrado.', 'nulo' => true],
            ['caminho' => 'imoveis[].cns', 'tipo' => 'string', 'descricao' => 'Código Nacional de Serventia do cartório.', 'nulo' => true],
            ['caminho' => 'imoveis[].uf', 'tipo' => 'string(2)', 'descricao' => 'Estado do cartório.', 'nulo' => true],
            ['caminho' => 'imoveis[].acervo_incompleto', 'tipo' => 'boolean', 'descricao' => '`true` quando o cartório informou que sua base de registros está incompleta.'],
            ['caminho' => 'imoveis[].indisponivel', 'tipo' => 'boolean', 'descricao' => '`true` quando o cartório não respondeu nesta pesquisa.'],

            // O objeto ganha linha própria, como `imoveis[]`: sem ela a tabela abria um bloco
            // `cobertura.*` sem dizer o que o bloco é, e é justamente ele que sustenta o laudo.
            ['caminho' => 'cobertura', 'tipo' => 'object', 'descricao' => 'Informa o alcance da pesquisa e as limitações dos dados.'],
            ['caminho' => 'cobertura.cartorios_consultados', 'tipo' => 'integer', 'descricao' => 'Quantidade de cartórios distintos que responderam à pesquisa.'],
            ['caminho' => 'cobertura.linhas_na_origem', 'tipo' => 'integer', 'descricao' => 'Quantidade de linhas retornadas pela origem. Um cartório pode aparecer em várias linhas.'],
            ['caminho' => 'cobertura.cartorios_na_origem', 'tipo' => 'integer', 'descricao' => 'Campo antigo, igual a `linhas_na_origem`. Para contar cartórios, use `cartorios_consultados`.'],
            ['caminho' => 'cobertura.indisponiveis', 'tipo' => 'integer', 'descricao' => 'Quantidade de cartórios que não responderam.'],
            ['caminho' => 'cobertura.acervo_incompleto', 'tipo' => 'integer', 'descricao' => 'Quantidade de cartórios com base de registros incompleta.'],
            ['caminho' => 'cobertura.leitura_parcial', 'tipo' => 'boolean', 'descricao' => '`true` quando parte dos dados da origem não foi lida. Um resultado sem registros pode ser incompleto.'],
            ['caminho' => 'cobertura.retries_pendentes', 'tipo' => 'boolean', 'descricao' => 'A origem ainda não fechou a busca.'],
            ['caminho' => 'cobertura.retries_executados', 'tipo' => 'integer', 'descricao' => 'Quantas retentativas a origem já fez.'],

            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Resumo em português do que aconteceu, pronto para exibir ao usuário final.'],
            ['caminho' => 'site_receipts[]', 'tipo' => 'array<string>', 'descricao' => 'Links dos comprovantes oficiais. Ficam na raiz da resposta, fora de `data`.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '12345678000190',
            'uf' => 'SP',
            'nome' => 'EMPRESA EXEMPLO LTDA',
            'imovel_finalidade' => 2,
        ];
    }

    /**
     * 🔴 **`202`, e não o `200` que esta spec publicou até 2026-08-31.**
     *
     * O exemplo antigo mostrava a busca inteira (`imoveis[]`, `cobertura{}`) devolvida na hora,
     * junto de um parâmetro `timeout` que o endpoint nunca leu — resposta que NENHUMA chamada
     * produzia. Quem escreveu o cliente por ele esperava um corpo que não vem.
     *
     * O `202` é decisão da §4.2 do padrão: a consulta roda na fila, e segurar a conexão até a
     * origem responder é o que deixa pedido órfão PAGO quando o PHP-FPM desiste. O resultado
     * completo — os campos de `camposResposta()` — chega no `GET /v1/consultas/{protocolo}`.
     */
    public function exemploResposta(): array
    {
        return [
            'code' => 202,
            'code_message' => 'Consulta aceita e em execução.',
            'header' => ['billable' => true, 'price' => 12.19, 'api_version' => 'v1'],
            'data_count' => 1,
            'data' => [[
                'protocolo' => '4713',
                'estado' => 'processando',
                'consultar_em' => '/v1/consultas/4713',
                'intervalo_consulta_segundos' => 76,
            ]],
            'site_receipts' => [],
            'errors' => [],
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Como evitar pedidos duplicados',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O POST inicia a pesquisa e desconta o valor do saldo. O GET apenas acompanha o pedido, sem nova cobrança.',
                    'Mande uma `Idempotency-Key` em cada pedido. Se a conexão falhar, repita o POST com a mesma chave e os mesmos dados, dentro de '.(int) config('api.idempotencia.janela_horas', 24).' horas. Chave nova cria outro pedido e cobra de novo.',
                    'Recebeu o protocolo? Acompanhe pelo GET. Não reenvie o CPF/CNPJ.',
                ],
            ],
            [
                'titulo' => 'Cada estado tem um preço',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Cada pedido pesquisa um estado. Para pesquisar em outro, faça um novo pedido, com cobrança separada.',
                    'Confira o valor no orçamento antes de iniciar. O preço é o emolumento do cartório mais a margem do seu plano.',
                    'O Maranhão está fora da venda: a origem devolve emolumento R$ 0,00, que é preço desconhecido, não gratuito.',
                ],
            ],
            [
                'titulo' => 'Quando o resultado ainda é provisório',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Se `provisorio` ou `cobertura.retries_pendentes` vier `true`, o ONR ainda tem respostas pendentes. Não trate esse resultado como nada consta definitivo, mesmo sem registros.',
                    'Se `cobertura.leitura_parcial` vier `true`, nem todos os dados da origem foram lidos. Marque o resultado como incompleto do seu lado.',
                ],
            ],
            [
                'titulo' => 'Confira o documento pesquisado',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Compare `pesquisado_documento` com o CPF/CNPJ enviado. `pesquisado_nome` mostra o nome retornado pela origem e pode ter diferenças de grafia.',
                    'Se `nome_digitado_manualmente` vier `true`, o nome foi informado no pedido e não serve como confirmação de identidade.',
                ],
            ],
            [
                'titulo' => 'Quando a matrícula vem sem número',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Item com `matricula: null` é ocorrência sem o número informado pelo cartório. Não descarte como se nada tivesse sido achado.',
                    'Para chegar ao número, contrate uma Pesquisa Qualificada à parte.',
                ],
            ],
            [
                'titulo' => 'Informe o motivo correto da pesquisa',
                'nivel' => 'atencao',
                'paragrafos' => [
                    '`imovel_finalidade` informa o motivo ao cartório. O padrão `2` significa investigação jurídica sobre o imóvel e sua titularidade. O valor `3` só se aplica quando o solicitante é titular de direito real sobre o imóvel.',
                    '`finalidade` é outro campo: um texto com o motivo da pesquisa, exigido para cadastrar um CPF novo. Ele não substitui `imovel_finalidade`.',
                ],
            ],
            [
                'titulo' => 'Encontrar uma matrícula não confirma propriedade atual',
                'nivel' => 'info',
                'paragrafos' => [
                    'A pesquisa acha matrículas em que o documento aparece. A pessoa pode ser proprietária, ex-proprietária ou ter outra relação com o imóvel.',
                    'Por isso `confianca` vem sempre como `INDICIO`. Para confirmar titularidade, use a Pesquisa Qualificada.',
                ],
            ],
            [
                'titulo' => 'A pesquisa pode levar alguns minutos',
                'nivel' => 'info',
                'paragrafos' => [
                    'Os pedidos entram em fila. `limites.teto_hora` diz a capacidade; acima dela a espera cresce.',
                    'A resposta `202` traz o protocolo e `intervalo_consulta_segundos`. Espere esse intervalo e busque o resultado com GET — é orientação de espera, não prazo garantido.',
                ],
            ],
            [
                'titulo' => 'Período dos registros',
                'nivel' => 'info',
                'paragrafos' => [
                    'A busca alcança registros a partir de '.$this->registroMinimoBr().'. Registro anterior, em livro de transcrição, fica fora dessa pesquisa.',
                ],
            ],
            [
                'titulo' => 'Comprovante da pesquisa',
                'nivel' => 'info',
                'paragrafos' => [
                    '`site_receipts` traz os comprovantes da pesquisa, inclusive quando nada foi encontrado. Leia na raiz do JSON, fora de `data`.',
                ],
            ],
        ];
    }

    public function precos(array $contexto = []): array
    {
        $fonte = $this->registry->get((string) $this->chaveFonte());
        $out = [];
        foreach ((array) config('rpa.onr.ufs_com_cobertura', []) as $uf) {
            $uf = (string) $uf;
            // Preço vem de `precoPara()`, o MESMO método que a venda usa. Uma tabela paralela aqui
            // divergiria em silêncio, e o cliente veria na doc um valor diferente do da fatura.
            //
            // 🔴 `$contexto` (com `user_id`) tem de chegar até aqui: `MargemOnrResolver::paraAlvo`
            // resolve a margem pelo TIER do comprador, e sem `user_id` devolve `PADRAO_PCT` (25%,
            // o mais caro). Na área logada nós sabemos quem está olhando — omitir seria publicar
            // preço de outro tier para quem paga menos.
            $out[$uf] = $fonte !== null && method_exists($fonte, 'precoPara')
                ? $fonte->precoPara(array_merge($contexto, [
                    'uf' => $uf,
                    // Mesma razão do `EspecificacaoApiBase::precos()`: página de API publica preço
                    // de API. O canal vence o tier no `MargemOnrResolver`, então sem esta chave o
                    // card mostraria os 5% do Corporativo onde a fatura cobra os 10% do canal.
                    'canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API,
                ]))
                : null;
        }

        return $out;
    }

    /**
     * 🔴 **Duas medições, e a da API vence quando existe.**
     *
     * Até a API ter 20 execuções em 30 dias (`LatenciaFonteService` só conta lote com origem
     * `api`), o campo usa os pedidos FEITOS PELA TELA, que passam pelo mesmo robô e pela mesma
     * fila: 11 respondidos até 2026-10-08 (SP, MS, AL), do pedido à resposta, mediana 76 s,
     * média 80 s, mínimo 63 s, máximo 126 s. O p95 publicado é o máximo arredondado (130 s):
     * com 11 amostras não existe percentil 95 de verdade, e o máximo é o lado honesto.
     * Antes disso o campo dizia 72 s (uma execução, lote 351) e o p95 "não medido".
     *
     * Fora da conta: pedido que trava no pagamento e passa do `timeout_maximo_s` vira
     * `em_emissao` e é entregue pela varredura (`rpa:pesquisa-previa-entregar`), sem prazo.
     */
    public function limites(): array
    {
        $medido = app(LatenciaFonteService::class)->medir((string) $this->chaveFonte());

        return [
            'latencia_p50_s' => $medido['latencia_p50_s'] ?? 76,
            'latencia_p95_s' => $medido['latencia_p95_s'] ?? 130,
            // 🔴 PROMESSA declarada, não observação (decisão de 2026-09-01): a sessão do portal é
            // única por conta, o job serializa por ela (`WithoutOverlapping("rpa:conta:{conta}")`)
            // e 3600 / 72 ≈ 50. Lote maior entra em FILA, não é recusado. Sobe somando conta no
            // ONR (`RPA_ONR_CONTA`), que é variável de ambiente — a fila já é chaveada por conta.
            'teto_hora' => 50,
            'timeout_maximo_s' => (int) config('rpa.onr.espera_tela_segundos', 180),
        ];
    }

    /** Cobertura medida na origem, não copiada. @return array{ufs: int, cartorios: int, indisponiveis: int, medida_em: string|null, ufs_vendaveis: int} */
    public function cobertura(): array
    {
        $porUf = (array) config('rpa.onr.cobertura_por_uf', []);
        // Sem contexto de propósito: "em quantas UFs existe preço" não depende do tier de quem
        // pergunta. Só o VALOR varia por tier; a vendabilidade é a mesma para todo mundo.
        $vendaveis = count(array_filter($this->precos(), fn ($p) => $p !== null));

        return [
            'ufs' => count($porUf),
            'cartorios' => (int) array_sum(array_column($porUf, 'cartorios')),
            'indisponiveis' => (int) array_sum(array_column($porUf, 'indisponiveis')),
            'medida_em' => is_string(config('rpa.onr.cobertura_medida_em')) ? config('rpa.onr.cobertura_medida_em') : null,
            'ufs_vendaveis' => $vendaveis,
        ];
    }

    /**
     * Quantas vezes a UF mais cara custa em relação à mais barata, com uma casa.
     *
     * Sem contexto de comprador de propósito: a RAZÃO entre as pontas é praticamente a mesma em
     * qualquer tier (a margem é percentual e incide igual nas duas), e o texto da nota não deve
     * mudar de cliente para cliente. O que varia por tier é o VALOR, e ele está na tabela.
     */
    private function dispersaoPreco(): string
    {
        $validos = array_filter($this->precos(), fn ($p) => $p !== null && $p > 0);

        if ($validos === []) {
            return '—';
        }

        return number_format(max($validos) / min($validos), 1, ',', '.');
    }

    private function registroMinimoBr(): string
    {
        $iso = (string) config('rpa.onr.registro_minimo', '');

        try {
            return \Illuminate\Support\Carbon::parse($iso)->format('d/m/Y');
        } catch (\Throwable) {
            return $iso;
        }
    }
}
