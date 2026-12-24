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
        // Localização: custo 0, então só a contagem pesa (o teto de custo do trial tem teste próprio).
        'unidades' => $unidades, 'fonte_chave' => 'investigativa_cpf', 'alvo_chave' => 'x', 'created_at' => now()]);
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

/** Alvos distintos, uma especial cada. */
function celulasEspeciais(string $fonte, int $n): array
{
    return array_map(fn ($i) => ['alvo' => 'cliente:'.$i, 'fonte' => $fonte], range(1, $n));
}

test('teto do trial: as especiais travam quando o nosso custo soma R$ 30', function () {
    $user = trialEspecial();
    // 17 protestos × R$ 1,80 = R$ 30,60: o 17º ainda entra (havia verba), o 18º não.
    $cobertas = app(FranquiaCota::class)->alocar($user, celulasEspeciais('protestos', 20));

    expect(collect($cobertas)->filter()->count())->toBe(17);
});

test('teto atingido: restante zero, card com "Limite do teste" e o preço', function () {
    $user = trialEspecial();
    $franquia = app(FranquiaCota::class);
    $franquia->reservar($user, 0, celulasEspeciais('protestos', 17));

    expect($franquia->tetoDoTrialAtingido($user))->toBeTrue()
        ->and($franquia->restante($user, EixoFranquia::ESPECIAIS))->toBe(0)
        ->and(cotarEspecial($user, ['protestos'])['protestos'])->toBeGreaterThan(0.0);

    $card = collect(app(CatalogoFontesAvulsas::class)->grupos(null, $user->id))->flatMap(fn ($g) => $g['fontes'])->firstWhere('chave', 'protestos')['cota'];
    expect($card)->toMatchArray(['teto_trial' => true, 'cheia' => true, 'usado' => 17, 'limite' => 75]);

    $this->actingAs($user)->get('/app/consultas')->assertOk()->assertSee('Limite do teste', false);
});

test('o Estúdio mostra as especiais do teste e respeita seu limite antecipado', function (bool $esgotado) {
    $user = trialEspecial();
    if ($esgotado) {
        app(FranquiaCota::class)->reservar($user, 0, celulasEspeciais('protestos', 17));
    } else {
        gastarEspeciais($user, 3);
    }

    $sidebar = $this->actingAs($user)->blade('<x-estudio.sidebar />');
    // O limite antecipado do teste zera as livres: o selo diz que a cota do teste acabou.
    $sidebar->assertSeeTextInOrder(['Livres no Plano', 'Saldo', 'Especiais no Teste', $esgotado ? 'Cota do Teste Acabou' : '3/75'])
        ->assertDontSeeText('Especiais no Mês')
        ->assertSee('data-franquia="especiais"', false);

    expect((string) $sidebar)->toMatch('/data-franquia="especiais"[^>]*data-teste/');
})->with([false, true]);

test('localização não gasta a verba do teto (ponte de mensalidade fixa)', function () {
    $user = trialEspecial();
    app(FranquiaCota::class)->reservar($user, 0, celulasEspeciais('investigativa_cpf', 30));

    expect(app(FranquiaCota::class)->verbaEspeciaisTrial($user))->toBe(30.0)
        ->and(app(FranquiaCota::class)->restante($user, EixoFranquia::ESPECIAIS))->toBe(45);
});

test('estorno devolve a verba do teto', function () {
    $user = trialEspecial();
    $franquia = app(FranquiaCota::class);
    $franquia->reservar($user, 0, celulasEspeciais('protestos', 17));
    FranquiaConsumoRegistro::where('alvo_chave', 'cliente:1')->update(['estornado_em' => now()]);

    expect($franquia->tetoDoTrialAtingido($user))->toBeFalse();
});

test('plano pago não tem teto de custo', function () {
    $user = contaEspecial('escritorio');

    expect(app(FranquiaCota::class)->verbaEspeciaisTrial($user))->toBeNull()
        ->and(collect(app(FranquiaCota::class)->alocar($user, celulasEspeciais('protestos', 20)))->filter()->count())->toBe(20);
});

test('toda consulta da Skynet vai para a especial, mesmo fora da lista', function () {
    config()->set('planos.cota_diaria.especiais_listadas', []);
    $skynet = collect(app(\App\Services\Consultas\FonteRegistry::class)->todas())
        ->filter(fn ($f) => $f->provider() === 'skynet')->keys();

    expect($skynet)->not->toBeEmpty();
    foreach ($skynet as $chave) {
        expect(EixoFranquia::de($chave, true, diaria: true))->toBe(EixoFranquia::ESPECIAIS, $chave)
            ->and(EscadaPlanos::especial($chave))->toBeTrue();
    }
});
