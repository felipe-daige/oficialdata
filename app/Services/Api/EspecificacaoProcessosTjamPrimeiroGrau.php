<?php

namespace App\Services\Api;

/**
 * TJAM, 1º grau — cobertura nova, fora do catálogo de qualquer provedor.
 *
 * 🔴 O veto deste host dizia "sem contador de processos", e a leitura estava errada: a resposta
 * medida era de RESULTADO ÚNICO, que no e-SAJ redireciona direto para a ficha e legitimamente não
 * traz contador. Pelo proxy BR o formulário responde `200` e a relação conta normalmente (8
 * processos no CNPJ medido em 2026-09-02).
 *
 * ⚠️ Só 1º grau: o `cposg` devolveu `503`/`404` no smoke.
 */
class EspecificacaoProcessosTjamPrimeiroGrau extends EspecificacaoEsajProcessos
{
    protected function tribunal(): string
    {
        return 'tjam';
    }

    protected function uf(): string
    {
        return 'AM';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Amazonas';
    }

    protected function grau(): int
    {
        return 1;
    }

    /** O tribunal não tem marca no mapa de `orgaos` — o nome vem da base, o site é este. */
    protected function siteOrgao(): ?string
    {
        return 'https://www.tjam.jus.br/';
    }

    protected function notasDoTribunal(): array
    {
        return [
            [
                'titulo' => 'Estado sem cobertura em provedor',
                'nivel' => 'info',
                'paragrafos' => [
                    'Este tribunal não existe no catálogo dos provedores de consulta processual do mercado. '
                        .'A leitura é nossa, direto do portal (consultasaj.tjam.jus.br), e é por isso que ela existe a algum preço.',
                ],
            ],
        ];
    }
}
