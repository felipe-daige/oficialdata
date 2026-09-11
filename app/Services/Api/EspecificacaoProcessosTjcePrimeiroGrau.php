<?php

namespace App\Services\Api;

/**
 * TJCE, 1º grau — cobertura nova, fora do catálogo de qualquer provedor.
 *
 * Maior acervo dos três abertos em 2026-09-02: **665 processos** na relação do CNPJ medido, com o
 * contador na mesma classe CSS do TJSP.
 *
 * 🔴 Este host esteve VETADO por uma medição feita só do host alemão (que não é mais o nosso desde
 * 2026-09-06: hoje responde direto também). Pelo proxy BR responde `200`
 * com o formulário completo — "sem rota do nosso host" nunca foi "o tribunal não atende".
 *
 * ⚠️ Só 1º grau: o `cposg` devolveu `503`/`404` no smoke.
 */
class EspecificacaoProcessosTjcePrimeiroGrau extends EspecificacaoEsajProcessos
{
    protected function tribunal(): string
    {
        return 'tjce';
    }

    protected function uf(): string
    {
        return 'CE';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Ceará';
    }

    protected function grau(): int
    {
        return 1;
    }

    /** O tribunal não tem marca no mapa de `orgaos` — o nome vem da base, o site é este. */
    protected function siteOrgao(): ?string
    {
        return 'https://www.tjce.jus.br/';
    }

    protected function notasDoTribunal(): array
    {
        return [
            [
                'titulo' => 'Estado sem cobertura em provedor',
                'nivel' => 'info',
                'paragrafos' => [
                    'Este tribunal não existe no catálogo dos provedores de consulta processual do mercado. '
                        .'A leitura é nossa, direto do portal (esaj.tjce.jus.br), e é por isso que ela existe a algum preço.',
                ],
            ],
        ];
    }
}
