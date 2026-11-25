<?php

namespace App\Services\Api;

/**
 * TJSP, 2º grau (`esaj.tjsp.jus.br/cposg`) — outro acervo do mesmo portal, com contrato próprio.
 *
 * **Aceita documento e número**, como o 1º grau. Esta spec dizia que o acervo não indexa por
 * documento; era um alvo negativo lido como limite da origem (ver `TjspEsajSegundoGrauFonte`).
 *
 * Por número, o que o e-SAJ não tem é perguntado ao eproc (host próprio do 2º grau).
 *
 * ⚠️ A ficha do `cposg` vem sem movimentação: os atos são carregados por AJAX, de 5 em 5. Quem
 * pagina é o nosso provider — a resposta já sai com a trilha inteira (19 atos em 4 páginas no
 * processo medido), não com a janela de 5 da fonte paga.
 */
class EspecificacaoProcessosTjspSegundoGrau extends EspecificacaoEsajProcessos
{
    /**
     * Aberta em 24/11/2026, depois da correção do número inexistente (saía `retry`). Por documento:
     * INSS 29979036000140 (503) e CNPJ da casa (vazio), R$ 0. Por número: 4014334-97.2025.8.26.0000
     * (eproc) e 9999990-09.2025.8.26.0000 (inexistente), R$ 0,01 de captcha cada.
     */
    public function integravel(): bool
    {
        return true;
    }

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

    protected function notasDoTribunal(): array
    {
        return [
            [
                'titulo' => 'Documento que começa com zero',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A busca por parte do 2º grau não localiza CPF/CNPJ que começa com zero. Nesse caso a '
                        .'resposta é `INDETERMINADO`, nunca "nada consta": use o número do processo ou a API do 1º grau.',
                ],
            ],
            [
                'titulo' => 'Número não localizado e segredo de justiça',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A busca por número consulta o e-SAJ e o eproc. Processo em segredo de justiça não aparece '
                        .'na base pública, então um número não localizado não prova que o processo não existe.',
                ],
            ],
            [
                'titulo' => 'Busca por parte lê o e-SAJ',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A relação por CPF/CNPJ cobre as Câmaras e o Colégio Recursal no e-SAJ. Recurso que nasceu no '
                        .'eproc só é alcançado pelo número.',
                ],
            ],
        ];
    }
}
