<?php

use App\Services\Api\GeradorOpenApi;

it('todas as APIs dispensam chave externa nas specs e no OpenAPI publicado', function () {
    foreach (app(App\Services\Api\CatalogoApisProprias::class)->todas() as $slug => $spec) {
        foreach ($spec->parametros() as $parametro) {
            if ($parametro['nome'] === 'Idempotency-Key') {
                expect($parametro['obrigatorio'])->toBeFalse($slug);
            }
        }
    }
    $doc = app(GeradorOpenApi::class)->documento();
    $consultas = 0;
    foreach ($doc['paths'] as $path => $operacoes) {
        if (! str_starts_with($path, '/v1/consultas/') || ! isset($operacoes['post'])) {
            continue;
        }
        $consultas++;
        $header = collect($operacoes['post']['parameters'])->firstWhere('name', 'Idempotency-Key');
        expect($header['required'])->toBeFalse($path);
    }
    expect($consultas)->toBeGreaterThan(0);
});

it('CNDT e inteiro teor publicam a chave como opcional no OpenAPI', function () {
    $specs = [
        Mockery::mock(App\Services\Api\EspecificacaoCndt::class)->makePartial(),
        Mockery::mock(App\Services\Api\EspecificacaoRegistradoresCertidao::class)->makePartial(),
    ];
    foreach ($specs as $spec) {
        $spec->shouldReceive('integravel')->andReturnTrue();
    }
    $catalogo = Mockery::mock(App\Services\Api\CatalogoApisProprias::class);
    $catalogo->shouldReceive('publicas')->andReturn(collect($specs)->keyBy(fn ($spec) => $spec->slug())->all());
    $doc = (new GeradorOpenApi($catalogo))->documento();
    foreach (['cndt', 'certidao-inteiro-teor'] as $slug) {
        $header = collect($doc['paths']['/v1/consultas/'.$slug]['post']['parameters'])->firstWhere('name', 'Idempotency-Key');
        expect($header['required'])->toBeFalse()
            ->and($header['description'])->toContain('Opcional');
    }
});

/**
 * Relatório de integração de 2026-10-16: o exemplo de `200` do acompanhamento da matrícula trazia o
 * envelope `202` do POST ANINHADO em `data[0]` (com `price: 1`) — o integrador não tinha de onde tirar
 * os campos que realmente consome. O `202` do POST não tinha exemplo nenhum.
 */
it('o 200 do acompanhamento mostra o resultado concluído da matrícula, nunca um envelope aninhado', function () {
    $doc = app(GeradorOpenApi::class)->documento();
    $exemplo = $doc['paths']['/v1/consultas/{protocolo}']['get']['responses']['200']['content']['application/json']['examples']['visualizacao-matricula']['value'];
    $resultado = $exemplo['data'][0];

    expect($resultado)->not->toHaveKey('code')->not->toHaveKey('header')
        ->and($resultado['status_consulta'])->toBe('SUCESSO')
        ->and($resultado['identificadores']['numero_pedido'])->toStartWith('VM')
        ->and($resultado['documento_url'])->toContain('/v1/consultas/')
        ->and($exemplo['header']['price'])->toBe(19.45);
});

it('nenhum exemplo de 200 do acompanhamento carrega envelope dentro de data', function () {
    $doc = app(GeradorOpenApi::class)->documento();
    $exemplos = $doc['paths']['/v1/consultas/{protocolo}']['get']['responses']['200']['content']['application/json']['examples'] ?? [];

    foreach ($exemplos as $slug => $exemplo) {
        expect(array_key_exists('code_message', $exemplo['value']['data'][0] ?? []))->toBeFalse($slug);
    }
});

it('o 202 do POST que cobra traz o exemplo do aceite', function () {
    $doc = app(GeradorOpenApi::class)->documento();
    $aceite = $doc['paths']['/v1/consultas/visualizacao-matricula']['post']['responses']['202']['content']['application/json'];

    expect($aceite['example']['code'] ?? null)->toBe(202)
        ->and($aceite['example']['data'][0]['protocolo'] ?? null)->not->toBeNull();
});

it('as três APIs ONR publicam o intervalo de reconsulta de dez segundos', function (string $slug) {
    $spec = app(\App\Services\Api\CatalogoApisProprias::class)->porSlug($slug);
    $doc = app(GeradorOpenApi::class)->documento();
    $aceite = $doc['paths']["/v1/consultas/{$slug}"]['post']['responses']['202']['content']['application/json']['example'];

    expect($spec->limites()['intervalo_consulta_segundos'])->toBe(10)
        ->and($aceite['data'][0]['intervalo_consulta_segundos'])->toBe(10);
})->with(['pesquisa-previa-bens', 'visualizacao-matricula']); // inteiro teor: só admin desde 2026-10-16, fora do OpenAPI
