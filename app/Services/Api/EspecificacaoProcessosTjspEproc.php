<?php

namespace App\Services\Api;

/**
 * API do eproc do TJSP por CPF/CNPJ, sobre a consulta avançada pública
 * ({@see \App\Services\Consultas\Fontes\Advocacia\TjspEprocProcessosFonte}).
 *
 * Aberta em 01/12/2026 por decisão do Felipe, sobre a prova da fonte com o código desta classe:
 * USP 42 no 1º grau e 1 no 2º, CNPJ da casa vazio, CPF em laço fechado 4 de 4
 * (docs/provedores/tjsp/smokes.md). Uma API para os dois graus: cada chamada gasta dois Turnstiles (R$ 0,02).
 *
 * Difere das outras APIs eproc em três pontos, e as notas do eproc padrão não servem aqui:
 * só documento (o número continua em `processos-tjsp-*-grau`), só o último evento de cada processo,
 * e teto de 1.000 por órgão que a origem NÃO escreve na página.
 */
class EspecificacaoProcessosTjspEproc extends EspecificacaoEprocProcessos
{
    protected function tribunal(): string
    {
        return 'tjsp';
    }

    protected function uf(): string
    {
        return 'SP';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de São Paulo';
    }

    /** Exigido pela base; nome, resumo e slug não o usam, porque a API cobre os dois graus. */
    protected function grau(): int
    {
        return 1;
    }

    public function integravel(): bool
    {
        return true;
    }

    public function slug(): string
    {
        return 'processos-tjsp-eproc';
    }

    public function chaveFonte(): ?string
    {
        return 'tjsp_eproc_processos';
    }

    public function nome(): string
    {
        return 'Processos judiciais: TJSP eproc';
    }

    public function resumo(): string
    {
        return 'Relação de processos de um CPF/CNPJ no eproc do TJSP, 1º e 2º grau, com partes, classe, vara e último evento.';
    }

    public function descricao(): array
    {
        return [
            'Responde "o que existe no eproc do TJSP com este documento": a relação de processos do 1º grau (cível, '
                .'Fazenda Pública e turma recursal) e do 2º grau em que o CPF/CNPJ está cadastrado como parte, com '
                .'instância, classe, assunto, vara, data de autuação, partes e o último evento.',
            'O processo que nasceu no e-SAJ ou foi lido pelo número fica nas APIs `processos-tjsp-primeiro-grau` e '
                .'`processos-tjsp-segundo-grau`: para cobrir o tribunal, chame esta e aquelas.',
            'Leitura direta do portal público do tribunal, não é certidão, não tem validade nem fé pública.',
        ];
    }

    public function parametros(): array
    {
        return [[
            'nome' => 'cpf_cnpj',
            'tipo' => 'string',
            'obrigatorio' => true,
            'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) da parte. Com ou sem máscara.',
            'exemplo' => '63025530000104',
        ]];
    }

    public function camposResposta(): array
    {
        $entregues = ['status', 'nada_consta', 'total_registros', 'registros[].processo', 'registros[].classe',
            'registros[].assunto', 'registros[].vara', 'registros[].distribuicao', 'registros[].partes',
            'registros[].parte_consultada', 'registros[].ultima_movimentacao', 'relacao_limitada', 'mensagem'];

        $campos = array_values(array_filter(parent::camposResposta(), fn (array $c) => in_array($c['caminho'], $entregues, true)));
        array_splice($campos, 4, 0, [[
            'caminho' => 'registros[].instancia', 'tipo' => 'string',
            'descricao' => '`1º grau` ou `2º grau`. O recurso pode ter o mesmo número da ação: aparece uma vez em cada instância.',
        ]]);
        $campos[] = ['caminho' => 'relacao_parcial', 'tipo' => 'boolean',
            'descricao' => '`true` quando um dos graus não respondeu: os processos listados são reais, e a ausência no grau não lido não é afirmada.'];

        return $campos;
    }

    /**
     * Notas próprias inteiras, sem as da família e-SAJ: aquelas falam de relação paginada de 25 em 25,
     * e esta origem entrega tudo numa resposta só, com teto por órgão.
     */
    public function notas(): array
    {
        return array_merge([
            [
                'titulo' => 'Não é certidão',
                'nivel' => 'critico',
                'paragrafos' => [
                    'É PESQUISA processual: leitura do portal público, sem número de validade, sem assinatura e sem '
                        .'fé pública. Não substitui a certidão de distribuição do tribunal.',
                ],
            ],
            [
                'titulo' => 'A relação é da parte',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Vem todo processo em que o documento está cadastrado, em qualquer polo. Para saber se o alvo é '
                        .'autor ou réu, leia `parte_consultada`, que vem com o polo quando o nome dele aparece na linha.',
                ],
            ],
        ], $this->notasDoTribunal());
    }

    /** A forma medida em produção em 01/12/2026, sem dado de pessoa. */
    public function exemploResposta(): array
    {
        return [
            'status' => 'Positiva',
            'nada_consta' => false,
            'total_registros' => 2,
            'registros' => [
                [
                    'processo' => '4001598-63.2025.8.26.0609',
                    'instancia' => '1º grau',
                    'classe' => 'PROCEDIMENTO DO JUIZADO ESPECIAL CÍVEL',
                    'assunto' => 'Indenização por Dano Moral, Responsabilidade do Fornecedor, DIREITO DO CONSUMIDOR',
                    'vara' => 'Juízo Titular I - Vara do Juizado Especial Cível e Criminal da Comarca de Taboão da Serra',
                    'distribuicao' => '24/08/2025',
                    'partes' => 'Autor: Fulano de Tal; Reu: Empresa Exemplo S.A.',
                    'parte_consultada' => 'Reu: Empresa Exemplo S.A.',
                    'ultima_movimentacao' => '2025-10-15 - Baixa Definitiva',
                ],
                [
                    'processo' => '4146928-41.2026.8.26.0000',
                    'instancia' => '2º grau',
                    'classe' => 'AGRAVO DE INSTRUMENTO',
                    'vara' => '3ª Câmara de Direito Público',
                    'distribuicao' => '12/11/2026',
                    'partes' => 'Autor: Empresa Exemplo S.A.; Reu: Fulano de Tal',
                    'parte_consultada' => 'Autor: Empresa Exemplo S.A.',
                    'ultima_movimentacao' => '2026-11-28 - Conclusos para decisão',
                ],
            ],
            'relacao_limitada' => false,
            'relacao_parcial' => false,
            'mensagem' => '2 processo(s) localizado(s).',
        ];
    }

    protected function notasDoTribunal(): array
    {
        return [
            [
                'titulo' => 'Até 1.000 processos por órgão',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O eproc do TJSP lista no máximo 1.000 processos por órgão consultado, não escreve esse limite '
                        .'na página e ainda filtra parte deles depois do corte: uma empresa grande volta com 800 a 999. '
                        .'Nesse caso `relacao_limitada` vem `true`: pode haver mais processos do que os listados, e '
                        .'não existe página a mais para pedir.',
                ],
            ],
            [
                'titulo' => 'Um grau pode não responder',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Cada grau mora num site do tribunal. Se um falhar e o outro tiver processos, a resposta vem com '
                        .'`relacao_parcial` em `true` e a mensagem diz qual grau faltou. Se não houver processo para '
                        .'mostrar, a chamada não é cobrada.',
                ],
            ],
            [
                'titulo' => 'A busca casa o documento exato do cadastro',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Só aparecem os processos em que este CPF/CNPJ está cadastrado como parte. Ente com muitos '
                        .'estabelecimentos pode ter processo cadastrado em outro CNPJ ou sem documento.',
                ],
            ],
            [
                'titulo' => 'Último evento, não a trilha',
                'nivel' => 'info',
                'paragrafos' => [
                    'Cada processo vem com o último evento publicado. A trilha completa sai pela API de processos do '
                        .'TJSP, consultada pelo número.',
                ],
            ],
        ];
    }
}
