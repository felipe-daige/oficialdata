<?php

namespace App\Services\Api;

/**
 * O CPF de alguém a partir do NOME COMPLETO.
 *
 * É a pergunta inversa de toda a vitrine: em vez de partir de um documento, ela o PRODUZ. Serve o
 * caso que o advogado vive antes de conseguir consultar qualquer coisa — tem o nome da parte, do
 * sócio oculto ou do adquirente que aparece numa escritura, e nenhum documento para começar.
 *
 * 🔴 Devolve homônimos, e quem escolhe é quem integrou. Não há máscara para desempatar aqui.
 */
class EspecificacaoBuscaCpfPorNome extends EspecificacaoSkynetBase
{
    public function slug(): string
    {
        return 'busca-cpf-por-nome';
    }

    public function chaveFonte(): ?string
    {
        return 'busca_cpf_por_nome';
    }

    public function nome(): string
    {
        return 'CPF por nome';
    }

    public function resumo(): string
    {
        return 'Candidatos a CPF a partir de um nome completo, com nascimento e sexo para desempatar.';
    }

    public function descricao(): array
    {
        return [
            'Recebe um nome completo e devolve os CPFs que a base agregada associa a ele, com data de '
                .'nascimento e sexo — o suficiente para desempatar homônimo quando você já tem alguma outra '
                .'informação da pessoa.',
            'É a consulta que destrava a investigação: sem documento, nenhuma outra fonte do catálogo roda.',
            '🔴 Nome completo devolve várias pessoas, e a origem não diz qual é a sua. A escolha é de quem '
                .'integra, e ela tem consequência.',
        ];
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Documento do alvo da investigação — a quem o resultado fica associado e quem é '
                    .'cobrado. NÃO é o que se pesquisa: o documento procurado é justamente o que não se tem.',
                'exemplo' => '12345678000190',
            ],
            [
                'nome' => 'nome_busca',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => '🔴 O nome pesquisado, completo. Campo separado de `nome` de propósito: `nome` é '
                    .'o nome do TITULAR do documento do alvo, e reusar a chave faria o nome do alvo virar '
                    .'termo de busca sozinho.',
                'exemplo' => 'MARIA DE SOUZA LIMA',
            ],
            [
                'nome' => 'finalidade',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => '🔴 Fonte sensível: mínimo 10 caracteres, exigida em TODA chamada, gravada na trilha.',
                'exemplo' => 'Qualificação de sócio informado em contrato social para due diligence',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO`, `NAO_ENCONTRADO` ou `INDISPONIVEL`.'],
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => '`true` quando o nome não casa com ninguém.'],
            ['caminho' => 'candidatos[]', 'tipo' => 'array', 'descricao' => '🔴 A resposta: uma entrada por pessoa, com `cpf`, `cpf_formatado`, `nome`, `nascimento` e `sexo`.'],
            ['caminho' => 'cpf', 'tipo' => 'string', 'descricao' => 'CPF do primeiro candidato, por conveniência. Só use como resposta quando `total_registros` for 1.', 'nulo' => true],
            ['caminho' => 'nome', 'tipo' => 'string', 'descricao' => 'Nome do primeiro candidato, pela mesma ressalva.', 'nulo' => true],
            ['caminho' => 'total_registros', 'tipo' => 'integer', 'descricao' => 'Quantos candidatos vieram.'],
            ['caminho' => 'total_origem', 'tipo' => 'integer', 'descricao' => 'Quantos a origem declarou ter, antes de qualquer corte nosso. Maior que `total_registros` significa lista truncada.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '12345678000190',
            'nome_busca' => 'MARIA DE SOUZA LIMA',
            'finalidade' => 'Qualificação de sócio informado em contrato social para due diligence',
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'nada_consta' => false,
            'candidatos' => [
                ['cpf' => '12345678909', 'cpf_formatado' => '123.456.789-09', 'nome' => 'MARIA DE SOUZA LIMA', 'nascimento' => '1979-04-02', 'sexo' => 'F'],
                ['cpf' => '98765432100', 'cpf_formatado' => '987.654.321-00', 'nome' => 'MARIA DE SOUZA LIMA', 'nascimento' => '1991-08-19', 'sexo' => 'F'],
            ],
            'total_registros' => 2,
            'total_origem' => 2,
            'mensagem' => '2 pessoas com o nome pesquisado.',
        ];
    }

    public function notas(): array
    {
        return array_merge($this->notasDaPonte(), [
            [
                'titulo' => 'Homônimo é a regra, não a exceção',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A busca devolve TODA pessoa com aquele nome, incluindo quem não tem relação nenhuma com o '
                        .'seu caso. Nascimento e sexo estão ali para você desempatar — a origem não desempata.',
                    'Escolher o CPF errado contamina tudo o que vier depois: as consultas seguintes rodam '
                        .'contra outra pessoa, e o laudo fica sobre alguém que não é a parte.',
                    'Quando `total_origem` for maior que `total_registros`, a lista veio truncada e a sua '
                        .'pessoa pode não estar nela. Refine o nome antes de concluir.',
                ],
            ],
        ]);
    }
}
