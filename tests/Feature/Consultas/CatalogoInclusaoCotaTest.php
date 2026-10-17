<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FranquiaCota;
use App\Support\Consultas\EixoFranquia;
use App\Support\Planos\EscadaPlanos;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

test('o catálogo distingue classificação de inclusão e conserva o preço para a revisão', function (string $plano, bool $incluida) {
    $user = usuarioNoPlano($plano);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Catálogo']);
    $fontes = collect(app(CatalogoFontesAvulsas::class)->grupos(null, $user->id))
        ->flatMap(fn ($grupo) => $grupo['fontes'])->keyBy('chave');

    expect($fontes['certidao_stj']['ordinaria'])->toBeTrue()
        ->and($fontes['certidao_stj']['incluso_na_cota'])->toBe($incluida)
        ->and($fontes['certidao_stj']['preco'])->toBeGreaterThan(0)
        ->and($fontes['registradores_matricula']['ordinaria'])->toBeFalse()
        ->and($fontes['registradores_matricula']['incluso_na_cota'])->toBeFalse();
    foreach ($fontes as $chave => $fonte) {
        expect($fonte['ordinaria'])->toBe(EscadaPlanos::ordinaria($chave));
    }
})->with(['pago' => ['profissional', true], 'gratuito' => ['free', false]]);

test('cota esgotada deixa de anunciar incluso sem mudar a classificação da fonte', function () {
    $user = usuarioNoPlano('profissional');
    $conta = Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Catálogo']);
    $restante = app(FranquiaCota::class)->restante($user->fresh(), EixoFranquia::CONSULTAS);
    expect($restante)->toBeGreaterThan(0);
    FranquiaConsumoRegistro::create([
        'account_id' => $conta->id, 'eixo' => EixoFranquia::CONSULTAS, 'unidades' => $restante,
        'fonte_chave' => 'certidao_stj', 'alvo_chave' => 'teste', 'created_at' => now(),
    ]);

    $fonte = collect(app(CatalogoFontesAvulsas::class)->grupos(null, $user->id))
        ->flatMap(fn ($grupo) => $grupo['fontes'])->firstWhere('chave', 'certidao_stj');
    expect($fonte['ordinaria'])->toBeTrue()
        ->and($fonte['incluso_na_cota'])->toBeFalse()
        ->and($fonte['preco'])->toBeGreaterThan(0);
});

test('inclusão investigativa respeita o eixo contratado sem incluir ordinárias jurídicas', function () {
    $user = usuarioNoPlano('investigacao_50');
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Catálogo']);
    $fontes = collect(app(CatalogoFontesAvulsas::class)->grupos(null, $user->id))
        ->flatMap(fn ($grupo) => $grupo['fontes'])->keyBy('chave');

    expect($fontes['investigativa_cpf']['incluso_na_cota'])->toBeTrue()
        ->and($fontes['credito_score_pf']['incluso_na_cota'])->toBeTrue()
        ->and($fontes['cnd_federal']['incluso_na_cota'])->toBeFalse();
});
