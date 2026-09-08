<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

/**
 * O trial de signup deixa de ser prêmio de porta (2026-09-08).
 *
 * Medido antes da mudança: 15 dos 32 usuários nunca confirmaram o e-mail e 14 deles já estavam
 * com os R$ 20 creditados. O saldo é a única coisa que um e-mail descartável vem buscar, então
 * o gate é o CRÉDITO, não a porta — quem não confirma navega, mas não gasta o nosso dinheiro.
 * Consequência desejada: os 60 dias passam a contar da CONFIRMAÇÃO, não do cadastro.
 */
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

it('cria a conta sem creditar o trial enquanto o e-mail não for confirmado', function () {
    postTrial(payloadTrial())->assertOk();

    $user = User::where('email', 'joana@escritorio.com.br')->firstOrFail();

    expect((float) $user->credits)->toBe(0.0)
        ->and($user->trial_used)->toBeFalse()
        ->and($user->email_verified_at)->toBeNull();
});

it('credita o trial quando o e-mail é confirmado', function () {
    postTrial(payloadTrial())->assertOk();
    $user = User::where('email', 'joana@escritorio.com.br')->firstOrFail();

    // O crédito é consequência da confirmação: sem esta asserção o teste passaria mesmo
    // com o saldo entregue na porta, que é justamente o que esta mudança tira.
    expect((float) $user->credits)->toBe(0.0);

    $this->get(linkVerificacao($user))->assertRedirect();

    $user->refresh();
    expect((float) $user->credits)->toBe((float) config('trial.saldo_reais'))
        ->and($user->trial_used)->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull();
});

it('conta os dias de validade a partir da confirmação, não do cadastro', function () {
    postTrial(payloadTrial())->assertOk();
    $user = User::where('email', 'joana@escritorio.com.br')->firstOrFail();

    $this->travel(10)->days();
    $this->get(linkVerificacao($user))->assertRedirect();

    $user->refresh();
    // Comparação por DIA, não por diferença: `diffInDays` trunca os microssegundos entre o
    // `now()` do crédito e o do teste e devolveria 29 para uma validade de 30 dias corretíssima.
    // Se o crédito tivesse saído no cadastro, o vencimento cairia 10 dias antes — e isto pega.
    expect($user->trial_expires_at->isSameDay(now()->addDays((int) config('trial.validade_dias'))))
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
