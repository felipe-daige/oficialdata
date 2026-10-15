<?php

use App\Models\Alerta;
use App\Models\Certidao;
use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\CertidaoRegistro;
use App\Support\Monitoramento\RenovacaoCertidao;
use App\Support\TelaOrigemConsulta;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    $this->travelTo(CarbonImmutable::parse('2026-10-14 13:00:00', 'UTC'));
});

function raAlvo(User $user): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '11222333000181', 'uf' => 'SP', 'razao_social' => 'ACME LTDA',
    ]);
}

function raLote(User $user, string $origem): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1,
        'creditos_cobrados' => 1, 'origem' => $origem,
    ]);
}

function raRegistrar(User $user, Participante $p, int $loteId, string $status = 'Negativa', string $validade = '12/04/2027'): ?Certidao
{
    return app(CertidaoRegistro::class)->registrar(
        'certidao_stj',
        ['status' => $status, 'emissao_data' => '14/10/2026', 'data_validade' => $validade],
        $user->id, 'participante', $p->id, $p->documento, $loteId,
    );
}

it('certidão registrada por lote de renovação vira certidao_renovada, sem e-mail imediato', function () {
    Notification::fake();
    $user = User::factory()->create(['alertas_monitoramento' => true]);
    $p = raAlvo($user);

    raRegistrar($user, $p, raLote($user, TelaOrigemConsulta::RENOVACAO_CERTIDAO)->id);

    $alerta = Alerta::where('user_id', $user->id)->where('tipo', 'certidao_renovada')->sole();
    expect($alerta->categoria)->toBe('monitoramento')
        ->and($alerta->severidade)->toBe('baixa')
        ->and($alerta->detalhes['valida_ate'])->toBe('12/04/2027')
        ->and($alerta->notificado_em)->toBeNull();
    Notification::assertNothingSent();
});

it('positiva na renovação é severidade alta e continua sem e-mail imediato', function () {
    Notification::fake();
    $user = User::factory()->create(['alertas_monitoramento' => true]);

    raRegistrar($user, raAlvo($user), raLote($user, TelaOrigemConsulta::RENOVACAO_CERTIDAO)->id, 'Positiva');

    expect(Alerta::where('tipo', 'certidao_renovada')->sole()->severidade)->toBe('alta');
    Notification::assertNothingSent();
});

it('consulta normal não vira certidao_renovada', function () {
    $user = User::factory()->create();

    raRegistrar($user, raAlvo($user), raLote($user, 'consultas')->id);

    expect(Alerta::where('tipo', 'certidao_renovada')->count())->toBe(0);
});

it('certidão nova reagenda a renovação ativa — inclusive a reemitida à mão', function () {
    $user = User::factory()->create();
    $p = raAlvo($user);
    $velha = Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => 'certidao_stj', 'status' => 'Negativa',
        'emitida_em' => '2026-05-27', 'valida_ate' => '2026-11-23',
    ]);
    $a = app(RenovacaoCertidao::class)->ligar($velha);

    raRegistrar($user, $p, raLote($user, 'consultas')->id, validade: '12/04/2027');

    // 12/04/2027 é segunda: 09/04, 08/04, 07/04.
    expect($a->fresh()->proxima_execucao_em->toIso8601String())->toBe('2027-04-07T13:00:00+00:00');
});

it('pausa da renovação vira certidao_renovacao_pausada, também sem e-mail imediato', function () {
    Notification::fake();
    $user = User::factory()->create(['alertas_monitoramento' => true]);
    $p = raAlvo($user);
    $c = Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => 'certidao_stj', 'status' => 'Negativa',
        'emitida_em' => '2026-05-27', 'valida_ate' => '2026-11-23',
    ]);
    $a = app(RenovacaoCertidao::class)->ligar($c);

    app(RenovacaoCertidao::class)->avisarPausa($a, $c, 'Faltou saldo para a renovação.');

    $alerta = Alerta::where('tipo', 'certidao_renovacao_pausada')->sole();
    expect($alerta->severidade)->toBe('alta')
        ->and($alerta->descricao)->toContain('23/11/2026');
    Notification::assertNothingSent();
});

it('CRF "Irregular" também é apontamento: severidade alta', function () {
    Notification::fake();
    $user = User::factory()->create();

    raRegistrar($user, raAlvo($user), raLote($user, TelaOrigemConsulta::RENOVACAO_CERTIDAO)->id, 'Irregular');

    expect(Alerta::where('tipo', 'certidao_renovada')->sole()->severidade)->toBe('alta');
});

it('regular que volta positiva PASSOU a ter apontamento, não "segue"', function () {
    $user = User::factory()->create();
    $p = raAlvo($user);
    raRegistrar($user, $p, raLote($user, 'consultas')->id, 'Negativa', '20/10/2026');

    raRegistrar($user, $p, raLote($user, TelaOrigemConsulta::RENOVACAO_CERTIDAO)->id, 'Positiva');

    $alerta = Alerta::where('tipo', 'certidao_renovada')->sole();
    expect($alerta->titulo)->toContain('passou a ter apontamento')->not->toContain('segue')
        ->and($alerta->detalhes['evento'])->toBe('apontamento_novo');
});

it('o aviso guarda o que aconteceu, para o resumo dizer certo', function (string $antes, string $depois, string $evento) {
    $user = User::factory()->create();
    $p = raAlvo($user);
    raRegistrar($user, $p, raLote($user, 'consultas')->id, $antes, '20/10/2026');

    raRegistrar($user, $p, raLote($user, TelaOrigemConsulta::RENOVACAO_CERTIDAO)->id, $depois);

    expect(Alerta::where('tipo', 'certidao_renovada')->sole()->detalhes['evento'])->toBe($evento);
})->with([
    'renovada' => ['Negativa', 'Negativa', 'renovada'],
    'segue com apontamento' => ['Positiva', 'Positiva', 'apontamento'],
    'regularizada' => ['Positiva', 'Negativa', 'regularizada'],
]);

it('primeira certidão do produto pela renovação é "emitida"', function () {
    $user = User::factory()->create();

    raRegistrar($user, raAlvo($user), raLote($user, TelaOrigemConsulta::RENOVACAO_CERTIDAO)->id);

    expect(Alerta::where('tipo', 'certidao_renovada')->sole()->detalhes['evento'])->toBe('emitida');
});
