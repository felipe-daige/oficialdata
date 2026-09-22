<?php

use App\Services\Consultas\Fontes\Advocacia\TjgoProjudiProcessosFonte;

it('descreve a fonte do Projudi do TJGO de forma coerente', function () {
    $f = new TjgoProjudiProcessosFonte;
    expect($f->chave())->toBe('tjgo_projudi_processos');
    expect($f->provider())->toBe('projudi_tjgo');
    expect($f->slug())->toBe('projudi_tjgo/tjgo');
    expect($f->tribunaisAtendidos())->toBe(['8.09']);
    // A origem não marca instância por linha — a busca é única para os dois graus.
    expect($f->grausAtendidos())->toBe([1, 2]);
    expect($f->aceitaPessoa())->toBe(['PF', 'PJ']);
    expect($f->custoCreditos())->toBeGreaterThan(0.0); // captcha por consulta
});

it('NUNCA fica pronta sem a saída residencial — o Turnstile exige proxy', function () {
    config([
        'consultas.providers.projudi_tjgo.habilitado' => true,
        'advocacia.fontes_publicas_liberadas' => ['tjgo_projudi_processos'],
        'rpa.proxy_residencial.ativo' => false,
    ]);

    expect((new TjgoProjudiProcessosFonte)->pronta())->toBeFalse();

    config(['rpa.proxy_residencial.ativo' => true]);
    expect((new TjgoProjudiProcessosFonte)->pronta())->toBeTrue();

    // Liberada mas gate de deploy desligado → não vende.
    config(['consultas.providers.projudi_tjgo.habilitado' => false]);
    expect((new TjgoProjudiProcessosFonte)->pronta())->toBeFalse();
});

it('resolve o Projudi TJGO pelo motor observado usado pelos jobs', function () {
    $provider = app(\App\Services\Consultas\ProviderResolver::class)->resolver('projudi_tjgo');

    expect($provider)->toBeInstanceOf(\App\Services\Consultas\Providers\ProviderObservado::class);
    expect($provider->nome())->toBe('projudi_tjgo');
});
