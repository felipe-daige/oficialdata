<?php

namespace App\Services\Api;

/**
 * Protestos em cartório, base NACIONAL, **com a data de cada protesto**.
 *
 * Irmã da {@see EspecificacaoProtestosResumo}, que responde o MESMO conjunto de títulos sem a data —
 * medido em 2026-10-07: 7 títulos e R$ 72.273,71 nas duas. A diferença que se vende é uma só.
 *
 * 🔴 A cascata é do cliente (ver o docblock da irmã): esta é a consulta de aprofundamento, e quem
 * decide aprofundar é quem paga.
 *
 * ⚠️ **Fonte de DESCOBERTA, não de prova.** A origem não emite documento: o PDF que acompanha é
 * comprovante NOSSO, incluso e sem taxa, e a certidão se pede no cartório indicado. Credor e
 * apresentante não são informados em modalidade nenhuma.
 *
 * 📌 `data_vencimento` volta sempre igual a `data_protesto` na origem (medido nos 7 títulos), então
 * só a data do protesto é publicada — repetir o mesmo valor com dois nomes convidaria o integrador a
 * tirar conclusão de vencimento que o dado não sustenta.
 */
class EspecificacaoProtestos extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'protestos';
    }

    public function chaveFonte(): ?string
    {
        return 'protestos';
    }

    public function nome(): string
    {
        return 'Protestos nacionais — com data de cada título';
    }

    public function resumo(): string
    {
        return 'Títulos protestados de um CPF ou CNPJ em todo o país, com a data e o valor de cada um, detalhados por cartório.';
    }

    public function descricao(): array
    {
        return [
            'Responde "quando e onde esta pessoa ou empresa foi protestada": a data e o valor de cada '
                .'título, com o cartório de cada protesto — nome, endereço, telefone, cidade e UF.',
            'Cobertura nacional numa chamada só, com quantidade e valor total por cartório.',
            'Para CNPJ, alcança matriz e filiais.',
            'A data é o que esta consulta tem a mais que a de resumo. Se você ainda não sabe se há '
                .'protesto, o caminho barato é chamar a de resumo primeiro e só vir aqui no positivo.',
        ];
    }

    public function integravel(): bool
    {
        return true;
    }

    public function estado(): string
    {
        return self::BETA;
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
                'descricao' => 'CPF ou CNPJ consultado. Com ou sem pontuação.',
                'exemplo' => '19131243000197',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Negativa` (nada consta), `Positiva` (constam protestos) ou `INDETERMINADO` quando a origem responde sem a relação de protestos.'],
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => 'Atalho do veredito: `true` quando nenhum título foi encontrado.'],
            ['caminho' => 'com_datas', 'tipo' => 'boolean', 'descricao' => 'Sempre `true` aqui — é o que distingue esta consulta da de resumo.'],
            ['caminho' => 'total_titulos', 'tipo' => 'integer', 'descricao' => 'Quantidade de títulos protestados.'],
            ['caminho' => 'valor_total', 'tipo' => 'number', 'descricao' => 'Soma dos valores protestados, em reais.'],
            ['caminho' => 'registros[].data_protesto', 'tipo' => 'string', 'descricao' => 'Data do protesto daquele título (dd/mm/aaaa). Os títulos vêm do mais recente para o mais antigo.'],
            ['caminho' => 'registros[].valor_protestado', 'tipo' => 'number', 'descricao' => 'Valor daquele título, em reais.'],
            ['caminho' => 'registros[].uf', 'tipo' => 'string', 'descricao' => 'UF do cartório onde o título está protestado.'],
            ['caminho' => 'registros[].cidade', 'tipo' => 'string', 'descricao' => 'Município do cartório.'],
            ['caminho' => 'registros[].cartorio', 'tipo' => 'string', 'descricao' => 'Nome do cartório de protesto.'],
            ['caminho' => 'cartorios[].cartorio', 'tipo' => 'string', 'descricao' => 'Cartório com protesto do consultado.'],
            ['caminho' => 'cartorios[].endereco', 'tipo' => 'string', 'descricao' => 'Endereço do cartório — é nele que se pede a certidão do protesto.'],
            ['caminho' => 'cartorios[].telefone', 'tipo' => 'string', 'descricao' => 'Telefone do cartório, quando a origem informa.'],
            ['caminho' => 'cartorios[].quantidade', 'tipo' => 'integer', 'descricao' => 'Quantos títulos estão naquele cartório.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '19131243000197'];
    }

    public function exemploResposta(): array
    {
        return [
            'status' => 'Positiva',
            'nada_consta' => false,
            'com_datas' => true,
            'total_titulos' => 7,
            'valor_total' => 72273.71,
            'registros' => [
                [
                    'uf' => 'SP',
                    'cidade' => 'São Paulo',
                    'cartorio' => '3º Tabelião de Protesto de Letras e Títulos',
                    'data_protesto' => '17/08/2026',
                    'valor_protestado' => 12450.9,
                ],
            ],
            'cartorios' => [
                [
                    'uf' => 'SP',
                    'cidade' => 'São Paulo',
                    'cartorio' => '3º Tabelião de Protesto de Letras e Títulos',
                    'endereco' => 'Rua Exemplo, 100 — Centro',
                    'telefone' => '1133334444',
                    'quantidade' => 4,
                ],
            ],
            'mensagem' => 'Constam 7 título(s) protestado(s), com data.',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Chame a de resumo antes, quando a dúvida é se existe protesto',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'As duas respondem o mesmo conjunto de títulos; esta acrescenta a data e custa mais. '
                        .'Se o seu fluxo só precisa saber se há protesto, a de resumo resolve — e aí você chama '
                        .'esta apenas nos casos positivos. Não encadeamos por você: a chamada extra é dinheiro '
                        .'seu, e quem decide gastar é você.',
                ],
            ],
            [
                'titulo' => 'Descoberta, não prova',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O resultado diz que existe protesto, quando e onde. A certidão com fé pública se pede no '
                        .'cartório indicado em `cartorios[]`. O PDF que acompanha é o nosso comprovante da '
                        .'consulta, com a data em que ela foi feita, e vai incluso.',
                ],
            ],
            [
                'titulo' => 'Credor e apresentante não são informados',
                'nivel' => 'info',
                'paragrafos' => [
                    'Nenhuma modalidade desta base informa quem protestou.',
                ],
            ],
        ];
    }
}
