<?php

use App\Models\FichaPedido;
use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Notifications\Ficha\LinkEntrarFichaNotification;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function areaConta(array $s = []): User
{
    return User::factory()->create($s + ['origem_cadastro' => 'ficha', 'email' => 'ana@exemplo.com']);
}

function areaPedido(User $u, string $matricula = '555'): FichaPedido
{
    $pay = MercadoPagoPayment::create(['user_id' => $u->id, 'gateway' => 'asaas', 'tipo' => 'avulso', 'pacote' => 'custom', 'status' => 'pending',
        'valor' => 173.10, 'creditos' => 173.10, 'idempotency_key' => uniqid()]);

    return FichaPedido::create(['token' => Illuminate\Support\Str::random(40), 'produto' => 'posso-comprar', 'user_id' => $u->id, 'status' => FichaPedido::PRONTO,
        'dados' => ['imovel' => ['matricula' => $matricula, 'municipio' => 'Campinas', 'uf' => 'SP']], 'valor' => 173.10, 'pagamento_id' => $pay->id]);
}

/** Pede o link e devolve a URL que foi no e-mail. */
function areaLink($test, string $email = 'ana@exemplo.com'): ?string
{
    $url = null;
    $test->post('https://fichadoimovel.com.br/entrar', ['email' => $email]);
    Notification::assertSentTo(User::where('email', $email)->first(), LinkEntrarFichaNotification::class, function ($n) use (&$url) {
        $url = $n->url;

        return true;
    });

    return $url;
}

beforeEach(function () {
    config(['app.ficha_compra' => true]);
    Notification::fake();
    $this->h = 'https://fichadoimovel.com.br';
});

it('mostra a tela de entrar, sem senha e sem travessão', function () {
    $r = $this->get($this->h.'/entrar')->assertOk()->assertSee('name="email"', false)->assertDontSee('type="password"', false);
    expect($r->getContent())->not->toContain('—');
});

it('responde igual para qualquer e-mail e só manda link para conta da Ficha ativa', function () {
    areaConta();
    User::factory()->create(['email' => 'od@exemplo.com']);
    User::factory()->create(['email' => 'bloq@exemplo.com', 'origem_cadastro' => 'ficha', 'bloqueado_em' => now()]);
    User::factory()->create(['email' => 'adm@exemplo.com', 'origem_cadastro' => 'ficha', 'is_admin' => true]);

    $respostas = [];
    foreach (['ana@exemplo.com', 'od@exemplo.com', 'bloq@exemplo.com', 'adm@exemplo.com', 'ninguem@exemplo.com'] as $email) {
        $respostas[] = $this->post($this->h.'/entrar', ['email' => $email])->assertRedirect($this->h.'/entrar')->getSession()->get('status');
    }

    expect(array_unique($respostas))->toHaveCount(1);
    Notification::assertSentTimes(LinkEntrarFichaNotification::class, 1);
});

it('abrir o link não entra nem gasta: antivírus de e-mail abre links sozinho', function () {
    areaConta();
    $url = areaLink($this);

    foreach ([1, 2] as $vez) {
        $r = $this->get($url)->assertOk()->assertSee('Entrar como')->assertSee('ana@exemplo.com')->assertSee('method="POST"', false);
        expect($r->headers->get('Referrer-Policy'))->toBe('no-referrer');
    }
    $this->assertGuest();
});

it('o botão do link entra uma vez só e leva a Meus pedidos', function () {
    $u = areaConta();
    $url = areaLink($this);

    $this->post($url)->assertRedirect($this->h.'/conta/pedidos');
    $this->assertAuthenticatedAs($u);
    auth()->logout();
    $this->post($url)->assertOk()->assertSee('Este link já foi usado ou venceu');
    $this->assertGuest();
});

it('quem já entrou e abre o link de novo vai direto para Meus pedidos', function () {
    $u = areaConta();
    $url = areaLink($this);
    $this->post($url);
    $this->get($url)->assertRedirect($this->h.'/conta/pedidos');
});

it('entrar na área não cria cadastro de empresa própria com o documento digitado na compra', function () {
    $u = areaConta(['cpf' => '52998224725']);
    $this->actingAs($u)->get($this->h.'/conta/pedidos')->assertOk();

    expect(App\Models\Cliente::where('user_id', $u->id)->count())->toBe(0);
});

it('dois cliques ao mesmo tempo: quem chega depois não entra', function () {
    areaConta();
    $url = areaLink($this);
    $nonce = basename(parse_url($url, PHP_URL_PATH));
    // O outro clique marcou o uso entre a leitura e a marcação deste.
    Illuminate\Support\Facades\Cache::add('ficha-entrar-nonce:usado:'.$nonce, 1, 60);

    expect(app(App\Services\Ficha\LoginFicha::class)->consumir($nonce))->toBeNull();
});

it('a chave do link não se confunde com o freio por e-mail', function () {
    areaConta();
    $url = areaLink($this);
    $nonce = basename(parse_url($url, PHP_URL_PATH));

    expect(Illuminate\Support\Facades\Cache::has('ficha-entrar:'.$nonce))->toBeFalse();
});

it('link vencido ou adulterado não entra', function () {
    areaConta();
    $url = areaLink($this);

    $this->travel(31)->minutes();
    $this->get($url)->assertSee('Este link já foi usado ou venceu');
    $this->post($url)->assertSee('Este link já foi usado ou venceu');
    $this->travelBack();
    $this->get(preg_replace('/signature=[^&]+/', 'signature=0', $url))->assertSee('Este link já foi usado ou venceu');
    $this->assertGuest();
});

it('link com a assinatura adulterada é recusado e não gasta o link verdadeiro', function () {
    $u = areaConta();
    $url = areaLink($this);

    $this->post(preg_replace('/signature=[^&]+/', 'signature=0', $url))->assertSee('Este link já foi usado ou venceu');
    $this->assertGuest();
    $this->post($url)->assertRedirect($this->h.'/conta/pedidos');
    $this->assertAuthenticatedAs($u);
});

it('Meus pedidos exige login e mostra só os pedidos da conta', function () {
    $u = areaConta();
    $outro = User::factory()->create(['origem_cadastro' => 'ficha']);
    $meu = areaPedido($u, '111');
    areaPedido($outro, '999');

    $this->get($this->h.'/conta/pedidos')->assertRedirect($this->h.'/entrar');
    $r = $this->actingAs($u)->get($this->h.'/conta/pedidos')->assertOk()->assertSee('Matrícula 111')->assertSee('Posso comprar?')->assertDontSee('Matrícula 999')
        ->assertSee('href="'.$this->h.'/pedidos/'.$meu->token.'"', false)->assertSee('noindex,nofollow', false);
    expect($r->headers->get('Cache-Control'))->toContain('no-store')->and($r->getContent())->not->toContain('—');
});

it('conta da OficialData logada não abre a área da Ficha', function () {
    $this->actingAs(User::factory()->create())->get($this->h.'/conta/pedidos')->assertRedirect($this->h.'/entrar');
});

it('sair encerra a sessão', function () {
    $this->actingAs(areaConta())->post($this->h.'/sair')->assertRedirect($this->h.'/');
    $this->assertGuest();
});

it('com a venda desligada, entrar e conta não existem', function () {
    config(['app.ficha_compra' => false]);
    $this->get($this->h.'/entrar')->assertNotFound();
    $this->get($this->h.'/conta/pedidos')->assertNotFound();
    $this->get($this->h.'/')->assertDontSee('Entrar');
});

it('o menu mostra Entrar ou Minha conta', function () {
    $this->get($this->h.'/')->assertSee('href="'.$this->h.'/entrar"', false);
    $this->actingAs(areaConta())->get($this->h.'/')->assertSee('href="'.$this->h.'/conta/pedidos"', false);
});
