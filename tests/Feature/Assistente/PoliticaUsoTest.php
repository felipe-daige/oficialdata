<?php

use App\Jobs\ProcessarTurnoAssistenteJob;
use App\Models\AssistenteMensagem;
use App\Models\User;
use App\Notifications\AssistenteGastoAcimaDoTetoAdmin;
use App\Services\Assistente\Exceptions\UsoRecusado;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\PoliticaUso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

uses(DatabaseTransactions::class);

function politicaAtor(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

function politicaPost(object $teste, string $mensagem = 'oi')
{
    return $teste->actingAs($teste->ator)->postJson('/app/assistente/mensagem', ['mensagem' => $mensagem]);
}

beforeEach(function () {
    config(['cache.default' => 'array', 'services.openai.key' => 'fake-test-key',
        'services.openai.base_url' => 'https://api.openai.com/v1', 'services.openai.tentativas' => 3,
        // Teto ÚNICO (`mensagens_dia`/`tokens_dia`): o limite por plano, ligado desde a abertura de 21/11/2026,
        // tem testes próprios no fim do arquivo.
        'assistente.limites_por_plano_ativo' => false,
        'assistente.ativo' => true, 'assistente.faixa3_ativa' => false, 'assistente.mensagens_dia' => 40,
        'assistente.tokens_dia' => 200000, 'assistente.em_voo_conta' => 3, 'assistente.em_voo_total' => 10,
        'assistente.balde_por_minuto' => 12, 'assistente.gasto_dia_faixa2' => 100.0, 'assistente.gasto_dia_faixa3' => 100.0]);
    Http::preventStrayRequests();
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
    $this->ator = politicaAtor();
});

afterEach(function () {
    Carbon::setTestNow();
});

it('recusa mensagem com o assistente desligado sem enfileirar nada', function () {
    config(['assistente.ativo' => false]);
    Queue::fake();

    politicaPost($this)->assertStatus(503)->assertJsonFragment(['message' => 'Assistente temporariamente desligado.']);

    Queue::assertNothingPushed();
});

it('desligado, o turno ja enfileirado tambem nao chama o modelo', function () {
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);
    config(['assistente.ativo' => false]);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 'desl', 'oi');

    Http::assertNothingSent();
    expect((new App\Services\Assistente\CanalTurno($conversa->id, 'desl'))->ler(0)['erro'])->toBe('Assistente temporariamente desligado.');
});

it('recusa acima do teto diario de mensagens preservando o historico', function () {
    Queue::fake();
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);
    app(HistoricoConversa::class)->registrarUsuario($conversa, 'antiga');
    $antes = AssistenteMensagem::count();
    config(['assistente.mensagens_dia' => 2]);
    app(PoliticaUso::class)->registrarMensagem($this->ator);
    app(PoliticaUso::class)->registrarMensagem($this->ator);

    politicaPost($this)->assertStatus(429)->assertJsonFragment(['message' => 'Limite diário do piloto atingido.']);

    Queue::assertNothingPushed();
    expect(AssistenteMensagem::count())->toBe($antes);
});

it('recusa o terceiro turno em voo da mesma conta', function () {
    Queue::fake();
    config(['assistente.em_voo_conta' => 2]);
    // Uma conversa por turno: na MESMA conversa o segundo envio já é 409 (teste abaixo).
    $enviar = fn () => $this->actingAs($this->ator)->postJson('/app/assistente/mensagem', ['mensagem' => 'oi',
        'conversa_id' => \App\Models\AssistenteConversa::create(['user_id' => 1, 'ator_id' => 1, 'nonce' => \Illuminate\Support\Str::random(32)])->id]);

    $enviar()->assertOk();
    $enviar()->assertOk();
    $enviar()->assertStatus(429);

    Queue::assertPushed(ProcessarTurnoAssistenteJob::class, 2);
});

it('recusa segundo envio na mesma conversa enquanto o turno anda, sem gastar mensagem', function () {
    Queue::fake();
    $primeiro = politicaPost($this)->assertOk();
    $usadas = RateLimiter::attempts(PoliticaUso::chaveMensagens(1));

    politicaPost($this, 'de outra aba')->assertStatus(409);

    Queue::assertPushed(ProcessarTurnoAssistenteJob::class, 1);
    expect(RateLimiter::attempts(PoliticaUso::chaveMensagens(1)))->toBe($usadas);

    // Terminado o turno, a mesma conversa volta a aceitar.
    app(PoliticaUso::class)->fecharTurno($primeiro->json('turno_id'));
    politicaPost($this, 'agora sim')->assertOk();
});

it('o turno que termina libera a vaga em voo', function () {
    Http::fake(['*/responses' => Http::response(['status' => 'completed', 'output' => [['content' => [['type' => 'output_text', 'text' => 'ok']]]]])]);
    $politica = app(PoliticaUso::class);
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);
    $politica->abrirTurno($this->ator, 'andando');
    expect($politica->emVoo($this->ator))->toBe(1);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 'andando', 'oi');

    expect($politica->emVoo($this->ator))->toBe(0);
});

it('turno de worker morto expira sozinho do em voo', function () {
    $politica = app(PoliticaUso::class);
    $politica->abrirTurno($this->ator, 'morto');
    expect($politica->emVoo($this->ator))->toBe(1);

    Carbon::setTestNow(now()->addSeconds((int) config('assistente.turno_ttl') + 1));

    expect($politica->emVoo($this->ator))->toBe(0);
});

it('recusa acima do teto global de turnos em voo', function () {
    Queue::fake();
    config(['assistente.em_voo_total' => 1]);
    $outro = User::factory()->create();
    app(PoliticaUso::class)->abrirTurno($outro, 'de-outro');

    politicaPost($this)->assertStatus(503);

    Queue::assertNothingPushed();
});

it('recusa acima do balde por minuto e libera depois', function () {
    Queue::fake();
    config(['assistente.balde_por_minuto' => 2]);
    app(PoliticaUso::class)->registrarMensagem($this->ator);
    app(PoliticaUso::class)->registrarMensagem($this->ator);

    politicaPost($this)->assertStatus(429);
    Carbon::setTestNow(now()->addSeconds(61));
    politicaPost($this)->assertOk();
});

it('recusa acima do teto diario de tokens', function () {
    Queue::fake();
    config(['assistente.tokens_dia' => 1000]);
    app(PoliticaUso::class)->registrarTokens($this->ator, 1000);

    politicaPost($this)->assertStatus(429);

    Queue::assertNothingPushed();
});

it('o turno registra os tokens que o modelo informa', function () {
    Http::fake(['*/responses' => Http::response(['status' => 'completed', 'usage' => ['input_tokens' => 120, 'output_tokens' => 30],
        'output' => [['content' => [['type' => 'output_text', 'text' => 'ok']]]]])]);
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't', 'oi');

    expect(app(PoliticaUso::class)->tokensDoDia($this->ator))->toBe(150);
});

it('o teto de mensagens vira a meia-noite de Sao Paulo, nao as 21h', function () {
    config(['assistente.mensagens_dia' => 1]);
    // 23:30 em SP = 02:30 UTC do dia seguinte
    Carbon::setTestNow(Carbon::parse('2026-11-08 23:30:00', 'America/Sao_Paulo'));
    app(PoliticaUso::class)->registrarMensagem($this->ator);
    Carbon::setTestNow(Carbon::parse('2026-11-08 23:59:00', 'America/Sao_Paulo'));
    expect(fn () => app(PoliticaUso::class)->autorizarMensagem($this->ator))->toThrow(UsoRecusado::class);

    Carbon::setTestNow(Carbon::parse('2026-11-09 00:01:00', 'America/Sao_Paulo'));
    app(PoliticaUso::class)->autorizarMensagem($this->ator);
    expect(true)->toBeTrue();
});

it('o dia das mensagens nao vira as 21h de Sao Paulo (meia-noite UTC)', function () {
    config(['assistente.mensagens_dia' => 1]);
    Carbon::setTestNow(Carbon::parse('2026-11-08 20:30:00', 'America/Sao_Paulo'));
    app(PoliticaUso::class)->registrarMensagem($this->ator);
    // 21:30 em SP = 00:30 UTC do dia seguinte: no mesmo dia comercial, o teto continua valendo
    Carbon::setTestNow(Carbon::parse('2026-11-08 21:30:00', 'America/Sao_Paulo'));

    expect(fn () => app(PoliticaUso::class)->autorizarMensagem($this->ator))->toThrow(UsoRecusado::class);
});

it('o turno no job conta a mensagem no teto diario', function () {
    Http::fake(['*/responses' => Http::response(['status' => 'completed', 'output' => [['content' => [['type' => 'output_text', 'text' => 'ok']]]]])]);
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't', 'oi');

    expect(RateLimiter::attempts(PoliticaUso::chaveMensagens(1)))->toBe(1);
});

it('recusa gasto acima do teto do dia por faixa', function () {
    $politica = app(PoliticaUso::class);
    $politica->registrarGasto($this->ator, 90.0, 2);

    expect(fn () => $politica->autorizarGasto($this->ator, 20.0, 2))->toThrow(UsoRecusado::class);
    $politica->autorizarGasto($this->ator, 10.0, 2);
    // outra faixa tem teto e acumulado proprios
    config(['assistente.faixa3_ativa' => true]);
    $politica->autorizarGasto($this->ator, 20.0, 3);
    expect(true)->toBeTrue();
});

it('o acumulado de gasto e por conta', function () {
    $politica = app(PoliticaUso::class);
    $outro = User::factory()->create();
    $politica->registrarGasto($outro, 99.0, 2);

    $politica->autorizarGasto($this->ator, 50.0, 2);
    expect($politica->gastoDoDia($this->ator, 2))->toBe(0.0);
});

it('o gasto do dia usa o dia comercial de Sao Paulo', function () {
    $politica = app(PoliticaUso::class);
    // 22:30 em SP (01:30 UTC do dia seguinte): ainda e o mesmo dia comercial
    Carbon::setTestNow(Carbon::parse('2026-11-08 18:00:00', 'America/Sao_Paulo'));
    $politica->registrarGasto($this->ator, 60.0, 2);
    Carbon::setTestNow(Carbon::parse('2026-11-08 22:30:00', 'America/Sao_Paulo'));
    expect($politica->gastoDoDia($this->ator, 2))->toBe(60.0);
    expect(fn () => $politica->autorizarGasto($this->ator, 50.0, 2))->toThrow(UsoRecusado::class);

    // Virou o dia em SP: o acumulado zera
    Carbon::setTestNow(Carbon::parse('2026-11-09 00:05:00', 'America/Sao_Paulo'));
    expect($politica->gastoDoDia($this->ator, 2))->toBe(0.0);
});

it('a faixa 3 nasce desligada e recusa gasto mesmo com saldo de teto', function () {
    expect(config('assistente.faixa3_ativa'))->toBeFalse();

    expect(fn () => app(PoliticaUso::class)->autorizarGasto($this->ator, 1.0, 3))->toThrow(UsoRecusado::class);
});

it('gasto com o assistente desligado e recusado', function () {
    config(['assistente.ativo' => false]);

    expect(fn () => app(PoliticaUso::class)->autorizarGasto($this->ator, 1.0, 2))->toThrow(UsoRecusado::class);
});

it('limita os alvos de uma operacao', function () {
    config(['assistente.alvos_por_operacao' => 10]);
    $politica = app(PoliticaUso::class);

    $politica->autorizarAlvos(10);
    expect(fn () => $politica->autorizarAlvos(11))->toThrow(UsoRecusado::class);
});

it('o vigia acusa conta acima do teto nas ultimas horas', function () {
    config(['assistente.gasto_dia_faixa2' => 50.0]);
    app(PoliticaUso::class)->registrarGasto($this->ator, 90.0, 2);

    $this->artisan('assistente:vigiar-gasto')->expectsOutputToContain('acima do teto')->assertExitCode(1);
});

it('o vigia fica calado quando ninguem passou do teto', function () {
    app(PoliticaUso::class)->registrarGasto($this->ator, 10.0, 2);

    $this->artisan('assistente:vigiar-gasto')->expectsOutputToContain('nenhuma conta acima do teto')->assertExitCode(0);
});

it('o vigia ignora gasto fora da janela de horas', function () {
    config(['assistente.gasto_dia_faixa2' => 50.0]);
    Carbon::setTestNow(Carbon::parse('2026-11-08 08:00:00', 'America/Sao_Paulo'));
    app(PoliticaUso::class)->registrarGasto($this->ator, 90.0, 2);
    Carbon::setTestNow(Carbon::parse('2026-11-08 20:00:00', 'America/Sao_Paulo'));

    $this->artisan('assistente:vigiar-gasto', ['--horas' => 6])->assertExitCode(0);
});

it('nao repete a chamada paga quando o provedor responde 400 ou 401', function (int $status) {
    Http::fake(['*/responses' => Http::response(['error' => 'x'], $status)]);
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't', 'oi');

    Http::assertSentCount(1);
})->with([400, 401]);

it('repete a chamada quando o provedor responde 5xx ou 429', function (int $status) {
    Http::fake(['*/responses' => Http::sequence()->push(['error' => 'x'], $status)->push(
        ['status' => 'completed', 'output' => [['content' => [['type' => 'output_text', 'text' => 'ok']]]]])]);
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't', 'oi');

    Http::assertSentCount(2);
})->with([500, 429]);

it('o vigia avisa o operador e nao repete o aviso na rodada seguinte', function () {
    Notification::fake();
    $admin = User::factory()->create(['is_admin' => true]);
    config(['assistente.gasto_dia_faixa2' => 50.0, 'assistente.vigia_janela_aviso_minutos' => 60]);
    app(PoliticaUso::class)->registrarGasto($this->ator, 90.0, 2);

    $this->artisan('assistente:vigiar-gasto')->assertExitCode(1);
    Notification::assertSentToTimes($admin, AssistenteGastoAcimaDoTetoAdmin::class, 1);

    $this->artisan('assistente:vigiar-gasto')->expectsOutputToContain('Aviso suprimido')->assertExitCode(1);
    Notification::assertSentToTimes($admin, AssistenteGastoAcimaDoTetoAdmin::class, 1);
});

it('o vigia limpo nao avisa ninguem', function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);

    $this->artisan('assistente:vigiar-gasto')->assertExitCode(0);

    Notification::assertNothingSent();
});

it('rejeita valor de gasto negativo, zero ou nao finito, que abateria o teto', function (float $valor) {
    $politica = app(PoliticaUso::class);

    expect(fn () => $politica->registrarGasto($this->ator, $valor, 2))->toThrow(UsoRecusado::class);
    expect(fn () => $politica->autorizarGasto($this->ator, $valor, 2))->toThrow(UsoRecusado::class);
    expect($politica->gastoDoDia($this->ator, 2))->toBe(0.0);
})->with([-10.0, 0.0, NAN, INF]);

it('uma faixa acima de 3 tambem exige faixa3_ativa', function () {
    expect(fn () => app(PoliticaUso::class)->autorizarGasto($this->ator, 1.0, 4))->toThrow(UsoRecusado::class);
});

it('limite por plano desligado vale o teto unico e, ligado, separa Gratuito de pago', function () {
    $politica = app(\App\Services\Assistente\PoliticaUso::class);
    $gratis = \App\Models\User::factory()->create();
    config(['assistente.mensagens_dia' => 40, 'assistente.tokens_dia' => 200000]);

    expect($politica->limiteDiario($gratis))->toBe(['mensagens' => 40, 'tokens' => 200000]);

    config(['assistente.limites_por_plano_ativo' => true, 'assistente.limites_por_plano' => [
        'free' => ['mensagens' => 10, 'tokens' => 200000], '*' => ['mensagens' => 100, 'tokens' => 1500000]]]);
    $plano = app(\App\Services\Entitlements\EntitlementService::class)->planFor($gratis)->codigo;
    expect($plano)->toBe('free')->and($politica->limiteDiario($gratis))->toBe(['mensagens' => 10, 'tokens' => 200000]);

    // Plano pago (ou qualquer código sem linha própria) cai em `*`.
    config(['assistente.limites_por_plano' => ['outro' => ['mensagens' => 1, 'tokens' => 1], '*' => ['mensagens' => 100, 'tokens' => 1500000]]]);
    expect($politica->limiteDiario($gratis))->toBe(['mensagens' => 100, 'tokens' => 1500000]);
});

it('limite por plano ligado barra o Gratuito na 11a mensagem', function () {
    config(['assistente.limites_por_plano_ativo' => true, 'assistente.limites_por_plano' => [
        'free' => ['mensagens' => 10, 'tokens' => 200000], '*' => ['mensagens' => 100, 'tokens' => 1500000]]]);
    $gratis = \App\Models\User::factory()->create();
    $politica = app(\App\Services\Assistente\PoliticaUso::class);
    \Illuminate\Support\Facades\RateLimiter::clear(\App\Services\Assistente\PoliticaUso::chaveMensagens($gratis->id));
    for ($i = 0; $i < 10; $i++) {
        \Illuminate\Support\Facades\RateLimiter::hit(\App\Services\Assistente\PoliticaUso::chaveMensagens($gratis->id), 3600);
    }
    config(['services.openai.key' => 'fake']);

    expect(fn () => $politica->autorizarMensagem($gratis, $gratis, false))
        ->toThrow(\App\Services\Assistente\Exceptions\UsoRecusado::class, 'Limite diário de mensagens atingido.');
});
