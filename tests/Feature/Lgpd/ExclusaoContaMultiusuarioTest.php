<?php

use App\Models\AccountMember;
use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
});

/** @return array{0: User, 1: \App\Models\Account} */
function contaLgpd(string $plano = 'essencial'): array
{
    $owner = User::factory()->create(['empresa' => 'Escritório LGPD', 'cnpj' => '11222333000181']);
    $membership = app(AccountService::class)->ensureForOwner($owner);
    AccountSubscription::create([
        'user_id' => $owner->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', $plano)->firstOrFail()->id,
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    return [$owner, $membership->account];
}

function membroDaConta(\App\Models\Account $account): User
{
    $member = User::factory()->create();
    AccountMember::create([
        'account_id' => $account->id,
        'user_id' => $member->id,
        'papel' => AccountMember::PAPEL_OPERADOR,
        'permissoes' => AccountMember::permissoesPadrao(AccountMember::PAPEL_OPERADOR),
        'entrou_em' => now(),
    ]);

    return $member;
}

it('pedido do membro é pessoal: não marca o dono nem toca os dados fiscais da conta', function () {
    [$owner, $account] = contaLgpd();
    $member = membroDaConta($account);

    $this->actingAs($member)->post(route('app.privacidade.exclusao.solicitar'))->assertRedirect();

    expect($member->fresh()->deletion_requested_at)->not->toBeNull()
        ->and($owner->fresh()->deletion_requested_at)->toBeNull();
});

it('anonimizar um membro devolve o assento para a conta', function () {
    [$owner, $account] = contaLgpd();
    $member = membroDaConta($account);
    $member->forceFill(['deletion_requested_at' => now()->subDays(40)])->save();

    expect(app(AccountService::class)->seatsUsed($account))->toBe(2);

    $this->artisan('lgpd:processar-exclusoes --force')->assertExitCode(0);

    expect($member->fresh()->anonimizado_em)->not->toBeNull()
        ->and(AccountMember::where('user_id', $member->id)->exists())->toBeFalse()
        ->and(app(AccountService::class)->seatsUsed($account))->toBe(1);
});

it('não anonimiza dono cuja conta ainda tem gente dentro', function () {
    [$owner, $account] = contaLgpd();
    membroDaConta($account);
    $owner->forceFill(['deletion_requested_at' => now()->subDays(40)])->save();

    $this->artisan('lgpd:processar-exclusoes --force')->assertExitCode(0);

    // Anonimizar aqui deixaria a conta órfã: membros continuam logando, a assinatura
    // continua cobrando e ninguém alcança cobrança (rota exclusiva do dono).
    expect($owner->fresh()->anonimizado_em)->toBeNull()
        ->and($owner->fresh()->email)->toBe($owner->email);
});

it('dono sozinho continua sendo anonimizado normalmente', function () {
    [$owner] = contaLgpd();
    $owner->forceFill(['deletion_requested_at' => now()->subDays(40)])->save();

    $this->artisan('lgpd:processar-exclusoes --force')->assertExitCode(0);

    expect($owner->fresh()->anonimizado_em)->not->toBeNull();
});

it('anonimizar o dono revoga os convites pendentes da conta', function () {
    [$owner, $account] = contaLgpd();
    $convite = \App\Models\AccountInvitation::create([
        'account_id' => $account->id,
        'email' => 'convidado-tardio@acme.test',
        'papel' => 'operador',
        'permissoes' => AccountMember::permissoesPadrao('operador'),
        'token_hash' => hash('sha256', 'token-tardio'),
        'convidado_por' => $owner->id,
        'expira_em' => now()->addDays(5),
    ]);
    $owner->forceFill(['deletion_requested_at' => now()->subDays(40)])->save();

    $this->artisan('lgpd:processar-exclusoes --force')->assertExitCode(0);

    // Sem isto, aceitar o link antigo criaria membership numa conta sem dono vivo.
    expect($convite->fresh()->revogado_em)->not->toBeNull();

    $this->post(route('equipe.convite.confirmar', ['token' => 'token-tardio']), [
        'name' => 'Tardio', 'sobrenome' => 'Convidado', 'telefone' => '(11) 97777-6666',
        'password' => 'Fd-Equipe-2026#7x', 'password_confirmation' => 'Fd-Equipe-2026#7x',
        'terms_aceitos' => 1,
    ])->assertSessionHasErrors('email');
});

it('o dry-run mostra quem seria pulado, não só a lista de pedidos', function () {
    [$owner, $account] = contaLgpd();
    membroDaConta($account);
    $owner->forceFill(['deletion_requested_at' => now()->subDays(40)])->save();

    // O scheduler roda em dry-run: sem a situação, o operador assume que todos vão sair.
    $this->artisan('lgpd:processar-exclusoes')
        ->expectsOutputToContain('transfira a posse')
        ->assertExitCode(0);
});

it('membro anonimizado não vira dono de uma conta nova ao usar a sessão que ficou aberta', function () {
    [, $account] = contaLgpd();
    $member = membroDaConta($account);
    $member->forceFill(['deletion_requested_at' => now()->subDays(40)])->save();

    $this->artisan('lgpd:processar-exclusoes --force')->assertExitCode(0);

    // Rehash de senha não derruba cookie. Sem trava, o ResolveAccountContext cairia no
    // ensureForOwner e criaria uma conta NOVA com o excluído como DONO — mais privilégio
    // do que ele tinha antes de pedir exclusão.
    $this->actingAs($member->fresh())->get('/app/dashboard')->assertRedirect(route('login'));

    expect(\App\Models\Account::where('owner_user_id', $member->id)->exists())->toBeFalse()
        ->and(AccountMember::where('user_id', $member->id)->exists())->toBeFalse();
});

it('anonimizar apaga as sessões persistidas do titular', function () {
    [, $account] = contaLgpd();
    $member = membroDaConta($account);
    $member->forceFill(['deletion_requested_at' => now()->subDays(40)])->save();

    \Illuminate\Support\Facades\DB::table('sessions')->insert([
        'id' => 'sessao-viva-do-excluido',
        'user_id' => $member->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'teste',
        'payload' => base64_encode('x'),
        'last_activity' => now()->timestamp,
    ]);

    $this->artisan('lgpd:processar-exclusoes --force')->assertExitCode(0);

    expect(\Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $member->id)->count())->toBe(0);
});

it('accounts:instalar não provisiona conta para titular já anonimizado', function () {
    $excluido = User::factory()->create(['anonimizado_em' => now()->subMonth()]);
    $normal = User::factory()->create();

    $this->artisan('accounts:instalar')->assertExitCode(0);

    // Provisionar aqui criaria uma conta NOVA com o excluído como DONO — a mesma
    // ressurreição que o ResolveAccountContext barra, pela porta do provisionamento
    // em massa. Aconteceu de verdade em produção antes desta trava.
    expect(AccountMember::where('user_id', $excluido->id)->exists())->toBeFalse()
        ->and(\App\Models\Account::where('owner_user_id', $excluido->id)->exists())->toBeFalse()
        ->and(AccountMember::where('user_id', $normal->id)->exists())->toBeTrue();
});

it('a tela de privacidade diz ao membro que a conta e os dados fiscais não são apagados', function () {
    [$owner, $account] = contaLgpd();
    $member = membroDaConta($account);

    $this->actingAs($member)->get(route('app.privacidade.index'))
        ->assertOk()
        ->assertSee('encerra o seu acesso')
        ->assertSee($account->nome);
});

it('avisa o dono de quantas pessoas perdem acesso', function () {
    [$owner, $account] = contaLgpd();
    membroDaConta($account);

    $this->actingAs($owner)->get(route('app.privacidade.index'))
        ->assertOk()
        ->assertSee('1 pessoa');
});
