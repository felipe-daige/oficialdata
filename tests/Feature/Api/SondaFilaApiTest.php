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

// A busca nacional roda na fila `api-busca` (worker próprio). Uma busca enfileira todas as fatias
// de uma vez e o único processo as consome em série: a última espera a busca inteira, então o
// limite dela é o da busca (`api.busca_nacional.sonda_idade_maxima_minutos`), não 10 min.
it('fila da busca nacional parada além do limite dela avisa o operador', function () {
    config(['api.busca_nacional.fila' => 'api-busca', 'api.busca_nacional.sonda_idade_maxima_minutos' => 30]);
    jobNaFila('api-busca', 40);

    $this->artisan('api:sonda-fila')->assertExitCode(1);

    Notification::assertSentTo($this->admin, ApiFilaParadaAdmin::class, fn (ApiFilaParadaAdmin $n) => $n->pendentes === 1);
});

it('fatia da busca esperando a anterior, dentro do limite da busca, não avisa', function () {
    config(['api.busca_nacional.fila' => 'api-busca', 'api.busca_nacional.sonda_idade_maxima_minutos' => 30]);
    jobNaFila('api-busca', 15);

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

it('job do assistente parado além do limite avisa o operador, com o worker certo', function () {
    jobNaFila('assistente', 15);

    $this->artisan('api:sonda-fila')->assertExitCode(1);

    Notification::assertSentTo($this->admin, ApiFilaParadaAdmin::class,
        fn (ApiFilaParadaAdmin $n) => $n->fila === 'assistente' && str_contains(ApiFilaParadaAdmin::acao($n->fila), 'worker-assistente')
            && str_contains($n->toMail($this->admin)->subject, 'assistente') && ! str_contains($n->toMail($this->admin)->subject, 'API'));
});

it('o assunto do aviso da fila api continua o de sempre', function () {
    expect((new ApiFilaParadaAdmin(1, 15, 'api'))->toMail($this->admin)->subject)->toBe('[OficialData] Fila da API parada há 15 min');
});

it('avisa por parceiro com o prazo próprio e suprime novo aviso da mesma fila', function () {
    jobNaFila('parceiro', 11);
    config(['api.relatorios.sonda_idade_maxima_minutos' => 12]);
    $this->artisan('api:sonda-fila')->assertSuccessful();
    Notification::assertNothingSent();

    config(['api.relatorios.sonda_idade_maxima_minutos' => 10]);
    $this->artisan('api:sonda-fila')->assertExitCode(1);
    $this->artisan('api:sonda-fila')->assertExitCode(1);
    Notification::assertSentTo($this->admin, ApiFilaParadaAdmin::class, fn ($n) => $n->fila === 'parceiro' && $n->idadeMinutos === 11);
    Notification::assertSentTimes(ApiFilaParadaAdmin::class, 1);
});
