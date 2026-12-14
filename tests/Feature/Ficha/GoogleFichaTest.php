<?php

use App\Models\AccountMember;
use App\Models\ConsentLog;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

const GOOGLE_FICHA_CLIENT = '123-abc.apps.googleusercontent.com';

/** Resposta do tokeninfo do Google para um token bom; `$troca` estraga um campo. */
function googleFichaToken(array $troca = []): array
{
    return $troca + [
        'iss' => 'https://accounts.google.com',
        'aud' => GOOGLE_FICHA_CLIENT,
        'sub' => '1098765',
        'email' => 'Bia@Exemplo.com',
        'email_verified' => 'true',
        'name' => 'Bia Souza',
        'exp' => (string) (time() + 600),
    ];
}

function googleFichaFake(array $corpo, int $status = 200): void
{
    Http::fake(['oauth2.googleapis.com/*' => Http::response($corpo, $status)]);
}

beforeEach(function () {
    config(['app.ficha_compra' => true, 'app.ficha_google_client_id' => GOOGLE_FICHA_CLIENT]);
    Notification::fake();
    $this->h = 'https://fichadoimovel.com.br';
});

it('sem client id não há botão e a rota não existe para ninguém', function () {
    config(['app.ficha_google_client_id' => '']);

    foreach (['/entrar', '/criar-conta'] as $tela) {
        $this->get($this->h.$tela)->assertOk()->assertDontSee('accounts.google.com/gsi/client', false)->assertDontSee('fi-google', false);
    }
    $this->post($this->h.'/entrar/google', ['credential' => 'x'])->assertNotFound();
});

it('com client id, Entrar e Criar conta mostram o botão, uma frase dos termos e o e-mail embaixo, sem travessão', function () {
    foreach (['/entrar', '/criar-conta'] as $tela) {
        $r = $this->get($this->h.$tela)->assertOk()
            ->assertSee('data-client-id="'.GOOGLE_FICHA_CLIENT.'"', false)
            ->assertSee('https://accounts.google.com/gsi/client', false)
            ->assertSee('action="'.$this->h.'/entrar/google"', false)
            ->assertSee('Ao continuar, você aceita os')
            ->assertSee('<span>ou</span>', false)
            ->assertSee('name="email"', false);
        expect($r->getContent())->not->toContain('—')->and(substr_count($r->getContent(), 'você aceita os'))->toBe(1);
    }
});

it('Entrar e Criar conta dizem ao Google só de que site vem o pedido; o link com assinatura segue sem Referer', function () {
    // Com `no-referrer` o Google não sabe a origem e recusa o botão ("origin is not allowed").
    foreach (['/entrar', '/criar-conta', '/entrar/'.str_repeat('a', 40)] as $tela) {
        $this->get($this->h.$tela)->assertOk()
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertSee('data-client-id="'.GOOGLE_FICHA_CLIENT.'"', false);
    }
    $this->get($this->h.'/senha/'.str_repeat('a', 40))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
});

it('e-mail novo vira conta da Ficha já confirmada, com conta própria e aceite registrado, e entra', function () {
    googleFichaFake(googleFichaToken());

    $this->post($this->h.'/entrar/google', ['credential' => 'token-bom'])->assertRedirect($this->h.'/app/relatorios');

    $u = User::where('email', 'bia@exemplo.com')->firstOrFail();
    expect($u->origem_cadastro)->toBe('ficha')
        ->and($u->email_verified_at)->not->toBeNull()
        ->and($u->origem_utm)->toBe(['cadastro' => 'google'])
        ->and($u->name)->toBe('Bia')->and($u->sobrenome)->toBe('Souza')
        ->and(AccountMember::where('user_id', $u->id)->value('papel'))->toBe(AccountMember::PAPEL_OWNER)
        ->and(ConsentLog::where('user_id', $u->id)->count())->toBeGreaterThan(0);
    $this->assertAuthenticatedAs($u);
    Http::assertSent(fn ($req) => str_starts_with($req->url(), 'https://oauth2.googleapis.com/tokeninfo') && $req['id_token'] === 'token-bom');
});

it('conta da Ficha que já existe entra nela, sem criar outra, e o e-mail passa a confirmado', function () {
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'email' => 'bia@exemplo.com', 'email_verified_at' => null]);
    googleFichaFake(googleFichaToken());

    $this->post($this->h.'/entrar/google', ['credential' => 'token-bom'])->assertRedirect($this->h.'/app/relatorios');

    expect(User::whereRaw('lower(email) = ?', ['bia@exemplo.com'])->count())->toBe(1)
        ->and($u->fresh()->email_verified_at)->not->toBeNull();
    $this->assertAuthenticatedAs($u);
});

it('token de outro app, de outro emissor, vencido, sem e-mail confirmado ou recusado pelo Google: ninguém entra nem é criado', function (array $corpo, int $status) {
    googleFichaFake($corpo, $status);

    $this->post($this->h.'/entrar/google', ['credential' => 'token-ruim'])->assertRedirect($this->h.'/entrar')
        ->assertSessionHasErrors(['google' => 'Não deu para entrar com o Google. Tente de novo ou use o e-mail e a senha.']);
    $this->assertGuest();
    expect(User::whereRaw('lower(email) = ?', ['bia@exemplo.com'])->exists())->toBeFalse();
})->with([
    'outro app' => [googleFichaToken(['aud' => 'outro.apps.googleusercontent.com']), 200],
    'outro emissor' => [googleFichaToken(['iss' => 'https://malicioso.example']), 200],
    'vencido' => [googleFichaToken(['exp' => (string) (time() - 5)]), 200],
    'e-mail sem confirmar' => [googleFichaToken(['email_verified' => 'false']), 200],
    'Google recusa o token' => [['error' => 'invalid_token'], 400],
]);

it('conta da OficialData, bloqueada ou admin fora do papel ficha recebe a mesma recusa e não entra', function (array $campos) {
    User::factory()->create(['email' => 'bia@exemplo.com', 'email_verified_at' => now()] + $campos);
    googleFichaFake(googleFichaToken());

    $this->post($this->h.'/entrar/google', ['credential' => 'token-bom'])->assertRedirect($this->h.'/entrar')
        ->assertSessionHasErrors(['google' => 'Não deu para entrar com o Google. Tente de novo ou use o e-mail e a senha.']);
    $this->assertGuest();
})->with([
    'da OficialData' => [['origem_cadastro' => null]],
    'bloqueada' => [['origem_cadastro' => 'ficha', 'bloqueado_em' => now()]],
    'admin' => [['origem_cadastro' => 'ficha', 'is_admin' => true]],
]);

it('sem o token o pedido nem chega ao Google', function () {
    Http::fake();

    $this->post($this->h.'/entrar/google', [])->assertSessionHasErrors('credential');
    Http::assertNothingSent();
    $this->assertGuest();
});
