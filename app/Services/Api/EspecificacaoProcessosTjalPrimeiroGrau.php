<?php

namespace App\Services\Api;

/**
 * TJAL, 1º grau — cobertura que NÃO existe em provedor nenhum.
 *
 * 🔴 Alagoas não está no catálogo da InfoSimples: esta API não troca a origem de algo que já se
 * vendia, ABRE um estado que não havia a preço nenhum. Primeiro tribunal da família aberto assim
 * (2026-09-02).
 *
 * ⚠️ Declara `via_proxy` (a Oracle, desligada desde 2026-09-06 — na prática sai direto; ver
 * `App\Support\Egresso`). A razão original — do host ALEMÃO a conexão não
 * completa. O parsing é o mesmo do TJSP — markup idêntico, nenhum ajuste no `ProcessoParser`.
 */
class EspecificacaoProcessosTjalPrimeiroGrau extends EspecificacaoEsajProcessos
{
    /** Aberta em 21/11/2026: prova com processo (Petrobras: 49; Vale: 2, números 8.02) e sem processo (CNPJ da casa). */
    public function integravel(): bool
    {
        return true;
    }

    protected function tribunal(): string
    {
        return 'tjal';
    }

    protected function uf(): string
    {
        return 'AL';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Alagoas';
    }

    protected function grau(): int
    {
        return 1;
    }

    /** O tribunal não tem marca no mapa de `orgaos` — o nome vem da base, o site é este. */
    protected function siteOrgao(): ?string
    {
        return 'https://www.tjal.jus.br/';
    }

    protected function notasDoTribunal(): array
    {
        return [
            [
                'titulo' => 'Estado sem cobertura em provedor',
                'nivel' => 'info',
                'paragrafos' => [
                    'Este tribunal não existe no catálogo dos provedores de consulta processual do mercado. '
                        .'A leitura é nossa, direto do portal (www2.tjal.jus.br), e é por isso que ela existe a algum preço.',
                ],
            ],
        ];
    }
}
