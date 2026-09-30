<?php

use App\Models\Account;
use App\Services\Advocacia\CatalogoFontesAvulsas;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('advocacia.custo_provedor.sintegra', 0.24);
});

function planoComMargemAvulsa(array $margem): \App\Models\User
{
    $user = usuarioNoPlano('essencial');
    $plano = $user->subscription->plan;
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, ['margem_avulsa' => $margem])]);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'C']);

    return $user->fresh();
}

test('margem fixa soma ao custo', function () {
    $user = planoComMargemAvulsa(['tipo' => 'fixo', 'valor' => 0.30]);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], $user->id))->toBe(0.54);
});

test('margem percentual multiplica o custo', function () {
    $user = planoComMargemAvulsa(['tipo' => 'pct', 'valor' => 5]);

    expect(app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], $user->id))->toBe(0.25);
});

test('🔴 fonte sensível mantém o piso de R$ 1,00 na margem fixa', function () {
    $sensivel = array_key_first((array) config('advocacia.fontes_sensiveis'));
    $user = planoComMargemAvulsa(['tipo' => 'fixo', 'valor' => 0.30]);

    expect(app(CatalogoFontesAvulsas::class)->precoDe($sensivel, [], $user->id))->toBeGreaterThanOrEqual(1.0);
});

test('sem margem_avulsa o preço segue a regra antiga', function () {
    $user = usuarioNoPlano('essencial');
    $antes = app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], $user->id);

    expect($antes)->toBeGreaterThan(0.54 - 0.001); // tabela/escada vigente, nunca a margem nova
});

test('repasse de cartório não recebe a margem avulsa', function () {
    $user = planoComMargemAvulsa(['tipo' => 'fixo', 'valor' => 0.30]);
    $semMargem = usuarioNoPlano('essencial');

    expect(app(CatalogoFontesAvulsas::class)->precoDe('registradores_matricula', [], $user->id))
        ->toBe(app(CatalogoFontesAvulsas::class)->precoDe('registradores_matricula', [], $semMargem->id));
});

test('🔴 o preço cobrado (precificar) é o mesmo da vitrine (precoDe) com margem avulsa', function () {
    $user = planoComMargemAvulsa(['tipo' => 'fixo', 'valor' => 0.30]);
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->precificar(['sintegra'], $user->id)['precos']['sintegra'])
        ->toBe($catalogo->precoDe('sintegra', [], $user->id))
        ->toBe(0.54);
});

test('custo desconhecido cai na regra antiga, nunca em zero', function () {
    config()->set('advocacia.custo_provedor.sintegra', null);
    $user = planoComMargemAvulsa(['tipo' => 'fixo', 'valor' => 0.30]);
    $semMargem = usuarioNoPlano('essencial');

    if (\App\Support\Consultas\CustoFonte::de('sintegra') !== null) {
        $this->markTestSkipped('sintegra tem custo por outra tabela neste ambiente');
    }

    $preco = app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], $user->id);

    expect($preco)->toBeGreaterThan(0.0)
        ->toBe(app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], $semMargem->id));
});

test('id de comprador sem linha não quebra a precificação', function () {
    $preco = app(CatalogoFontesAvulsas::class)->precoDe('sintegra', [], 999999);

    expect($preco)->toBeGreaterThan(0.0);
});
