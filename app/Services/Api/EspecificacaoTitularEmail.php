<?php

namespace App\Services\Api;

/**
 * Quem está cadastrado sob um E-MAIL.
 *
 * ⚠️ **É o indício MAIS FRACO das buscas da ponte, e isso foi medido.** No smoke de 2026-08-27, um
 * endereço pessoal conhecido devolveu uma pessoa que não é a titular dele; o segundo endereço
 * devolveu duas. Por isso a resposta é sempre LISTA de candidatos, mesmo quando vem um só.
 */
class EspecificacaoTitularEmail extends EspecificacaoSkynetBase
{
    public function slug(): string
    {
        return 'titular-email';
    }

    public function chaveFonte(): ?string
    {
        return 'titular_email';
    }

    public function nome(): string
    {
        return 'Titular de e-mail';
    }

    public function resumo(): string
    {
        return 'Pessoas que a base liga a um endereço de e-mail, como candidatos a conferir.';
    }

    public function descricao(): array
    {
        return [
            'Recebe um endereço de e-mail e devolve as pessoas que a base agregada liga a ele, com CPF, '
                .'nascimento e sexo.',
            'É a ponta solta que sobra depois do telefone: o endereço aparece numa procuração, num contrato, '
                .'num anúncio ou no cabeçalho de uma petição, e não leva a documento nenhum.',
            '🔴 O vínculo é A CONFERIR, sempre. Esta é a mais fraca das buscas — leia a primeira nota.',
        ];
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Documento do alvo da investigação — a quem o resultado fica associado e quem é cobrado. NÃO é o que se pesquisa.',
                'exemplo' => '12345678909',
            ],
            [
                'nome' => 'email',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => '🔴 O endereço pesquisado. É este campo que vai à origem.',
                'exemplo' => 'contato@exemplo.com.br',
            ],
            [
                'nome' => 'finalidade',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => '🔴 Fonte sensível: mínimo 10 caracteres, exigida em TODA chamada, gravada na trilha.',
                'exemplo' => 'Identificação de remetente de e-mail juntado aos autos',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO`, `NAO_ENCONTRADO` ou `INDISPONIVEL`.'],
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => '`true` quando o endereço não bate com cadastro nenhum.'],
            ['caminho' => 'candidatos[]', 'tipo' => 'array', 'descricao' => '🔴 A resposta de verdade: uma entrada por pessoa ligada ao endereço, com `documento`, `nome`, `nascimento` e `sexo`. É LISTA mesmo quando vem uma só — o primeiro item não é "o titular".'],
            ['caminho' => 'documento', 'tipo' => 'string', 'descricao' => 'CPF do primeiro candidato, por conveniência. Não use como resposta se `total_registros` for maior que 1.', 'nulo' => true],
            ['caminho' => 'nome', 'tipo' => 'string', 'descricao' => 'Nome do primeiro candidato, pela mesma ressalva.', 'nulo' => true],
            ['caminho' => 'total_registros', 'tipo' => 'integer', 'descricao' => 'Quantos candidatos vieram. Maior que 1 significa que a origem não desempata.'],
            ['caminho' => 'total_origem', 'tipo' => 'integer', 'descricao' => 'Quantos a origem declarou ter, antes de qualquer corte nosso.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo, já dizendo que o vínculo é a conferir.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '12345678909',
            'email' => 'contato@exemplo.com.br',
            'finalidade' => 'Identificação de remetente de e-mail juntado aos autos',
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'nada_consta' => false,
            'candidatos' => [
                ['documento' => '12345678909', 'nome' => 'MARIA DE SOUZA LIMA', 'nascimento' => '1979-04-02', 'sexo' => 'F'],
                ['documento' => '98765432100', 'nome' => 'JOAO PEREIRA', 'nascimento' => '1985-11-30', 'sexo' => 'M'],
            ],
            'total_registros' => 2,
            'total_origem' => 2,
            'mensagem' => '2 pessoas ligadas ao endereço pesquisado. Vínculo a conferir.',
        ];
    }

    public function notas(): array
    {
        return array_merge($this->notasDaPonte(), [
            [
                'titulo' => 'O primeiro da lista NÃO é o titular',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Medido em 2026-08-27: um endereço pessoal conhecido devolveu uma pessoa que não é a '
                        .'titular dele. O segundo endereço testado devolveu duas pessoas.',
                    'A base liga e-mail a cadastro por caminhos que não declara — formulário preenchido por '
                        .'terceiro, endereço reaproveitado, dado velho, e-mail de um familiar.',
                    'Por isso `candidatos[]` é lista mesmo com um item só. Apresentar o primeiro nome como "o '
                        .'titular do e-mail" é afirmar o que a origem não afirma — e é o erro que este '
                        .'contrato existe para impedir.',
                ],
            ],
        ]);
    }
}
