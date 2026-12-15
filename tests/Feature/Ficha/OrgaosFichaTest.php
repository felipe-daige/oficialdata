<?php

use App\Services\Ficha\PedidoFichaService;
use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\OrgaosFicha;

// O teste da tela cria uma conta: sem isto ela sobra para os arquivos seguintes (PedidoFichaServiceTest conta as contas).
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('dá logo a todo documento à venda e a toda ficha, com arquivo que existe', function () {
    foreach (DocumentosFicha::produtos() as $produto) {
        $slug = substr($produto, strlen(DocumentosFicha::PREFIXO));
        // Lido pela Ficha a partir do PDF do cliente: nenhum órgão emite; a tela usa o ícone.
        if (in_array($slug, OrgaosFicha::SEM_ORGAO, true)) {
            expect(OrgaosFicha::doDocumento($slug))->toBe([])->and(OrgaosFicha::emissor($slug))->not->toBeNull();

            continue;
        }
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

it('mostra os órgãos na mesma ordem em todas as fichas, com o ONR primeiro', function () {
    $todas = ['onr', 'cnj', 'cjf', 'cenprot', 'pgfn', 'tst', 'receita_federal', 'cgu', 'ofac', 'onu'];
    expect(OrgaosFicha::ORDEM)->toBe($todas)
        ->and(OrgaosFicha::marcasDaFicha('posso-comprar'))->toBe($todas)
        ->and(OrgaosFicha::marcasDaFicha('posso-alugar'))->toBe($todas)
        ->and(OrgaosFicha::marcasDaFicha('pronto-para-anunciar'))->toBe(['onr', 'cnj', 'cjf', 'cenprot']);
    foreach (array_keys(PedidoFichaService::PRODUTOS) as $ficha) {
        $marcas = OrgaosFicha::marcasDaFicha($ficha);
        $conhecidas = array_values(array_intersect($marcas, OrgaosFicha::ORDEM));
        // As da lista vêm antes das outras, na ordem da lista.
        expect(array_slice($marcas, 0, count($conhecidas)))->toBe(array_values(array_intersect(OrgaosFicha::ORDEM, $marcas)), $ficha);
    }
});

it('inclui as marcas de todas as fontes alternativas na ordem declarada', function () {
    config(['orgaos.por_fonte.credito_score_pf' => 'banco_central', 'orgaos.por_fonte.credito_score_pj' => 'cvm']);

    // Fora da ordem única: depois das outras, na ordem das fontes.
    expect(array_slice(OrgaosFicha::marcasDaFicha('posso-alugar'), -2))->toBe(['banco_central', 'cvm']);
});

it('usa a marca da fonte no admin e as iniciais quando ela não tem marca', function () {
    expect(OrgaosFicha::daFonte('cnd_federal', 'CND Federal')['src'])->toContain('receita-federal')
        ->and(OrgaosFicha::daFonte('fonte_sem_marca_teste', 'CND Municipal'))->toMatchArray(['src' => null, 'iniciais' => 'CM'])
        ->and(OrgaosFicha::emissor('matricula'))->toBe('Cartório de imóveis (ONR)')
        ->and(OrgaosFicha::emissor('certidao-civel-tj'))->toBe('Tribunal de Justiça do estado');
});

it('"Já tenho a matrícula" não aparece como emitido pelo cartório', function () {
    config(['app.ficha_compra' => true]);
    $u = App\Models\User::factory()->create(['origem_cadastro' => 'ficha']);
    $html = $this->actingAs($u)->get('https://fichadoimovel.com.br/app/certidoes')->assertOk()->getContent();
    preg_match('#<a data-resumo="resumo-leitura-matricula".*?</a>#s', $html, $tile);
    expect($tile[0] ?? '')->toContain('Você envia o PDF. A Ficha lê.')->not->toContain('fi-orgao')->not->toContain('ONR')
        ->and(OrgaosFicha::emissor('leitura-matricula'))->not->toContain('cartório');
    // No catálogo do site, ícone no lugar do logo do ONR.
    preg_match('#href="https://fichadoimovel.com.br/documentos/leitura-matricula".*?</a>#s', $this->get('https://fichadoimovel.com.br/')->getContent(), $site);
    expect($site[0] ?? '')->not->toContain('fi-orgao');
});
