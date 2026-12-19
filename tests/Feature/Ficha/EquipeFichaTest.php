<?php

use App\Actions\Asaas\ProcessarDepositoAsaas;
use App\Models\AccountInvitation;
use App\Models\AccountMember;
use App\Models\AccountSubscription;
use App\Models\FichaPedido;
use App\Models\RelatorioPedido;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\Ficha\ConviteEquipeFichaNotification;
use App\Notifications\Ficha\PedidoFichaCriadoNotification;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Ficha\AssinaturaFicha;
use App\Services\Ficha\PedidoFichaService;
use App\Services\Subscription\ConcederSaldoService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/** Dono de conta da Ficha (nasce como o comprador: conta própria), com plano e o crédito do mês. */
function equipeDono(string $plano = 'ficha_imobiliaria', string $email = 'imob@exemplo.com'): User
{
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'email' => $email, 'name' => 'Imobiliária', 'sobrenome' => 'Centro',
        'cpf' => '52998224725', 'credits' => 0]);
    app(AccountService::class)->ensureForOwner($u);
    $p = SubscriptionPlan::where('codigo', $plano)->firstOrFail();
    $sub = AccountSubscription::create(['user_id' => $u->id, 'subscription_plan_id' => $p->id, 'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => $p->creditos_inclusos,
        'asaas_subscription_id' => 'sub_'.$u->id, 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);
    app(ConcederSaldoService::class)->conceder($sub->fresh(), primeiraComoCompra: true);

    return $u->fresh();
}

/** Convida pela tela e devolve o link que foi no e-mail. */
function equipeConvidar($test, User $dono, string $email = 'corretor@exemplo.com'): ?string
{
    $url = null;
    $test->actingAs($dono)->post('https://fichadoimovel.com.br/app/equipe/convidar', ['email' => $email]);
    Notification::assertSentOnDemand(ConviteEquipeFichaNotification::class, function ($n, $canais, $quem) use ($email, &$url) {
        if (($quem->routes['mail'] ?? null) === $email) {
            $url = $n->url;
        }

        return true;
    });

    return $url;
}

/** Aceita o convite como visitante (sem sessão) e devolve o colega. */
function equipeAceitar($test, string $url, string $nome = 'Bruno Corretor'): User
{
    Auth::logout();
    $test->post($url, ['nome' => $nome, 'password' => 'segredo123', 'password_confirmation' => 'segredo123', 'aceite_termos' => '1'])->assertRedirect('https://fichadoimovel.com.br/app/pedidos');

    return User::whereRaw('lower(email) = ?', [AccountInvitation::latest('id')->value('email')])->firstOrFail();
}

function equipePedido(): array
{
    return [
        'imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'],
        'vendedor' => ['documento' => '111.444.777-35', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1970-05-10'],
    ];
}

beforeEach(function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    Http::preventStrayRequests();
    Queue::fake();
    Notification::fake();
    config(['services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'x',
        'relatorios.imovel.liberado_para' => 'todos', 'app.ficha_compra' => true]);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => []]),
        '*/v3/customers' => Http::response(['id' => 'cus_e']),
        '*/v3/payments' => Http::response(['id' => 'pay_e', 'status' => 'PENDING', 'billingType' => 'PIX']),
        '*/v3/payments/pay_e/pixQrCode' => Http::response(['success' => true, 'encodedImage' => 'QkFT', 'payload' => '00020101PIX']),
    ]);
    $cat = Mockery::mock(CatalogoFontesAvulsas::class);
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['cnd_federal', 'cndt', 'protestos_resumo']);
    $cat->shouldReceive('aceitaTipo')->andReturn(true);
    $cat->shouldReceive('fonteDe')->andReturn(null);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
    $fonte = Mockery::mock(RegistradoresMatriculaFonte::class);
    $fonte->shouldReceive('contextoPedido')->andReturn(['preco' => ['emolumento' => 44.10]]);
    $fonte->shouldReceive('motivoVendaBloqueada')->andReturn(null);
    $registry = Mockery::mock(FonteRegistry::class)->makePartial();
    $registry->shouldReceive('get')->with('registradores_matricula')->andReturn($fonte);
    app()->instance(FonteRegistry::class, $registry);
    $this->h = 'https://fichadoimovel.com.br';
});

it('o dono convida pelo e-mail e o colega entra na equipe, já com a senha dele', function () {
    $dono = equipeDono();
    $this->actingAs($dono)->get($this->h.'/app/equipe')->assertOk()
        ->assertSee('1 de 3 usuários')->assertSee('name="email"', false)->assertDontSee('—');

    $url = equipeConvidar($this, $dono);
    expect($url)->toStartWith($this->h.'/convite/')
        ->and(AccountInvitation::where('email', 'corretor@exemplo.com')->whereNull('aceito_em')->count())->toBe(1);
    $this->get($this->h.'/app/equipe')->assertSee('corretor@exemplo.com')->assertSee('2 de 3 usuários');

    Auth::logout();
    $tela = $this->get($url)->assertOk()->assertSee('Imobiliária Centro')->assertSee('name="nome"', false)
        ->assertSee('method="POST"', false)->assertSee('type="password"', false);
    expect($tela->headers->get('Referrer-Policy'))->toBe('no-referrer');

    $colega = equipeAceitar($this, $url);
    $this->assertAuthenticatedAs($colega);
    $membro = AccountMember::where('user_id', $colega->id)->firstOrFail();
    expect($colega->origem_cadastro)->toBe('ficha')->and($colega->name)->toBe('Bruno')
        ->and(Illuminate\Support\Facades\Hash::check('segredo123', $colega->password))->toBeTrue()->and($colega->email_verified_at)->not->toBeNull()
        ->and($membro->account->owner_user_id)->toBe($dono->id)->and($membro->papel)->toBe(AccountMember::PAPEL_OPERADOR)
        ->and($colega->accountOwner()->id)->toBe($dono->id);

    // O link vale uma vez só.
    Auth::logout();
    $this->get($url)->assertOk()->assertSee('Este convite venceu, foi cancelado ou já foi usado');
    $this->post($url, ['nome' => 'Outro', 'aceite_termos' => '1'])->assertOk()->assertSee('Este convite venceu, foi cancelado ou já foi usado');
});

it('conta nova pelo convite exige nome, senha e o aceite dos termos', function () {
    $url = equipeConvidar($this, equipeDono());
    Auth::logout();

    $this->post($url, ['nome' => '', 'password' => 'curta'])->assertSessionHasErrors(['nome', 'password', 'aceite_termos']);
    expect(AccountMember::count())->toBe(1);
});

it('o colega pede com o crédito e o saldo do dono; o pedido é da conta e guarda quem pediu', function () {
    $dono = equipeDono();
    $colega = equipeAceitar($this, equipeConvidar($this, $dono));

    $c = app(PedidoFichaService::class)->cotar(equipePedido(), 'posso-comprar', $colega);
    expect($c['nosso'])->toBe(103.2)->and($c['pix'])->toBe(44.1);

    $p = app(PedidoFichaService::class)->criar(equipePedido(), '10.0.0.1', 'teste', 'posso-comprar', $colega);
    expect($p->user_id)->toBe($dono->id)->and($p->autor_user_id)->toBe($colega->id)
        ->and($p->pagamento->user_id)->toBe($dono->id)->and((float) $p->pagamento->valor)->toBe(44.1);
    Notification::assertSentTo($colega, PedidoFichaCriadoNotification::class);
    Notification::assertNotSentTo($dono, PedidoFichaCriadoNotification::class);

    app(ProcessarDepositoAsaas::class)->execute(['id' => 'pay_e', 'status' => 'RECEIVED', 'billingType' => 'PIX',
        'value' => 44.1, 'externalReference' => 'deposito:'.$p->pagamento_id]);
    $r = RelatorioPedido::firstOrFail();
    expect($p->fresh()->status)->toBe(FichaPedido::EM_PRODUCAO)->and($r->user_id)->toBe($dono->id)->and($r->ator_user_id)->toBe($colega->id)
        ->and((float) $dono->fresh()->credito_campanha_restante)->toBe(395.8);

    // Os dois veem o pedido; o dono vê quem pediu.
    $this->actingAs($dono)->get($this->h.'/app/pedidos')->assertSee('Matrícula 555')->assertSee('Quem pediu')->assertSee('Bruno Corretor');
    $this->actingAs($colega)->get($this->h.'/app/pedidos')->assertSee('Matrícula 555')->assertDontSee('Quem pediu');
});

it('o colega não convida, não assina nem cancela o plano', function () {
    $dono = equipeDono();
    $colega = equipeAceitar($this, equipeConvidar($this, $dono));

    expect(App\Support\Ficha\ConsultasAssinante::preco($colega, 'empresas-socio'))->toBe(0.99);
    $this->actingAs($colega)->get($this->h.'/app/equipe')->assertOk()
        ->assertSeeInOrder(['Meu perfil,', 'Bruno Corretor', 'Plano Imobiliária'])
        ->assertSee('imob@exemplo.com')->assertDontSee('name="email"', false);
    $this->post($this->h.'/app/equipe/convidar', ['email' => 'outro@exemplo.com'])->assertSessionHas('status', 'Só o dono da conta convida e remove pessoas da equipe.');
    expect(AccountInvitation::where('email', 'outro@exemplo.com')->exists())->toBeFalse();

    $this->get($this->h.'/app/plano')->assertOk()->assertSee('O plano é do dono da conta')->assertDontSee('Cancelar a assinatura');
    $this->postJson($this->h.'/planos/ficha_rede/assinar', ['aceite_termos' => '1'])->assertStatus(422)
        ->assertJson(['erro' => 'Só o dono da conta assina, troca ou cancela o plano.']);
    expect(fn () => app(AssinaturaFicha::class)->cancelar($colega))->toThrow(RuntimeException::class, 'Só o dono da conta');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/v3/subscriptions'));
});

it('o convite respeita os usuários do plano, e o pendente ocupa lugar', function () {
    $dono = equipeDono();
    equipeConvidar($this, $dono, 'a@exemplo.com');
    equipeConvidar($this, $dono, 'b@exemplo.com');

    $this->post($this->h.'/app/equipe/convidar', ['email' => 'c@exemplo.com'])
        ->assertSessionHas('status', 'Os 3 usuários do seu plano estão em uso. Remova alguém ou troque de plano.');
    expect(AccountInvitation::count())->toBe(2);

    $corretor = equipeDono('ficha_corretor', 'solo@exemplo.com');
    $this->actingAs($corretor)->get($this->h.'/app/equipe')->assertSee('Seu plano tem 1 usuário')->assertSee('Imobiliária')
        ->assertDontSee('name="email"', false);
});

it('não convida e-mail que já tem conta própria, na Ficha ou na OficialData', function () {
    $dono = equipeDono();
    $comprador = User::factory()->create(['origem_cadastro' => 'ficha', 'email' => 'comprador@exemplo.com']);
    app(AccountService::class)->ensureForOwner($comprador);
    User::factory()->create(['email' => 'cliente@oficial.com']);

    foreach (['comprador@exemplo.com', 'Cliente@Oficial.com'] as $email) {
        $this->actingAs($dono)->post($this->h.'/app/equipe/convidar', ['email' => $email])
            ->assertSessionHas('status', 'Este e-mail já tem uma conta própria. Convide outro e-mail.');
    }
    $this->post($this->h.'/app/equipe/convidar', ['email' => 'imob@exemplo.com'])
        ->assertSessionHas('status', 'Este e-mail já está na equipe.');
    expect(AccountInvitation::count())->toBe(0);
});

it('o dono cancela o convite e remove o colega; o colega volta a ter só a própria conta', function () {
    $dono = equipeDono();
    $pendente = equipeConvidar($this, $dono, 'pendente@exemplo.com');
    $colega = equipeAceitar($this, equipeConvidar($this, $dono));

    $convite = AccountInvitation::where('email', 'pendente@exemplo.com')->firstOrFail();
    $this->actingAs($dono)->post($this->h.'/app/equipe/convites/'.$convite->id.'/cancelar')->assertRedirect($this->h.'/app/equipe');
    expect($convite->fresh()->revogado_em)->not->toBeNull();
    Auth::logout();
    $this->get($pendente)->assertSee('Este convite venceu, foi cancelado ou já foi usado');

    $membro = AccountMember::where('user_id', $colega->id)->firstOrFail();
    $donoMembro = AccountMember::where('user_id', $dono->id)->firstOrFail();
    $this->actingAs($dono)->post($this->h.'/app/equipe/membros/'.$donoMembro->id.'/remover')->assertSessionHas('status', 'O dono não sai da própria conta.');
    $this->post($this->h.'/app/equipe/membros/'.$membro->id.'/remover')->assertRedirect($this->h.'/app/equipe');

    expect(AccountMember::where('user_id', $colega->id)->exists())->toBeFalse()
        ->and($colega->fresh()->accountOwner()->id)->toBe($colega->id);

    // Outro dono não mexe na equipe alheia.
    $outro = User::factory()->create(['origem_cadastro' => 'ficha', 'email' => 'outro@exemplo.com']);
    app(AccountService::class)->ensureForOwner($outro);
    $this->actingAs($outro)->post($this->h.'/app/equipe/membros/'.$donoMembro->id.'/remover')->assertNotFound();
});

it('o convite só abre com a venda ligada', function () {
    $url = equipeConvidar($this, equipeDono());
    config(['app.ficha_compra' => false]);
    Auth::logout();

    $this->get($url)->assertNotFound();
    $this->get($this->h.'/app/equipe')->assertNotFound();
});

it('o aviso de pronto vai para quem pediu; se a pessoa saiu da equipe, vai para o dono', function () {
    $dono = equipeDono();
    $colega = equipeAceitar($this, equipeConvidar($this, $dono));
    app(\App\Services\SaldoService::class)->add($dono, 100, 'purchase', 'Depósito');
    $p = app(PedidoFichaService::class)->criar(equipePedido(), '10.0.0.1', 'teste', 'posso-comprar', $colega);
    expect($p->status)->toBe(FichaPedido::EM_PRODUCAO);

    AccountMember::where('user_id', $colega->id)->delete();
    $p->relatorio->update(['status' => RelatorioPedido::STATUS_PRONTO]);
    app(PedidoFichaService::class)->conferir();

    Notification::assertSentTo($dono, \App\Notifications\Ficha\RelatorioFichaProntoNotification::class);
    Notification::assertNotSentTo($colega, \App\Notifications\Ficha\RelatorioFichaProntoNotification::class);
});

it('a página de planos diz quantos usuários cada plano tem', function () {
    $this->get($this->h.'/planos?plano=ficha_entrada')->assertOk()->assertSeeInOrder(['Essencial', '1 usuário', 'Corretor', '1 usuário', 'Imobiliária', '3 usuários', 'Empresarial', '10 usuários']);
});
