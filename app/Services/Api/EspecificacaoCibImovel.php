<?php

namespace App\Services\Api;

/**
 * Cadastro Imobiliário Brasileiro (CIB), da LC 214/2025, pela tela "Consultar e Gerir Imóveis" da Receita.
 * Fonte `cib_imovel`, atendente próprio no rpa-1 (`docs/provedores/receita-federal/cib.md`).
 *
 * Aberta em 22/12/2026 depois da prova real pelo atendente em produção: CIB do Rio (VQ9GCFQ-1),
 * inscrição 10001 de Dourados/MS, inscrição sem CIB em Piumhi/MG e CIB inexistente, todos R$ 0.
 * `docs/provedores/receita-federal/smokes.md`.
 */
class EspecificacaoCibImovel extends EspecificacaoApiBase
{
    public function integravel(): bool
    {
        return true;
    }

    public function slug(): string
    {
        return 'cib-imovel';
    }

    public function chaveFonte(): ?string
    {
        return 'cib_imovel';
    }

    public function nome(): string
    {
        return 'Cadastro Imobiliário Brasileiro (CIB)';
    }

    public function resumo(): string
    {
        return 'Se o imóvel já tem o CIB e o que a prefeitura cadastrou: situação, áreas, tipo, ano e endereço. Pelo CIB ou pela cidade e inscrição do IPTU.';
    }

    public function descricao(): array
    {
        return [
            'O CIB (Cadastro Imobiliário Brasileiro) é o identificador nacional do imóvel, no formato AAAAAAA-D, '
                .'exigido nas vendas de imóvel urbano. Esta consulta diz se o imóvel já recebeu o CIB e o que a '
                .'prefeitura enviou ao Sinter: situação do cadastro, áreas, tipo, tipologia, ano de construção e endereço.',
            'Entra pelo próprio CIB ou pela cidade, UF e inscrição do IPTU. Com os dois, vale o CIB.',
            'Não mostra o dono, a matrícula, o valor venal nem o ITBI. Para saber quem é o dono, peça a matrícula.',
        ];
    }

    protected function jurisdicao(): array
    {
        return ['BR'];
    }

    protected function nomeOrgao(): string
    {
        return 'Receita Federal (Sinter)';
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF ou CNPJ a quem a consulta fica associada no seu cadastro (quem pede). Não é enviado à Receita.',
                'exemplo' => '12345678000190',
            ],
            [
                'nome' => 'cib',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'CIB do imóvel, com ou sem o hífen. Obrigatório se não vierem cidade, UF e inscrição.',
                'exemplo' => 'VQ9GCFQ-1',
            ],
            [
                'nome' => 'imovel_municipio',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'Cidade do imóvel, por extenso. Obrigatória sem o CIB.',
                'exemplo' => 'Dourados',
            ],
            [
                'nome' => 'imovel_uf',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'UF do imóvel, em sigla. Obrigatória sem o CIB.',
                'exemplo' => 'MS',
            ],
            [
                'nome' => 'inscricao_imobiliaria',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'Inscrição do imóvel no IPTU, como no carnê. Obrigatória sem o CIB. A busca é exata, nunca por prefixo.',
                'exemplo' => '01.02.0003.0004',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO` ou `NAO_ENCONTRADO` (o imóvel ainda não tem CIB, ou a cidade ainda não está no cadastro).'],
            ['caminho' => 'cib', 'tipo' => 'string', 'descricao' => 'CIB no formato AAAAAAA-D.'],
            ['caminho' => 'situacao', 'tipo' => 'string', 'descricao' => 'Situação do cadastro na origem (ex.: "Ativa"). Desativado indica extinção, desmembramento, remembramento ou destinação rural.'],
            ['caminho' => 'inscricao_imobiliaria', 'tipo' => 'string', 'descricao' => 'Inscrição do IPTU que a prefeitura ligou ao CIB.'],
            ['caminho' => 'municipio', 'tipo' => 'string', 'descricao' => 'Município do imóvel.'],
            ['caminho' => 'uf', 'tipo' => 'string', 'descricao' => 'UF do imóvel.'],
            ['caminho' => 'ibge', 'tipo' => 'string', 'descricao' => 'Código IBGE do município.'],
            ['caminho' => 'endereco', 'tipo' => 'string', 'descricao' => 'Logradouro, número, complemento e bairro.'],
            ['caminho' => 'cep', 'tipo' => 'string', 'descricao' => 'CEP do imóvel.'],
            ['caminho' => 'tipo_imovel', 'tipo' => 'string', 'descricao' => 'Predial ou Territorial.'],
            ['caminho' => 'tipologia', 'tipo' => 'string', 'descricao' => 'Tipologia arquitetônica (ex.: Apartamento, Casa).'],
            ['caminho' => 'ano_construcao', 'tipo' => 'integer', 'descricao' => 'Ano de construção cadastrado.'],
            ['caminho' => 'area_terreno', 'tipo' => 'number', 'descricao' => 'Área do terreno, em m². Ausente quando a prefeitura não informa (ela manda 0 para apartamento).'],
            ['caminho' => 'area_construida', 'tipo' => 'number', 'descricao' => 'Área construída, em m². Ausente quando não informada.'],
            ['caminho' => 'area_privativa', 'tipo' => 'number', 'descricao' => 'Área privativa, em m². Ausente quando não informada.'],
            ['caminho' => 'area_comum', 'tipo' => 'number', 'descricao' => 'Área comum, em m². Ausente quando não informada.'],
            ['caminho' => 'fracao_ideal', 'tipo' => 'number', 'descricao' => 'Fração ideal do terreno. Ausente quando não informada.'],
            ['caminho' => 'origem_dados', 'tipo' => 'string', 'descricao' => 'De qual prefeitura veio o dado.'],
            ['caminho' => 'aviso_dono', 'tipo' => 'string', 'descricao' => 'Sempre presente: o CIB não mostra o dono.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'No `NAO_ENCONTRADO`, a frase pronta para tela.'],
            ['caminho' => 'consultado_em', 'tipo' => 'datetime', 'descricao' => 'Quando consultamos a origem, em ISO-8601.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '12345678000190', 'cib' => 'VQ9GCFQ-1'];
    }

    public function exemploResposta(): array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'cib' => 'VQ9GCFQ-1',
            'situacao' => 'Ativa',
            'municipio' => 'Rio de Janeiro',
            'uf' => 'RJ',
            'ibge' => '3304557',
            'endereco' => 'Rua Conde de Bonfim, 1349, APT 603 BLC 2, Tijuca',
            'tipo_imovel' => 'Predial',
            'tipologia' => 'Apartamento',
            'area_construida' => 100.0,
            'origem_dados' => 'Prefeitura de Rio de Janeiro, via Sinter/Receita Federal',
            'aviso_dono' => 'O CIB não mostra o dono. Para saber quem é o dono, peça a matrícula.',
            'consultado_em' => '2026-12-22T10:00:00-03:00',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'O CIB não mostra o dono',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A Receita não exibe titular, matrícula, valor venal nem ITBI nesta consulta. Quem é o dono '
                        .'está na matrícula do cartório.',
                ],
            ],
            [
                'titulo' => 'Fora do ar não é "sem CIB"',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Quando a consulta da Receita não responde, a chamada falha sem cobrança. `NAO_ENCONTRADO` só '
                        .'volta quando a origem respondeu que não há CIB para o imóvel.',
                ],
            ],
            [
                'titulo' => 'Não é certidão',
                'nivel' => 'info',
                'paragrafos' => [
                    'É a leitura do cadastro da prefeitura no Sinter, na data da consulta, com um comprovante nosso.',
                ],
            ],
        ];
    }
}
