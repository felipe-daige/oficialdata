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
 * Contrato de origem: `docs/plataforma/rpa/onr-ridigital.md` §1.3 (`ConsultaPesquisaPrevia_v4`).
 * Desenho ponta a ponta: `docs/plataforma/rpa/pesquisa-previa-arquitetura.md`.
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
            'Responde "em quais matrículas este CPF/CNPJ aparece", varrendo os cartórios de registro '
                .'de imóveis integrados ao ONR na UF escolhida. É a busca inversa: encontra o imóvel a '
                .'partir da pessoa, e não a pessoa a partir do imóvel.',
            'O resultado é INDÍCIO de titularidade, nunca confirmação. A prévia diz que o documento '
                .'consta na matrícula — não a que título ele consta. Quem responde "é dono?" é a '
                .'Pesquisa Qualificada, que é outro produto e cobra de novo.',
            'A resposta traz, além dos achados, a PROVA DE ALCANCE: quantos cartórios foram '
                .'efetivamente consultados, quantos estavam indisponíveis e quantos declararam acervo '
                .'incompleto. É o que separa "esta pessoa não tem imóvel" de "procuramos em 320 '
                .'cartórios e não achamos" — a segunda frase é a única que se sustenta num laudo.',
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
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) do alvo da busca. Aceita com ou sem máscara.',
                'exemplo' => '12345678000190',
            ],
            [
                'nome' => 'uf',
                'tipo' => 'string(2)',
                'obrigatorio' => true,
                'descricao' => '🔴 UMA UF por chamada — é assim que a origem funciona. Busca nacional são 26 '
                    .'chamadas e 26 cobranças. Ver a nota "Uma UF por pedido".',
                'exemplo' => 'SP',
            ],
            [
                'nome' => 'nome',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'Nome do alvo, quando conhecido. Ajuda a origem a desambiguar e volta na '
                    .'resposta como `pesquisado_nome`, para conferência.',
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
                'descricao' => '🔴 Cabeçalho HTTP, obrigatório: cada chamada protocola um ato e debita '
                    .'emolumento; sem esta chave um retry seu paga duas vezes. Janela de '
                    .(int) config('api.idempotencia.janela_horas', 24).' h. Nunca use CPF/CNPJ como '
                    .'chave — documento pessoal em header fica em log de acesso. Ver a nota "Repetir '
                    .'custa dinheiro de verdade".',
                'exemplo' => 'a3f1c9e2-7b40-4c11-9d8e-2f6b5a0c1d33',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Positiva` quando houve achado, `Negativa` quando não houve.'],
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => '🔴 Só é `true` quando a busca FECHOU sem achado. Negativa provisória (`provisorio: true`) devolve `false` — ver a nota "Negativa provisória não é nada consta".'],
            ['caminho' => 'provisorio', 'tipo' => 'boolean', 'descricao' => 'A origem ainda está retentando cartório que não respondeu. O resultado pode mudar.'],
            ['caminho' => 'confianca', 'tipo' => 'string', 'descricao' => 'Sempre `INDICIO`. A prévia não confirma titularidade.'],
            ['caminho' => 'total_registros', 'tipo' => 'integer', 'descricao' => 'Quantos imóveis foram encontrados.'],
            ['caminho' => 'protocolo', 'tipo' => 'string', 'descricao' => 'Protocolo do pedido na origem. É a chave de reconciliação — guarde.', 'nulo' => true],
            ['caminho' => 'data_pesquisa', 'tipo' => 'string (ISO 8601)', 'descricao' => 'Quando a origem executou a busca.', 'nulo' => true],
            ['caminho' => 'uf', 'tipo' => 'string(2)', 'descricao' => 'UF efetivamente pesquisada.', 'nulo' => true],

            ['caminho' => 'pesquisado_nome', 'tipo' => 'string', 'descricao' => '🔴 QUEM a origem diz ter pesquisado, com a grafia do cadastro dela — não quem você mandou. Confira: nome trocado invalida a busca inteira.', 'nulo' => true],
            ['caminho' => 'pesquisado_documento', 'tipo' => 'string', 'descricao' => 'Documento efetivamente pesquisado, formatado. Mesma conferência.', 'nulo' => true],
            ['caminho' => 'nome_digitado_manualmente', 'tipo' => 'boolean', 'descricao' => '🔴 NÃO use como prova de identidade. A origem repete no resultado o nome que foi enviado no pedido, sem conferi-lo contra o documento — a única chave da busca é o CPF/CNPJ.'],

            ['caminho' => 'imoveis[]', 'tipo' => 'array', 'descricao' => '🔴 Um item por MATRÍCULA EM QUE O DOCUMENTO APARECE — não é uma lista de imóveis do pesquisado. A origem não qualifica o papel: pode ser proprietário atual, ex-proprietário, cônjuge que deu anuência, fiador, usufrutuário, credor ou herdeiro. Não há data de ato no retorno. Confirmação de titularidade atual só por Pesquisa Qualificada ou certidão de inteiro teor.'],
            ['caminho' => 'imoveis[].matricula', 'tipo' => 'string', 'descricao' => '🔴 `null` quando a origem devolveu "matrícula não informada" — que NÃO é o mesmo que "não tem". Nesse caso só a Pesquisa Qualificada resolve, e ela cobra de novo.', 'nulo' => true],
            ['caminho' => 'imoveis[].cartorio', 'tipo' => 'string', 'descricao' => 'Serventia onde a ocorrência foi encontrada.', 'nulo' => true],
            ['caminho' => 'imoveis[].cns', 'tipo' => 'string', 'descricao' => 'Código Nacional de Serventia do cartório.', 'nulo' => true],
            ['caminho' => 'imoveis[].uf', 'tipo' => 'string(2)', 'descricao' => 'UF da serventia.', 'nulo' => true],
            ['caminho' => 'imoveis[].acervo_incompleto', 'tipo' => 'boolean', 'descricao' => 'O cartório declarou acervo incompleto. Um achado daqui vale menos que um de cartório íntegro.'],
            ['caminho' => 'imoveis[].indisponivel', 'tipo' => 'boolean', 'descricao' => 'O cartório não respondeu nesta corrida.'],

            // O objeto ganha linha própria, como `imoveis[]`: sem ela a tabela abria um bloco
            // `cobertura.*` sem dizer o que o bloco é, e é justamente ele que sustenta o laudo.
            ['caminho' => 'cobertura', 'tipo' => 'object', 'descricao' => 'A PROVA DE ALCANCE da busca: onde se procurou e o quanto disso respondeu. É o que separa "não tem imóvel" de "procuramos e não achamos".'],
            ['caminho' => 'cobertura.cartorios_consultados', 'tipo' => 'integer', 'descricao' => 'Serventias DISTINTAS que responderam. Confere com o "Total de cartórios pesquisados" do relatório oficial do ONR.'],
            ['caminho' => 'cobertura.linhas_na_origem', 'tipo' => 'integer', 'descricao' => 'Linhas devolvidas pela origem. Passa do total de serventias sempre que há ocorrência: a serventia que acha volta repetida, uma linha por matrícula. Só serve para conferir a paginação (`leitura_parcial`).'],
            ['caminho' => 'cobertura.cartorios_na_origem', 'tipo' => 'integer', 'descricao' => 'Idêntico a `linhas_na_origem`. Mantido por compatibilidade; o nome engana e não deve ser usado como contagem de cartórios.'],
            ['caminho' => 'cobertura.indisponiveis', 'tipo' => 'integer', 'descricao' => 'Quantas estavam fora do ar.'],
            ['caminho' => 'cobertura.acervo_incompleto', 'tipo' => 'integer', 'descricao' => 'Quantas declararam acervo incompleto.'],
            ['caminho' => 'cobertura.leitura_parcial', 'tipo' => 'boolean', 'descricao' => '🔴 `true` quando lemos MENOS do que a origem declara existir. Um "nada consta" com leitura parcial não é conclusivo.'],
            ['caminho' => 'cobertura.retries_pendentes', 'tipo' => 'boolean', 'descricao' => 'A origem ainda não fechou a busca.'],
            ['caminho' => 'cobertura.retries_executados', 'tipo' => 'integer', 'descricao' => 'Quantas retentativas a origem já fez.'],

            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Resumo em português do que aconteceu, pronto para exibir ao usuário final.'],
            ['caminho' => 'site_receipts[]', 'tipo' => 'array<string>', 'descricao' => 'Comprovante oficial arquivado: a tela do ONR impressa, com protocolo e data. É a peça que o cliente anexa ao processo.'],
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
                'consultar_daqui_s' => 72,
            ]],
            'site_receipts' => [],
            'errors' => [],
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Repetir custa dinheiro de verdade',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Esta não é uma consulta comum. Cada chamada PROTOCOLA UM ATO no cartório e debita o '
                        .'emolumento do saldo pré-pago. Não existe estorno depois do ato: se você repetir, '
                        .'você paga de novo.',
                    'Por isso o cabeçalho `Idempotency-Key` é obrigatório e não opcional. Mande a mesma chave e a mesma '
                        .'resposta volta, sem novo protocolo e sem nova cobrança. Chave nova é pedido novo.',
                    '🔴 Cuidado com retry automático de biblioteca HTTP. Um timeout de rede do SEU lado não '
                        .'significa que o pedido não foi protocolado do NOSSO — significa só que você não viu '
                        .'a resposta. Reenvie com a MESMA chave, nunca com uma nova.',
                ],
            ],
            [
                // 🔴 Título e corpo DERIVAM da tabela de preço, nunca de número escrito à mão. Em
                // 2026-08-21 a margem do ONR virou por tier de assinatura e os valores mudaram no
                // mesmo dia: um "R$ 12,19 a R$ 195,82" fixo aqui já teria virado mentira, dentro da
                // própria página que exibe a tabela certa logo abaixo.
                'titulo' => 'Uma UF por pedido, e o preço varia '.$this->dispersaoPreco().'×',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A origem busca por estado, não nacionalmente. Uma varredura Brasil inteiro são 26 '
                        .'chamadas e 26 cobranças — não existe parâmetro que faça isso numa só.',
                    'E o preço é emolumento de cartório, fixado por lei ESTADUAL, mais a nossa margem: '
                        .'entre a UF mais barata e a mais cara há '.$this->dispersaoPreco().' vezes de '
                        .'diferença. Orçar antes de disparar não é boa prática, é requisito.',
                    'O Maranhão está fora: a origem devolve emolumento R$ 0,00, e valor zero significa '
                        .'DESCONHECIDO, nunca grátis. Vender por R$ 0,00 seria prejuízo silencioso, então a '
                        .'UF não se oferece — falhamos fechado em vez de virar surpresa na fatura.',
                ],
            ],
            [
                'titulo' => 'Negativa provisória não é "nada consta"',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O ONR retenta cartório que não respondeu. Enquanto `cobertura.retries_pendentes` for '
                        .'`true`, a busca não fechou e o resultado ainda pode mudar.',
                    'Nesse estado, `nada_consta` volta `false` mesmo sem achado nenhum — de propósito. '
                        .'`nada_consta: true` é conclusão, e conclusão dispara evidência de ausência em laudo. '
                        .'Entregar como definitivo o que a origem ainda não fechou é vender conclusão que '
                        .'ninguém deu.',
                    'Mesma lógica para `cobertura.leitura_parcial`: se lemos menos cartórios do que a origem '
                        .'declara existir, um "não achamos" não cobre o estado inteiro.',
                ],
            ],
            [
                'titulo' => 'Confira quem foi pesquisado',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A resposta traz `pesquisado_nome` e `pesquisado_documento` — quem a ORIGEM diz ter '
                        .'pesquisado, com a grafia do cadastro dela. Pode divergir do que você mandou.',
                    'Divergência real já medida: alvo "JOAO PEDRO SCOZZAFAVE SALOMAO" e origem devolvendo '
                        .'"João Salomão". Um documento com um dígito diferente invalida a busca inteira, e sem '
                        .'esses dois campos ninguém percebe. Compare programaticamente antes de arquivar.',
                ],
            ],
            [
                'titulo' => 'Matrícula nula não é ausência de imóvel',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Um item de `imoveis[]` com `matricula: null` significa que a origem devolveu "matrícula '
                        .'não informada". O imóvel EXISTE e o documento consta nele; o que falta é o número.',
                    'Tratar isso como "não achou" é o erro de leitura mais caro deste contrato. Para obter o '
                        .'número é preciso a Pesquisa Qualificada, que é outro pedido e outra cobrança.',
                ],
            ],
            [
                'titulo' => 'Finalidade é declaração legal',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O campo `imovel_finalidade` é declarado AO CARTÓRIO. Não é preferência técnica nem '
                        .'filtro de busca. 🔴 Não confunda com `finalidade`, que é outra coisa: a declaração '
                        .'de LGPD exigida para cadastrar uma pessoa física, texto livre, que fica na trilha '
                        .'de auditoria e não vai ao cartório.',
                    '🔴 O valor `3` afirma que o solicitante É titular de direito real sobre o imóvel. Due '
                        .'diligence de imóvel de terceiro não é titularidade — marcar `3` ali é declaração '
                        .'falsa feita em nome do seu cliente. Por isso o padrão é `2`.',
                ],
            ],
            [
                'titulo' => 'Resultado é indício, não titularidade',
                'nivel' => 'info',
                'paragrafos' => [
                    'A prévia responde "este documento aparece nesta matrícula". Aparecer não é ser dono: '
                        .'pode ser credor hipotecário, parte em averbação, ex-proprietário numa cadeia '
                        .'dominial.',
                    '`confianca` volta sempre `INDICIO`, e não existe valor que a faça voltar diferente. '
                        .'Quem confirma é a Pesquisa Qualificada.',
                ],
            ],
            [
                'titulo' => 'São ~50 pedidos por hora, e eles entram em fila',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A origem atende um pedido de cada vez: a sessão do portal do ONR é única, e dois '
                        .'pedidos simultâneos se atropelariam no meio de um ato pago. Por isso as chamadas '
                        .'passam enfileiradas, uma a uma, a cerca de 50 por hora.',
                    'O limite é FÍSICO, não uma cota comercial — e não recusa ninguém: mandar 200 alvos '
                        .'funciona, eles só são atendidos em ordem, ao longo de uma tarde. Cada um responde '
                        .'`202` na hora, com o protocolo, e você acompanha por `GET /v1/consultas/{protocolo}` '
                        .'ou pelo webhook.',
                    'O número vive em `limites.teto_hora`, que o orçamento devolve — não é preciso '
                        .'descobrir na prática. Se o seu volume for maior que isso de forma sustentada, fale '
                        .'com a gente antes de contratar: ampliar a capacidade é operacional do nosso lado e '
                        .'não muda uma linha da sua integração.',
                ],
            ],
            [
                'titulo' => 'Alcance temporal',
                'nivel' => 'info',
                'paragrafos' => [
                    'A busca alcança registros a partir de '.$this->registroMinimoBr().'. O que é anterior '
                        .'está em livro de transcrição, fora da base indexada — e não aparece por nenhum '
                        .'parâmetro.',
                ],
            ],
            [
                'titulo' => 'Comprovante nos dois desfechos',
                'nivel' => 'info',
                'paragrafos' => [
                    '`site_receipts[]` traz a tela do ONR impressa, com protocolo e data. Ela sai tanto no '
                        .'achado quanto no "nada consta" — a prova de que a busca foi feita vale exatamente '
                        .'nos casos em que não se achou nada.',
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
     * 🔴 **Duas medições, e a de produção vence quando existe.**
     *
     * O lote 351 (docs/plataforma/rpa/playbook-rpa-novo.md §Fase 5) cronometrou UMA execução: 72 s
     * do clique ao comprovante, ~53 s deles a origem pensando. É medição de verdade, mas de uma
     * amostra — não sabe de fila, de throttle nem do dia em que o PNB está lento. Assim que houver
     * 20 execuções por API em 30 dias, o percentil real substitui o número único; até lá o 72 s
     * segura o campo, porque um número medido uma vez ainda é melhor do que "não medido".
     *
     * O p95 continua `null` até a produção dar amostras: chutá-lo seria SLA que ninguém verificou.
     */
    public function limites(): array
    {
        $medido = app(LatenciaFonteService::class)->medir((string) $this->chaveFonte());

        return [
            'latencia_p50_s' => $medido['latencia_p50_s'] ?? 72,
            'latencia_p95_s' => $medido['latencia_p95_s'],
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
