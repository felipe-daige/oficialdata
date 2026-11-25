<?php

namespace App\Services\Api;

/**
 * Passivo ambiental — cadastro de Áreas Contaminadas e Reabilitadas do estado de São Paulo.
 *
 * 🔴 **O cadastro não está na CETESB, e sim no DataGEO da SIMA/SP**, publicado como WFS aberto. O
 * portal da própria CETESB está atrás de WAF e responde `202` a tudo. Custo de provedor: R$ 0,00.
 *
 * 🔴 **Não existe CNPJ nem CPF nessa base.** A busca é por NOME, e isso muda o contrato inteiro:
 * o que volta é candidato por semelhança de razão social, nunca vínculo confirmado por documento.
 *
 * Contrato medido (7.271 áreas) e a sujeira da base:
 * `docs/provedores/cetesb/cetesb-areas-contaminadas.md`.
 */
class EspecificacaoCetesbAreasContaminadas extends EspecificacaoApiBase
{
    /** Aberta em 23/11/2026: com resultado (nome "SHELL BRASIL", 6 áreas) e sem ("OFICIALDATA"), R$ 0. */
    public function integravel(): bool
    {
        return true;
    }

    public function slug(): string
    {
        return 'areas-contaminadas-sp';
    }

    public function chaveFonte(): ?string
    {
        return 'cetesb_areas_contaminadas';
    }

    public function nome(): string
    {
        return 'Áreas contaminadas: São Paulo';
    }

    public function resumo(): string
    {
        return 'Procura o consultado no cadastro estadual de áreas contaminadas e reabilitadas de São Paulo, por nome.';
    }

    public function descricao(): array
    {
        return [
            'Responde "o nome desta pessoa ou empresa aparece no cadastro de áreas contaminadas de São '
                .'Paulo?", o passivo ambiental que nenhuma certidão negativa mostra e que muda o preço de '
                .'um imóvel, de uma aquisição ou de uma garantia.',
            'A resposta traz a classificação de cada área (em investigação, contaminada, em reabilitação, '
                .'reabilitada), que é o que separa um problema aberto de um encerrado.',
            '🔴 A busca é por NOME porque a base não tem documento nenhum. O resultado é candidato por '
                .'semelhança, quem confirma o vínculo é você, comparando endereço e razão social.',
        ];
    }

    protected function jurisdicao(): array
    {
        return ['SP'];
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Identifica o alvo do pedido (é a quem o resultado fica associado e quem é '
                    .'cobrado). O documento NÃO é usado na busca, a base de origem não tem esse campo.',
                'exemplo' => '12345678000190',
            ],
            [
                'nome' => 'nome',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => '🔴 O termo efetivamente pesquisado: razão social ou nome do consultado. Sem '
                    .'ele a consulta é recusada sem cobrar, porque não há por onde buscar.',
                'exemplo' => 'EMPRESA EXEMPLO LTDA',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO`, `NAO_ENCONTRADO` ou `INDISPONIVEL`. Nome sem ocorrência é resposta, não falha.'],
            ['caminho' => 'nome', 'tipo' => 'string', 'descricao' => 'O termo que foi pesquisado, do jeito que foi para a origem. Confira: é o que explica o que voltou.'],
            ['caminho' => 'total_areas', 'tipo' => 'integer', 'descricao' => 'Quantas áreas casaram com o nome.'],
            ['caminho' => 'total_registros', 'tipo' => 'integer', 'descricao' => 'Quantos registros a origem devolveu, antes do agrupamento por área.'],
            ['caminho' => 'classificacoes', 'tipo' => 'object', 'descricao' => 'Contagem por classificação (em investigação, contaminada, em reabilitação, reabilitada). É o resumo que decide se há problema ABERTO.'],
            ['caminho' => 'areas_detalhadas[]', 'tipo' => 'array', 'descricao' => 'Uma entrada por área, com endereço, município, classificação e a atividade que gerou o passivo.'],
            ['caminho' => 'areas_omitidas', 'tipo' => 'integer', 'descricao' => 'Áreas encontradas mas não detalhadas por teto de leitura. Maior que zero significa que a lista detalhada não é exaustiva.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo.'],
            ['caminho' => 'consultado_em', 'tipo' => 'datetime', 'descricao' => 'Quando consultamos a origem, em ISO-8601.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '12345678000190',
            'nome' => 'EMPRESA EXEMPLO LTDA',
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'nome' => 'EMPRESA EXEMPLO LTDA',
            'total_areas' => 2,
            'total_registros' => 2,
            'classificacoes' => ['Em processo de reabilitação' => 1, 'Reabilitada para o uso declarado' => 1],
            'areas_detalhadas' => [
                ['endereco' => 'AV EXEMPLO, 1000', 'municipio' => 'São Paulo', 'classificacao' => 'Em processo de reabilitação', 'atividade' => 'Posto de combustível'],
            ],
            'areas_omitidas' => 0,
            'mensagem' => '2 áreas encontradas para o nome pesquisado.',
            'consultado_em' => '2026-08-28T09:38:55-03:00',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'A base não tem CNPJ. Isso é do contrato, não uma limitação nossa',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O cadastro publicado pelo estado identifica a área e o responsável por NOME. Não há CPF '
                        .'nem CNPJ em campo nenhum: então não existe consulta por documento, e não existe '
                        .'certeza de que o "EMPRESA EXEMPLO LTDA" da base é o seu.',
                    'Trate cada retorno como candidato a conferir: compare endereço, município e razão social '
                        .'antes de afirmar qualquer coisa. Homônimo de razão social é comum, e um passivo '
                        .'ambiental atribuído a quem não é dono dele é uma acusação.',
                    'Nome muito curto é recusado sem cobrar, buscar por três letras devolveria meia base.',
                ],
            ],
            [
                'titulo' => 'Ausência aqui não é certidão de área limpa',
                'nivel' => 'critico',
                'paragrafos' => [
                    '`NAO_ENCONTRADO` significa que o nome pesquisado não casou com nenhum registro do '
                        .'cadastro estadual. Não significa que o imóvel é limpo: a área pode estar cadastrada '
                        .'em nome do proprietário anterior, do operador, ou não ter sido investigada ainda.',
                    'Para o imóvel, a pergunta certa é por endereço, e essa a base responde mal.',
                ],
            ],
            [
                'titulo' => 'Só São Paulo',
                'nivel' => 'info',
                'paragrafos' => [
                    'O cadastro é estadual. Passivo ambiental em outra UF não aparece aqui, e não há base '
                        .'nacional equivalente publicada em formato aberto.',
                ],
            ],
        ];
    }
}
