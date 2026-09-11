<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

/** Trial Corporativo e saldo entram no cadastro; confirmar e-mail não renova o benefício. */
function payloadTrial(array $overrides = []): array
{
    return array_merge([
        'nome' => 'Joana',
        'sobrenome' => 'Prado',
        'email' => 'joana@escritorio.com.br',
        'telefone' => '67999844366',
        'senha' => 'Xk9382mZqp01',
        'senha_confirmation' => 'Xk9382mZqp01',
        'perfil_conta' => 'empresa',
        'empresa' => 'Prado Servicos Ltda',
        'documento' => '11222333000181',
        'volume_consultas_mes' => 'ate-10',
        'objetivo_inicial' => 'regularidade-propria',
        'terms_aceitos' => '1',
    ], $overrides);
}

function postTrial(array $payload)
{
    return test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/cadastro', $payload);
}

function linkVerificacao(User $user): string
{
    return URL::signedRoute('verification.verify', [
        'id' => $user->id,
        'hash' => sha1($user->getEmailForVerification()),
    ]);
}

// ------------------------------------------------------- documento com DV quebrado

it('recusa o cadastro com CNPJ de dígito verificador quebrado', function () {
    $response = postTrial(payloadTrial(['documento' => '27845163000104']));

    $response->assertStatus(422);
    expect($response->json('errors'))->toHaveKey('documento');
    expect(User::count())->toBe(0);
});

it('recusa a etapa empresa com CNPJ de dígito verificador quebrado', function () {
    $response = $this->postJson('/cadastro/validar-etapa', [
        'etapa' => 'empresa',
        'empresa' => 'Prado Servicos Ltda',
        'documento' => '27845163000104',
        'volume_consultas_mes' => 'ate-10',
    ]);

    $response->assertStatus(422);
    expect($response->json('errors'))->toHaveKey('documento');
});

// ------------------------------------------------------- trial retido

it('cria a conta com saldo e trial Corporativo antes da confirmação', function () {
    postTrial(payloadTrial())->assertOk();

    $user = User::where('email', 'joana@escritorio.com.br')->firstOrFail();

    expect((float) $user->credits)->toBe((float) config('trial.saldo_reais'))
        ->and($user->trial_used)->toBeTrue()
        ->and($user->email_verified_at)->toBeNull();
});

it('preserva o saldo do cadastro quando o e-mail é confirmado', function () {
    postTrial(payloadTrial())->assertOk();
    $user = User::where('email', 'joana@escritorio.com.br')->firstOrFail();

    expect((float) $user->credits)->toBe((float) config('trial.saldo_reais'));

    $this->get(linkVerificacao($user))->assertRedirect();

    $user->refresh();
    expect((float) $user->credits)->toBe((float) config('trial.saldo_reais'))
        ->and($user->trial_used)->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull();
});

it('conta a validade do cadastro e não reinicia na confirmação', function () {
    postTrial(payloadTrial())->assertOk();
    $user = User::where('email', 'joana@escritorio.com.br')->firstOrFail();

    $this->travel(10)->days();
    $this->get(linkVerificacao($user))->assertRedirect();

    $user->refresh();
    // Confirmar dez dias depois preserva o vencimento original.
    expect($user->trial_expires_at->isSameDay(now()->addDays((int) config('trial.validade_dias') - 10)))
        ->toBeTrue();
});

it('não credita o trial duas vezes quando o link é aberto de novo', function () {
    postTrial(payloadTrial())->assertOk();
    $user = User::where('email', 'joana@escritorio.com.br')->firstOrFail();
    $link = linkVerificacao($user);

    $this->get($link)->assertRedirect();
    $this->get($link)->assertRedirect();

    $user->refresh();
    expect((float) $user->credits)->toBe((float) config('trial.saldo_reais'))
        ->and((float) $user->trial_credits_granted)->toBe((float) config('trial.saldo_reais'));
});

it('libera o trial também quando o e-mail é provado pela troca de endereço', function () {
    // Cadastrou com um e-mail que nunca confirmou, depois trocou pelo real e confirmou lá.
    // `confirmarTroca` é o SEGUNDO caminho que carimba `email_verified_at` — se a liberação
    // morasse só em `verificar()`, esta conta ficaria com o e-mail provado e sem o trial.
    postTrial(payloadTrial())->assertOk();
    $user = User::where('email', 'joana@escritorio.com.br')->firstOrFail();

    $user->pending_email = 'joana@prado.adv.br';
    $user->save();

    $this->get(URL::signedRoute('perfil.email.confirmar', [
        'user' => $user->id,
        'hash' => sha1($user->pending_email),
    ]))->assertRedirect();

    $user->refresh();
    expect($user->email)->toBe('joana@prado.adv.br')
        ->and((float) $user->credits)->toBe((float) config('trial.saldo_reais'))
        ->and($user->trial_used)->toBeTrue();
});

// ------------------------------------------- contas anteriores à mudança (2026-09-08)

it('preserva saldo, vencimento e acesso de quem já estava no trial sem ter confirmado', function () {
    // Eram 14 contas em produção quando a regra mudou (#552 a #573), todas com trial em curso.
    // Elas receberam o saldo na porta pela regra ANTIGA e estão usando o teste agora — nada aqui
    // pode tirar saldo, encurtar prazo ou fechar porta por causa de uma regra que nasceu depois.
    $user = User::factory()->create([
        'email_verified_at' => null,
        'trial_used' => true,
        'credits' => 16.00,
        'trial_credits_granted' => 20.00,
        'trial_credits_remaining' => 16.00,
        'trial_expires_at' => now()->addDays(25),
    ]);
    $vencimentoOriginal = $user->trial_expires_at;

    // Continua entrando no app: a verificação é SOFT, não existe middleware `verified`.
    $this->actingAs($user)->get('/app/dashboard')->assertOk();

    // E se um dia confirmar o e-mail, não ganha de novo nem tem o prazo mexido.
    $this->get(linkVerificacao($user))->assertRedirect();

    $user->refresh();
    expect((float) $user->credits)->toBe(16.00)
        ->and((float) $user->trial_credits_remaining)->toBe(16.00)
        ->and($user->trial_expires_at->equalTo($vencimentoOriginal))->toBeTrue();

    $this->actingAs($user)->get('/app/dashboard')->assertOk();
});
