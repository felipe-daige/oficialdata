<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Support\AcessoApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Piloto que conta a partir do USO (2026-10-14, José/conta 86): "14 dias a partir da primeira
 * chamada" foi o combinado com o cliente — integrar leva dias, e um prazo que corre desde a
 * liberação vence antes de a primeira consulta sair. `ate_maximo` impede o piloto de ficar aberto
 * para sempre quando o uso nunca começa.
 */
function contaPilotoAposUso(): array
{
    $owner = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    $conta->forceFill(['api_liberada_em' => now()])->save();

    return [$conta->refresh(), $owner];
}

function loteApiEm(User $owner, \Carbon\CarbonInterface $quando): void
{
    $clienteId = DB::table('clientes')->insertGetId([
        'user_id' => $owner->id, 'razao_social' => 'EMP', 'documento' => '11222333000181',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    ConsultaLote::forceCreate([
        'user_id' => $owner->id, 'cliente_id' => $clienteId, 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 20.29, 'tab_id' => (string) Str::uuid(),
        'origem' => ConsultaLote::ORIGEM_API, 'created_at' => $quando, 'updated_at' => $quando,
    ]);
}

beforeEach(function () {
    config(['api.deposito_minimo' => 0]);
});

it('antes do primeiro uso o piloto está ativo e ainda não tem data de fim', function () {
    [$conta] = contaPilotoAposUso();
    config(['api.piloto_contas' => [$conta->id => ['dias_apos_uso' => 14, 'ate_maximo' => now('America/Sao_Paulo')->addDays(40)->toDateString()]]]);

    expect(AcessoApi::emPiloto($conta))->toBeTrue()
        ->and(AcessoApi::bloqueio($conta))->toBeNull()
        ->and(AcessoApi::piloto($conta))->toMatchArray(['iniciado' => false, 'ate' => null, 'dias_apos_uso' => 14]);
});

it('a partir da primeira chamada paga, conta 14 dias inclusive', function () {
    [$conta, $owner] = contaPilotoAposUso();
    config(['api.piloto_contas' => [$conta->id => ['dias_apos_uso' => 14, 'ate_maximo' => now('America/Sao_Paulo')->addDays(60)->toDateString()]]]);
    $primeira = now('America/Sao_Paulo')->subDays(3)->setTime(10, 0);
    loteApiEm($owner, $primeira->copy()->utc());

    $piloto = AcessoApi::piloto($conta);

    expect($piloto['iniciado'])->toBeTrue()
        ->and($piloto['ate'])->toBe($primeira->copy()->addDays(14)->toDateString())
        ->and(AcessoApi::emPiloto($conta))->toBeTrue();
});

it('passados os 14 dias do primeiro uso, o piloto acaba e a conta liberada segue com acesso', function () {
    [$conta, $owner] = contaPilotoAposUso();
    config(['api.piloto_contas' => [$conta->id => ['dias_apos_uso' => 14, 'ate_maximo' => now('America/Sao_Paulo')->addDays(60)->toDateString()]]]);
    loteApiEm($owner, now('America/Sao_Paulo')->subDays(15)->setTime(10, 0)->utc());

    expect(AcessoApi::emPiloto($conta))->toBeFalse()
        ->and(AcessoApi::bloqueio($conta))->toBe($conta->api_liberada_em ? null : AcessoApi::BLOQUEIO_LIBERACAO);
});

it('a data máxima encerra o piloto mesmo sem uso, e corta os 14 dias que passariam dela', function () {
    [$conta, $owner] = contaPilotoAposUso();
    config(['api.piloto_contas' => [$conta->id => ['dias_apos_uso' => 14, 'ate_maximo' => now('America/Sao_Paulo')->subDay()->toDateString()]]]);

    expect(AcessoApi::emPiloto($conta))->toBeFalse();

    config(['api.piloto_contas' => [$conta->id => ['dias_apos_uso' => 14, 'ate_maximo' => now('America/Sao_Paulo')->addDays(2)->toDateString()]]]);
    loteApiEm($owner, now('America/Sao_Paulo')->subDay()->utc());

    expect(AcessoApi::piloto($conta)['ate'])->toBe(now('America/Sao_Paulo')->addDays(2)->toDateString());
});

it('consulta pela TELA não inicia a contagem', function () {
    [$conta, $owner] = contaPilotoAposUso();
    config(['api.piloto_contas' => [$conta->id => ['dias_apos_uso' => 14, 'ate_maximo' => now('America/Sao_Paulo')->addDays(60)->toDateString()]]]);
    loteApiEm($owner, now()->subDays(30));
    ConsultaLote::query()->update(['origem' => null]);

    expect(AcessoApi::piloto($conta)['iniciado'])->toBeFalse();
});

it('piloto por data fixa continua funcionando como antes', function () {
    [$conta] = contaPilotoAposUso();
    $ate = now('America/Sao_Paulo')->addDays(5)->toDateString();
    config(['api.piloto_contas' => [$conta->id => $ate]]);

    expect(AcessoApi::emPiloto($conta))->toBeTrue()
        ->and(AcessoApi::piloto($conta))->toMatchArray(['iniciado' => true, 'ate' => $ate]);
});

it('o marketplace avisa que o prazo começa na primeira consulta', function () {
    [$conta, $owner] = contaPilotoAposUso();
    config(['api.piloto_contas' => [$conta->id => ['dias_apos_uso' => 14, 'ate_maximo' => now('America/Sao_Paulo')->addDays(40)->toDateString()]]]);

    $this->actingAs($owner)->get('/app/apis')
        ->assertOk()
        ->assertSee('14 dias a partir da primeira consulta paga pela API', false);
});
