<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\Consultas\FranquiaCota;
use App\Support\Consultas\EixoFranquia;
use App\Support\Planos\EscadaPlanos;

/*
 * Cota especial por mês (Felipe, 16/12/2026): a fonte que custa dinheiro, mas pouco, entra no plano
 * com cota própria (10/25/75/150 por mês; trial manual com a do plano do teste). Contrato:
 * docs/plataforma/camada-consultas/cota-diaria.md
 */

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function contaEspecial(string $plano = 'escritorio'): User
{
    $user = usuarioNoPlano($plano);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

function trialEspecial(): User
{
    $user = contaEspecial('free');
    $user->forceFill(['trial_used' => true, 'trial_started_at' => now(), 'trial_expires_at' => now()->addDays(3), 'trial_source' => 'trial_empresarial_admin'])->save();

    return $user->fresh();
}

function gastarEspeciais(User $user, int $unidades): void
{
    FranquiaConsumoRegistro::create(['account_id' => $user->accountOwner()->ownedAccount->id, 'eixo' => EixoFranquia::ESPECIAIS,
        'unidades' => $unidades, 'fonte_chave' => 'protestos', 'alvo_chave' => 'x', 'created_at' => now()]);
}

/** @param list<string> $fontes */
function cotarEspecial(User $user, array $fontes): array
{
    $preco = app(CatalogoFontesAvulsas::class)->precificar($fontes, $user->id);

    return app(ExecutarLoteAvulsoService::class)->aplicarFranquia($user, ['cliente:1' => $preco])['precos_por_alvo']['cliente:1']['precos'];
}

test('quem é especial: custa pouco ou está listada; cartório e cota do dia não', function (string $chave, bool $especial) {
    expect(EscadaPlanos::especial($chave))->toBe($especial);
})->with([
    ['protestos', true],
    ['investigativa_cpf', true],
    ['ibama_embargos', true],
    ['tjba_pje_primeiro_grau', true],
    ['registradores_matricula', false],
    ['pesquisa_previa_bens', false],
    ['certidao_trf', false],
    ['cadastro', false],
]);

test('cota especial por mês da escada e do trial', function () {
    $franquia = app(FranquiaCota::class);

    expect($franquia->limite(contaEspecial('essencial'), EixoFranquia::ESPECIAIS))->toBe(10)
        ->and($franquia->limite(contaEspecial('profissional'), EixoFranquia::ESPECIAIS))->toBe(25)
        ->and($franquia->limite(contaEspecial('escritorio'), EixoFranquia::ESPECIAIS))->toBe(75)
        ->and($franquia->limite(contaEspecial('corporativo'), EixoFranquia::ESPECIAIS))->toBe(150)
        ->and($franquia->limite(contaEspecial('free'), EixoFranquia::ESPECIAIS))->toBeNull()
        ->and($franquia->limite(trialEspecial(), EixoFranquia::ESPECIAIS))->toBe(75)
        ->and($franquia->janelaDiaria(contaEspecial('escritorio'), EixoFranquia::ESPECIAIS))->toBeFalse();
});

test('no trial, localização e protesto saem a R$ 0 enquanto houver especial', function () {
    $user = trialEspecial();

    expect(cotarEspecial($user, ['investigativa_cpf', 'protestos']))->toBe(['investigativa_cpf' => 0.0, 'protestos' => 0.0]);
});

test('especial usada: volta o preço do Gratuito', function () {
    $user = trialEspecial();
    $gratis = app(CatalogoFontesAvulsas::class)->precificar(['protestos'], contaEspecial('free')->id)['precos']['protestos'];
    gastarEspeciais($user, 75);

    expect(cotarEspecial($user, ['protestos'])['protestos'])->toBe($gratis)->and($gratis)->toBeGreaterThan(0.0);
});

test('com 1 especial livre, só uma das duas entra', function () {
    $user = trialEspecial();
    gastarEspeciais($user, 74);

    $precos = cotarEspecial($user, ['investigativa_cpf', 'protestos']);
    expect(collect($precos)->filter(fn ($p) => $p === 0.0))->toHaveCount(1);
});

test('Gratuito segue pagando a especial', function () {
    expect(cotarEspecial(contaEspecial('free'), ['protestos'])['protestos'])->toBeGreaterThan(0.0);
});

test('card da especial: contador no mês e, no trial, no teste', function () {
    $card = fn (User $u, string $chave) => collect(app(CatalogoFontesAvulsas::class)->grupos(null, $u->id))->flatMap(fn ($g) => $g['fontes'])->firstWhere('chave', $chave)['cota'] ?? null;

    $escritorio = contaEspecial();
    gastarEspeciais($escritorio, 3);
    expect($card($escritorio, 'protestos'))->toMatchArray(['eixo' => 'especiais', 'usado' => 3, 'limite' => 75, 'quando' => 'no mês', 'cheia' => false]);

    expect($card(trialEspecial(), 'protestos'))->toMatchArray(['usado' => 0, 'limite' => 75, 'quando' => 'no teste']);
});
