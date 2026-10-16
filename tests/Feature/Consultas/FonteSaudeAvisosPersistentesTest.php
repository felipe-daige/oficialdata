<?php

use App\Jobs\EnviarAvisosFonteJob;
use App\Models\IntegracaoStatus;
use App\Models\User;
use App\Notifications\FonteVoltouAdmin;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Saude\AvisosFonteAgrupados;
use App\Services\Consultas\Saude\FonteSaudeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    Notification::fake();
    Queue::fake();
    config(['consultas.saude.ativo' => true, 'consultas.saude.aviso_admin_janela_minutos' => 360,
        'consultas.saude.aviso_admin_atraso_minutos' => 5]);
    $this->fonte = IntegracaoStatus::create([
        'chave' => 'cnd_federal', 'nome' => 'CND Federal', 'grupo' => 'consultas', 'ordem' => 1,
        'status' => IntegracaoStatus::STATUS_FORA, 'origem' => IntegracaoStatus::ORIGEM_AUTO,
        'motivo_auto' => 'Código 603 (permanente): serviço recusado.', 'detectado_em' => now()->subHours(7),
    ]);
});

it('queda prolongada relembra em 6h sem nova consulta ou transição de status', function () {
    User::factory()->create(['is_admin' => true]);
    $saude = app(FonteSaudeService::class);
    $antes = $this->fonte->fresh()->getAttributes();
    $saude->revisarAvisos();
    (new EnviarAvisosFonteJob(AvisosFonteAgrupados::SAIDA))->handle(app(AvisosFonteAgrupados::class));
    $saude->revisarAvisos();
    Queue::assertPushed(EnviarAvisosFonteJob::class, 1);
    $this->travel(6)->hours();
    $saude->revisarAvisos();
    Queue::assertPushed(EnviarAvisosFonteJob::class, 2);
    expect($this->fonte->fresh()->getAttributes())->toBe($antes);
});

it('incidente não é esquecido após 30 dias e preserva o início original', function () {
    User::factory()->create(['is_admin' => true]);
    $saude = app(FonteSaudeService::class);
    $saude->revisarAvisos();
    $desde = Cache::get($saude->chaveAlertado('cnd_federal'));
    $this->travel(35)->days();
    expect(Cache::get($saude->chaveAlertado('cnd_federal')))->toBe($desde);
    $saude->revisarAvisos();
    expect(Cache::get($saude->chaveAlertado('cnd_federal')))->toBe($desde);
});

it('queda recente e controle manual não disparam lembrete nem alteram gates', function () {
    User::factory()->create(['is_admin' => true]);
    $this->fonte->update(['detectado_em' => now()->subMinute()]);
    app(FonteSaudeService::class)->revisarAvisos();
    $this->fonte->update(['detectado_em' => now()->subDay(), 'origem' => IntegracaoStatus::ORIGEM_MANUAL]);
    app(FonteSaudeService::class)->revisarAvisos();
    Queue::assertNothingPushed();
    expect($this->fonte->fresh()->status)->toBe(IntegracaoStatus::STATUS_FORA);
});

it('fila recusada não consome throttle e revisão posterior tenta novamente', function () {
    User::factory()->create(['is_admin' => true]);
    $real = app(\Illuminate\Contracts\Bus\Dispatcher::class);
    $falho = Mockery::mock(\Illuminate\Contracts\Bus\Dispatcher::class);
    $falho->shouldReceive('dispatch')->once()->andThrow(new RuntimeException('fila simulada fora'));
    app()->instance(\Illuminate\Contracts\Bus\Dispatcher::class, $falho);
    $saude = app(FonteSaudeService::class);
    $saude->revisarAvisos();
    expect(Cache::has('fonte_saude:aviso:cnd_federal'))->toBeFalse()
        ->and(Cache::has($saude->chaveAlertado('cnd_federal')))->toBeFalse();
    app()->instance(\Illuminate\Contracts\Bus\Dispatcher::class, $real);
    $saude->revisarAvisos();
    Queue::assertPushed(EnviarAvisosFonteJob::class, 1);
    expect(Cache::has($saude->chaveAlertado('cnd_federal')))->toBeTrue();
});

it('retorno sem admin mantém incidente e só encerra depois de conseguir enfileirar', function () {
    $saude = app(FonteSaudeService::class);
    Cache::forever($saude->chaveAlertado('cnd_federal'), now()->subDay()->toIso8601String());
    $saude->registrar('cnd_federal', new RespostaProvider('sucesso', 200, [], null, billable: false), '11111111000191');
    expect(Cache::has($saude->chaveAlertado('cnd_federal')))->toBeTrue();
    $admin = User::factory()->create(['is_admin' => true]);
    $saude->revisarAvisos();
    $saude->revisarAvisos();
    Queue::assertPushed(EnviarAvisosFonteJob::class, 1);
    (new EnviarAvisosFonteJob(AvisosFonteAgrupados::RETORNO))->handle(app(AvisosFonteAgrupados::class));
    Notification::assertSentToTimes($admin, FonteVoltouAdmin::class, 1);
    expect(Cache::has($saude->chaveAlertado('cnd_federal')))->toBeFalse();
});

it('expiração de evidência não é tratada como recuperação da origem', function () {
    User::factory()->create(['is_admin' => true]);
    $saude = app(FonteSaudeService::class);
    Cache::forever($saude->chaveAlertado('cnd_federal'), now()->subDay()->toIso8601String());
    $this->fonte->update(['status' => IntegracaoStatus::STATUS_DEGRADADO]);
    $saude->revisarAvisos();
    Queue::assertNothingPushed();
    expect(Cache::has($saude->chaveAlertado('cnd_federal')))->toBeTrue();
});

it('falha ao enfileirar retorno preserva incidente e a revisão repete sem nova consulta', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $saude = app(FonteSaudeService::class);
    $marca = $saude->chaveAlertado('cnd_federal');
    Cache::forever($marca, now()->subDay()->toIso8601String());
    $caixa = app(AvisosFonteAgrupados::class);
    $falha = Mockery::mock(AvisosFonteAgrupados::class);
    $falha->shouldReceive('enfileirar')->once()->andThrow(new RuntimeException('fila de retorno fora'));
    app()->instance(AvisosFonteAgrupados::class, $falha);

    $saude->registrar('cnd_federal', new RespostaProvider('sucesso', 200, [], null), '11111111000191');
    expect(Cache::has($marca))->toBeTrue();
    app()->instance(AvisosFonteAgrupados::class, $caixa);
    $saude->revisarAvisos();
    expect(Cache::has($marca))->toBeFalse();
    (new EnviarAvisosFonteJob(AvisosFonteAgrupados::RETORNO))->handle($caixa);
    Notification::assertSentToTimes($admin, FonteVoltouAdmin::class, 1);
});

it('trava por fonte evita consumir throttle quando outro aviso está em curso', function () {
    User::factory()->create(['is_admin' => true]);
    $lock = Cache::lock('fonte_saude:aviso-lock:cnd_federal', 120);
    expect($lock->get())->toBeTrue();
    app(FonteSaudeService::class)->revisarAvisos();
    Queue::assertNothingPushed();
    expect(Cache::has('fonte_saude:aviso:cnd_federal'))->toBeFalse();
    $lock->release();
    app(FonteSaudeService::class)->revisarAvisos();
    Queue::assertPushed(EnviarAvisosFonteJob::class, 1);
});

it('varredura desativada não enfileira alertas', function () {
    User::factory()->create(['is_admin' => true]);
    config(['consultas.saude.ativo' => false]);
    app(FonteSaudeService::class)->revisarAvisos();
    Queue::assertNothingPushed();
});

it('comando já agendado revisa avisos depois da regra existente de evidência', function () {
    $saude = Mockery::mock(FonteSaudeService::class);
    $saude->shouldReceive('expirarEvidencia')->once()->ordered()->andReturn(0);
    $saude->shouldReceive('revisarAvisos')->once()->ordered();
    app()->instance(FonteSaudeService::class, $saude);
    $this->artisan('saude:expirar-evidencia')->assertSuccessful();
});
