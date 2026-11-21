<?php

namespace App\Services\Api;

/**
 * Protestos em cartório, base NACIONAL, **sem a data** dos protestos.
 *
 * Irmã da {@see EspecificacaoProtestos}, que responde o mesmo conjunto COM data. A diferença que se
 * vende é uma só, e o nome do card diz qual — foi assim que a tela resolveu o mesmo problema.
 *
 * 🔴 **A cascata é do CLIENTE, e isso é decisão, não esquecimento** (08/11/2026). O padrão é chamar
 * esta primeira e só pedir a irmã quando vier positivo — mas encadear no servidor transformaria uma
 * chamada de R$ 1,49 em R$ 5,98 sem pedido, e o integrador perderia a capacidade de orçar. Quem paga
 * decide gastar. A cascata automática existe no RELATÓRIO, onde o produto é o laudo fechado e a
 * decisão é nossa ({@see \App\Jobs\Relatorios\GerarRelatorioJob}).
 *
 * ⚠️ **Fonte de DESCOBERTA, não de prova.** A origem não emite documento, então o PDF que
 * acompanha é comprovante NOSSO, incluso e sem taxa — a certidão de protesto se pede no cartório
 * indicado. Também não informa credor nem apresentante (campos vêm vazios, medido em 2026-10-07).
 */
class EspecificacaoProtestosResumo extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'protestos-resumo';
    }

    public function chaveFonte(): ?string
    {
        return 'protestos_resumo';
    }

    public function nome(): string
    {
        return 'Protestos nacionais — resumo, sem datas';
    }

    public function resumo(): string
    {
        return 'Títulos protestados de um CPF ou CNPJ em cartórios de todo o país: quantidade, valor e em que cartório estão.';
    }

    public function descricao(): array
    {
        return [
            'Responde "esta pessoa ou empresa tem protesto em aberto": quantidade de títulos, valor total '
                .'protegido e a relação dos cartórios onde eles estão, com nome, endereço, telefone, cidade e UF.',
            'Cobertura nacional numa chamada só — não é preciso perguntar cartório por cartório nem estado por estado.',
            'Não traz a data de cada protesto. Quando a data importar, a consulta de protestos com data '
                .'responde o mesmo conjunto com a data de cada título: o caminho barato é chamar esta e só '
                .'aprofundar quando vier positivo.',
        ];
    }

    /**
     * 🔴 **FECHADA em 2026-11-11: a Sollos desativou esta consulta no nosso contrato.**
     *
     * Medido no lote #1110 (API da LM Corretora): a #39 (PF) devolveu `400` com *"Esta consulta
     * está desativada."* — resposta sobre a NOSSA conta, não sobre o alvo —, e o `GET /consultas`
     * (gratuito) confirmou que #39 e #40 saíram do contrato, enquanto a irmã COM data (#217) segue
     * `em_producao`. A fonte está em manutenção, então a porta devolveria `602` em toda chamada.
     *
     * Card publicado com o motivo, endpoint fechado — a mesma escolha de ES/PR/PI na família da CND
     * estadual: um endpoint que recusa para sempre gasta o tempo de quem integra. Reabrir é a Sollos
     * reativar os ids (o `GET /consultas` diz quando) e esta linha voltar a `true`.
     *
     * ⚠️ A TELA não depende desta decisão: lá quem decide é a saúde da fonte, e o card reaparece
     * sozinho quando ela sair de manutenção. Aqui a abertura é escrita à mão de propósito.
     */
    public function integravel(): bool
    {
        return false;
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
            ['caminho' => 'com_datas', 'tipo' => 'boolean', 'descricao' => 'Sempre `false` aqui. É o campo que distingue esta consulta da que traz a data de cada protesto.'],
            ['caminho' => 'total_titulos', 'tipo' => 'integer', 'descricao' => 'Quantidade de títulos protestados.'],
            ['caminho' => 'valor_total', 'tipo' => 'number', 'descricao' => 'Soma dos valores protestados, em reais.'],
            ['caminho' => 'registros[].uf', 'tipo' => 'string', 'descricao' => 'UF do cartório onde o título está protestado.'],
            ['caminho' => 'registros[].cidade', 'tipo' => 'string', 'descricao' => 'Município do cartório.'],
            ['caminho' => 'registros[].cartorio', 'tipo' => 'string', 'descricao' => 'Nome do cartório de protesto.'],
            ['caminho' => 'registros[].valor_protestado', 'tipo' => 'number', 'descricao' => 'Valor daquele título, em reais.'],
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
            'com_datas' => false,
            'total_titulos' => 7,
            'valor_total' => 72273.71,
            'registros' => [
                ['uf' => 'SP', 'cidade' => 'São Paulo', 'cartorio' => '3º Tabelião de Protesto de Letras e Títulos', 'valor_protestado' => 12450.9],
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
            'mensagem' => 'Constam 7 título(s) protestado(s). Esta consulta não traz a data dos protestos.',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'A data não vem nesta consulta',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A origem devolve a data como "NÃO DIVULGADO" nesta modalidade. Quem precisa saber '
                        .'QUANDO o título foi protestado usa a consulta de protestos com data, que responde o '
                        .'mesmo conjunto de títulos.',
                    'O caminho barato é este: chame esta consulta; se `nada_consta` for `true`, pare — não há '
                        .'o que aprofundar. Se vier `Positiva`, chame a consulta com data para os títulos. Nós '
                        .'não encadeamos por você de propósito: a segunda chamada custa mais, e a decisão de '
                        .'gastar é sua.',
                ],
            ],
            [
                'titulo' => 'Descoberta, não prova',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O resultado diz que existe protesto e onde ele está. A certidão com fé pública se pede '
                        .'no cartório indicado em `cartorios[]`, que é por isso que endereço e telefone vêm na '
                        .'resposta. O PDF que acompanha é o nosso comprovante da consulta, com a data em que '
                        .'ela foi feita — e vai incluso, sem taxa.',
                ],
            ],
            [
                'titulo' => 'Credor e apresentante não são informados',
                'nivel' => 'info',
                'paragrafos' => [
                    'Nenhuma modalidade desta base informa quem protestou. Se o seu fluxo depende disso, ele '
                        .'não se resolve por aqui.',
                ],
            ],
        ];
    }
}
