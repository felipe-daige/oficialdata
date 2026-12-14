<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoMultiFonte;
use App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtNacionalFonte;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;

/**
 * Busca processual nacional por CPF/CNPJ — um documento, todos os tribunais com prova de busca
 * por documento, numa chamada só (Fase B do preço único da busca processual, 11/11/2026).
 *
 * 🔴 **A primeira spec com VÁRIAS fontes.** `chaveFonte()` é `null` de propósito: as rotas
 * genéricas, o acompanhamento e o consumo deduzem a API pela fonte do lote, e um lote desta busca
 * tem até 34 fontes — várias com spec própria (`tjsp_esaj_primeiro_grau`). Quem identifica o lote
 * é a marca `resultado_resumo.api_slug`, gravada no aceite.
 *
 * Nasce fechada (`integravel() = false`, `somenteAdmin() = true`): antes de abrir, medir quantas
 * buscas por hora a VPS aguenta e o custo real de captcha (medidos em 11–12/11/2026). Preço
 * fixado em `config('api.busca_nacional')`.
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md.
 */
class EspecificacaoBuscaProcessualNacional extends EspecificacaoApiBase implements EspecificacaoMultiFonte
{
    public const SLUG = 'busca-processual-nacional';

    public function slug(): string
    {
        return self::SLUG;
    }

    public function chaveFonte(): ?string
    {
        return null;
    }

    public function somenteAdmin(): bool
    {
        return true;
    }

    public function fontesPara(string $tipoPessoa, int $userId): array
    {
        return $this->comporFontes(app(ComposicaoVarreduraJudicial::class), $tipoPessoa, $userId);
    }

    public function fontesPrevistas(ComposicaoVarreduraJudicial $composicao, string $tipoPessoa): array
    {
        return $this->comporFontes($composicao, $tipoPessoa, 0, todasReservas: true);
    }

    private function comporFontes(ComposicaoVarreduraJudicial $composicao, string $tipoPessoa, int $userId, bool $todasReservas = false): array
    {
        // `fontes_fora`: tribunal tirado da busca até ser consertado (Projudi TJPR/TJBA, 11/11/2026).
        // Daqui sai o plano do aceite E do orçamento, então os dois concordam sem repetir a lista.
        $fora = (array) config('api.busca_nacional.fontes_fora', []);

        $fontes = array_values(array_filter(
            $composicao->paraPessoa($tipoPessoa, $userId, $fora, $todasReservas)['fontes'],
            fn (string $chave) => ! in_array($chave, $fora, true),
        ));

        return [...$fontes, ...$this->ceatDigital($fora, $todasReservas), ...$this->ceatFisica($fora, $todasReservas)];
    }

    /**
     * CEAT Digital das 24 regiões (13/11/2026), depois dos tribunais da composição: a Justiça do
     * Trabalho não tem busca processual por documento sem login, e a certidão é a porta que lista as
     * ações do CPF/CNPJ. Só com `api.busca_nacional.ceat_digital` e o gate da direta de pé; a
     * aplicabilidade por região (egresso) a matriz decide no aceite.
     *
     * @param  list<string>  $fora
     * @return list<string>
     */
    private function ceatDigital(array $fora, bool $incluirIndisponiveis): array
    {
        if (! config('api.busca_nacional.ceat_digital', false)) {
            return [];
        }

        $registry = app(\App\Services\Consultas\FonteRegistry::class);

        return array_values(array_filter(
            CeatDigitalTrtNacionalFonte::chaves(),
            fn (string $chave) => ! in_array($chave, $fora, true)
                && ($incluirIndisponiveis ? $registry->get($chave) !== null : ($registry->get($chave)?->pronta() ?? false)),
        ));
    }

    /**
     * CEAT física (16/11/2026), depois da Digital: o acervo trabalhista anterior ao PJe, só nos TRTs em
     * que a CEAT oficial não é o app do PJe (`CeatTrtNacionalFonte::TRTS`). Só com
     * `api.busca_nacional.ceat_fisica` e o gate da `ceat_trt_direta`; o caminho por TRT a matriz
     * decide no aceite. Spec §11.
     *
     * @param  list<string>  $fora
     * @return list<string>
     */
    private function ceatFisica(array $fora, bool $incluirIndisponiveis): array
    {
        if (! config('api.busca_nacional.ceat_fisica', false)) {
            return [];
        }

        $registry = app(\App\Services\Consultas\FonteRegistry::class);

        return array_values(array_filter(
            \App\Services\Consultas\Fontes\Advocacia\CeatTrtNacionalFonte::chaves(),
            fn (string $chave) => ! in_array($chave, $fora, true)
                && ($incluirIndisponiveis || ($registry->get($chave)?->pronta() ?? false))
                && ($registry->get($chave)?->temCaminhoProprio() ?? false),
        ));
    }

    /**
     * Mapa e tabela de tribunais da página da documentação (12/11/2026): a mesma composição de
     * `fontesPara`, menos `fontes_fora`. A view só desenha a seção quando este método existe.
     */
    public function coberturaTribunais(): array
    {
        return app(\App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class)->montar();
    }

    public function nome(): string
    {
        return 'Busca processual nacional por CPF/CNPJ';
    }

    public function resumo(): string
    {
        return 'Processos de um CPF ou CNPJ em todos os tribunais que aceitam busca por documento, numa chamada só.';
    }

    public function descricao(): array
    {
        return [
            'Uma chamada consulta, para o mesmo documento, todos os tribunais em que a busca por '
                .'CPF/CNPJ foi provada: e-SAJ, eproc, Projudi, PJe, os sistemas da Bahia, o TJMT e o TRF4. '
                .'A lista vem da mesma composição da busca de processos da plataforma.',
            'A consulta é assíncrona: o aceite devolve um protocolo, e o resultado se acompanha em '
                .'`GET /v1/consultas/{protocolo}` no intervalo recomendado.',
        ];
    }

    protected function jurisdicao(): array
    {
        return ['BR'];
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) da parte. Com ou sem máscara.',
                'exemplo' => '02558157000162',
            ],
            [
                'nome' => 'nome',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'Nome da pessoa, para CPF. Tribunal que exige o nome e não o recebe fica de fora, '
                    .'sem cobrança.',
            ],
            [
                'nome' => 'cliente_id',
                'tipo' => 'integer',
                'obrigatorio' => false,
                'descricao' => 'A quem o alvo consultado fica associado no seu cadastro. Omitido, vale a empresa própria.',
            ],
            [
                'nome' => 'nova_busca',
                'tipo' => 'boolean',
                'obrigatorio' => false,
                'descricao' => 'Dentro de 24 h do mesmo documento devolvemos o resultado guardado por um preço '
                    .'reduzido, sem rodar a busca de novo. `true` força uma busca nova, pelo preço cheio.',
                'exemplo' => false,
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'protocolo', 'tipo' => 'string', 'descricao' => 'Protocolo da consulta.'],
            ['caminho' => 'documento', 'tipo' => 'string', 'descricao' => 'Documento consultado, mascarado (`***0162`).'],
            ['caminho' => 'tipo_pessoa', 'tipo' => 'string', 'descricao' => '`PF` ou `PJ`.'],
            ['caminho' => 'consultado_em', 'tipo' => 'string', 'descricao' => 'Quando a busca rodou. Num resultado reaproveitado, é a data da busca original.'],
            ['caminho' => 'reaproveitado', 'tipo' => 'boolean', 'descricao' => '`true` quando o resultado é o de uma busca do mesmo documento nas últimas 24 h.'],
            ['caminho' => 'protocolo_origem', 'tipo' => 'string', 'descricao' => 'Protocolo da busca original, quando reaproveitado.', 'nulo' => true],
            ['caminho' => 'complemento_de', 'tipo' => 'string', 'descricao' => 'Protocolo da busca anterior que esta completou (consultou de novo só os tribunais que lá falharam).', 'nulo' => true],
            ['caminho' => 'resumo.tribunais_previstos', 'tipo' => 'integer', 'descricao' => 'Pesquisas que a busca pretendia fazer: uma por linha de `tribunais[]` (tribunal, grau e sistema). Um tribunal com dois graus ou dois sistemas conta mais de uma.'],
            ['caminho' => 'resumo.tribunais_distintos', 'tipo' => 'integer', 'descricao' => 'Tribunais diferentes entre as pesquisas previstas: cada tribunal conta uma vez, qualquer que seja o número de graus ou sistemas.'],
            ['caminho' => 'resumo.tribunais_consultados', 'tipo' => 'integer', 'descricao' => 'Pesquisas que responderam (com ou sem processo).'],
            ['caminho' => 'resumo.tribunais_com_falha', 'tipo' => 'integer', 'descricao' => 'Pesquisas que falharam, não cobradas.'],
            ['caminho' => 'resumo.tribunais_com_processo', 'tipo' => 'integer', 'descricao' => 'Pesquisas em que a parte tem processo.'],
            ['caminho' => 'resumo.total_processos', 'tipo' => 'integer', 'descricao' => 'Processos que os tribunais dizem existir (soma de `total_registros`), inclusive os das páginas seguintes.'],
            ['caminho' => 'resumo.processos_entregues', 'tipo' => 'integer', 'descricao' => 'Processos detalhados nesta resposta (soma dos `registros` da página 1 de cada tribunal).'],
            ['caminho' => 'tribunais[].fonte', 'tipo' => 'string', 'descricao' => 'Identificador estável do tribunal/grau. Quando o tribunal tem endpoint próprio nesta API, é a mesma chave, e lá se paginam os demais processos.'],
            ['caminho' => 'tribunais[].tribunal', 'tipo' => 'string', 'descricao' => 'Sigla do tribunal.'],
            ['caminho' => 'tribunais[].grau', 'tipo' => 'integer', 'descricao' => 'Grau (1 ou 2). Nulo na linha de um TRT: a CEAT cobre o tribunal inteiro.', 'nulo' => true],
            ['caminho' => 'tribunais[].estado', 'tipo' => 'string', 'descricao' => '`positiva`, `negativa`, `indeterminado`, `falhou` (devolvido ao saldo) ou `nao_executado` (não se aplica ao alvo; nunca cobrado).'],
            ['caminho' => 'tribunais[].total_registros', 'tipo' => 'integer', 'descricao' => 'Total que o tribunal declara para o documento.', 'nulo' => true],
            ['caminho' => 'tribunais[].tem_mais_paginas', 'tipo' => 'boolean', 'descricao' => 'Só a página 1 vem nesta busca; as demais se compram no endpoint do tribunal.'],
            ['caminho' => 'tribunais[].relacao_limitada', 'tipo' => 'boolean', 'descricao' => 'A relação bateu no teto da origem.'],
            ['caminho' => 'tribunais[].registros[].processo', 'tipo' => 'string', 'descricao' => 'Número CNJ.'],
            ['caminho' => 'tribunais[].registros[].classe', 'tipo' => 'string', 'descricao' => 'Classe processual.', 'nulo' => true],
            ['caminho' => 'tribunais[].registros[].assunto', 'tipo' => 'string', 'descricao' => 'Assunto.', 'nulo' => true],
            ['caminho' => 'tribunais[].registros[].orgao', 'tipo' => 'string', 'descricao' => 'Vara/foro ou órgão julgador.', 'nulo' => true],
            ['caminho' => 'tribunais[].registros[].distribuicao', 'tipo' => 'string', 'descricao' => 'Data de distribuição ou de ingresso.', 'nulo' => true],
            ['caminho' => 'tribunais[].registros[].parte_consultada', 'tipo' => 'string', 'descricao' => 'Como a parte consultada aparece no processo, quando a origem publica.', 'nulo' => true],
            ['caminho' => 'tribunais[].preco', 'tipo' => 'number', 'descricao' => 'Parte do preço da busca atribuída a este tribunal (já líquida de estorno).'],
            ['caminho' => 'tribunais[].estornado', 'tipo' => 'boolean', 'descricao' => '`true` quando a parte deste tribunal voltou ao saldo.'],
            ['caminho' => 'tribunais[].herdado', 'tipo' => 'boolean', 'descricao' => 'Só no complemento: resultado vindo da busca anterior, já pago lá (preço 0 aqui).', 'nulo' => true],
            ['caminho' => 'tribunais[].codigo', 'tipo' => 'integer', 'descricao' => 'Código do catálogo 6xx deste tribunal (`200` quando respondeu).'],
            ['caminho' => 'tribunais[].mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta do desfecho.', 'nulo' => true],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '02558157000162'];
    }

    public function exemploResposta(): array
    {
        return [
            'protocolo' => '4711',
            'documento' => '***0162',
            'tipo_pessoa' => 'PJ',
            'consultado_em' => '2026-11-11T14:02:10-03:00',
            'reaproveitado' => false,
            'resumo' => [
                'tribunais_previstos' => 34, 'tribunais_distintos' => 22, 'tribunais_consultados' => 33, 'tribunais_com_falha' => 1,
                'tribunais_com_processo' => 1, 'total_processos' => 12, 'processos_entregues' => 1,
            ],
            'tribunais' => [[
                'fonte' => 'tjsp_esaj_primeiro_grau', 'tribunal' => 'TJSP', 'grau' => 1, 'estado' => 'positiva',
                'total_registros' => 12, 'tem_mais_paginas' => false, 'relacao_limitada' => false,
                'registros' => [[
                    'processo' => '0041913-62.2006.8.26.0224', 'classe' => 'Procedimento Comum Cível',
                    'assunto' => 'Prestação de Serviços', 'orgao' => '3ª Vara Cível · Foro de Guarulhos',
                    'distribuicao' => '14/03/2024', 'parte_consultada' => 'Reqda: Empresa Exemplo S.A.',
                ]],
                'preco' => 0.11, 'estornado' => false, 'codigo' => 200,
                'mensagem' => 'Foram localizados 12 processo(s) para o documento consultado.',
            ]],
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Não é certidão',
                'nivel' => 'critico',
                'paragrafos' => [
                    'É PESQUISA processual nos portais públicos, sem fé pública. Não substitui a certidão de distribuição.',
                ],
            ],
            ...(config('api.busca_nacional.ceat_digital', false) ? [[
                'titulo' => 'Justiça do Trabalho pela CEAT Digital',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Os TRTs não oferecem busca processual por CPF/CNPJ sem login. Por isso cada TRT entra pela '
                        .'CEAT Digital (certidão eletrônica de ações trabalhistas), que lista as ações do documento no '
                        .'acervo eletrônico (PJe), em 1º e 2º graus. Não alcança processo físico nem arquivado.',
                    'Na linha de um TRT, `grau` vem nulo, `registros[]` traz número e vara, e `relacao_limitada` avisa '
                        .'quando a certidão lista mais ações do que a resposta detalha.',
                ],
            ]] : []),
            ...(config('api.busca_nacional.ceat_fisica', false) ? [[
                'titulo' => 'Acervo trabalhista antigo pela CEAT',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Nos TRTs em que o acervo anterior ao PJe tem certidão própria (papel e sistemas antigos), a busca '
                        .'também consulta essa CEAT. A linha vem com o mesmo `tribunal` (ex.: `TRT3`) e outra `fonte`; '
                        .'um processo já migrado para o PJe pode aparecer nas duas.',
                    'No TRT2 essa certidão exige o nome da parte: sem `nome` na chamada e sem cadastro do documento, '
                        .'o TRT2 físico não é consultado e não é cobrado.',
                ],
            ]] : []),
            [
                'titulo' => 'Uma página por tribunal',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Cada tribunal traz a página 1 da relação. `tem_mais_paginas` avisa quando há mais. Quando o tribunal '
                        .'tem endpoint próprio nesta API, o resto se pede lá, com `pagina`, e cada página é uma consulta cobrada.',
                ],
            ],
            [
                'titulo' => 'Tribunal que falha não é cobrado',
                'nivel' => 'info',
                'paragrafos' => [
                    'O preço da busca é dividido igualmente entre os tribunais consultados. A parte de cada tribunal que '
                        .'falha volta ao saldo; tribunal que não se aplica ao documento nem entra na conta.',
                    'Repetir o mesmo documento em 24 h devolve o resultado guardado por um preço reduzido. Se algum '
                        .'tribunal tinha falhado, a repetição consulta de novo só esses tribunais e cobra só a parte deles; '
                        .'os demais vêm da busca anterior, marcados `herdado`. `nova_busca: true` força uma busca nova.',
                    'Tribunal que falha por instabilidade passageira é consultado de novo automaticamente antes de a '
                        .'busca fechar.',
                ],
            ],
        ];
    }

    /**
     * Preço publicado = o da BUSCA avulsa ({@see \App\Support\Api\PrecoBuscaNacional}). O `precos()`
     * herdado precifica `chaveFonte()`, que aqui é nula. Fechada, segue "a definir" como toda spec.
     */
    public function precos(array $contexto = []): array
    {
        return ['BR' => $this->integravel() ? round((float) config('api.busca_nacional.preco_avulso'), 2) : null];
    }

    public function limites(): array
    {
        // A base mede latência pela `chaveFonte()`, que aqui é nula: a busca mede pela marca do lote
        // (buscas reais, `created_at` → `processado_em`). Abaixo de 20 amostras, `null` (invariante 7).
        $medido = app(LatenciaFonteService::class)->medirApi(self::SLUG);

        return [
            'latencia_p50_s' => $medido['latencia_p50_s'],
            'latencia_p95_s' => $medido['latencia_p95_s'],
            'teto_hora' => null,
            'timeout_maximo_s' => null,
            'intervalo_consulta_segundos' => (int) config('api.busca_nacional.intervalo_consulta_segundos', 60),
        ];
    }
}
