<?php

use App\Services\Consultas\Fontes\Advocacia\CadastroPfFonte;
use App\Services\Consultas\ProviderResolver;

/**
 * A troca STAGED da fonte cadastro_pf entre a InfoSimples (default) e o robô próprio. O flip é por
 * env — nada liga o robô sozinho, é a trava contra publicar o caminho novo num deploy.
 */
it('provider da fonte é infosimples por default', function () {
    config()->set('consultas.cadastro_pf_provider', 'infosimples');

    expect((new CadastroPfFonte)->provider())->toBe('infosimples');
});

it('provider da fonte vira rpa_cadastro_pf quando a env liga', function () {
    config()->set('consultas.cadastro_pf_provider', 'rpa_cadastro_pf');

    expect((new CadastroPfFonte)->provider())->toBe('rpa_cadastro_pf');
});

it('ProviderResolver resolve rpa_cadastro_pf para o provider do robô', function () {
    $p = app(ProviderResolver::class)->resolver('rpa_cadastro_pf');

    expect($p->nome())->toBe('rpa_cadastro_pf');
});
