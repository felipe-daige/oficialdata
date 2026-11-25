<?php

namespace App\Services\Api;

/**
 * Licenciamento ambiental da CETESB (São Paulo) — integração própria, sem provedor.
 *
 * Desde 24/11/2026 a origem é a API pública do e-CETESB (a base começa em 07/03/2023).
 *
 * 🔴 **Não é RPA.** A consulta pública do e-CETESB responde a HTTP puro; não há navegador. A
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
        return 'Licenciamento ambiental: CETESB';
    }

    public function resumo(): string
    {
        return 'Solicitações de licenciamento ambiental de um CNPJ no e-CETESB, desde março de 2023, com situação, validade e agência.';
    }

    public function descricao(): array
    {
        return [
            'Responde "o que esta empresa pediu e obteve na CETESB desde março de 2023": solicitações de '
                .'licenciamento, situação, validade da licença e o empreendimento de cada uma, no estado de São Paulo.',
            'É due diligence ambiental de verdade, a pergunta que a certidão negativa não responde. Uma '
                .'empresa sem débito fiscal pode ter uma licença vencida, um processo parado ou uma unidade '
                .'operando sem autorização.',
            'A origem é pública e gratuita. O preço cobre a automação, a leitura do detalhe de cada solicitação e o arquivamento.',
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
            ['caminho' => 'registros[]', 'tipo' => 'array', 'descricao' => 'Uma entrada por solicitação: `solicitacao`, `data`, `objeto`, `situacao`, `desde`, `validade`, `processo`, `empreendimento`, `municipio`, `agencia` e `documento_url` (PDF emitido na CETESB).'],
            ['caminho' => 'solicitacoes_omitidas', 'tipo' => 'integer', 'descricao' => 'Quantas solicitações ficaram fora da lista por teto de leitura.'],
            ['caminho' => 'fichas_indisponiveis', 'tipo' => 'integer', 'descricao' => '🔴 Quantos detalhes a origem não abriu nesta execução. Maior que zero significa leitura PARCIAL, ver a nota.'],
            ['caminho' => 'fichas_omitidas', 'tipo' => 'integer', 'descricao' => 'Quantos detalhes ficaram de fora por teto de leitura, para não martelar um servidor público gratuito.'],
            ['caminho' => 'cobertura_desde', 'tipo' => 'date', 'descricao' => 'Primeira data coberta pela base do e-CETESB (`2023-03-07`). Antes disso a origem não tem dado.'],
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
            'fichas_indisponiveis' => 0,
            'fichas_omitidas' => 0,
            'registros' => [
                ['solicitacao' => '93000001', 'data' => '25/11/2024', 'objeto' => 'Licença de Operação', 'situacao' => 'Emitido', 'validade' => '25/11/2029', 'empreendimento' => 'Unidade Industrial I'],
            ],
            'cobertura_desde' => '2023-03-07',
            'mensagem' => '3 solicitações no licenciamento da CETESB. A consulta cobre as solicitações registradas no e-CETESB desde março de 2023.',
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
                        .'lista devolvida está certa no que traz, mas não é o retrato completo, e um laudo '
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
                    'Serve para investigar e para instruir, não para juntar como certidão negativa ambiental, '
                        .'que é outra coisa e a origem não emite aqui.',
                ],
            ],
            [
                'titulo' => 'Só desde março de 2023',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A base pública do e-CETESB começa em 07/03/2023. Licenças e processos do sistema antigo '
                        .'não aparecem, então "nenhuma solicitação" não prova que a empresa nunca teve licença.',
                ],
            ],
            [
                'titulo' => 'CNPJ, não CPF',
                'nivel' => 'info',
                'paragrafos' => [
                    'A origem tem filtro por CPF, mas a fonte é vendida para pessoa jurídica: alvo pessoa '
                        .'física é recusado na aplicabilidade, antes de cobrar.',
                    'Existe um gate interno que libera PF (`advocacia.fontes_pf_liberadas`) e ele está '
                        .'fechado. Enquanto estiver, integre contando com PJ.',
                ],
            ],
        ];
    }
}
