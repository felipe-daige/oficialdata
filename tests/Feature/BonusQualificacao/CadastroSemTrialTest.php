<?php

use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\BoasVindasNotification;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(fn () => \Illuminate\Support\Facades\Queue::fake());

function payloadCadastroBonus(): array
{
    return [
        'nome' => 'Joana', 'sobrenome' => 'Prado', 'email' => 'joana@escritorio.com.br',
        'telefone' => '67991234567', 'senha' => 'Xk9382mZqp01', 'senha_confirmation' => 'Xk9382mZqp01',
        'perfil_conta' => 'empresa', 'empresa' => 'Prado Servicos Ltda', 'documento' => '11222333000181',
        'volume_consultas_mes' => 'ate-10', 'objetivo_inicial' => 'regularidade-propria', 'terms_aceitos' => '1',
    ];
}

it('retoma a indicação da Ficha depois de criar conta sem ativar o teste nem carregar dados do link', function () {
    $this->seed(SubscriptionPlanSeeder::class);
    $convite = '/app/ganhe-saldo?utm_source=fichadoimovel&utm_medium=indicacao&utm_campaign=escritorio&utm_content=empresa';
    $this->get($convite)->assertRedirect('/login');
    $this->get('/login')->assertOk()->assertSee('Continue na OficialData')->assertSee('3 dias do plano Escritório')
        ->assertSee('sujeitos à aprovação')->assertSee('Sua conta da Ficha do Imóvel continua separada.');
    $this->get('/cadastro')->assertOk();
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->postJson('/cadastro', payloadCadastroBonus())
        ->assertOk()->assertJsonPath('redirect', route('app.saldo.bonus'))->assertSessionMissing('url.intended');

    $conta = auth()->user()->fresh();
    expect($conta->credits)->toBe(0.0)
        ->and($conta->trial_used)->toBeFalse()
        ->and(SaldoTransacao::where('user_id', $conta->id)->exists())->toBeFalse();
});

it('cadastro nasce Gratuito, com R$ 0 e sem trial', function () {
    $this->seed(SubscriptionPlanSeeder::class);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->postJson('/cadastro', payloadCadastroBonus())
        ->assertOk()
        ->assertJsonPath('success', true);

    $u = User::where('email', 'joana@escritorio.com.br')->firstOrFail();
    expect($u->credits)->toBe(0.0)
        ->and($u->trial_used)->toBeFalse()
        ->and(SaldoTransacao::where('user_id', $u->id)->count())->toBe(0)
        ->and(app(EntitlementService::class)->planFor($u)->codigo)->toBe('free');
});

it('confirmar o e-mail não concede saldo', function () {
    $u = User::factory()->create(['credits' => 0, 'email_verified_at' => null, 'trial_used' => false]);

    $this->actingAs($u)->get(URL::signedRoute('verification.verify', [
        'id' => $u->id, 'hash' => sha1($u->getEmailForVerification()),
    ]))->assertRedirect();

    expect($u->fresh()->credits)->toBe(0.0)
        ->and($u->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and($u->fresh()->trial_used)->toBeFalse();
});

it('confirmar a troca de e-mail não concede saldo', function () {
    $u = User::factory()->create(['credits' => 0, 'email_verified_at' => null, 'trial_used' => false,
        'pending_email' => 'joana@prado.adv.br']);

    $this->get(URL::signedRoute('perfil.email.confirmar', [
        'user' => $u->id, 'hash' => sha1('joana@prado.adv.br'),
    ]))->assertRedirect();

    expect($u->fresh()->email)->toBe('joana@prado.adv.br')
        ->and($u->fresh()->credits)->toBe(0.0)
        ->and($u->fresh()->trial_used)->toBeFalse();
});

it('o boas-vindas convida para solicitar trial sem prometer saldo', function () {
    $u = User::factory()->create(['name' => 'Joana']);

    $html = (new BoasVindasNotification(40.0))->toMail($u)->render()->toHtml();

    expect($html)->toContain('3 dias')->toContain('aprovação')->toContain('/app/ganhe-saldo')
        ->not->toContain('Corporativo');
});
