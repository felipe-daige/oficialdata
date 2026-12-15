<?php

use App\Services\Ficha\PedidoFichaService;
use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\OrgaosFicha;

it('dá logo a todo documento à venda e a toda ficha, com arquivo que existe', function () {
    foreach (DocumentosFicha::produtos() as $produto) {
        $slug = substr($produto, strlen(DocumentosFicha::PREFIXO));
        expect(OrgaosFicha::doDocumento($slug))->not->toBeEmpty("{$slug} sem logo")
            ->and(OrgaosFicha::emissor($slug))->not->toBeNull();
    }
    $marcas = array_merge(...array_values(OrgaosFicha::DOCUMENTOS));
    foreach (array_keys(PedidoFichaService::PRODUTOS) as $ficha) {
        $marcasFicha = OrgaosFicha::marcasDaFicha($ficha);
        expect(OrgaosFicha::daFicha($ficha))->not->toBeEmpty("{$ficha} sem logo")
            ->and($marcasFicha)->toBe(array_values(array_unique($marcasFicha)), $ficha);
        array_push($marcas, ...$marcasFicha);
    }
    // Toda marca usada tem configuração e arquivo.
    foreach (array_unique($marcas) as $marca) {
        expect(OrgaosFicha::logos([$marca]))->toHaveCount(1, "marca {$marca} sem arquivo");
    }
});

it('deriva as marcas das fontes de cada ficha', function () {
    $comprar = OrgaosFicha::marcasDaFicha('posso-comprar');
    expect($comprar[0])->toBe('onr')
        ->and($comprar)->toContain('pgfn', 'cgu', 'ofac', 'onu')
        ->and(OrgaosFicha::marcasDaFicha('pronto-para-anunciar'))->toContain('onr', 'cnj', 'cjf', 'cenprot')
        ->and(OrgaosFicha::marcasDaFicha('posso-alugar'))->toContain('onr', 'cenprot', 'pgfn')
        ->and(OrgaosFicha::marcasDaFicha('inexistente'))->toBe([]);
});

it('põe o ONR primeiro em toda ficha que consulta cartório, inclusive no Posso alugar?', function () {
    expect(OrgaosFicha::marcasDaFicha('posso-alugar')[0])->toBe('onr');
    foreach (array_keys(PedidoFichaService::PRODUTOS) as $ficha) {
        $marcas = OrgaosFicha::marcasDaFicha($ficha);
        if (in_array('onr', $marcas, true)) {
            expect($marcas[0])->toBe('onr', $ficha);
        }
    }
});

it('inclui as marcas de todas as fontes alternativas na ordem declarada', function () {
    config(['orgaos.por_fonte.credito_score_pf' => 'banco_central', 'orgaos.por_fonte.credito_score_pj' => 'cvm']);

    expect(array_slice(OrgaosFicha::marcasDaFicha('posso-alugar'), 1, 2))->toBe(['banco_central', 'cvm']);
});

it('usa a marca da fonte no admin e as iniciais quando ela não tem marca', function () {
    expect(OrgaosFicha::daFonte('cnd_federal', 'CND Federal')['src'])->toContain('receita-federal')
        ->and(OrgaosFicha::daFonte('fonte_sem_marca_teste', 'CND Municipal'))->toMatchArray(['src' => null, 'iniciais' => 'CM'])
        ->and(OrgaosFicha::emissor('matricula'))->toBe('Cartório de imóveis (ONR)')
        ->and(OrgaosFicha::emissor('certidao-civel-tj'))->toBe('Tribunal de Justiça do estado');
});
