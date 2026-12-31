<?php

use App\Console\Commands\RpaCanarioCommand;
use App\Models\IntegracaoStatus;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A corrida diária do ONR pode ser DESPERDIÇADA por indisponibilidade — e era.
 *
 * 🔴 Medido em 2026-09-12: o portal do RI Digital ficou inalcançável das 05:00 às 08:00 de São
 * Paulo (quatro rotas morrendo em `Navigation timeout of 45000 ms exceeded`, nenhuma chegando a
 * ler a página). A corrida das 07:20 caiu dentro da janela, devolveu `TIMEOUT` e a **forma ficou
 * 24 h sem vigilância** — não porque o canário falhou, mas porque ele nunca chegou à página. Às
 * 08:00 o portal respondia em 220 ms outra vez.
 *
 * A correção não é rodar mais vezes (o argumento de `routes/console.php` continua de pé: layout de
 * ASPX muda em deploy do ONR, não em minutos). É **não contar como aferida a corrida que não leu a
 * página**: o agendamento tem slots de repescagem e eles só disparam enquanto a leitura do dia não
 * aconteceu.
 *
 * Por isso o marcador é "LEU a página", não "passou": veredito sobre a forma — inclusive
 * `FORMA_INESPERADA` e `CAPTCHA_VISIVEL` — encerra o dia. Repescar depois de um veredito só
 * produziria o mesmo e-mail sobre a mesma quebra.
 */
beforeEach(function () {
    Cache::flush();
    Notification::fake();
    Http::preventStrayRequests();
    User::factory()->create(['is_admin' => true]);

    config([
        'rpa.canario.ativo' => true,
        'rpa.base_url' => 'http://rpa:3000',
        'rpa.token' => 'tok',
        'consultas.saude.ativo' => true,
    ]);

    IntegracaoStatus::updateOrCreate(['chave' => 'pesquisa_previa_bens'], [
        'nome' => 'Pesquisa prévia de bens',
        'grupo' => 'certidoes',
        'status' => IntegracaoStatus::STATUS_OPERACIONAL,
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
    ]);
});

/** Resposta do contêiner que LEU a página: sempre vem com `checagens`. */
function canarioQueLeu(string $estado, ?string $codigo, array $quebradas = []): void
{
    Http::fake(['rpa:3000/*' => Http::response([
        'estado' => $estado,
        'codigo' => $codigo,
        'versaoSeletores' => '2026-09-01.1',
        'quebradas' => $quebradas,
        'checagens' => [['nome' => 'http.login', 'ok' => $codigo === null, 'critico' => true]],
    ], 200)]);
}

it('corrida verde encerra a aferição do dia — a repescagem não dispara', function () {
    canarioQueLeu('SUCESSO', null);

    expect(RpaCanarioCommand::formaAferidaHoje('onr'))->toBeFalse();

    $this->artisan('rpa:canario --alvo=onr')->assertExitCode(0);

    expect(RpaCanarioCommand::formaAferidaHoje('onr'))->toBeTrue();
});

it('TIMEOUT não afere nada: o canário não chegou à página, e o dia segue em aberto', function () {
    // O contrato do contêiner quando `page.goto` estoura: sem `checagens`, porque nenhuma
    // `registrar()` rodou. É o que veio em 2026-09-12 às 10:20 UTC.
    Http::fake(['rpa:3000/*' => Http::response([
        'estado' => 'FALHA', 'codigo' => 'TIMEOUT', 'quebradas' => [], 'checagens' => [],
    ], 200)]);

    $this->artisan('rpa:canario --alvo=onr')->assertExitCode(1);

    expect(RpaCanarioCommand::formaAferidaHoje('onr'))->toBeFalse();
});

it('contêiner fora do ar também deixa o dia em aberto', function () {
    Http::fake(['rpa:3000/*' => Http::response(['erro' => 'nope'], 500)]);

    $this->artisan('rpa:canario --alvo=onr')->assertExitCode(1);

    expect(RpaCanarioCommand::formaAferidaHoje('onr'))->toBeFalse();
});

it('forma QUEBRADA encerra o dia — é veredito, e repescar repetiria o mesmo aviso', function () {
    canarioQueLeu('FALHA', 'FORMA_INESPERADA', ['seletor.login.senha']);

    $this->artisan('rpa:canario --alvo=onr')->assertExitCode(1);

    expect(RpaCanarioCommand::formaAferidaHoje('onr'))->toBeTrue();
});

it('captcha exigido encerra o dia: a página foi lida, o portal é que pediu humano', function () {
    canarioQueLeu('FALHA', 'CAPTCHA_VISIVEL', ['captcha.nao_exigido']);

    $this->artisan('rpa:canario --alvo=onr')->assertExitCode(1);

    expect(RpaCanarioCommand::formaAferidaHoje('onr'))->toBeTrue();
});

it('o marcador é POR ALVO — corrida do ONR não afere a CNDT', function () {
    canarioQueLeu('SUCESSO', null);

    $this->artisan('rpa:canario --alvo=onr')->assertExitCode(0);

    expect(RpaCanarioCommand::formaAferidaHoje('onr'))->toBeTrue()
        ->and(RpaCanarioCommand::formaAferidaHoje('cndt'))->toBeFalse();
});

it('o marcador é POR DIA: a aferição de ontem não cancela a corrida de hoje', function () {
    canarioQueLeu('SUCESSO', null);
    $this->artisan('rpa:canario --alvo=onr')->assertExitCode(0);

    // Vira o dia — o marcador guarda a DATA, não só a presença da chave, para que a virada de
    // meia-noite não dependa do TTL ter vencido no instante certo.
    $this->travel(1)->days();

    expect(RpaCanarioCommand::formaAferidaHoje('onr'))->toBeFalse();
});

it('o agendamento tem a corrida das 07:20 mais TRÊS repescagens, e só elas são puláveis', function () {
    $eventos = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($e) => str_contains($e->command ?? '', 'rpa:canario --alvo=onr'))
        ->values();

    expect($eventos)->toHaveCount(4);

    // A das 07:20 roda SEMPRE: é ela que afere o dia. As três repescagens carregam o `skip()`.
    canarioQueLeu('SUCESSO', null);
    $this->artisan('rpa:canario --alvo=onr')->assertExitCode(0);

    $passam = $eventos->filter(fn ($e) => $e->filtersPass(app()))->count();

    expect($passam)->toBe(1);
});

it('com o dia em aberto as quatro corridas passam pelo filtro', function () {
    $eventos = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($e) => str_contains($e->command ?? '', 'rpa:canario --alvo=onr'));

    expect($eventos->filter(fn ($e) => $e->filtersPass(app()))->count())->toBe(4);
});

it('as repescagens são de MANHÃ e primeira tarde — não descobrem quebra com o operador dormindo', function () {
    $horas = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($e) => str_contains($e->command ?? '', 'rpa:canario --alvo=onr'))
        ->map(fn ($e) => $e->expression)
        ->values()
        ->all();

    expect($horas)->toBe(['20 7 * * *', '20 9 * * *', '20 11 * * *', '20 13 * * *']);
});

it('a CNDT não ganhou repescagem — ela já roda de dez em dez minutos', function () {
    $cndt = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($e) => str_contains($e->command ?? '', 'rpa:canario --alvo=cndt'));

    expect($cndt)->toHaveCount(1)
        ->and($cndt->first()->expression)->toBe('9-59/10 * * * *');
});

it('corrida verde deixa a prova de vida da fonte do alvo', function () {
    canarioQueLeu('SUCESSO', null);

    $this->artisan('rpa:canario --alvo=onr')->assertExitCode(0);

    expect(App\Services\Consultas\Saude\ProvaDeVida::canario('pesquisa_previa_bens'))->not->toBeNull();
});

it('forma quebrada não deixa prova de vida', function () {
    canarioQueLeu('FALHA', 'FORMA_INESPERADA', ['x']);

    $this->artisan('rpa:canario --alvo=onr');

    expect(App\Services\Consultas\Saude\ProvaDeVida::canario('pesquisa_previa_bens'))->toBeNull();
});
