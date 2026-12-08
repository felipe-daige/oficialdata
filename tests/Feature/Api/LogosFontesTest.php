<?php

use App\Services\Api\CatalogoApisProprias;

/*
 * Auditoria das logos (Felipe, 28/11/2026): 12 fontes de tribunal na vitrine e 11 APIs abertas
 * saíam SEM logo, embora a marca do tribunal já estivesse em `config/orgaos.php`; faltava a linha
 * em `orgaos.por_fonte`. Estes testes acusam a próxima API que nascer assim e a logo que entrar
 * sem a versão de PDF (`public/images/orgaos/pdf/`). A vitrine é coberta por `MarcaOrgaoCoberturaTest`.
 */

/**
 * APIs abertas multi-origem (ou de prefeitura sem marca no acervo): o guia mostra a placa com as
 * iniciais. A certidão de IPTU (geral e por cidade, 29/11/2026) segue a `cnd-municipal-direta`.
 */
// `situacao-fiscal-imovel` (07/12/2026): uma prefeitura por cidade, como a `certidao-iptu`.
const APIS_SEM_LOGO_DE_PROPOSITO = ['cnd-estadual', 'cnd-municipal-direta', 'certidao-iptu', 'situacao-fiscal-imovel'];
const PREFIXOS_SEM_LOGO_DE_PROPOSITO = ['certidao-iptu-'];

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
        if (! $spec->integravel() || in_array($spec->slug(), APIS_SEM_LOGO_DE_PROPOSITO, true)
            || collect(PREFIXOS_SEM_LOGO_DE_PROPOSITO)->contains(fn ($p) => str_starts_with($spec->slug(), $p))) {
            continue;
        }
        $logo = $spec->orgao()['logo'];
        if ($logo === null || ! is_file(public_path('images/orgaos/pdf/'.pathinfo($logo, PATHINFO_FILENAME).'.jpg'))) {
            $semLogo[] = $spec->slug();
        }
    }

    expect($semLogo)->toBe([]);
});
