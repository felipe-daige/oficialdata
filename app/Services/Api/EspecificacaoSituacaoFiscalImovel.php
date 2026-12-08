<?php

namespace App\Services\Api;

use App\Services\Consultas\Fontes\Advocacia\SituacaoFiscalImovelFonte;

/**
 * Situação fiscal do imóvel (07/12/2026): IPTU do ano em aberto e débitos em dívida ativa, pela
 * inscrição imobiliária, no sistema da prefeitura. Fonte `situacao_fiscal_imovel`, caminho próprio
 * por cidade (`prefeitura_situacao`). Irmã SEM fé pública da `certidao-iptu`.
 *
 * Aberta em 07/12/2026 depois da prova real em produção (Itapecerica da Serra, R$ 0):
 * `docs/provedores/prefeituras/smokes.md`.
 */
class EspecificacaoSituacaoFiscalImovel extends EspecificacaoApiBase
{
    public function integravel(): bool
    {
        return true;
    }

    public function slug(): string
    {
        return 'situacao-fiscal-imovel';
    }

    public function chaveFonte(): ?string
    {
        return 'situacao_fiscal_imovel';
    }

    public function nome(): string
    {
        return 'Situação fiscal do imóvel: IPTU e dívida ativa';
    }

    public function resumo(): string
    {
        return 'Mostra o IPTU do ano em aberto e os débitos em dívida ativa de um imóvel, pela inscrição, na prefeitura.';
    }

    public function descricao(): array
    {
        return [
            'Responde "este imóvel deve alguma coisa à prefeitura agora?", com a lista do que está em '
                .'aberto: exercício, tributo e valor, separando o IPTU do ano da dívida ativa.',
            'Consulta à situação, não é certidão: não tem número, validade nem fé pública. Para '
                .'escritura ou financiamento, use a `certidao-iptu`.',
        ];
    }

    protected function jurisdicao(): array
    {
        return array_values(array_unique(array_map(
            fn (array $o) => substr($o['label'], -2),
            SituacaoFiscalImovelFonte::opcoesPrefeitura(),
        )));
    }

    protected function nomeOrgao(): string
    {
        return 'Prefeituras municipais';
    }

    public function parametros(): array
    {
        $opcoes = SituacaoFiscalImovelFonte::opcoesPrefeitura();

        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Identifica o alvo do pedido (a quem o resultado fica associado). Não é usado na '
                    .'busca: o imóvel é a inscrição.',
                'exemplo' => '12345678000190',
            ],
            [
                'nome' => 'imovel_prefeitura',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Cidade do imóvel, um destes valores: '
                    .(implode(', ', array_map(fn (array $o) => "`{$o['valor']}` ({$o['label']})", $opcoes)) ?: 'nenhuma cidade aberta ainda')
                    .'. Fora da lista a consulta é recusada sem cobrar.',
                'exemplo' => 'sp:itapecerica-da-serra',
            ],
            [
                'nome' => 'inscricao_imobiliaria',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Inscrição imobiliária como está no carnê do IPTU, com ou sem pontos.',
                'exemplo' => '12345.67.89.0001.00.000',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO`, `NAO_ENCONTRADO` (a prefeitura não reconheceu a inscrição) ou `INDISPONIVEL`.'],
            ['caminho' => 'identificadores.inscricao_imobiliaria', 'tipo' => 'string', 'descricao' => 'A inscrição consultada, no formato da prefeitura.'],
            ['caminho' => 'dados.situacao_fiscal', 'tipo' => 'string', 'descricao' => '"Com débitos em aberto" ou "Sem débitos em aberto".'],
            ['caminho' => 'dados.total_iptu_em_aberto', 'tipo' => 'string|null', 'descricao' => 'Soma do IPTU do exercício em aberto, em reais. `null` quando a prefeitura não informa valores (São Paulo com débito).'],
            ['caminho' => 'dados.total_divida_ativa', 'tipo' => 'string|null', 'descricao' => 'Soma dos débitos em dívida ativa, em reais. `null` quando a prefeitura não informa valores.'],
            ['caminho' => 'dados.valores_debitos', 'tipo' => 'string', 'descricao' => 'Só quando há débito sem valores: o aviso de que a prefeitura não os informa nesta consulta.'],
            ['caminho' => 'dados.iptu_em_aberto[]', 'tipo' => 'array', 'descricao' => 'Uma linha por exercício e tributo: `exercicio`, `tributo`, `total`.'],
            ['caminho' => 'dados.divida_ativa[]', 'tipo' => 'array', 'descricao' => 'Uma linha por débito inscrito em dívida ativa, nos mesmos campos.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo, com o aviso de que não é certidão.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '12345678000190', 'imovel_prefeitura' => 'sp:itapecerica-da-serra', 'inscricao_imobiliaria' => '12345.67.89.0001.00.000'];
    }

    public function exemploResposta(): array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'identificadores' => ['inscricao_imobiliaria' => '12345.67.89.0001.00.000'],
            'dados' => [
                'situacao_fiscal' => 'Com débitos em aberto',
                'total_iptu_em_aberto' => 'R$ 1.234,56',
                'total_divida_ativa' => 'R$ 0,00',
                'iptu_em_aberto' => [['exercicio' => '2026', 'tributo' => '406 - IPTU', 'total' => 'R$ 1.234,56']],
            ],
            'mensagem' => 'Constam débitos do imóvel na Prefeitura de Itapecerica da Serra. Consulta à situação, não é certidão: não tem número, validade nem fé pública.',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Situação, não certidão',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A resposta é o que a prefeitura mostra em aberto no momento da consulta. Não tem número, '
                        .'validade nem fé pública: para escritura ou financiamento, peça a `certidao-iptu`.',
                ],
            ],
            [
                'titulo' => 'Sem débitos só quando a prefeitura diz',
                'nivel' => 'aviso',
                'paragrafos' => [
                    '"Sem débitos em aberto" só sai quando a prefeitura responde as duas partes (IPTU do ano e '
                        .'dívida ativa). Se uma delas não responde, a consulta é refeita e não vira resultado.',
                ],
            ],
            [
                'titulo' => 'São Paulo: se há débito, sem os valores',
                'nivel' => 'aviso',
                'paragrafos' => [
                    'Em `sp:sao-paulo` a inscrição é o SQL (11 dígitos, com o dígito verificador). Sem login '
                        .'do dono, a prefeitura diz se há débito (IPTU ou dívida ativa), mas não quanto: com '
                        .'débito, os totais vêm `null` e `dados.valores_debitos` traz o aviso. Sem débito, os '
                        .'totais vêm zerados. A resposta leva de 1 a 3 minutos.',
                ],
            ],
        ];
    }
}
