<?php

namespace App\Services\Api;

/**
 * Licenciamento ambiental da CETESB (São Paulo) — integração própria, sem provedor.
 *
 * 🔴 **Não é RPA.** O formulário da CETESB responde a `curl` puro; não há navegador no caminho. A
 * fonte entra na camada de consultas mesmo assim para herdar job, progresso, estorno, trilha e
 * detecção de saúde — reimplementar isso num caminho à parte é como nasce um segundo caminho de
 * dinheiro.
 *
 * Origem pública e gratuita: R$ 0,00 de provedor. Levantamento: `docs/provedores/cetesb/cetesb.md`.
 */
class EspecificacaoCetesbLicenciamento extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'cetesb-licenciamento';
    }

    public function chaveFonte(): ?string
    {
        return 'cetesb_licenciamento';
    }

    public function nome(): string
    {
        return 'Licenciamento ambiental — CETESB';
    }

    public function resumo(): string
    {
        return 'Solicitações e licenças ambientais de um CNPJ na CETESB, com as unidades e o andamento de cada processo.';
    }

    public function descricao(): array
    {
        return [
            'Responde "o que esta empresa tem em aberto na CETESB": solicitações de licenciamento, licenças '
                .'emitidas e as unidades às quais elas pertencem, no estado de São Paulo.',
            'É due diligence ambiental de verdade — a pergunta que a certidão negativa não responde. Uma '
                .'empresa sem débito fiscal pode ter uma licença vencida, um processo parado ou uma unidade '
                .'operando sem autorização.',
            'A origem é pública e gratuita. O preço cobre a automação, o parsing das fichas e o arquivamento.',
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
                'descricao' => 'CNPJ (14 dígitos) do empreendedor. Com ou sem máscara.',
                'exemplo' => '12345678000190',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO`, `NAO_ENCONTRADO` ou `INDISPONIVEL`. Alvo sem processo é RESPOSTA, não falha.'],
            ['caminho' => 'total_solicitacoes', 'tipo' => 'integer', 'descricao' => 'Quantas solicitações de licenciamento a origem devolveu para o CNPJ.'],
            ['caminho' => 'total_unidades', 'tipo' => 'integer', 'descricao' => 'Quantas unidades (endereços/estabelecimentos) aparecem nessas solicitações.'],
            ['caminho' => 'registros[]', 'tipo' => 'array', 'descricao' => 'Uma entrada por solicitação, com número, objeto, unidade e situação.'],
            ['caminho' => 'fichas_indisponiveis', 'tipo' => 'integer', 'descricao' => '🔴 Quantas fichas de detalhe a origem não abriu nesta execução. Maior que zero significa leitura PARCIAL — ver a nota.'],
            ['caminho' => 'fichas_omitidas', 'tipo' => 'integer', 'descricao' => 'Quantas fichas ficaram de fora por teto de leitura, para não martelar um servidor público gratuito.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo.'],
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
            'total_solicitacoes' => 3,
            'total_unidades' => 2,
            'fichas_indisponiveis' => 0,
            'fichas_omitidas' => 0,
            'registros' => [
                ['numero' => '000000/2024', 'objeto' => 'Licença de Operação', 'situacao' => 'Deferida', 'unidade' => 'Unidade Industrial I'],
            ],
            'mensagem' => '3 solicitações de licenciamento encontradas em 2 unidades.',
            'consultado_em' => '2026-08-28T09:31:07-03:00',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Leitura parcial é declarada, não escondida',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Quando `fichas_indisponiveis` é maior que zero, lemos menos do que a origem tinha. A '
                        .'lista devolvida está certa no que traz, mas não é o retrato completo — e um laudo '
                        .'que afirme "nada pendente" em cima de leitura parcial afirma o que ninguém apurou.',
                    'É o mesmo princípio da prova de alcance da Pesquisa Prévia: o número que separa "não '
                        .'existe" de "não conseguimos ver" tem de estar na resposta.',
                ],
            ],
            [
                'titulo' => 'Não é certidão',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A CETESB não emite documento por esta via. O que volta é a leitura estruturada das telas '
                        .'públicas dela, com a data em que foi feita.',
                    'Serve para investigar e para instruir — não para juntar como certidão negativa ambiental, '
                        .'que é outra coisa e a origem não emite aqui.',
                ],
            ],
            [
                'titulo' => 'CNPJ, não CPF',
                'nivel' => 'info',
                'paragrafos' => [
                    'O licenciamento é do empreendedor pessoa jurídica, e é assim que a fonte é vendida por '
                        .'padrão: alvo pessoa física é recusado na aplicabilidade, antes de cobrar.',
                    'Existe um gate interno que libera PF (`advocacia.fontes_pf_liberadas`) e ele está '
                        .'fechado. Enquanto estiver, integre contando com PJ.',
                ],
            ],
        ];
    }
}
