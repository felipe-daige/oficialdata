<?php

use App\Models\User;
use App\Notifications\AnubisPassaporteFalhouAdmin;
use App\Services\Consultas\Anubis\AnubisFalhou;
use App\Services\Consultas\Anubis\PassaporteAnubis;
use App\Services\Consultas\Anubis\RenovadorAnubis;
use App\Services\Consultas\Anubis\SolucaoAnubis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

if (! function_exists('anubisJwt')) {
    function anubisJwt(int $exp): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

        return $b64('{"alg":"EdDSA","typ":"JWT"}').'.'.$b64(json_encode(['action' => 'CHALLENGE', 'exp' => $exp, 'iat' => $exp - 604800])).'.assinatura';
    }
}

beforeEach(function () {
    config()->set('consultas.providers.pje_consulta_api.portais', [
        'trt23' => ['url' => 'https://trt23.test', 'via_proxy_residencial' => false, 'anubis' => true],
        'trt24' => ['url' => 'https://trt24.test', 'via_proxy_residencial' => false],
    ]);
    Notification::fake();
});

it('renova só os portais com anubis que precisam', function () {
    $renovador = Mockery::mock(RenovadorAnubis::class);
    $renovador->shouldReceive('renovar')->once()->with('trt23')->andReturn(new SolucaoAnubis(1, 'h', 300.0));
    app()->instance(RenovadorAnubis::class, $renovador);

    $this->artisan('pje:anubis-renovar')->assertExitCode(0);
});

it('não renova passaporte folgado sem --forcar', function () {
    (new PassaporteAnubis)->guardar('trt23', 'n', anubisJwt(now()->addDays(6)->getTimestamp()));
    $renovador = Mockery::mock(RenovadorAnubis::class);
    $renovador->shouldNotReceive('renovar');
    app()->instance(RenovadorAnubis::class, $renovador);

    $this->artisan('pje:anubis-renovar')->assertExitCode(0);
});

it('alerta o admin uma vez depois de duas falhas com passaporte acabando', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $renovador = Mockery::mock(RenovadorAnubis::class);
    $renovador->shouldReceive('renovar')->times(3)->andThrow(new AnubisFalhou('Dificuldade 9 do Anubis acima do teto 8.'));
    app()->instance(RenovadorAnubis::class, $renovador);

    $this->artisan('pje:anubis-renovar')->assertExitCode(1);   // 1ª falha: sem alerta
    Notification::assertNothingSent();

    $this->artisan('pje:anubis-renovar')->assertExitCode(1);   // 2ª: alerta
    $this->artisan('pje:anubis-renovar')->assertExitCode(1);   // 3ª: não repete (6 h)

    Notification::assertSentToTimes($admin, AnubisPassaporteFalhouAdmin::class, 1);
});

it('zera as falhas quando volta a renovar', function () {
    User::factory()->create(['is_admin' => true]);
    $renovador = Mockery::mock(RenovadorAnubis::class);
    $renovador->shouldReceive('renovar')->andReturnUsing(
        fn () => throw new AnubisFalhou('x'),
        fn () => new SolucaoAnubis(1, 'h', 1.0),
        fn () => throw new AnubisFalhou('x'),
    );
    app()->instance(RenovadorAnubis::class, $renovador);

    $this->artisan('pje:anubis-renovar', ['--forcar' => true]);
    $this->artisan('pje:anubis-renovar', ['--forcar' => true]);
    $this->artisan('pje:anubis-renovar', ['--forcar' => true]);   // volta a ser a 1ª falha

    Notification::assertNothingSent();
});

it('está agendado a cada 10 minutos sem sobrepor', function () {
    $evento = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($e) => str_contains($e->command ?? '', 'pje:anubis-renovar'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('3-59/10 * * * *')
        ->and($evento->withoutOverlapping)->toBeTrue()
        ->and($evento->runInBackground)->toBeTrue();
});
