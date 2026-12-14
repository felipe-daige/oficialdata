<?php

use App\Services\Api\CatalogoApisProprias;

/*
 * Auditoria das logos (Felipe, 28/11/2026): 12 fontes de tribunal na vitrine e 11 APIs abertas
 * saíam SEM logo, embora a marca do tribunal já estivesse em `config/orgaos.php`; faltava a linha
 * em `orgaos.por_fonte`. Estes testes acusam a próxima API que nascer assim e a logo que entrar
 * sem a versão de PDF (`public/images/orgaos/pdf/`). A vitrine é coberta por `MarcaOrgaoCoberturaTest`.
 */

/**
 * APIs abertas multi-origem: o guia mostra a placa com as iniciais, porque não há uma marca só.
 * A certidão de IPTU geral (29/11/2026) segue a `cnd-municipal-direta`; `situacao-fiscal-imovel`
 * (07/12/2026) é uma prefeitura por cidade, como ela. A de IPTU POR CIDADE leva o brasão da
 * prefeitura desde 08/12/2026 (Felipe: "várias fontes sem a logo oficial"), do acervo de CND.
 */
const APIS_SEM_LOGO_DE_PROPOSITO = ['cnd-estadual', 'cnd-municipal-direta', 'certidao-iptu', 'situacao-fiscal-imovel'];

it('toda marca aponta para um arquivo de logo que existe, com a versão de PDF', function () {
    $faltam = [];
    foreach (['marcas', 'tribunais'] as $balde) {
        foreach ((array) config("orgaos.{$balde}") as $chave => $marca) {
            $logo = $marca['logo'] ?? null;
            if (! is_string($logo)) {
                continue;
            }
            if (! is_file(public_path($logo))) {
                $faltam[] = "{$balde}.{$chave}: {$logo}";
            }
            if (! is_file(public_path('images/orgaos/pdf/'.pathinfo($logo, PATHINFO_FILENAME).'.jpg'))) {
                $faltam[] = "{$balde}.{$chave}: sem versão de PDF";
            }
        }
    }

    expect($faltam)->toBe([]);
});

it('todo vínculo de fonte aponta para uma marca que existe', function () {
    $marcas = array_keys((array) config('orgaos.marcas'));
    $quebrados = array_keys(array_filter((array) config('orgaos.por_fonte'), fn ($marca) => ! in_array($marca, $marcas, true)));

    expect($quebrados)->toBe([]);
});

it('toda API aberta tem a logo do órgão, também no PDF', function () {
    $semLogo = [];
    foreach (app(CatalogoApisProprias::class)->publicas() as $spec) {
        if (! $spec->integravel() || in_array($spec->slug(), APIS_SEM_LOGO_DE_PROPOSITO, true)) {
            continue;
        }
        $logo = $spec->orgao()['logo'];
        if ($logo === null || ! is_file(public_path('images/orgaos/pdf/'.pathinfo($logo, PATHINFO_FILENAME).'.jpg'))) {
            $semLogo[] = $spec->slug();
        }
    }

    expect($semLogo)->toBe([]);
});

it('o brasão de todo município do acervo existe, com a versão de PDF e a procedência', function () {
    $acervo = json_decode((string) file_get_contents(resource_path('data/marcas-cnd.json')), true)['municipios'];
    $faltam = [];
    foreach ($acervo as $chave => $marca) {
        if (! is_file(public_path($marca['logo']))) {
            $faltam[] = "{$chave}: arquivo";
        }
        if (! is_file(public_path('images/orgaos/pdf/'.pathinfo($marca['logo'], PATHINFO_FILENAME).'.jpg'))) {
            $faltam[] = "{$chave}: sem versão de PDF";
        }
        // Origem pública registrada: Wikimedia Commons ou o site oficial da prefeitura.
        if (! str_starts_with((string) ($marca['referencia_url'] ?? ''), 'https://') || strlen((string) ($marca['sha256'] ?? '')) !== 64) {
            $faltam[] = "{$chave}: procedência";
        }
    }

    expect($faltam)->toBe([]);
});
