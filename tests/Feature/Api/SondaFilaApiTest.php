<?php

use App\Models\User;
use App\Notifications\ApiFilaParadaAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/**
 * Sonda da fila `api` (§9.5): com worker próprio, o que pode dar errado é o worker morrer — e aí o
 * cliente faz polling num protocolo que ninguém processa, sem erro nenhum aparecer. A sonda olha a
 * idade do job mais velho e avisa o operador por e-mail + Telegram.
 */
function jobNaFila(string $fila, int $minutosAtras): void
{
    $quando = now()->subMinutes($minutosAtras)->getTimestamp();

    DB::table('jobs')->insert([
        'queue' => $fila,
        'payload' => '{}',
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => $quando,
        'created_at' => $quando,
    ]);
}

beforeEach(function () {
    config(['api.fila' => 'api', 'api.sonda' => ['idade_maxima_minutos' => 10, 'janela_aviso_minutos' => 60]]);
    Notification::fake();
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('job da API parado além do limite avisa o operador', function () {
    jobNaFila('api', 15);

    $this->artisan('api:sonda-fila')->assertExitCode(1);

    Notification::assertSentTo($this->admin, ApiFilaParadaAdmin::class,
        fn (ApiFilaParadaAdmin $n) => $n->pendentes === 1 && $n->idadeMinutos >= 15);
});

it('fila andando não avisa ninguém', function () {
    jobNaFila('api', 2);

    $this->artisan('api:sonda-fila')->assertExitCode(0);

    Notification::assertNothingSent();
});

it('job velho de OUTRA fila não é problema da API', function () {
    jobNaFila('default', 60);

    $this->artisan('api:sonda-fila')->assertExitCode(0);

    Notification::assertNothingSent();
});

it('agendado para o futuro (delay) não conta como parado', function () {
    $futuro = now()->addMinutes(30)->getTimestamp();
    DB::table('jobs')->insert([
        'queue' => 'api', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null,
        'available_at' => $futuro, 'created_at' => now()->subMinutes(20)->getTimestamp(),
    ]);

    $this->artisan('api:sonda-fila')->assertExitCode(0);

    Notification::assertNothingSent();
});

it('não repete o aviso dentro da janela', function () {
    jobNaFila('api', 15);

    $this->artisan('api:sonda-fila');
    $this->artisan('api:sonda-fila');

    Notification::assertSentToTimes($this->admin, ApiFilaParadaAdmin::class, 1);
});
