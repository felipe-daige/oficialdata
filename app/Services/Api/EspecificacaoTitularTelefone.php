<?php

namespace App\Services\Api;

/**
 * De quem é um TELEFONE, e onde essa pessoa mora.
 *
 * 🔴 **É a única busca da ponte que devolve ENDEREÇO.** Numa execução a pergunta que fica sem
 * resposta não é "quem é", é "onde citar, onde penhorar, onde oficiar".
 *
 * 🔴 **A entrada não é o documento do alvo.** O alvo continua sendo o CPF/CNPJ investigado — é quem
 * paga e onde o resultado pendura; o número viaja em `telefone`.
 */
class EspecificacaoTitularTelefone extends EspecificacaoSkynetBase
{
    public function slug(): string
    {
        return 'titular-telefone';
    }

    public function chaveFonte(): ?string
    {
        return 'titular_telefone';
    }

    public function nome(): string
    {
        return 'Titular de telefone';
    }

    public function resumo(): string
    {
        return 'Quem consta como titular de um número de telefone, com o endereço residencial cadastrado.';
    }

    public function descricao(): array
    {
        return [
            'Busca reversa de telefone: recebe um número e devolve quem a base registra como titular, com '
                .'CPF e endereço.',
            'O telefone é a ponta solta mais comum de um processo — chega pelo contrato, pela petição da outra '
                .'parte, por um anúncio ou por um boletim. Dá para ligar, mas não para endereçar. Esta '
                .'consulta fecha isso.',
            '🔴 Devolve endereço residencial de uma pessoa. É a mais invasiva das buscas da ponte.',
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
                    .'cobrado. NÃO é o que se pesquisa.',
                'exemplo' => '12345678909',
            ],
            [
                'nome' => 'telefone',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => '🔴 O número pesquisado, com DDD. É este campo que vai à origem.',
                'exemplo' => '31900000000',
            ],
            [
                'nome' => 'finalidade',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => '🔴 Fonte sensível: mínimo 10 caracteres, exigida em TODA chamada, gravada na trilha.',
                'exemplo' => 'Identificação de titular de linha indicada na petição inicial',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO`, `NAO_ENCONTRADO` ou `INDISPONIVEL`.'],
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => '`true` quando o número não bate com cadastro nenhum.'],
            ['caminho' => 'telefone', 'tipo' => 'string', 'descricao' => 'O número como a origem o devolveu. Confira contra o que você mandou.', 'nulo' => true],
            ['caminho' => 'titular_nome', 'tipo' => 'string', 'descricao' => 'Quem a base registra como titular.', 'nulo' => true],
            ['caminho' => 'titular_documento', 'tipo' => 'string', 'descricao' => 'CPF do titular.', 'nulo' => true],
            ['caminho' => 'endereco', 'tipo' => 'string', 'descricao' => 'O endereço em uma linha só, pronto para mandado e para petição — montado por nós, com as partes ausentes suprimidas.', 'nulo' => true],
            ['caminho' => 'logradouro', 'tipo' => 'string', 'descricao' => 'Logradouro.', 'nulo' => true],
            ['caminho' => 'numero', 'tipo' => 'string', 'descricao' => 'Número.', 'nulo' => true],
            ['caminho' => 'complemento', 'tipo' => 'string', 'descricao' => 'Complemento.', 'nulo' => true],
            ['caminho' => 'bairro', 'tipo' => 'string', 'descricao' => 'Bairro.', 'nulo' => true],
            ['caminho' => 'municipio', 'tipo' => 'string', 'descricao' => 'Município.', 'nulo' => true],
            ['caminho' => 'uf', 'tipo' => 'string(2)', 'descricao' => 'UF.', 'nulo' => true],
            ['caminho' => 'cep', 'tipo' => 'string', 'descricao' => 'CEP.', 'nulo' => true],
            ['caminho' => 'total_registros', 'tipo' => 'integer', 'descricao' => 'Quantos titulares casaram com o número.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '12345678909',
            'telefone' => '31900000000',
            'finalidade' => 'Identificação de titular de linha indicada na petição inicial',
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'nada_consta' => false,
            'telefone' => '31900000000',
            'titular_nome' => 'MARIA DE SOUZA LIMA',
            'titular_documento' => '12345678909',
            'endereco' => 'RUA EXEMPLO, 100, APTO 302, Centro, Belo Horizonte/MG, 30000-000',
            'municipio' => 'Belo Horizonte',
            'uf' => 'MG',
            'total_registros' => 1,
            'mensagem' => 'Titular localizado para o número pesquisado.',
        ];
    }

    public function notas(): array
    {
        return array_merge($this->notasDaPonte(), [
            [
                'titulo' => 'Busca reversa é indício, não identificação',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A base liga número a cadastro por caminhos que não declara: linha portada, número '
                        .'reaproveitado, cadastro antigo, formulário preenchido por um parente.',
                    'A resposta certa a se extrair daqui é "o titular CONSTA como sendo esta pessoa" — que é '
                        .'exatamente a pergunta útil quando se quer saber se o telefone da petição é do réu ou '
                        .'de um terceiro. Afirmar mais que isso é afirmar o que a origem não afirma.',
                ],
            ],
        ]);
    }
}
