<?php

namespace App\Services\Api;

/**
 * Lista de Devedores da PGFN — dívida ativa da União e do FGTS, por CPF ou CNPJ.
 *
 * 🔴 **Retrato TRIMESTRAL, não consulta ao vivo — e isso é contrato, não detalhe.** A PGFN publica
 * a Lista de Devedores em dados abertos a cada trimestre; nós carregamos aquele arquivo e
 * respondemos dele ({@see \App\Services\Consultas\Providers\PgfnDadosAbertosProvider}). A resposta
 * traz `posicao`, que é a data do retrato, e a `mensagem` já diz que pagamentos e inscrições
 * posteriores podem não estar refletidos. Vender isto como situação de hoje seria vender outra
 * coisa — por isso a nota é `critico` e não `info`.
 *
 * 🔴 **PF exige `nome`, e o motivo é da origem:** a PGFN publica o CPF **mascarado**. O casamento é
 * feito por sufixo do documento + nome, e sem nome não há como afirmar que a inscrição é daquele
 * CPF. A fonte declara `aplicavelPara() = false` nesse caso, então a chamada é recusada na entrada
 * **sem cobrar** — `obrigatorio_pf` no parâmetro faz a recusa acontecer na porta, com mensagem que
 * diz o que falta, em vez de um `602` genérico.
 *
 * ⚠️ **O que a Lista NÃO contém:** inscrição parcelada, garantida ou com exigibilidade suspensa sai
 * da Lista de Devedores por determinação legal. A resposta conta essas em `outras_inscricoes` quando
 * as conhece, e a `mensagem` avisa. "Nada consta" aqui não é "não tem dívida ativa": é "não está na
 * Lista de Devedores na data do retrato".
 *
 * Caminho 100% nosso, sem provedor de dados na frente — faixa própria em
 * {@see \App\Support\Api\FaixaPrecoApi}. Contrato da fonte:
 * {@see \App\Services\Consultas\Fontes\Advocacia\PgfnDevedoresFonte}.
 */
class EspecificacaoDevedoresPgfn extends EspecificacaoApiBase
{
    public function slug(): string
    {
        return 'devedores-pgfn';
    }

    public function chaveFonte(): ?string
    {
        return 'pgfn_devedores';
    }

    public function nome(): string
    {
        return 'Dívida Ativa — Lista de Devedores PGFN';
    }

    public function resumo(): string
    {
        return 'Se um CPF ou CNPJ consta na Lista de Devedores da PGFN, com o total inscrito e a natureza dos débitos.';
    }

    public function descricao(): array
    {
        return [
            'Responde se o documento consultado consta na Lista de Devedores da Procuradoria-Geral da '
                .'Fazenda Nacional — dívida ativa da União e do FGTS —, com o total inscrito, a divisão '
                .'entre tributário e não tributário e a natureza de cada débito.',
            'A resposta traz `posicao`: o trimestre do retrato publicado pela PGFN, em `MM/AAAA`. A Lista é '
                .'divulgada por trimestre, e a própria PGFN publica com atraso — em 09/11/2026 o retrato mais '
                .'recente que ela havia publicado era o de 06/2026. Pagamento ou inscrição posterior a essa '
                .'data ainda não aparece, aqui nem em lugar nenhum.',
            'Para CPF o `nome` é obrigatório, porque a PGFN publica o documento da pessoa física '
                .'mascarado e é o nome que confirma de quem é a inscrição.',
        ];
    }

    protected function jurisdicao(): array
    {
        return ['BR'];
    }

    protected function nomeOrgao(): string
    {
        return 'Procuradoria-Geral da Fazenda Nacional (PGFN)';
    }

    protected function siteOrgao(): ?string
    {
        return 'https://www.gov.br/pgfn/';
    }

    /**
     * ✅ **ABERTA a cliente em 2026-11-09**, com smoke no alvo próprio (CNPJ 63112970000107):
     * protocolo 1090, `202` no aceite e `200` no acompanhamento, `Negativa` / `nada_consta`, e
     * **R$ 0 de origem** — a resposta sai da base local, sem chamada externa.
     *
     * Medido no mesmo smoke e já refletido no contrato: `posicao` vem em **`MM/AAAA`** (veio
     * `06/2026`), e `origem`/`casamento` não saem no payload (removidos em `projetarResposta()`).
     * O retrato de 06/2026 é o MAIS RECENTE que a PGFN publicou — conferido em 09/11 com
     * `ultimoTrimestre()`, que devolve `2026_trimestre_02`. O atraso é da origem, não nosso.
     */
    public function integravel(): bool
    {
        return true;
    }

    public function estado(): string
    {
        return self::BETA;
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) consultado. Com ou sem pontuação.',
                'exemplo' => '19131243000197',
            ],
            [
                'nome' => 'nome',
                'tipo' => 'string',
                // Lido pelo `ExecutarConsultaController`: recusa na porta, antes de cobrar.
                'obrigatorio_pf' => true,
                'obrigatorio' => false,
                'descricao' => '**Obrigatório quando `cpf_cnpj` é um CPF**: a origem publica o CPF mascarado, '
                    .'e é o nome que confirma a quem a inscrição pertence. A chamada sem ele é recusada com '
                    .'`422`, sem cobrança. Para CNPJ é opcional.',
                'exemplo' => 'MARIA DE SOUZA LIMA',
            ],
            [
                'nome' => 'uf',
                'tipo' => 'string(2)',
                'obrigatorio' => false,
                'descricao' => 'UF do alvo. Não filtra a dívida — serve para desempatar homônimo no casamento '
                    .'por nome, e só é lida quando `cpf_cnpj` é um CPF.',
                'exemplo' => 'MG',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Positiva` (consta na Lista), `Negativa` (nada consta) ou `INDETERMINADO` quando a origem responde sem a relação.'],
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => 'Atalho do veredito. `true` significa "não está na Lista na data do retrato", não "não tem dívida" — ver as notas.'],
            ['caminho' => 'posicao', 'tipo' => 'string', 'descricao' => '🔴 Trimestre do retrato publicado pela PGFN, no formato `MM/AAAA` (ex.: `06/2026`) — medido, não ISO. É a data a que TODA a resposta se refere.', 'nulo' => true],
            ['caminho' => 'total_divida', 'tipo' => 'number', 'descricao' => 'Total inscrito, em reais.', 'nulo' => true],
            ['caminho' => 'total_tributario', 'tipo' => 'number', 'descricao' => 'Parte tributária do total.', 'nulo' => true],
            ['caminho' => 'total_nao_tributario', 'tipo' => 'number', 'descricao' => 'Parte não tributária do total (FGTS, multas, ressarcimentos).', 'nulo' => true],
            ['caminho' => 'total_registros', 'tipo' => 'integer', 'descricao' => 'Quantas naturezas de débito a origem relacionou.'],
            ['caminho' => 'registros[].descricao', 'tipo' => 'string', 'descricao' => 'Natureza do débito, como a PGFN a nomeia.'],
            ['caminho' => 'registros[].total', 'tipo' => 'number', 'descricao' => 'Total daquela natureza, em reais.'],
            ['caminho' => 'registros[].debitos', 'tipo' => 'array', 'descricao' => 'Débitos daquela natureza, quando a origem os detalha.', 'nulo' => true],
            ['caminho' => 'nome', 'tipo' => 'string', 'descricao' => 'Nome ou razão social do devedor, como consta na origem.', 'nulo' => true],
            ['caminho' => 'nome_fantasia', 'tipo' => 'string', 'descricao' => 'Nome fantasia, quando a origem informa.', 'nulo' => true],
            ['caminho' => 'nome_origem', 'tipo' => 'string', 'descricao' => 'O nome exatamente como publicado pela PGFN — é por ele que o casamento de CPF mascarado se confere.', 'nulo' => true],
            ['caminho' => 'municipio', 'tipo' => 'string', 'descricao' => 'Município do devedor na origem.', 'nulo' => true],
            ['caminho' => 'uf', 'tipo' => 'string(2)', 'descricao' => 'UF do devedor na origem.', 'nulo' => true],
            ['caminho' => 'outras_inscricoes', 'tipo' => 'array', 'descricao' => 'Inscrições parceladas, garantidas ou suspensas, que por lei não entram na Lista de Devedores. Quando vem preenchido, "nada consta" merece leitura.', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo, já com a data do retrato e a ressalva das outras inscrições.'],
        ];
    }

    /**
     * 🔴 Remove do payload o que é mecânica INTERNA do casamento, não produto.
     *
     * `origem` nomeia o caminho que rodou e `casamento` descreve COMO o CPF mascarado foi casado.
     * Nenhum dos dois é informação que o integrador compra, e o primeiro é exatamente a classe de
     * campo que a regra de 09/11/2026 manda não publicar: o cliente compra a operação, não o nosso
     * arranjo de origem. O que ele precisa saber sobre a natureza do dado está em `posicao`,
     * `nome_origem` e nas notas.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function projetarResposta(array $dados): array
    {
        unset($dados['origem'], $dados['casamento']);

        return $dados;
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
            'posicao' => '06/2026',
            'total_divida' => 1284733.12,
            'total_tributario' => 1102480.0,
            'total_nao_tributario' => 182253.12,
            'total_registros' => 2,
            'registros' => [
                ['descricao' => 'IRPJ', 'total' => 1102480.0],
                ['descricao' => 'FGTS', 'total' => 182253.12],
            ],
            'nome' => 'EMPRESA EXEMPLO LTDA',
            'nome_origem' => 'EMPRESA EXEMPLO LTDA',
            'municipio' => 'Belo Horizonte',
            'uf' => 'MG',
            'outras_inscricoes' => null,
            'mensagem' => 'Constam débitos inscritos na Dívida Ativa. Dados abertos da PGFN, posição de 06/2026 — pode não refletir pagamentos ou inscrições posteriores.',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'A resposta é de uma DATA, não de agora',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A PGFN divulga a Lista de Devedores por trimestre, e é dela que esta consulta responde. '
                        .'`posicao` diz a data do retrato: dívida paga depois dela ainda aparece, e inscrição '
                        .'feita depois dela ainda não aparece.',
                    'Se a sua decisão exige a situação de hoje, o documento que a responde é a certidão de '
                        .'débitos — outro produto, com outra natureza e outro preço.',
                ],
            ],
            [
                'titulo' => '"Nada consta" não é "não tem dívida"',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Inscrição parcelada, garantida por depósito ou com exigibilidade suspensa sai da Lista '
                        .'de Devedores por determinação legal. O devedor pode ter dívida ativa milionária e '
                        .'não constar na Lista.',
                    'Quando conhecemos essas inscrições, elas vêm em `outras_inscricoes` e a `mensagem` as '
                        .'conta. Leia esse campo antes de concluir regularidade a partir de `nada_consta`.',
                ],
            ],
            [
                'titulo' => 'CPF exige nome, porque a origem mascara o documento',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A PGFN publica o CPF da pessoa física mascarado. O casamento é por sufixo do documento '
                        .'mais o nome, e sem o nome não há afirmação possível — por isso a chamada de CPF sem '
                        .'`nome` é recusada na entrada, sem cobrança.',
                    'Homônimo existe. Confira `nome_origem` e, quando houver dúvida, mande `uf` para '
                        .'desempatar. Não afirmamos casamento que não é único.',
                ],
            ],
            [
                'titulo' => 'Sem documento da origem',
                'nivel' => 'info',
                'paragrafos' => [
                    'A Lista de Devedores é base de dados, não certidão: a origem não emite documento. O PDF '
                        .'que acompanha é comprovante NOSSO da consulta, com a data em que ela foi feita, e '
                        .'vai incluso, sem taxa.',
                ],
            ],
        ];
    }
}
