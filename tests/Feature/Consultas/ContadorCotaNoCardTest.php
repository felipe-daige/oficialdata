<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FranquiaCota;
use App\Support\Consultas\ContadorCota;
use App\Support\TrialOferta;
use Illuminate\Support\Carbon;

/*
 * Card do catálogo com cota: contador no lugar do preço, e o valor só quando a cota acaba
 * (Felipe, 16/12/2026). Spec: docs/superpowers/specs/2026-12-16-cota-especial-e-contador-no-card-design.md
 */

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('advocacia.busca_processual.preco_unico', true);
});

function contaDoContador(string $plano = 'escritorio'): User
{
    $user = usuarioNoPlano($plano);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

function gastarDoContador(User $user, int $unidades, $quando = null): void
{
    FranquiaConsumoRegistro::create(['account_id' => $user->accountOwner()->ownedAccount->id, 'eixo' => 'consultas',
        'unidades' => $unidades, 'fonte_chave' => 'cndt', 'alvo_chave' => 'x', 'created_at' => $quando ?? now()]);
}

function cardDoContador(User $user, string $chave): array
{
    return collect(app(CatalogoFontesAvulsas::class)->grupos(null, $user->id))
        ->flatMap(fn ($g) => $g['fontes'])->firstWhere('chave', $chave);
}

test('com vaga, o card leva quanto já foi usado hoje', function () {
    $user = contaDoContador();
    gastarDoContador($user, 12);

    expect(cardDoContador($user, 'certidao_trf')['cota'])->toMatchArray(['usado' => 12, 'limite' => 75, 'diaria' => true, 'cheia' => false, 'valor' => 0.5]);

    $pagina = $this->actingAs($user)->get('/app/consultas')->assertOk()
        ->assertSee('css/consulta-cota.css', false)->assertSee('Cota do dia', false)
        ->assertSee('aria-label="12/75 usadas hoje"', false)
        ->assertSee('class="quotaBadge"', false)->assertSee('<strong>12/75</strong> hoje', false);

    preg_match_all('/<label class="fonte-opt [^>]*data-estado="([^"]+)"/', $pagina->getContent(), $estados);
    $ordem = ['disponivel' => 0, 'orcamento' => 1, 'manutencao' => 2, 'em_breve' => 2, 'indisponivel' => 3];
    $posicoes = array_map(fn ($estado) => $ordem[$estado] ?? 2, $estados[1]);
    expect($posicoes)->toContain(0)->toEqual(collect($posicoes)->sort()->values()->all());
});

test('cota cheia: o contador fica e o valor da próxima aparece ao lado', function () {
    $user = contaDoContador();
    gastarDoContador($user, 75);

    expect(cardDoContador($user, 'certidao_trf')['cota'])->toMatchArray(['usado' => 75, 'limite' => 75, 'cheia' => true, 'valor' => 0.5]);

    $this->actingAs($user)->get('/app/consultas')->assertOk()
        ->assertSee('class="quotaBadge fullQuota"', false)->assertSee('<strong>75/75</strong> hoje', false)
        ->assertSee('class="quotaNote">'.\App\Support\Dinheiro::brl(0.50), false)
        ->assertSee('Cota do dia usada', false)->assertDontSee('12/75', false);
});

test('tribunal da busca: o valor é o de um bloco de tribunais, não o de um só', function () {
    $user = contaDoContador();
    gastarDoContador($user, 75);

    expect(cardDoContador($user, 'tjal_esaj_primeiro_grau')['cota'])->toMatchArray(['cheia' => true, 'valor' => 0.5, 'por_bloco' => true])
        ->and(cardDoContador($user, 'certidao_trf')['cota']['por_bloco'])->toBeFalse();
});

test('sem plano, cartório, fonte fora da cota e fonte grátis para todos ficam sem contador', function (string $plano, string $chave) {
    expect(cardDoContador(contaDoContador($plano), $chave)['cota'])->toBeNull();
})->with([
    ['free', 'certidao_trf'],
    ['escritorio', 'registradores_matricula'],
    ['escritorio', 'cadastro'],
]);

test('sem usuário (vitrine pública) não há contador', function () {
    $card = collect(app(CatalogoFontesAvulsas::class)->grupos())->flatMap(fn ($g) => $g['fontes'])->firstWhere('chave', 'certidao_trf');

    expect($card['cota'])->toBeNull();
});

test('o relógio do Estúdio usa a meia-noite de São Paulo mesmo depois da virada em UTC', function () {
    $this->travelTo(Carbon::parse('2026-12-23 02:59:39', 'UTC'));
    $dono = contaDoContador();

    $relogio = ContadorCota::relogioEstudio($dono);
    expect($relogio['agora'])->toBe(now()->getTimestamp())
        ->and($relogio['diaria'] - $relogio['agora'])->toBe(21)
        ->and($relogio['trial'])->toBeFalse();

    $this->travel(21)->seconds();
    $relogio = ContadorCota::relogioEstudio($dono);
    expect($relogio['diaria'] - $relogio['agora'])->toBe(86400);
});

test('o relógio respeita a hora exata do fim do teste e a data local do contador', function () {
    $this->travelTo(Carbon::parse('2026-12-23 15:00:00', 'UTC'));
    $dono = contaDoContador('free');
    $fim = Carbon::parse('2026-12-26 01:32:45', 'UTC');
    $dono->forceFill([
        'trial_used' => true, 'trial_started_at' => now()->subDay(), 'trial_expires_at' => $fim,
        'trial_source' => TrialOferta::MANUAL_COMERCIAL,
    ])->save();
    $dono = $dono->fresh();

    $relogio = ContadorCota::relogioEstudio($dono);
    expect($relogio['trial'])->toBeTrue()
        ->and($relogio['ciclo'])->toBe($fim->getTimestamp())
        ->and(ContadorCota::de($dono, 'especiais', 1, 3.90))->toMatchArray(['trial' => true, 'volta_em' => '25/12']);
});

test('acordo de cota mensal conta o ciclo e diz quando volta', function () {
    $user = contaDoContador('free');
    (new \Database\Seeders\PlanoPersonalizadoSeeder)->run();
    $user->subscription()->update([
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'acordo_personalizado' => json_encode(\App\Support\Consultas\AcordoComercial::condicoesDaOferta('empresarial')),
    ]);
    $user = $user->fresh();
    gastarDoContador($user, 5, now()->subDays(2));

    $cota = cardDoContador($user, 'certidao_trf')['cota'];
    expect($cota)->toMatchArray(['usado' => 5, 'limite' => 480, 'diaria' => false, 'cheia' => false])
        ->and($cota['volta_em'])->toMatch('/^\d{2}\/\d{2}$/');
    $relogio = ContadorCota::relogioEstudio($user);
    expect($relogio['ciclo'])->toBe(FranquiaCota::inicioDoCiclo($user)->addMonthNoOverflow()->getTimestamp())
        ->and(Carbon::createFromTimestamp($relogio['ciclo'], 'America/Sao_Paulo')->format('d/m'))->toBe($cota['volta_em']);
});

test('uma unidade livre não cobre uma fonte que exige duas e não esgota a cota das demais', function () {
    $user = contaDoContador();
    $cota = \App\Support\Consultas\ContadorCota::de($user, 'consultas', 2, 1.50, restante: 1);
    $html = view('components.consultas.contador-cota', ['cota' => $cota])->render();

    expect($cota['cheia'])->toBeTrue()
        ->and($cota['rotulo'])->toContain('74/75 usadas hoje', 'exige 2 por alvo', \App\Support\Dinheiro::brl(1.50))
        ->and($html)->toContain('Cota insuficiente para esta fonte', 'exige 2')
        ->not->toContain('As 75 consultas de hoje já foram usadas')
        ->and(\App\Support\Consultas\ContadorCota::de($user, 'consultas', 1, 0.50, restante: 1)['cheia'])->toBeFalse();
});

test('o selo mantém emolumentos, teto do teste e descrições sem contador', function () {
    $selo = fn (array $cota) => view('components.consultas.selo-cota', compact('cota'))->render();
    $ato = \App\Support\Consultas\ContadorCota::de(contaDoContador('corporativo'), 'cartorio', 1, 9.52, restante: 5, cartorio: true);

    expect($selo($ato))->toContain('Só emolumentos', '<strong>3/8</strong> hoje')
        ->and($selo([...$ato, 'cheia' => true, 'usado' => 8, 'restante' => 0]))->toContain('A partir de '.\App\Support\Dinheiro::brl(9.52))
        ->and($selo([...$ato, 'cartorio' => false, 'cheia' => true, 'teto_trial' => true, 'rotulo' => 'Limite do teste']))
        ->toContain('Limite do teste', 'fullQuota')->not->toContain('data-uso', '<strong>3/8</strong>')
        ->and(trim($selo(['rotulo' => 'Preço <avulso>'])))->toBe('Preço &lt;avulso&gt;');
});

test('a Clara recebe o mesmo contador do card', function () {
    $user = contaDoContador();
    gastarDoContador($user, 75);
    $request = Illuminate\Http\Request::create('/app/assistente/mensagem', 'POST');
    $session = app('session')->driver();
    $session->setId('contador-cota');
    $session->start();
    $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $user);

    $clara = fn (string $grupo) => collect(app(\App\Services\Assistente\FerramentasAssistente::class)
        ->executar('catalogo_fontes', ['tipo_pessoa' => 'PJ', 'grupo' => $grupo, 'uf' => '', 'destaque' => []], $request)['fontes'] ?? [])
        ->pluck('cota')->filter()->values();

    expect($clara('judicial')->first())->toBe(['usado' => 75, 'limite' => 75, 'diaria' => true, 'cheia' => true, 'valor' => 0.5])
        ->and($clara('processual')->firstWhere('tribunais_por_consulta', 5))->not->toBeNull();
});
