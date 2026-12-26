<?php

use App\Models\User;
use App\Services\Consultas\Credito\FilaCreditoService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * O atalho do admin para o saldo do portal do ONR.
 *
 * 🔴 Nasceu de um vazamento: o painel de fila de crédito chamava `saldoDisponivel()` dentro do
 * `index()`, ou seja, **cada abertura da tela custava ~R$ 0,20** de chamada `info-conta`. E é uma
 * tela que se recarrega por reflexo — é o que se faz esperando um depósito cair. Dez aberturas num
 * dia de fila cheia viravam R$ 2,00 que ninguém somava.
 *
 * Agora a tela mostra a última leitura COM A IDADE dela (saldo de três horas atrás não responde "o
 * depósito caiu?"), e o número novo vem de um botão explícito.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config()->set('consultas.registradores.login', 'conta@exemplo.com');
    config()->set('consultas.registradores.senha', 'segredo');

    $this->admin = User::factory()->create(['is_admin' => true]);
});

function fakeSaldoOnr(float $saldo): void
{
    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 200,
        'header' => ['billable' => true, 'price' => '0.2'],
        'errors' => null,
        'data' => [['creditos' => 'R$ '.number_format($saldo, 2, ',', '.'), 'normalizado_creditos' => $saldo]],
    ], 200)]);
}

it('abrir o painel NÃO consulta a origem — isso custava dinheiro por refresh', function () {
    fakeSaldoOnr(14.88);

    $this->actingAs($this->admin)->get(route('app.admin.index', ['fila' => 'credito', 'detalhes' => 1]))->assertOk();
    $this->actingAs($this->admin)->get(route('app.admin.index', ['fila' => 'credito', 'detalhes' => 1]))->assertOk();

    Http::assertNothingSent();
});

it('o botão consulta na hora e devolve o saldo ao admin', function () {
    fakeSaldoOnr(14.88);

    $this->actingAs($this->admin)
        ->post('/app/admin/fila-credito/ri_digital/saldo')
        ->assertRedirect()
        ->assertSessionHas('sucesso', fn ($m) => str_contains($m, '14,88'));

    Http::assertSentCount(1);
});

it('a leitura fica em cache — recarregar a tela depois do botão não paga de novo', function () {
    fakeSaldoOnr(76.98);

    $this->actingAs($this->admin)->post('/app/admin/fila-credito/ri_digital/saldo');
    $this->actingAs($this->admin)->get(route('app.admin.index', ['fila' => 'credito', 'detalhes' => 1]))->assertOk()->assertSee('76,98');

    Http::assertSentCount(1);
});

it('não é rota pública — saldo do nosso caixa não é dado de cliente', function () {
    $comum = User::factory()->create(['is_admin' => false]);

    $this->actingAs($comum)->post('/app/admin/fila-credito/ri_digital/saldo')->assertForbidden();
    // Visitante anônimo também leva 403, não redirect de login: o `EnsureAdmin` corta antes. Serve
    // igual — o que não pode é a rota responder o saldo do nosso caixa para quem não é dono dele.
    $this->post('/app/admin/fila-credito/ri_digital/saldo')->assertForbidden();
});

it('provedor desconhecido não vira chamada paga', function () {
    fakeSaldoOnr(14.88);

    $this->actingAs($this->admin)
        ->post('/app/admin/fila-credito/inexistente/saldo')
        ->assertRedirect()
        ->assertSessionHas('erro');

    Http::assertNothingSent();
});

it('"não sei o saldo" não vira R$ 0,00 na tela do admin', function () {
    // Conta corporativa não expõe crédito. Mostrar zero faria o admin achar que o depósito não caiu
    // — e depositar de novo, ou não apertar "processar fila" quando devia.
    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 200,
        'header' => ['billable' => true, 'price' => '0.2'],
        'errors' => null,
        'data' => [['creditos' => null, 'normalizado_creditos' => null]],
    ], 200)]);

    $this->actingAs($this->admin)
        ->post('/app/admin/fila-credito/ri_digital/saldo')
        ->assertSessionHas('aviso');

    expect(app(FilaCreditoService::class)->saldoCacheado('ri_digital')['valor'])->toBeNull();
});
