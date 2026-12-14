<?php

use App\Actions\Asaas\CriarDepositoAsaas;
use App\Models\FichaPedido;
use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Services\Asaas\AsaasClient;
use App\Services\Ficha\AssinaturaFicha;
use App\Services\Ficha\CompradorFicha;
use App\Services\Ficha\Motor\MotorRelatorios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.ficha_compra' => true, 'app.papel' => 'ficha', 'app.ficha_google_client_id' => 'ficha-test.apps.googleusercontent.com']);
    Http::preventStrayRequests();
    Notification::fake();
    $this->app->instance(AsaasClient::class, Mockery::mock(AsaasClient::class));
    $this->motor = $this->mock(MotorRelatorios::class);
    $this->motor->shouldReceive('opcoes')->byDefault()->andReturn(['cidades_iptu' => [], 'precos_por_uf' => []]);
    $this->host = 'https://fichadoimovel.com.br';
    $this->url = $this->host.'/app/admin/origem';
    $this->utm = ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'lancamento', 'landing' => '/produtos/posso-comprar'];
});

function contaOrigemFicha(array $dados = []): User
{
    return User::factory()->create($dados + ['origem_cadastro' => CompradorFicha::ORIGEM, 'credits' => 0]);
}

function pixOrigemFicha(User $user, array $dados = []): MercadoPagoPayment
{
    return MercadoPagoPayment::create($dados + [
        'user_id' => $user->id, 'gateway' => 'asaas', 'tipo' => 'avulso', 'pacote' => 'custom', 'status' => MercadoPagoPayment::STATUS_PENDING,
        'valor' => 150, 'creditos' => 150, 'payment_method' => 'pix', 'idempotency_key' => Str::random(40),
    ]);
}

function pedidoOrigemFicha(User $dono, array $campos = [], array $origem = []): FichaPedido
{
    return FichaPedido::create($campos + [
        'user_id' => $dono->id, 'token' => Str::random(40), 'produto' => 'posso-comprar', 'status' => FichaPedido::PRONTO,
        'pago_em' => now(), 'valor' => 130, 'emolumento' => 20, 'dados' => $origem === [] ? [] : ['origem' => $origem],
    ]);
}

function corpoOrigemFicha(): array
{
    return [
        'imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'],
        'vendedor' => ['documento' => '11144477735', 'nome' => 'Maria da Silva', 'nascimento' => '1970-01-01'],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@example.test', 'documento' => '52998224725'],
        'aceite_termos' => '1', 'aceite_interesse' => '1',
    ];
}

function googleOrigemFicha(): void
{
    Http::fake(['oauth2.googleapis.com/*' => Http::response([
        'iss' => 'https://accounts.google.com', 'aud' => 'ficha-test.apps.googleusercontent.com', 'sub' => '12345678',
        'email' => 'bia@example.test', 'email_verified' => 'true', 'name' => 'Bia Souza', 'exp' => (string) (time() + 600),
    ])]);
}

it('restringe campanhas ao admin da Ficha e mantém os links na área', function () {
    $admin = contaOrigemFicha(['is_admin' => true, 'created_at' => now()->subMonths(2)]);
    $this->get($this->url)->assertRedirect($this->host.'/entrar');
    $this->actingAs(contaOrigemFicha(['created_at' => now()->subMonths(2)]))->get($this->url)->assertNotFound();
    $html = $this->actingAs($admin)->get($this->url)->assertOk()->assertSee('Nenhuma atividade no período.')
        ->assertDontSee('js/ficha-origem.js', false)->assertHeader('Referrer-Policy', 'no-referrer')->getContent();
    preg_match_all('/<(?:a|form)\b[^>]*\b(?:href|action)="([^"]+)"/i', $html, $links);
    foreach ($links[1] as $link) {
        expect($link === '#conteudo' || str_starts_with($link, $this->host.'/app'))->toBeTrue($link);
    }
    expect($html)->not->toContain('—');
    config(['app.papel' => 'oficialdata']);
    $this->get($this->url)->assertNotFound();
    config(['app.papel' => 'ficha', 'app.ficha_compra' => false]);
    $this->get($this->url)->assertNotFound();
});

it('inclui a origem opcional nos formulários públicos e só captura visitas fora da área', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    foreach (['/criar-conta', '/entrar', '/produtos/posso-comprar/pedir', '/documentos/matricula/pedir',
        '/documentos/quem-foi-dono/pedir', '/planos?plano=ficha_corretor'] as $rota) {
        $this->get($this->host.$rota)->assertOk()->assertSee('name="origem_utm"', false)
            ->assertSee('js/ficha-origem.js', false)->assertSee('js/ficha-origem-form.js', false);
    }
    $this->get($this->host.'/planos?gclid=clique')->assertRedirect($this->host.'/?gclid=clique#planos');
    $this->get($this->host.'/certidoes?utm_source=newsletter')->assertRedirect($this->host.'/?utm_source=newsletter#documentos');
    $this->get($this->host.'/?ficha=posso-comprar&uf=MS&utm_campaign=dezembro')
        ->assertRedirect($this->host.'/produtos/posso-comprar/pedir?uf=MS&utm_campaign=dezembro');
    $this->actingAs(contaOrigemFicha())->get($this->host.'/app/relatorios/posso-comprar/pedir?painel=1')->assertOk()
        ->assertSee('name="origem_utm"', false)->assertSee('js/ficha-origem-form.js', false)->assertDontSee('js/ficha-origem.js', false);
});

it('aceita criar conta, Google, pedir e pagar com a origem ausente ou inválida', function (array $extras) {
    $this->post($this->host.'/criar-conta', ['nome' => 'Carol Usuária', 'email' => 'carol@example.test', 'password' => 'senha-segura'] + $extras)
        ->assertRedirect($this->host.'/entrar');
    expect(User::where('email', 'carol@example.test')->firstOrFail()->origem_utm)->toBeNull();
    googleOrigemFicha();
    $this->post($this->host.'/entrar/google', ['credential' => 'token-ficticio'] + $extras)->assertRedirect($this->host.'/app/relatorios');
    expect(User::where('email', 'bia@example.test')->firstOrFail()->origem_utm)->toBe(['cadastro' => 'google']);
    auth()->logout();

    $this->motor->shouldReceive('orcar')->times(4)->andReturn(['nosso' => 130.0, 'emolumento' => 20.0, 'total' => 150.0]);
    $this->motor->shouldReceive('vende')->andReturn(true);
    $this->mock(CriarDepositoAsaas::class)->shouldReceive('execute')->twice()->andReturnUsing(fn (User $u) => pixOrigemFicha($u));
    foreach (['/produtos/posso-comprar', '/documentos/matricula'] as $rota) {
        $base = $this->host.$rota;
        $this->get($base.'/pedir')->assertOk();
        $corpo = corpoOrigemFicha() + $extras;
        $this->postJson($base.'/cotar', $corpo)->assertOk()->assertJsonPath('total', 'R$ 150,00');
        $this->postJson($base.'/pagar', $corpo)->assertOk();
    }
    expect(FichaPedido::count())->toBe(2);
    foreach (FichaPedido::with('user')->get() as $pedido) {
        expect(data_get($pedido->dados, 'origem'))->toBeNull()->and($pedido->user->origem_utm)->toBeNull();
    }
})->with([
    'ausente' => [[]],
    'json inválido' => [['origem_utm' => '{malformado']],
    'tipo inválido' => [['origem_utm' => ['utm_source' => 'externo']]],
]);

it('grava o primeiro toque saneado em conta nova e preserva a atribuição de conta existente', function () {
    $pessoa = ['nome' => 'Conta Nova', 'email' => 'primeira@example.test', 'password' => 'senha-segura'];
    $this->post($this->host.'/criar-conta', $pessoa + ['origem_utm' => json_encode($this->utm + ['cadastro' => 'google', 'desconhecido' => 'x'])])
        ->assertRedirect($this->host.'/entrar');
    $user = User::where('email', $pessoa['email'])->firstOrFail();
    expect($user->origem_utm)->toEqual($this->utm);
    $this->post($this->host.'/criar-conta', $pessoa + ['origem_utm' => '{"utm_source":"outro"}'])->assertRedirect($this->host.'/entrar');
    expect($user->fresh()->origem_utm)->toEqual($this->utm);
});

it('preserva cadastro google e grava a UTM da conta nova vinda de um anúncio', function () {
    googleOrigemFicha();
    $this->post($this->host.'/entrar/google', [
        'credential' => 'token-ficticio', 'origem_utm' => json_encode($this->utm + ['cadastro' => 'falso']),
    ])->assertRedirect($this->host.'/app/relatorios');

    $user = User::where('email', 'bia@example.test')->firstOrFail();
    $this->assertAuthenticatedAs($user);
    expect($user->origem_utm)->toEqual($this->utm + ['cadastro' => 'google']);

    auth()->logout();
    $this->post($this->host.'/entrar/google', ['credential' => 'token-ficticio', 'origem_utm' => '{"utm_source":"outro"}'])
        ->assertRedirect($this->host.'/app/relatorios');
    expect($user->fresh()->origem_utm)->toEqual($this->utm + ['cadastro' => 'google']);
});

it('atribui relatório, documento e orçamento sem regravar a conta nem duplicar Pix', function () {
    $this->motor->shouldReceive('orcar')->times(3)->withArgs(fn (User $dono, array $pedido) => ! isset($pedido['origem']))
        ->andReturn(['nosso' => 130.0, 'emolumento' => 20.0, 'total' => 150.0]);
    $this->motor->shouldReceive('vende')->andReturn(true);
    $this->motor->shouldReceive('enviar')->once();
    $this->mock(CriarDepositoAsaas::class)->shouldReceive('execute')->twice()->andReturnUsing(fn (User $u) => pixOrigemFicha($u));
    $dados = corpoOrigemFicha();
    $novaUtm = ['utm_source' => 'newsletter', 'utm_campaign' => 'dezembro'];
    $post = fn (string $rota, array $origem) => $this->postJson($this->host.$rota, $dados + ['origem_utm' => json_encode($origem)]);
    $pagar = '/produtos/posso-comprar/pagar';
    $url = $post($pagar, $this->utm)->assertOk()->json('url');
    $post($pagar, $novaUtm)->assertOk()->assertJsonPath('url', $url);
    $post('/documentos/matricula/pagar', $novaUtm)->assertOk();
    $post('/documentos/quem-foi-dono/orcamento', $novaUtm)->assertOk();
    $post('/documentos/quem-foi-dono/orcamento', $this->utm)->assertOk();

    $pedidos = FichaPedido::orderBy('id')->get();
    expect($pedidos)->toHaveCount(3)
        ->and($pedidos[0]->dados['origem'])->toEqual($this->utm)
        ->and($pedidos[1]->dados['origem'])->toEqual($novaUtm)
        ->and($pedidos[2]->dados['origem'])->toEqual($novaUtm)
        ->and($pedidos[2]->status)->toBe(FichaPedido::AGUARDANDO_ORCAMENTO)
        ->and($pedidos[0]->user->origem_utm)->toEqual($this->utm);
});

it('atribui a conta criada na assinatura pelo site', function () {
    $this->mock(AssinaturaFicha::class)->shouldReceive('assinar')->once()->andReturn('https://example.test/fatura-ficticia');
    $this->postJson($this->host.'/planos/ficha_corretor/assinar', [
        'comprador' => corpoOrigemFicha()['comprador'], 'aceite_termos' => '1', 'origem_utm' => json_encode($this->utm),
    ])->assertOk()->assertJsonPath('url', 'https://example.test/fatura-ficticia');
    expect(User::where('email', 'ana@example.test')->firstOrFail()->origem_utm)->toEqual($this->utm);
});

it('agrupa campanhas e receita em São Paulo e filtra Pix vencidos por compra posterior', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-15T02:00:00Z'));
    $admin = contaOrigemFicha(['is_admin' => true, 'created_at' => now()->subDay()]);
    $dono = contaOrigemFicha(['email' => 'ana@example.test', 'origem_utm' => ['utm_source' => 'google', 'utm_campaign' => 'outra-campanha']]);
    $instagram = contaOrigemFicha(['origem_utm' => ['utm_source' => 'instagram', 'utm_campaign' => 'stories']]);
    $semOrigem = contaOrigemFicha(['email' => 'bia@example.test', 'origem_utm' => ['cadastro' => 'google']]);
    User::factory()->create(['origem_cadastro' => 'site', 'origem_utm' => $this->utm]);

    $pixVencido = pixOrigemFicha($dono);
    $expirado = pedidoOrigemFicha($dono, ['status' => FichaPedido::EXPIRADO, 'pagamento_id' => $pixVencido->id, 'pago_em' => null], $this->utm);
    $expirado->forceFill(['created_at' => now()->subHours(2)])->save();
    $pixPago = pixOrigemFicha($dono, ['credited_at' => now()]);
    pedidoOrigemFicha($dono, ['pagamento_id' => $pixPago->id, 'devolvido' => 10], $this->utm);
    $pixTardio = pixOrigemFicha($dono, ['credited_at' => now()]);
    pedidoOrigemFicha($dono, ['pagamento_id' => $pixTardio->id, 'status' => FichaPedido::EXPIRADO, 'valor' => 999], $this->utm);
    pedidoOrigemFicha($instagram, ['valor' => 70, 'emolumento' => 10]);
    $pixSemCompra = pixOrigemFicha($semOrigem);
    $semCompra = pedidoOrigemFicha($semOrigem, ['pagamento_id' => $pixSemCompra->id, 'status' => FichaPedido::EXPIRADO, 'pago_em' => null]);
    pedidoOrigemFicha($semOrigem, ['status' => FichaPedido::EXPIRADO, 'pagamento_id' => null, 'valor' => 999]);
    $pixOntem = pixOrigemFicha($dono);
    $pixOntem->forceFill(['created_at' => now()->subDay()])->save();
    pedidoOrigemFicha($dono, ['status' => FichaPedido::EXPIRADO, 'pagamento_id' => $pixOntem->id, 'pago_em' => null], $this->utm);

    $resposta = $this->actingAs($admin)->get($this->url.'?periodo=hoje')->assertOk()->assertSee('Receita estimada')
        ->assertSee('R$ 100,00')->assertSee('67%')->assertSee('R$ 60,00')->assertSee('Sem origem')
        ->assertSee('ana@example.test')->assertSee('bia@example.test')->assertSee('Copiar e-mail');
    $campanhas = $resposta->viewData('campanhas')->keyBy('campanha');
    expect($campanhas->get('lancamento'))->toMatchArray(['contas' => 0, 'pix_gerados' => 3, 'pix_pagos' => 2])
        ->and((float) $campanhas->get('lancamento')['receita'])->toBe(100.0)
        ->and((int) $campanhas->get('stories')['contas'])->toBe(1)
        ->and((int) $campanhas->get('outra-campanha')['contas'])->toBe(1);
    $desistiram = $resposta->viewData('desistiram')->keyBy('id');
    expect($desistiram)->toHaveCount(2)
        ->and($desistiram->get($expirado->id)->comprou_depois)->toBeTrue()
        ->and($desistiram->get($semCompra->id)->comprou_depois)->toBeFalse();
    $this->get($this->url.'?periodo=hoje&sem_compra=1')->assertOk()->assertSee('bia@example.test')->assertDontSee('ana@example.test');
    $this->get($this->host.'/app/admin/pedidos/'.$expirado->id)->assertOk()
        ->assertSee('google / cpc / lancamento');
    Notification::assertNothingSent();
});
