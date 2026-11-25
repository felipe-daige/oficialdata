<?php

namespace App\Services\Api;

/**
 * SIAM/MG — processos ambientais de Minas Gerais (SEMAD/FEAM/IEF/IGAM).
 *
 * Mesma natureza da CETESB: portal ambiental estadual legado, público e gratuito, que responde a
 * HTTP direto. **Não passa pelo contêiner de RPA.**
 *
 * ⚠️ A origem busca por SUBSTRING, e um mesmo documento pode ter vários cadastros de empreendedor
 * (filiais, municípios). Contrato dos 2 caminhos e as armadilhas de parsing:
 * `docs/provedores/semad-mg/siam-mg.md`.
 */
class EspecificacaoSiamProcessos extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'siam-processos-mg';
    }

    /** Aberta em 21/11/2026: com processo (Vale: 54 processos) e sem processo (CNPJ da casa), R$ 0. */
    public function integravel(): bool
    {
        return true;
    }

    public function chaveFonte(): ?string
    {
        return 'siam_processos';
    }

    public function nome(): string
    {
        return 'Processos ambientais: SIAM/MG';
    }

    public function resumo(): string
    {
        return 'Processos ambientais de um CPF/CNPJ no SIAM de Minas Gerais, agrupados pelos cadastros de empreendedor.';
    }

    public function descricao(): array
    {
        return [
            'Responde "o que este empreendedor tem no sistema ambiental de Minas": processos de '
                .'licenciamento, autorizações e o andamento de cada um, no SIAM da SEMAD.',
            'É a contraparte mineira da consulta de licenciamento da CETESB, e serve à mesma pergunta de due '
                .'diligence: passivo ambiental não aparece em certidão de débito.',
            'Origem pública e gratuita. O preço cobre a automação, o parsing e o arquivamento.',
        ];
    }

    protected function jurisdicao(): array
    {
        return ['MG'];
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) do empreendedor. Com ou sem máscara.',
                'exemplo' => '12345678000190',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO`, `NAO_ENCONTRADO` ou `INDISPONIVEL`. Empreendedor sem processo é resposta, não falha.'],
            ['caminho' => 'total_empreendedores', 'tipo' => 'integer', 'descricao' => 'Quantos cadastros de empreendedor a origem devolveu para o documento. Costuma ser mais de um: filial e matriz têm cadastros distintos.'],
            ['caminho' => 'total_processos', 'tipo' => 'integer', 'descricao' => 'Soma dos processos de todos os cadastros lidos.'],
            ['caminho' => 'registros[]', 'tipo' => 'array', 'descricao' => 'Uma entrada por processo: número, tipo, situação, município e o cadastro de empreendedor a que pertence.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo, já dizendo quando o detalhamento veio truncado.'],
            ['caminho' => 'consultado_em', 'tipo' => 'datetime', 'descricao' => 'Quando consultamos a origem, em ISO-8601.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '12345678000190'];
    }

    public function exemploResposta(): array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'total_empreendedores' => 2,
            'total_processos' => 5,
            'registros' => [
                ['processo' => '00000/2019/001/2019', 'tipo' => 'Licenciamento Ambiental', 'situacao' => 'Concluído', 'municipio' => 'Betim'],
            ],
            'mensagem' => '5 processos ambientais em 2 cadastros de empreendedor.',
            'consultado_em' => '2026-08-28T09:44:12-03:00',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Um documento, vários cadastros, e um teto',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O mesmo CNPJ costuma ter mais de um cadastro de empreendedor no SIAM: uma por unidade, '
                        .'por município, por época. A relação de cadastros vem COMPLETA sempre.',
                    'O detalhamento dos processos tem teto, acima dele o retorno é marcado como truncado, '
                        .'nunca silenciosamente cortado. É pausa e teto por educação com servidor público '
                        .'gratuito: é o que mantém a porta aberta.',
                ],
            ],
            [
                'titulo' => 'A origem busca por semelhança de texto',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A consulta do portal casa substring, não igualdade de documento. Confira o cadastro '
                        .'devolvido antes de atribuir um processo ao seu alvo.',
                ],
            ],
            [
                'titulo' => 'Não é certidão',
                'nivel' => 'info',
                'paragrafos' => [
                    'O SIAM não emite documento por esta via. O que volta é a leitura estruturada das telas '
                        .'públicas, com a data em que foi feita, serve para investigar e instruir.',
                ],
            ],
        ];
    }
}
