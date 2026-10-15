<?php

use App\Models\Certidao;
use App\Models\ConsultaLote;
use App\Models\MonitoramentoAssinatura;
use App\Models\Participante;
use App\Models\User;
use App\Support\Monitoramento\RenovacaoCertidao;
use App\Support\TelaOrigemConsulta;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    $this->travelTo(CarbonImmutable::parse('2026-10-14 13:00:00', 'UTC'));
});

function rcAlvo(User $user, string $doc = '11222333000181'): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => $doc, 'uf' => 'SP', 'razao_social' => 'ACME LTDA',
    ]);
}

function rcCertidao(User $user, Participante $p, string $tipo = 'certidao_stj', ?string $valida = '2026-11-23', string $status = 'Negativa'): Certidao
{
    return Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => $tipo, 'status' => $status,
        'emitida_em' => '2026-05-27', 'valida_ate' => $valida, 'validade_origem' => 'resposta',
    ]);
}

it('elegível: certidão com validade de fonte monitorável', function () {
    $user = User::factory()->create();

    expect(app(RenovacaoCertidao::class)->motivoInelegivel(rcCertidao($user, rcAlvo($user))))->toBeNull();
});

it('inelegível: sem validade, alvo próprio, sem veredito', function (string $tipo, ?string $valida, string $motivo) {
    $user = User::factory()->create();

    expect(app(RenovacaoCertidao::class)->motivoInelegivel(rcCertidao($user, rcAlvo($user), $tipo, $valida)))->toBe($motivo);
})->with([
    'sem validade' => ['certidao_stj', null, 'sem_validade'],
    'inteiro teor' => ['registradores_certidao', '2026-11-23', 'alvo_proprio'],
    'parcela SIGEF' => ['sigef_parcelas', '2026-11-23', 'sem_veredito'],
]);

it('inelegível: fonte fora do ar', function () {
    config()->set('consultas.infosimples_ativo', false);
    $user = User::factory()->create();

    expect(app(RenovacaoCertidao::class)->motivoInelegivel(rcCertidao($user, rcAlvo($user))))->toBe('indisponivel');
});

it('positiva também é elegível', function () {
    $user = User::factory()->create();

    expect(app(RenovacaoCertidao::class)->motivoInelegivel(rcCertidao($user, rcAlvo($user), status: 'Positiva')))->toBeNull();
});

it('ligar cria assinatura de vencimento agendada, sem cobrar', function () {
    $user = User::factory()->create(['credits' => 10]);
    $c = rcCertidao($user, rcAlvo($user));

    $a = app(RenovacaoCertidao::class)->ligar($c);

    expect($a->modo)->toBe('vencimento')
        ->and($a->fontes)->toBe(['certidao_stj'])
        ->and($a->status)->toBe('ativo')
        ->and($a->frequencia_dias)->toBe(180)
        ->and($a->proxima_execucao_em->toIso8601String())->toBe('2026-11-17T13:00:00+00:00')
        ->and((float) $user->fresh()->credits)->toBe(10.0);
});

it('ligar duas vezes não duplica, e religa a pausada', function () {
    $user = User::factory()->create();
    $c = rcCertidao($user, rcAlvo($user));
    $svc = app(RenovacaoCertidao::class);

    $a = $svc->ligar($c);
    $a->pausar('saldo');
    $b = $svc->ligar($c);

    expect($b->id)->toBe($a->id)
        ->and($b->status)->toBe('ativo')
        ->and(MonitoramentoAssinatura::where('modo', 'vencimento')->count())->toBe(1);
});

it('ligar inelegível lança com o texto do motivo', function () {
    $user = User::factory()->create();

    app(RenovacaoCertidao::class)->ligar(rcCertidao($user, rcAlvo($user), valida: null));
})->throws(DomainException::class, 'validade');

it('desligar cancela', function () {
    $user = User::factory()->create();
    $svc = app(RenovacaoCertidao::class);
    $a = $svc->ligar(rcCertidao($user, rcAlvo($user)));

    $svc->desligar($a);

    expect($a->fresh()->status)->toBe('cancelado');
});

it('certidaoDa acha a certidão do alvo e da fonte da assinatura', function () {
    $user = User::factory()->create();
    $p = rcAlvo($user);
    $c = rcCertidao($user, $p);
    rcCertidao($user, $p, 'cndt');
    $a = app(RenovacaoCertidao::class)->ligar($c);

    expect(app(RenovacaoCertidao::class)->certidaoDa($a)->id)->toBe($c->id);
});

it('estados do lote: por alvo e tipo, com a próxima data em SP', function () {
    $user = User::factory()->create();
    $p = rcAlvo($user);
    $ligada = rcCertidao($user, $p);
    rcCertidao($user, $p, 'registradores_certidao');
    app(RenovacaoCertidao::class)->ligar($ligada);

    $estados = app(RenovacaoCertidao::class)->estadosDoLote($user->id, [['participante_id' => $p->id, 'cliente_id' => null]]);

    expect($estados["participante:{$p->id}"]['certidao_stj'])->toMatchArray(['elegivel' => true, 'ativa' => true, 'proxima' => '17/11/2026'])
        ->and($estados["participante:{$p->id}"]['registradores_certidao']['elegivel'])->toBeFalse();
});

it('estados do lote não vazam certidão de outra conta', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();
    $p = rcAlvo($outro);
    rcCertidao($outro, $p);

    expect(app(RenovacaoCertidao::class)->estadosDoLote($user->id, [['participante_id' => $p->id]]))->toBe([]);
});

it('lote de renovação é reconhecido pela origem', function () {
    $user = User::factory()->create();
    $renov = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'origem' => TelaOrigemConsulta::RENOVACAO_CERTIDAO]);
    $normal = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'origem' => TelaOrigemConsulta::MONITORAMENTO_AUTO]);

    expect(RenovacaoCertidao::loteEhRenovacao($renov->id))->toBeTrue()
        ->and(RenovacaoCertidao::loteEhRenovacao($normal->id))->toBeFalse()
        ->and(RenovacaoCertidao::loteEhRenovacao(null))->toBeFalse();
});

it('certidão emitida pelo caminho direto é elegível e a assinatura guarda a chave vendida', function () {
    $user = User::factory()->create();
    $c = rcCertidao($user, rcAlvo($user), 'certidao_stj_direta');

    expect(app(RenovacaoCertidao::class)->motivoInelegivel($c))->toBeNull()
        ->and(app(RenovacaoCertidao::class)->ligar($c)->fontes)->toBe(['certidao_stj']);
});

it('certidaoDa enxerga as duas chaves do produto e fica com a validade maior', function () {
    $user = User::factory()->create();
    $p = rcAlvo($user);
    $revenda = rcCertidao($user, $p, 'certidao_stj', '2026-11-23');
    $a = app(RenovacaoCertidao::class)->ligar($revenda);
    $direta = rcCertidao($user, $p, 'certidao_stj_direta', '2027-04-12');

    expect(app(RenovacaoCertidao::class)->certidaoDa($a)->id)->toBe($direta->id)
        ->and(app(RenovacaoCertidao::class)->assinaturaDe($direta)?->id)->toBe($a->id);
});

it('estados do lote respondem pela chave vendida e pela que rodou', function () {
    $user = User::factory()->create();
    $p = rcAlvo($user);
    app(RenovacaoCertidao::class)->ligar(rcCertidao($user, $p, 'certidao_stj_direta'));

    $estados = app(RenovacaoCertidao::class)->estadosDoLote($user->id, [['participante_id' => $p->id]]);

    expect($estados["participante:{$p->id}"]['certidao_stj']['ativa'])->toBeTrue()
        ->and($estados["participante:{$p->id}"]['certidao_stj_direta']['ativa'])->toBeTrue();
});

it('estado traz a data prevista da renovação e o motivo da pausa', function () {
    $user = User::factory()->create();
    $svc = app(RenovacaoCertidao::class);
    $c = rcCertidao($user, rcAlvo($user));

    expect($svc->estado($c, null)['prevista'])->toBe('17/11/2026');

    $a = $svc->ligar($c);
    $a->pausar('saldo');

    expect($svc->estado($c, $a->fresh()))->toMatchArray(['pausada' => true, 'pausa_motivo' => 'faltou saldo']);
});

