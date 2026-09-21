<?php

use App\Services\Consultas\Fontes\Advocacia\TjprProjudiPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjprProjudiSegundoGrauFonte;

it('descreve a fonte do Projudi do TJPR de forma coerente', function () {
    $f = new TjprProjudiPrimeiroGrauFonte;
    expect($f->chave())->toBe('tjpr_projudi_primeiro_grau');
    expect($f->provider())->toBe('projudi');
    expect($f->slug())->toBe('projudi/tjpr/primeiro-grau');
    expect($f->tribunaisAtendidos())->toBe(['8.16']);
    expect($f->grausAtendidos())->toBe([1]);
    expect($f->aceitaPessoa())->toBe(['PF', 'PJ']);
    expect($f->custoCreditos())->toBeGreaterThan(0.0);       // captcha por consulta
    expect((new TjprProjudiSegundoGrauFonte)->grausAtendidos())->toBe([2]);
    expect((new TjprProjudiSegundoGrauFonte)->slug())->toBe('projudi/tjpr/segundo-grau');
});

it('NUNCA fica pronta sem a saída residencial — o muro do score é obrigatório', function () {
    config([
        'consultas.providers.projudi.portais.tjpr.primeiro-grau.habilitado' => true,
        'advocacia.fontes_publicas_liberadas' => ['tjpr_projudi_primeiro_grau'],
        'rpa.proxy_residencial.ativo' => false,
    ]);

    expect((new TjprProjudiPrimeiroGrauFonte)->pronta())->toBeFalse();

    config(['rpa.proxy_residencial.ativo' => true]);
    expect((new TjprProjudiPrimeiroGrauFonte)->pronta())->toBeTrue();

    // Liberada mas gate de deploy desligado → não vende.
    config(['consultas.providers.projudi.portais.tjpr.primeiro-grau.habilitado' => false]);
    expect((new TjprProjudiPrimeiroGrauFonte)->pronta())->toBeFalse();
});

it('resolve o Projudi pelo motor observado usado pelos jobs', function () {
    $provider = app(\App\Services\Consultas\ProviderResolver::class)->resolver('projudi');

    expect($provider)->toBeInstanceOf(\App\Services\Consultas\Providers\ProviderObservado::class);
    expect($provider->nome())->toBe('projudi');
});
