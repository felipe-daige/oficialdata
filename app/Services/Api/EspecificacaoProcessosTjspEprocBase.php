<?php

namespace App\Services\Api;

/**
 * API do eproc do TJSP por CPF/CNPJ, sobre a consulta avançada pública
 * ({@see \App\Services\Consultas\Fontes\Advocacia\TjspEprocDocumentoFonteBase}).
 *
 * Aberta em 01/12/2026 por decisão do Felipe, sobre a prova da fonte com o código desta classe:
 * USP 42 no 1º grau e 1 no 2º, CNPJ da casa vazio, CPF em laço fechado 4 de 4
 * (docs/provedores/tjsp/smokes.md). Cada chamada gasta um Turnstile (R$ 0,01) da nossa conta.
 *
 * Difere das outras APIs eproc em três pontos, e as notas do eproc padrão não servem aqui:
 * só documento (o número continua em `processos-tjsp-*-grau`), só o último evento de cada processo,
 * e teto de 1.000 por órgão que a origem NÃO escreve na página.
 */
abstract class EspecificacaoProcessosTjspEprocBase extends EspecificacaoEprocProcessos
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

    public function integravel(): bool
    {
        return true;
    }

    public function slug(): string
    {
        return sprintf('processos-tjsp-eproc-%s-grau', $this->grau() === 2 ? 'segundo' : 'primeiro');
    }

    public function chaveFonte(): ?string
    {
        return sprintf('tjsp_eproc_%s_grau', $this->grau() === 2 ? 'segundo' : 'primeiro');
    }

    public function nome(): string
    {
        return sprintf('Processos judiciais: TJSP eproc %dº grau', $this->grau());
    }

    public function resumo(): string
    {
        return sprintf('Relação de processos de um CPF/CNPJ no eproc do TJSP, %dº grau, com partes, classe, vara e último evento.', $this->grau());
    }

    public function descricao(): array
    {
        return [
            'Responde "o que existe no eproc do TJSP com este documento": a relação de processos em que o CPF/CNPJ '
                .'está cadastrado como parte, com classe, assunto, vara, data de autuação, partes e o último evento.',
            'O processo que nasceu no e-SAJ ou foi lido pelo número fica nas APIs `processos-tjsp-primeiro-grau` e '
                .'`processos-tjsp-segundo-grau`: para cobrir o tribunal, chame as duas.',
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

        return array_values(array_filter(parent::camposResposta(), fn (array $c) => in_array($c['caminho'], $entregues, true)));
    }

    protected function notasDoTribunal(): array
    {
        return [
            [
                'titulo' => 'Até 1.000 processos por órgão',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O eproc do TJSP lista no máximo 1.000 processos por órgão consultado e não escreve esse limite '
                        .'na página. Quando um órgão chega perto dele, `relacao_limitada` vem `true`: há mais processos '
                        .'do que os listados, e não existe página a mais para pedir.',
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
