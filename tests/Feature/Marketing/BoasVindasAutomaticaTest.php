<?php

// Boas-vindas automática no cadastro, na voz da Clara (18/11/2026). Substitui o disparo manual em
// lote do painel de marketing; os freios do job (janela 08–20h SP, teto diário) seguem valendo.
use App\Jobs\EnviarBoasVindasLeadJob;
use App\Models\AccountInvitation;
use App\Models\AccountMember;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

function bvCadastro(array $extra = [])
{
    return test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/cadastro', array_merge([
        'nome' => 'Joana', 'sobrenome' => 'Prado', 'email' => 'joana@escritorio.com.br',
        'telefone' => '67991234567', 'senha' => 'Xk9382mZqp01', 'senha_confirmation' => 'Xk9382mZqp01',
        'perfil_conta' => 'empresa', 'empresa' => 'Prado Servicos Ltda', 'documento' => '11222333000181',
        'objetivo_inicial' => 'regularidade-propria', 'terms_aceitos' => '1',
    ], $extra));
}

it('cadastro enfileira boas-vindas com texto da clara', function () {
    Queue::fake();

    bvCadastro()->assertOk();

    $user = User::where('email', 'joana@escritorio.com.br')->sole();
    Queue::assertPushed(EnviarBoasVindasLeadJob::class, function (EnviarBoasVindasLeadJob $job) use ($user) {
        return $job->leadId === $user->id
            && $job->atorId === (int) config('marketing.boas_vindas.ator_id')
            && str_contains($job->texto, 'Olá, Joana!')
            && str_contains($job->texto, 'Sou a Clara')
            && str_contains($job->texto, 'uma pessoa vai continuar a conversa')
            && ! str_contains($job->texto, '—') && ! str_contains($job->texto, '{');
    });
});

it('convite nao enfileira boas-vindas', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    Queue::fake();
    $owner = User::factory()->create(['empresa' => 'Conta Teste', 'cnpj' => '11222333000181']);
    $account = app(AccountService::class)->ensureForOwner($owner)->account;
    \App\Models\AccountSubscription::create(['user_id' => $owner->id, 'status' => 'ativa', 'ciclo' => 'mensal',
        'subscription_plan_id' => \App\Models\SubscriptionPlan::where('codigo', 'profissional')->firstOrFail()->id]);
    AccountInvitation::create([
        'account_id' => $account->id, 'email' => 'membro@acme.test', 'papel' => 'operador',
        'permissoes' => AccountMember::permissoesPadrao('operador'),
        'token_hash' => hash('sha256', 'tok-bv'), 'convidado_por' => $owner->id, 'expira_em' => now()->addDay(),
    ]);

    $this->post(route('equipe.convite.confirmar', ['token' => 'tok-bv']), [
        'name' => 'Novo', 'sobrenome' => 'Membro', 'telefone' => '(11) 99999-9999',
        'password' => 'Fd-Equipe-2026#7x', 'password_confirmation' => 'Fd-Equipe-2026#7x', 'terms_aceitos' => 1,
    ])->assertRedirect('/app/dashboard');

    Queue::assertNotPushed(EnviarBoasVindasLeadJob::class);
});

it('falha ao enfileirar nao derruba o cadastro', function () {
    $this->mock(\App\Services\Marketing\MensagensMarketing::class)
        ->shouldReceive('padrao')->andThrow(new RuntimeException('fila fora'));

    bvCadastro(['email' => 'outra@escritorio.com.br'])->assertOk()->assertJson(['success' => true]);

    expect(User::where('email', 'outra@escritorio.com.br')->exists())->toBeTrue();
});

it('cadastro as 23h reagenda a boas-vindas para as 8h', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-18 23:10', 'America/Sao_Paulo'));
    $lead = User::factory()->create(['telefone' => '67991234567']);
    $job = new EnviarBoasVindasLeadJob($lead->id, User::factory()->create()->id, 'Olá');
    $job->withFakeQueueInteractions();

    $job->handle();

    expect($job->reagendadoPara?->format('Y-m-d H:i'))->toBe('2026-11-19 08:00');
});

it('modelos de boas-vindas nao tem travessao nem agente e falam como a clara', function () {
    $modelos = collect(config('marketing.modelos'))->filter(fn ($m) => str_starts_with($m['slug'], 'boas-vindas'));

    expect($modelos)->toHaveCount(4);
    foreach ($modelos as $m) {
        expect($m['texto'])->not->toContain('—')->not->toContain('{agente}')
            ->toContain('Sou a Clara, assistente de IA do OficialData')
            ->toContain('sua resposta será analisada pela nossa equipe e uma pessoa vai continuar a conversa com você');
    }
});

it('disparo em lote do painel nao existe mais', function () {
    expect(Route::has('app.marketing.disparo'))->toBeFalse()
        ->and(Route::has('app.marketing.disparo.previa'))->toBeFalse()
        ->and(class_exists(\App\Http\Controllers\Marketing\MarketingDisparoController::class))->toBeFalse();
});
