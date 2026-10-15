<?php

use App\Actions\Monitoramento\ExecutarRenovacao;
use App\Models\Alerta;
use App\Models\Certidao;
use App\Models\ConsultaLote;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\CertidaoRegistro;
use App\Support\Monitoramento\AgendaRenovacao;
use App\Support\Monitoramento\RenovacaoCertidao;
use App\Support\TelaOrigemConsulta;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/*
 * Certidão COM APONTAMENTO não espera o vencimento: consulta de novo a cada 30 dias até sair sem
 * apontamento, e aí volta sozinha para a renovação pelo vencimento. Quem decide é o RESULTADO
 * (classificador canônico), não a fonte — vale para a CNDT positiva (que tem validade) e para a
 * CND Estadual recusada (que não tem).
 */

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    $this->travelTo(CarbonImmutable::parse('2026-10-14 13:00:00', 'UTC')); // quarta, 10h SP
});

/** Certidão em memória: a agenda só lê tipo, status, emissão e validade. */
function aptMemoria(string $status, string $emitida, ?string $valida, string $tipo = 'certidao_stj'): Certidao
{
    return new Certidao(['tipo' => $tipo, 'status' => $status, 'emitida_em' => $emitida, 'valida_ate' => $valida]);
}

function aptAlvo(User $user): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '11222333000181', 'uf' => 'SP', 'razao_social' => 'ACME LTDA',
    ]);
}

function aptCertidao(User $user, Participante $p, string $status, ?string $valida, string $emitida = '2026-10-14', string $tipo = 'certidao_stj'): Certidao
{
    return Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => $tipo, 'status' => $status,
        'emitida_em' => $emitida, 'valida_ate' => $valida,
    ]);
}

function aptRegistrar(User $user, Participante $p, string $status, string $emissao, string $validade): ?Certidao
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1,
        'creditos_cobrados' => 1, 'origem' => TelaOrigemConsulta::RENOVACAO_CERTIDAO,
    ]);

    return app(CertidaoRegistro::class)->registrar(
        'certidao_stj',
        ['status' => $status, 'emissao_data' => $emissao, 'data_validade' => $validade],
        $user->id, 'participante', $p->id, $p->documento, $lote->id,
    );
}

// ── Agenda ──────────────────────────────────────────────────────────────────────────────────

it('positiva com validade longa: consulta 30 dias depois da emissão, não perto do vencimento', function () {
    // CNDT positiva do lote 947: emitida 14/10/2026, vale até 12/04/2027.
    $c = aptMemoria('Positiva', '2026-10-14', '2027-04-12', 'cndt');

    expect(app(AgendaRenovacao::class)->proximaExecucao($c)->toIso8601String())
        ->toBe('2026-11-13T13:00:00+00:00');
});

it('positiva sem validade (CND Estadual recusada) também acompanha, pulando feriado', function () {
    // 21/10 + 30 = sexta 20/11, Consciência Negra → segunda 23/11.
    $c = aptMemoria('Positiva', '2026-10-21', null, 'cnd_estadual');

    expect(app(AgendaRenovacao::class)->proximaExecucao($c)->toIso8601String())
        ->toBe('2026-11-23T13:00:00+00:00');
});

it('"Irregular" do CRF é apontamento: mesma regra, sem olhar a palavra', function () {
    $c = aptMemoria('Irregular', '2026-10-14', null, 'crf_fgts');

    expect(app(AgendaRenovacao::class)->proximaExecucao($c)->toIso8601String())
        ->toBe('2026-11-13T13:00:00+00:00');
});

it('validade mais curta que o acompanhamento: vale a data do vencimento', function () {
    // Vence 03/11 (02/11 é Finados): 3 úteis daria 28/10, o teto de 25% segura em 29/10 — antes de 13/11.
    $c = aptMemoria('Positiva', '2026-10-14', '2026-11-03');

    expect(app(AgendaRenovacao::class)->proximaExecucao($c)->toIso8601String())
        ->toBe('2026-10-29T13:00:00+00:00');
});

it('positiva com efeitos de negativa é regular: renova pelo vencimento', function () {
    $c = aptMemoria('Positiva com efeitos de Negativa', '2026-10-14', '2027-04-12', 'cndt');

    // 12/04/2027 é segunda: 09/04, 08/04, 07/04.
    expect(app(AgendaRenovacao::class)->proximaExecucao($c)->toIso8601String())
        ->toBe('2027-04-07T13:00:00+00:00');
});

it('intervalo do acompanhamento vem do config, e o ciclo do painel acompanha', function () {
    config()->set('certidoes.renovacao.acompanhamento_dias', 15);
    $c = aptMemoria('Positiva', '2026-10-14', '2027-04-12', 'cndt');

    expect(app(AgendaRenovacao::class)->proximaExecucao($c)->toIso8601String())->toBe('2026-10-29T13:00:00+00:00')
        ->and(app(AgendaRenovacao::class)->cicloDias($c))->toBe(15)
        ->and(app(AgendaRenovacao::class)->cicloDias(aptMemoria('Negativa', '2026-10-14', '2027-04-12')))->toBe(180);
});

// ── Elegibilidade e estado ──────────────────────────────────────────────────────────────────

it('com apontamento e sem validade é elegível; sem apontamento e sem validade, não', function (string $status, ?string $motivo) {
    $user = User::factory()->create();

    expect(app(RenovacaoCertidao::class)->motivoInelegivel(aptCertidao($user, aptAlvo($user), $status, null)))->toBe($motivo);
})->with([
    'positiva' => ['Positiva', null],
    'irregular' => ['Irregular', null],
    'negativa' => ['Negativa', 'sem_validade'],
]);

it('fonte sem veredito continua de fora mesmo com "Positiva"', function () {
    $user = User::factory()->create();

    expect(app(RenovacaoCertidao::class)->motivoInelegivel(aptCertidao($user, aptAlvo($user), 'Positiva', null, tipo: 'sigef_parcelas')))
        ->toBe('sem_veredito');
});

it('estado diz que é acompanhamento e quando consultaria', function () {
    $user = User::factory()->create();
    $r = app(RenovacaoCertidao::class);
    $p = aptAlvo($user);
    $c = aptCertidao($user, $p, 'Positiva', null);

    $estado = $r->estado($c, null);

    expect($estado['elegivel'])->toBeTrue()
        ->and($estado['acompanhamento'])->toBeTrue()
        ->and($estado['prevista'])->toBe('13/11/2026')
        ->and($r->estado(aptCertidao($user, $p, 'Negativa', '2027-04-12', tipo: 'cndt'), null)['acompanhamento'])->toBeFalse();
});

it('o card do resultado recebe o controle da positiva sem validade', function () {
    $user = User::factory()->create();
    $p = aptAlvo($user);
    aptCertidao($user, $p, 'Positiva', null);

    $estados = app(RenovacaoCertidao::class)->estadosDoLote($user->id, [['participante_id' => $p->id]]);

    expect($estados['participante:'.$p->id]['certidao_stj']['elegivel'])->toBeTrue()
        ->and($estados['participante:'.$p->id]['certidao_stj']['acompanhamento'])->toBeTrue();
});

it('o controle fala de acompanhamento, não de renovação', function () {
    $user = User::factory()->create();
    $r = app(RenovacaoCertidao::class);
    $c = aptCertidao($user, aptAlvo($user), 'Positiva', null);

    $desligado = view('autenticado.consulta.partials._renovacao-controle', ['estado' => $r->estado($c, null)])->render();
    $ligado = view('autenticado.consulta.partials._renovacao-controle', ['estado' => $r->estado($c, $r->ligar($c))])->render();

    expect($desligado)->toContain('Acompanhar até regularizar')->toContain('Consultaria em 13/11/2026')
        ->not->toContain('Renovar automaticamente')
        ->and($ligado)->toContain('Acompanhamento ligado')->toContain('13/11/2026');
});

it('prévia do modal explica o intervalo e a troca para o vencimento', function () {
    $user = User::factory()->create();
    $p = app(RenovacaoCertidao::class)->previa(aptCertidao($user, aptAlvo($user), 'Positiva', null));

    expect($p['acompanhamento'])->toBeTrue()
        ->and($p['intervalo_dias'])->toBe(30)
        ->and($p['data_prevista'])->toBe('13/11/2026')
        ->and($p['valida_ate'])->toBeNull();
});

// ── Ligar, registrar e executar ─────────────────────────────────────────────────────────────

it('ligar na positiva agenda 30 dias depois da emissão', function () {
    $user = User::factory()->create();

    $a = app(RenovacaoCertidao::class)->ligar(aptCertidao($user, aptAlvo($user), 'Positiva', '2027-04-12', tipo: 'cndt'));

    expect($a->proxima_execucao_em->toIso8601String())->toBe('2026-11-13T13:00:00+00:00')
        ->and($a->frequencia_dias)->toBe(30);
});

it('regularizou: volta para a renovação pelo vencimento e o resumo diz "regularizada"', function () {
    Notification::fake();
    $user = User::factory()->create();
    $p = aptAlvo($user);
    $a = app(RenovacaoCertidao::class)->ligar(aptCertidao($user, $p, 'Positiva', '2027-04-12'));
    $this->travelTo(CarbonImmutable::parse('2026-11-13 13:05:00', 'UTC'));

    aptRegistrar($user, $p, 'Negativa', '13/11/2026', '11/05/2027');

    // 11/05/2027 é terça: 10/05, 07/05, 06/05.
    $alerta = Alerta::where('tipo', 'certidao_renovada')->sole();
    expect($a->fresh()->proxima_execucao_em->toIso8601String())->toBe('2027-05-06T13:00:00+00:00')
        ->and($alerta->titulo)->toContain('regularizada')
        ->and($alerta->severidade)->toBe('baixa');
});

it('segue com apontamento: consulta de novo em 30 dias e o resumo não diz "renovada"', function () {
    Notification::fake();
    $user = User::factory()->create();
    $p = aptAlvo($user);
    $a = app(RenovacaoCertidao::class)->ligar(aptCertidao($user, $p, 'Positiva', '2027-04-12'));
    $this->travelTo(CarbonImmutable::parse('2026-11-13 13:05:00', 'UTC'));

    aptRegistrar($user, $p, 'Positiva', '13/11/2026', '11/05/2027');

    // 13/11 + 30 = domingo 13/12 → segunda 14/12.
    $alerta = Alerta::where('tipo', 'certidao_renovada')->sole();
    expect($a->fresh()->proxima_execucao_em->toIso8601String())->toBe('2026-12-14T13:00:00+00:00')
        ->and($alerta->titulo)->toContain('segue com apontamento')
        ->and($alerta->titulo)->not->toContain('renovada')
        ->and($alerta->severidade)->toBe('alta');
});

it('executor dispara a positiva sem validade em vez de pausar por falta de certidão', function () {
    Bus::fake();
    Notification::fake();
    $user = User::factory()->create(['credits' => 100]);
    $a = app(RenovacaoCertidao::class)->ligar(aptCertidao($user, aptAlvo($user), 'Positiva', null));
    $this->travelTo(CarbonImmutable::parse('2026-11-13 13:05:00', 'UTC')); // sexta 10:05 SP

    expect(app(ExecutarRenovacao::class)->execute($a->fresh()))->toBe(ExecutarRenovacao::DISPARADA)
        ->and(MonitoramentoConsulta::where('assinatura_id', $a->id)->count())->toBe(1);
});

it('aba Vencimentos lista a positiva sem validade no fim, e não a negativa sem validade', function () {
    config()->set('certidoes.renovacao.habilitada', true);
    $user = User::factory()->create();
    $p = aptAlvo($user);
    aptCertidao($user, $p, 'Positiva', null, tipo: 'certidao_stj');
    aptCertidao($user, $p, 'Negativa', null, tipo: 'certidao_tst');
    aptCertidao($user, $p, 'Negativa', '2026-12-30', tipo: 'cndt');

    $html = actingAs($user)->get('/app/consultas/vencimentos')->assertOk()->getContent();

    expect($html)->toContain('Acompanhar até regularizar')->toContain('sem validade')
        ->and(substr_count($html, 'data-renovacao-linha="'))->toBe(4); // 2 certidões × (cartão + linha)
});
