<?php

use App\Models\TrialQualificacao;
use App\Models\User;
use App\Notifications\BonusAtendimentoLiberadoNotification;
use App\Services\Comercial\BonusQualificacaoRecusado;
use App\Services\Comercial\BonusQualificacaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

function respostasBonusValidas(): array
{
    return [
        'ferramenta_atual' => 'jusbrasil', 'gasto_mensal' => '100_500',
        'tamanho_operacao' => '11_50', 'usuarios' => '2_5',
        'consultas_prioritarias' => ['certidoes', 'processos'],
        'decisor' => 'eu', 'prazo_decisao' => 'este_mes', 'como_conheceu' => 'google',
        'site_ou_instagram' => '@escritorio', 'resolver_agora' => 'Tirar certidões de 30 clientes.',
        'disponibilidade' => ['seg_manha', 'qua_tarde'],
    ];
}

beforeEach(function () {
    $this->svc = app(BonusQualificacaoService::class);
    $this->dono = User::factory()->create(['credits' => 0, 'email_verified_at' => now()]);
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('envio concede o valor do formulário e registra respondido', function () {
    $q = $this->svc->enviar($this->dono, respostasBonusValidas());

    expect($q->status)->toBe(TrialQualificacao::RESPONDIDO)
        ->and($q->valor_formulario)->toBe(10.0)
        ->and($this->dono->fresh()->credits)->toBe(10.0)
        ->and($this->svc->elegivel($this->dono->fresh()))->toBeFalse();
});

it('segundo envio é recusado com 409 e não soma saldo', function () {
    $this->svc->enviar($this->dono, respostasBonusValidas());

    try {
        $this->svc->enviar($this->dono->fresh(), respostasBonusValidas());
        $this->fail('deveria recusar');
    } catch (BonusQualificacaoRecusado $e) {
        expect($e->status)->toBe(409);
    }

    expect($this->dono->fresh()->credits)->toBe(10.0);
});

it('quem já teve trial não é elegível', function () {
    $this->dono->forceFill(['trial_used' => true])->save();

    expect($this->svc->elegivel($this->dono->fresh()))->toBeFalse();
    $this->svc->enviar($this->dono->fresh(), respostasBonusValidas());
})->throws(BonusQualificacaoRecusado::class);

it('exige e-mail confirmado', function () {
    $this->dono->forceFill(['email_verified_at' => null])->save();

    try {
        $this->svc->enviar($this->dono->fresh(), respostasBonusValidas());
        $this->fail('deveria recusar');
    } catch (BonusQualificacaoRecusado $e) {
        expect($e->status)->toBe(422);
    }
    expect($this->dono->fresh()->credits)->toBe(0.0);
});

it('triagem só sai de respondido, e alterna entre reunião e whatsapp', function () {
    $q = $this->svc->enviar($this->dono, respostasBonusValidas());

    $q = $this->svc->triar($q, $this->admin, TrialQualificacao::REUNIAO, 'Seg 10h', now()->addDay());
    $q = $this->svc->triar($q, $this->admin, TrialQualificacao::WHATSAPP);

    expect($q->status)->toBe(TrialQualificacao::WHATSAPP)
        ->and($q->triado_por)->toBe($this->admin->id);

    $this->svc->triar($q, $this->admin, TrialQualificacao::CONCLUIDO);
})->throws(BonusQualificacaoRecusado::class);

it('concluir libera o valor informado uma vez só e avisa o cliente', function () {
    Notification::fake();
    $q = $this->svc->enviar($this->dono, respostasBonusValidas());
    $q = $this->svc->triar($q, $this->admin, TrialQualificacao::REUNIAO, null, now()->addDay());

    $liberado = $this->svc->concluir($q, $this->admin, 25);

    expect($liberado)->toBe(25.0)
        ->and($this->dono->fresh()->credits)->toBe(35.0)
        ->and($q->fresh()->status)->toBe(TrialQualificacao::CONCLUIDO);
    Notification::assertSentTo($this->dono, BonusAtendimentoLiberadoNotification::class);

    $this->svc->concluir($q->fresh(), $this->admin, 25);
})->throws(BonusQualificacaoRecusado::class);

it('recusa valor acima do teto ou negativo sem mexer em nada', function (float $valor) {
    $q = $this->svc->enviar($this->dono, respostasBonusValidas());
    $q = $this->svc->triar($q, $this->admin, TrialQualificacao::WHATSAPP);

    try {
        $this->svc->concluir($q, $this->admin, $valor);
        $this->fail('deveria recusar');
    } catch (BonusQualificacaoRecusado $e) {
        expect($e->status)->toBe(422);
    }
    expect($this->dono->fresh()->credits)->toBe(10.0)
        ->and($q->fresh()->status)->toBe(TrialQualificacao::WHATSAPP);
})->with([30.01, -1.0]);

it('negado não pode ser concluído', function () {
    $q = $this->svc->enviar($this->dono, respostasBonusValidas());
    $q = $this->svc->triar($q, $this->admin, TrialQualificacao::NEGADO);

    $this->svc->concluir($q, $this->admin, 40);
})->throws(BonusQualificacaoRecusado::class);

it('concluir com zero encerra sem lançamento de saldo', function () {
    Notification::fake();
    $q = $this->svc->enviar($this->dono, respostasBonusValidas());
    $q = $this->svc->triar($q, $this->admin, TrialQualificacao::WHATSAPP);

    expect($this->svc->concluir($q, $this->admin, 0))->toBe(0.0)
        ->and($q->fresh()->status)->toBe(TrialQualificacao::CONCLUIDO)
        ->and($this->dono->fresh()->credits)->toBe(10.0);
    Notification::assertNothingSent();
});
