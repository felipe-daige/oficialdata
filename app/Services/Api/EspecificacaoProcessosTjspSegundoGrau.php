<?php

namespace App\Services\Api;

/**
 * TJSP, 2º grau (`esaj.tjsp.jus.br/cposg`) — outro acervo do mesmo portal, com contrato próprio.
 *
 * 🔴 **Só endereça por NÚMERO de processo.** Medido em 2026-09-01: `cbPesquisa=DOCPARTE` com um
 * CNPJ que tem 1.000 processos no 1º grau devolveu "Não existem informações disponíveis" aqui. A
 * busca por parte não indexa neste acervo, e por isso `cpf_cnpj` não é parâmetro desta API —
 * publicá-lo seria vender uma varredura que nunca acha nada.
 *
 * ⚠️ A ficha do `cposg` vem sem movimentação: os atos são carregados por AJAX, de 5 em 5. Quem
 * pagina é o nosso provider — a resposta já sai com a trilha inteira (19 atos em 4 páginas no
 * processo medido), não com a janela de 5 da fonte paga.
 */
class EspecificacaoProcessosTjspSegundoGrau extends EspecificacaoEsajProcessos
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

    protected function grau(): int
    {
        return 2;
    }

    /**
     * Sem `cpf_cnpj`: ver o 🔴 do topo. Só o número do processo, e obrigatório.
     */
    public function parametros(): array
    {
        return [
            [
                'nome' => 'processo',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Número CNJ do recurso/incidente no 2º grau. Este acervo NÃO indexa por '
                    .'documento da parte — a busca por CPF/CNPJ existe apenas no 1º grau.',
                'exemplo' => '2210819-07.2025.8.26.0000',
            ],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['processo' => '2210819-07.2025.8.26.0000'];
    }

    protected function notasDoTribunal(): array
    {
        return [
            [
                'titulo' => 'A relação por parte não existe aqui',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Mande o número do processo. Um CPF/CNPJ enviado a esta API não devolve relação vazia '
                        .'por acaso: o acervo do 2º grau não é indexado por documento de parte. Para varrer '
                        .'uma parte, use a API do 1º grau e suba pelos números que ela devolver.',
                ],
            ],
        ];
    }
}
