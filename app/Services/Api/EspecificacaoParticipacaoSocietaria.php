<?php

namespace App\Services\Api;

/**
 * Participação societária pelo dump dos dados abertos da Receita Federal.
 *
 * A única classe de bem do kit que não depende de terceiro nenhum: os 28 milhões de linhas de
 * sócios da RFB moram no nosso banco (`rfb:socios-sync`), e a consulta não sai da máquina. Custo
 * marginal zero, cobertura nacional, frescor mensal.
 *
 * 🔴 **A origem publica o CPF MASCARADO** (`***342537**`). O casamento é máscara + nome completo e
 * sai como `INDICIO`, nunca confirmação. Sem nome, a fonte se declara indisponível em vez de
 * devolver as dezenas de pessoas que compartilham a mesma máscara.
 *
 * Spec: `docs/produtos/busca-de-bens/estado-atual.md` §11.4.
 */
class EspecificacaoParticipacaoSocietaria extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'participacao-societaria';
    }

    /** Aberta em 21/11/2026: 27 consultas de 7 clientes em 60 dias, 100%, base local, R$ 0 de origem. */
    public function integravel(): bool
    {
        return true;
    }

    public function chaveFonte(): ?string
    {
        return 'participacao_societaria';
    }

    public function nome(): string
    {
        return 'Participação societária (RFB)';
    }

    public function resumo(): string
    {
        return 'Em que empresas um CPF ou CNPJ consta como sócio, pelo quadro societário publicado pela Receita Federal.';
    }

    public function descricao(): array
    {
        return [
            'Responde a pergunta inversa do cartão CNPJ: em vez de "quem são os sócios desta empresa", '
                .'responde "de que empresas esta pessoa é sócia": cobertura nacional, incluindo as '
                .'participações já encerradas.',
            'A base é o quadro de sócios dos dados abertos da Receita Federal, carregado por nós. Não há '
                .'chamada a origem externa nenhuma no caminho: a consulta é feita no nosso banco.',
            '🔴 Para pessoa física o vínculo é INDÍCIO, não confirmação, a Receita publica o CPF mascarado. '
                .'Leia a primeira nota antes de integrar.',
        ];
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
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) do sócio procurado. Com ou sem máscara.',
                'exemplo' => '12345678909',
            ],
            [
                'nome' => 'nome',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => '🔴 OBRIGATÓRIO na prática quando o alvo é pessoa física: a base traz o CPF '
                    .'mascarado, e sem o nome completo não há como desempatar. Sem ele a consulta é recusada '
                    .'sem cobrar, em vez de devolver os homônimos de máscara.',
                'exemplo' => 'MARIA DE SOUZA LIMA',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Positiva` quando há participação, `Negativa` quando não há.'],
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => '`true` quando o alvo não aparece em nenhum quadro societário da competência carregada.'],
            ['caminho' => 'confianca', 'tipo' => 'string', 'descricao' => '🔴 `INDICIO` para pessoa física (casamento por máscara + nome). Não existe valor que a faça voltar `CONFIRMADO`.'],
            ['caminho' => 'competencia', 'tipo' => 'string', 'descricao' => '🔴 O mês do arquivo da Receita que está carregado. É a data a que a resposta se refere, não é hoje.'],
            ['caminho' => 'total_ativas', 'tipo' => 'integer', 'descricao' => 'Participações vigentes na competência.'],
            ['caminho' => 'total_encerradas', 'tipo' => 'integer', 'descricao' => 'Participações que sumiram entre dois snapshots, saída detectada por diferença, com resolução mensal.'],
            ['caminho' => 'total_registros', 'tipo' => 'integer', 'descricao' => 'Soma das duas.'],
            ['caminho' => 'detalhadas[]', 'tipo' => 'array', 'descricao' => 'Uma entrada por empresa ativa: CNPJ, razão social, qualificação do sócio e data de entrada.'],
            ['caminho' => 'encerradas[]', 'tipo' => 'array', 'descricao' => 'Idem para as encerradas, com `saida_detectada_em`, o MÊS em que a linha desapareceu do arquivo, não a data do ato.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo, já com a competência.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '12345678909',
            'nome' => 'MARIA DE SOUZA LIMA',
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'status' => 'Positiva',
            'nada_consta' => false,
            'confianca' => 'INDICIO',
            'competencia' => '2026-07',
            'total_ativas' => 2,
            'total_encerradas' => 1,
            'total_registros' => 3,
            'detalhadas' => [
                ['cnpj' => '12345678000190', 'razao_social' => 'EMPRESA EXEMPLO LTDA', 'qualificacao' => 'Sócio-Administrador', 'entrada_em' => '2018-03-12'],
            ],
            'encerradas' => [
                ['cnpj' => '98765432000121', 'razao_social' => 'OUTRA EMPRESA LTDA', 'saida_detectada_em' => '2026-02'],
            ],
            'mensagem' => '2 participações ativas e 1 encerrada na competência 07/2026.',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Pessoa física é INDÍCIO, e sem nome não roda',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A Receita publica o CPF do sócio mascarado (`***342537**`). São seis dígitos: milhares de '
                        .'pessoas compartilham a mesma máscara no Brasil.',
                    'O casamento é feito por máscara MAIS nome completo, e por isso `confianca` volta sempre '
                        .'`INDICIO`. Tratar como confirmado, e afirmar num laudo que fulano é sócio de uma '
                        .'empresa, é o erro caro deste contrato.',
                    'Alvo PF sem `nome` faz a consulta ser recusada antes de cobrar. É deliberado: devolver os '
                        .'homônimos de máscara seria pior que não responder.',
                    'Para CNPJ não há máscara nenhuma, e o vínculo é exato.',
                ],
            ],
            [
                'titulo' => 'A resposta é do MÊS PASSADO, e diz qual',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O arquivo da Receita é mensal, e entre a publicação e a movimentação real há cerca de 40 '
                        .'dias. O campo `competencia` diz exatamente a que mês a resposta se refere.',
                    'Alvo em litígio recente é justamente o caso em que essa defasagem decide: uma saída de '
                        .'sociedade feita no mês passado ainda não está aqui. Para isso existe a consulta paga '
                        .'de vínculos societários, que traz data de fim, as duas coexistem de propósito.',
                ],
            ],
            [
                'titulo' => 'Saída é detectada por diferença',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O arquivo não tem data de saída de sócio. Ela é calculada comparando dois snapshots '
                        .'mensais, então `saida_detectada_em` é o MÊS em que a linha sumiu, nunca a data do '
                        .'ato societário.',
                    'Serve para saber que saiu, não para provar quando saiu.',
                ],
            ],
        ];
    }
}
