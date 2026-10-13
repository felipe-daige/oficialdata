<?php

use App\Models\TrialQualificacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => \Illuminate\Support\Facades\Queue::fake());

it('guarda uma qualificação por conta', function () {
    $dono = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($dono)->account;

    $q = TrialQualificacao::create([
        'account_id' => $conta->id, 'user_id' => $dono->id,
        'respostas' => ['decisor' => 'eu'], 'status' => TrialQualificacao::RESPONDIDO,
        'valor_formulario' => 10,
    ]);

    expect($q->fresh()->respostas)->toBe(['decisor' => 'eu'])
        ->and($q->fresh()->valor_formulario)->toBe(10.0);

    TrialQualificacao::create([
        'account_id' => $conta->id, 'user_id' => $dono->id,
        'respostas' => [], 'status' => TrialQualificacao::RESPONDIDO, 'valor_formulario' => 10,
    ]);
})->throws(UniqueConstraintViolationException::class);

it('expõe a validade do bônus no usuário', function () {
    $u = User::factory()->create();
    $u->forceFill(['bonus_expira_em' => now()->addDays(30)])->save();

    expect($u->fresh()->bonus_expira_em)->toBeInstanceOf(\Carbon\CarbonInterface::class);
});

it('lê valores do config, não do código', function () {
    expect(config('bonus_qualificacao.valor_formulario'))->toBe(0.0)
        ->and(config('bonus_qualificacao.teto_atendimento'))->toBe(0.0)
        ->and(config('bonus_qualificacao.validade_dias'))->toBe(30)
        ->and(config('bonus_qualificacao.perguntas.decisor.opcoes'))->toHaveKey('eu');
});
