<?php

use App\Models\User;
use App\Support\ConviteFicha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.google' => ['ativo' => true, 'client_id' => 'oficialdata.test', 'client_secret' => 'segredo-ficticio']]);
    Http::preventStrayRequests();
    Notification::fake();
    Queue::fake();
});

function simularGoogleOd(array $campos = []): void
{
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'acesso-google']),
        'https://openidconnect.googleapis.com/v1/userinfo' => Http::response($campos + [
            'sub' => 'google-001', 'email' => 'pessoa@example.com', 'email_verified' => true,
        ]),
    ]);
}

function retornoGoogleOd(): string
{
    $inicio = test()->post('/login/google')->assertRedirect();
    parse_str(parse_url($inicio->headers->get('Location'), PHP_URL_QUERY), $parametros);

    return '/login/google/retorno?code=codigo-unico&state='.$parametros['state'];
}

it('não oferece nem processa o Google sem a configuração completa', function (string $chave, $valor) {
    config(['services.google.'.$chave => $valor]);
    Http::fake();
    $this->get('/login')->assertOk()->assertDontSee('Continuar com Google');
    $this->get('/cadastro')->assertOk()->assertDontSee('Continuar com Google');
    $this->post('/login/google')->assertNotFound();
    $this->get('/login/google/retorno')->assertNotFound();
    Http::assertNothingSent();
})->with([['ativo', false], ['client_id', ''], ['client_secret', null]]);

it('oferece o mesmo botão nas duas entradas e no cadastro', function () {
    $this->get('/cadastro')->assertOk()->assertSee('Continuar com Google');
    $this->get('/login')->assertOk()->assertSee('Continuar com Google');
    $this->withSession(['url.intended' => '/app/api/conectar'])->get('/login')
        ->assertOk()->assertSee('Espaço API')->assertSee('Continuar com Google');
});

it('usa o endereço configurado, estado aleatório e PKCE, sem expor o segredo', function () {
    config(['app.url' => 'https://oficialdata.test']);
    $url = $this->post('/login/google')->assertRedirect()->headers->get('Location');
    expect($url)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?')->not->toContain('segredo-ficticio');
    parse_str(parse_url($url, PHP_URL_QUERY), $q);
    expect($q['redirect_uri'])->toBe('https://oficialdata.test/login/google/retorno')
        ->and($q['scope'])->toBe('openid email')
        ->and($q['code_challenge_method'])->toBe('S256')
        ->and($q['state'])->toHaveLength(64);
    simularGoogleOd();
    $this->get('/login/google/retorno?code=exemplo&state='.$q['state'])->assertRedirect('/cadastro');
    Http::assertSent(fn ($r) => $r->url() === 'https://oauth2.googleapis.com/token'
        && $r['client_secret'] === 'segredo-ficticio' && $r['redirect_uri'] === $q['redirect_uri']
        && $r['code'] === 'exemplo'
        && rtrim(strtr(base64_encode(hash('sha256', $r['code_verifier'], true)), '+/', '-_'), '=') === $q['code_challenge']);
    Http::assertSent(fn ($r) => $r->url() === 'https://openidconnect.googleapis.com/v1/userinfo'
        && $r->hasHeader('Authorization', 'Bearer acesso-google'));
});

it('recusa retorno expirado, cancelado ou sem estado válido antes de chamar o provedor', function (string $caso) {
    Http::fake();
    $url = retornoGoogleOd();
    if ($caso === 'expirado') {
        $this->travel(11)->minutes();
    }
    $url = match ($caso) {
        'cancelado' => $url.'&error=access_denied',
        'estado' => $url.'errado',
        'ausente' => '/login/google/retorno?code=outro',
        'formato' => '/login/google/retorno?state[]=x&code[]=y',
        default => $url,
    };
    $this->get($url)->assertRedirect('/login')->assertSessionHasErrors('email')->assertSessionMissing('google.fluxo');
    Http::assertNothingSent();
    $this->assertGuest();
})->with(['expirado', 'cancelado', 'estado', 'ausente', 'formato']);

it('não aceita reutilização do retorno', function () {
    simularGoogleOd();
    $url = retornoGoogleOd();
    $this->get($url)->assertRedirect('/cadastro');
    $this->get($url)->assertRedirect('/login')->assertSessionHasErrors('email');
    Http::assertSentCount(2);
    $this->assertGuest();
});

it('não vincula identidades incompletas ou sem confirmação do Google', function (array $campos) {
    simularGoogleOd($campos);
    $this->get(retornoGoogleOd())->assertRedirect('/login')->assertSessionMissing('google.vinculo');
    $this->assertGuest();
})->with([[['sub' => '']], [['email_verified' => false]], [['email_verified' => 'false']], [['email' => 'invalido']]]);

it('mantém a senha disponível quando o Google falha', function (string $erro) {
    Http::fake(['*' => match ($erro) {
        'rede' => Http::failedConnection(),
        'redirecionamento' => Http::response('', 302, ['Location' => 'https://example.com']),
        default => Http::response(['error' => 'invalid_grant'], 400),
    }]);
    $this->get(retornoGoogleOd())->assertRedirect('/login')->assertSessionHasErrors('email');
    $this->assertGuest();
})->with(['rede', 'redirecionamento', 'negado']);

it('exige a senha da conta antes de vincular e não aceita o identificador vindo do navegador', function () {
    simularGoogleOd();
    $user = User::factory()->create(['email' => 'pessoa@example.com', 'password' => 'MinhaSenha123']);
    $this->get(retornoGoogleOd())->assertRedirect('/login');
    $this->assertGuest();
    $this->get('/login')->assertSee('Vincular minha conta Google')->assertSee('pessoa@example.com');
    $dados = ['email' => $user->email, 'vincular_google' => session('google.vinculo.confirmacao'), 'google_sub' => 'cliente'];
    $this->post('/login', $dados + ['password' => 'senhaIncorreta'])->assertSessionHasErrors('email');
    expect($user->fresh()->google_sub)->toBeNull();
    $this->post('/login', $dados + ['password' => 'MinhaSenha123'])->assertSessionMissing('google.vinculo');
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->google_sub)->toBe('google-001')
        ->and($user->fresh()->toArray())->not->toHaveKey('google_sub');
    $user->refresh()->update(['email' => 'outro@example.com']);
    expect($user->fresh()->google_sub)->toBeNull();
});

it('não vincula sem aceite válido, fora da janela ou com outro e-mail', function (string $caso) {
    simularGoogleOd();
    $user = User::factory()->create(['email' => $caso === 'outro' ? 'outro@example.com' : 'pessoa@example.com', 'password' => 'MinhaSenha123']);
    $this->get(retornoGoogleOd());
    $confirmacao = session('google.vinculo.confirmacao');
    if ($caso === 'expirado') {
        $this->travel(16)->minutes();
    }
    $this->post('/login', ['email' => $user->email, 'password' => 'MinhaSenha123',
        'vincular_google' => $caso === 'sem aceite' ? null : $confirmacao]);
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->google_sub)->toBeNull();
})->with(['sem aceite', 'expirado', 'outro']);

it('mantém o destino e gira a sessão no acesso já vinculado', function () {
    simularGoogleOd();
    $user = User::factory()->create(['email' => 'pessoa@example.com', 'google_sub' => 'google-001']);
    $this->get('/login?redirect=/app/perfil');
    $url = retornoGoogleOd();
    $antes = session()->getId();
    $this->get($url)->assertRedirect('/app/perfil')->assertSessionMissing('google.fluxo');
    expect(session()->getId())->not->toBe($antes);
    $this->assertAuthenticatedAs($user);
});

it('retoma o convite da Ficha no login com Google já vinculado', function () {
    simularGoogleOd();
    $user = User::factory()->create(['email' => 'pessoa@example.com', 'google_sub' => 'google-001']);
    $this->get('/app/ganhe-saldo?utm_source=fichadoimovel&utm_medium=indicacao&utm_campaign=escritorio&utm_content=inicio')
        ->assertRedirect('/login');
    $this->get('/login')->assertOk()->assertSee('Continue na OficialData')->assertSee('Continuar com Google')
        ->assertSee('Sua conta da Ficha do Imóvel continua separada.');
    $destino = $this->get(retornoGoogleOd())->assertRedirect()->assertSessionMissing('url.intended')->headers->get('Location');
    expect(ConviteFicha::veioDaFicha($destino))->toBeTrue();
    $this->assertAuthenticatedAs($user);
});

it('preserva a troca obrigatória de senha', function () {
    simularGoogleOd();
    User::factory()->create(['email' => 'pessoa@example.com', 'google_sub' => 'google-001', 'password_change_required' => true]);
    $this->get(retornoGoogleOd())->assertRedirect(route('password.initial.show'));
});

it('recusa conta suspensa e divergências de identidade', function (array $campos) {
    simularGoogleOd();
    User::factory()->create($campos + ['email' => 'pessoa@example.com', 'google_sub' => 'google-001']);
    $this->get(retornoGoogleOd())->assertRedirect('/login')->assertSessionHasErrors('email')->assertSessionMissing('google.vinculo');
    $this->assertGuest();
})->with([[['bloqueado_em' => '2026-01-01']], [['google_sub' => 'google-002']], [['email' => 'diferente@example.com']]]);

it('preserva os requisitos do cadastro novo e só vincula depois de concluir', function (bool $daFicha) {
    if ($daFicha) {
        $this->get('/app/ganhe-saldo?utm_source=fichadoimovel&utm_medium=indicacao&utm_campaign=escritorio&utm_content=empresa')
            ->assertRedirect('/login');
    }

    simularGoogleOd();
    $this->get(retornoGoogleOd())->assertRedirect('/cadastro');
    $this->assertGuest();
    $this->get('/cadastro')->assertSee('Vincular minha conta Google')->assertSee('pessoa@example.com');
    $payload = ['form_versao' => '2', 'nome' => 'Joana Lima', 'email' => 'pessoa@example.com',
        'telefone' => '67991234567', 'senha' => 'Xk9382mZqp01', 'senha_confirmation' => 'Xk9382mZqp01',
        'perfil_conta' => 'advogado', 'origem_cadastro' => 'instagram', 'sem_cnpj' => '1',
        'vincular_google' => session('google.vinculo.confirmacao')];
    $this->postJson('/cadastro', $payload, ['X-Requested-With' => 'XMLHttpRequest'])->assertUnprocessable()->assertJsonValidationErrors(['cpf', 'terms_aceitos']);
    $this->assertGuest();
    $resposta = $this->post('/cadastro', $payload + ['cpf' => '11144477735', 'terms_aceitos' => '1'])->assertRedirect();
    if ($daFicha) {
        $resposta->assertRedirect(route('app.saldo.bonus'))->assertSessionMissing('url.intended');
    }
    $user = User::where('email', $payload['email'])->firstOrFail();
    $this->assertAuthenticatedAs($user);
    expect($user->google_sub)->toBe('google-001')->and($user->email_verified_at)->toBeNull();
    expect($user->credits)->toBe(0.0)->and($user->trial_used)->toBeFalse();
})->with([false, true]);
