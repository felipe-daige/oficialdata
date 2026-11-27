<?php

namespace App\Services\Api;

use App\Support\Api\CatalogoGuiaApis;
use App\Support\PdfReport;

/**
 * Guia das APIs OficialData (27/11/2026, pedido do Felipe depois do guia de cartório): todas as
 * APIs abertas, por família, com o preço de cada uma, para o integrador ler e repassar. Só existe
 * com preço (decisão do Felipe). O capítulo de registro de imóveis reaproveita os dados e as
 * parciais do {@see GuiaCartorioApiPdf}.
 *
 * 🔴 Nenhum número na view: a lista e os preços saem de {@see CatalogoGuiaApis} (catálogo de
 * specs + vitrine de preços), as taxas de cartório de `PrecoOnr`/`planos.integradores`.
 *
 * Gerado por `php artisan api:guia-pdf`.
 */
final class GuiaApisPdf
{
    public function __construct(private readonly GuiaCartorioApiPdf $cartorio) {}

    /** @return array<string, mixed> */
    public function dados(): array
    {
        $secoes = CatalogoGuiaApis::secoes();

        return $this->cartorio->dados(true) + [
            'secoes' => $secoes,
            'faixas' => CatalogoGuiaApis::faixas($secoes),
            'totalApis' => array_sum(array_map(fn ($s) => count($s['apis']), $secoes)),
        ];
    }

    public function render(): string
    {
        return PdfReport::render('api_docs.guia-apis-pdf', $this->dados())->output();
    }
}
