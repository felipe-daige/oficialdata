<?php

namespace App\Services\Api;

/**
 * TJAC, 1º grau — cobertura nova, fora do catálogo de qualquer provedor.
 *
 * Medido em 2026-09-02 pelo proxy BR: `200` e **106 processos** na relação do CNPJ de teste, com o
 * contador no mesmo markup do TJSP. Antes disso o host estava vetado por medição feita sem proxy.
 *
 * ⚠️ Só 1º grau: o `cposg` devolveu `503`/`404` no smoke.
 */
class EspecificacaoProcessosTjacPrimeiroGrau extends EspecificacaoEsajProcessos
{
    /** Aberta em 21/11/2026: prova com processo (Petrobras: 3, números 8.01) e sem processo (CNPJ da casa). */
    public function integravel(): bool
    {
        return true;
    }

    protected function tribunal(): string
    {
        return 'tjac';
    }

    protected function uf(): string
    {
        return 'AC';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Acre';
    }

    protected function grau(): int
    {
        return 1;
    }

    /** O tribunal não tem marca no mapa de `orgaos` — o nome vem da base, o site é este. */
    protected function siteOrgao(): ?string
    {
        return 'https://www.tjac.jus.br/';
    }

    protected function notasDoTribunal(): array
    {
        return [
            [
                'titulo' => 'Estado sem cobertura em provedor',
                'nivel' => 'info',
                'paragrafos' => [
                    'Este tribunal não existe no catálogo dos provedores de consulta processual do mercado. '
                        .'A leitura é nossa, direto do portal (esaj.tjac.jus.br), e é por isso que ela existe a algum preço.',
                ],
            ],
        ];
    }
}
