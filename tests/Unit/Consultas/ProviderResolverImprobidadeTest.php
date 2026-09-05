<?php

it('resolve cnj_improbidade para o provider nativo, observado', function () {
    $p = app(\App\Services\Consultas\ProviderResolver::class)->resolver('cnj_improbidade');
    expect($p)->toBeInstanceOf(\App\Services\Consultas\Providers\ProviderObservado::class);
});

it('flip default de improbidade é infosimples', function () {
    expect(config('consultas.improbidade_provider'))->toBe('infosimples');
});

it('fallback default é true', function () {
    expect(config('consultas.improbidade_fallback_infosimples'))->toBeTrue();
});
