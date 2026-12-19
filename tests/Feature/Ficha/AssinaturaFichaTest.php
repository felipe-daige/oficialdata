<?php

use App\Actions\Asaas\CriarAssinaturaAsaas;
use App\Actions\Asaas\ProcessarCobrancaAsaas;
use App\Actions\Asaas\ProcessarDepositoAsaas;
use App\Models\AccountSubscription;
use App\Models\FichaPedido;
use App\Models\RelatorioPedido;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\AssinaturaRenovadaNotification;
use App\Notifications\Ficha\AssinaturaFichaNotification;
use App\Notifications\Ficha\PedidoFichaAtencaoAdmin;
use App\Notifications\Ficha\RelatorioFichaProntoNotification;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Ficha\AssinaturaFicha;
use App\Services\Ficha\PedidoFichaService;
use App\Services\SaldoService;
use App\Services\Subscription\ConcederSaldoService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function planoFichaConta(array $s = []): User
{
    return User::factory()->create($s + ['origem_cadastro' => 'ficha', 'email' => 'imob@exemplo.com', 'cpf' => '52998224725', 'credits' => 0]);
}

function planoFichaAtivo(User $u, string $codigo = 'ficha_corretor'): AccountSubscription
{
    $plan = SubscriptionPlan::where('codigo', $codigo)->firstOrFail();

    return AccountSubscription::create(['user_id' => $u->id, 'subscription_plan_id' => $plan->id, 'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => $plan->creditos_inclusos,
        'asaas_subscription_id' => 'sub_f', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);
}

function planoFichaConceder(AccountSubscription $sub, bool $primeira = false): void
{
    app(ConcederSaldoService::class)->conceder($sub->fresh(), primeiraComoCompra: $primeira);
}

/** Pedido do "Posso comprar?" sem os dados de comprador: quem pede logado não os preenche. */
function planoFichaPedido(): array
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
        '*/v3/customers' => Http::response(['id' => 'cus_f']),
        '*/v3/payments' => Http::response(['id' => 'pay_f', 'status' => 'PENDING', 'billingType' => 'PIX']),
        '*/v3/payments/pay_f/pixQrCode' => Http::response(['success' => true, 'encodedImage' => 'QkFT', 'payload' => '00020101PIX']),
        '*/v3/payments/pay_sub' => Http::response(['id' => 'pay_sub', 'subscription' => 'sub_novo', 'status' => 'RECEIVED', 'value' => 149,
            'billingType' => 'PIX', 'dueDate' => now('America/Sao_Paulo')->toDateString()]),
        '*/v3/subscriptions' => Http::response(['id' => 'sub_novo', 'status' => 'ACTIVE']),
        '*/v3/subscriptions/sub_novo/payments*' => Http::response(['data' => [['id' => 'pay_sub', 'status' => 'PENDING', 'invoiceUrl' => 'https://www.asaas.com/i/novo']]]),
        '*/v3/subscriptions/sub_f' => Http::response(['deleted' => true, 'id' => 'sub_f']),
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

it('os quatro planos da Ficha: preço, crédito, usuários e desconto, fora da vitrine da OficialData', function () {
    $planos = app(AssinaturaFicha::class)->planos();

    expect($planos->pluck('codigo')->all())->toBe(['ficha_entrada', 'ficha_corretor', 'ficha_imobiliaria', 'ficha_rede'])
        ->and($planos->map(fn ($p) => [$p->preco_mensal_centavos, (float) $p->creditos_inclusos, $p->assentos_inclusos, (float) $p->capability('margem_avulsa')['valor']])->all())
        ->toEqual([[9900, 129.0, 1, 10.0], [14900, 199.0, 1, 15.0], [34900, 499.0, 3, 20.0], [79900, 1199.0, 10, 25.0]])
        ->and(SubscriptionPlan::allActive()->pluck('codigo')->intersect(AssinaturaFicha::PLANOS)->all())->toBe([]);
});

it('a mensalidade vira crédito do plano, que não é saldo próprio e vence em uns 60 dias', function () {
    $u = planoFichaConta();
    $sub = planoFichaAtivo($u);
    planoFichaConceder($sub, primeira: true);
    $u->refresh();

    expect((float) $u->credits)->toBe(199.0)->and((float) $u->credito_campanha_restante)->toBe(199.0)
        ->and($u->credito_campanha_expira_em->between(now()->addDays(58), now()->addDays(63)))->toBeTrue()
        ->and((float) $sub->fresh()->creditos_inclusos_saldo)->toBe(0.0)
        ->and($sub->fresh()->proximo_grant_em)->not->toBeNull();
});

it('o crédito que sobra passa para o mês seguinte e o de antes disso vence', function () {
    $u = planoFichaConta();
    $sub = planoFichaAtivo($u);
    planoFichaConceder($sub, primeira: true);
    expect(app(SaldoService::class)->debitar($u->fresh(), 50, 'consulta_lote', 'teste'))->not->toBeFalse();
    planoFichaConceder($sub);
    expect((float) $u->fresh()->credito_campanha_restante)->toBe(348.0);

    planoFichaConceder($sub);
    $u->refresh();

    expect((float) $u->credito_campanha_restante)->toBe(398.0)->and((float) $u->credits)->toBe(398.0)
        ->and((float) $u->credito_campanha_expirado)->toBe(149.0);
});

it('assinante cota com o desconto do plano, e o crédito nunca paga a taxa do cartório: ela vai para o Pix', function () {
    $u = planoFichaConta();
    planoFichaConceder(planoFichaAtivo($u), primeira: true);

    $c = app(PedidoFichaService::class)->cotar(planoFichaPedido(), 'posso-comprar', $u);
    expect($c['nosso'])->toBe(109.65)->and($c['emolumento'])->toBe(44.1)->and($c['total'])->toBe(153.75)->and($c['pix'])->toBe(44.1);

    $p = app(PedidoFichaService::class)->criar(planoFichaPedido(), '10.0.0.1', 'teste', 'posso-comprar', $u);
    expect($p->status)->toBe(FichaPedido::AGUARDANDO_PAGAMENTO)->and($p->valor)->toBe(153.75)->and((float) $p->pagamento->valor)->toBe(44.1);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v3/payments') && (float) $r['value'] === 44.1);

    app(ProcessarDepositoAsaas::class)->execute(['id' => 'pay_f', 'status' => 'RECEIVED', 'billingType' => 'PIX',
        'value' => 44.1, 'externalReference' => 'deposito:'.$p->pagamento_id]);
    $u->refresh();

    expect($p->fresh()->status)->toBe(FichaPedido::EM_PRODUCAO)->and(RelatorioPedido::count())->toBe(1)
        ->and((float) $u->credito_campanha_restante)->toBe(89.35)->and((float) $u->credits)->toBe(89.35);
});

it('assinante com crédito e saldo que cobrem tudo pede sem Pix, o relatório abre na hora e a sobra não vira alerta', function () {
    $u = planoFichaConta();
    planoFichaConceder(planoFichaAtivo($u), primeira: true);
    app(SaldoService::class)->add($u, 50, 'purchase', 'Depósito');

    expect(app(PedidoFichaService::class)->cotar(planoFichaPedido(), 'posso-comprar', $u)['pix'])->toBe(0.0);
    $p = app(PedidoFichaService::class)->criar(planoFichaPedido(), '10.0.0.1', 'teste', 'posso-comprar', $u);
    $u->refresh();

    expect($p->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->pagamento_id)->toBeNull()->and($p->relatorio_pedido_id)->not->toBeNull()
        ->and((float) $u->credits)->toBe(95.25)->and((float) $u->credito_campanha_restante)->toBe(89.35);
    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/v3/payments'));

    $admin = User::factory()->create(['is_admin' => true]);
    $p->relatorio->update(['status' => RelatorioPedido::STATUS_PRONTO]);
    app(PedidoFichaService::class)->conferir();
    Notification::assertSentTo($u, RelatorioFichaProntoNotification::class);
    Notification::assertNotSentTo($admin, PedidoFichaAtencaoAdmin::class);
});

it('assinar abre a fatura no Asaas com o nome da Ficha e o plano na referência', function () {
    $u = planoFichaConta();

    expect(app(AssinaturaFicha::class)->assinar($u, 'ficha_corretor'))->toBe('https://www.asaas.com/i/novo');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v3/subscriptions') && (float) $r['value'] === 149.0
        && $r['cycle'] === 'MONTHLY' && str_starts_with($r['description'], 'Ficha do Imóvel')
        && $r['externalReference'] === "user:{$u->id}|plano:ficha_corretor|ciclo:mensal");
});

it('plano da Ficha não se assina pela OficialData, nem plano da OficialData pela Ficha', function () {
    $od = User::factory()->create(['cpf' => '52998224725']);

    expect(fn () => app(CriarAssinaturaAsaas::class)->execute($od, 'ficha_corretor', 'mensal', '52998224725'))->toThrow(RuntimeException::class)
        ->and(fn () => app(AssinaturaFicha::class)->assinar(planoFichaConta(), 'essencial'))->toThrow(RuntimeException::class);
    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/v3/subscriptions'));
});

it('mensalidade paga ativa o plano, dá o crédito e manda o e-mail com a marca da Ficha', function () {
    $u = planoFichaConta();
    Http::fake(['*/v3/subscriptions/sub_novo' => Http::response(['id' => 'sub_novo', 'value' => 149, 'cycle' => 'MONTHLY',
        'externalReference' => "user:{$u->id}|plano:ficha_corretor|ciclo:mensal"])]);

    $pagamento = app(ProcessarCobrancaAsaas::class)->execute('pay_sub');
    $creditadoEm = $pagamento->credited_at;
    expect($creditadoEm)->not->toBeNull();
    $this->travel(1)->minute();
    expect(app(ProcessarCobrancaAsaas::class)->execute('pay_sub')->credited_at->equalTo($creditadoEm))->toBeTrue();

    $sub = AccountSubscription::where('user_id', $u->id)->firstOrFail();
    expect($sub->status)->toBe(AccountSubscription::STATUS_ATIVA)->and($sub->plan->codigo)->toBe('ficha_corretor')
        ->and((float) $u->fresh()->credito_campanha_restante)->toBe(199.0);
    Notification::assertSentTo($u, AssinaturaFichaNotification::class);
    Notification::assertNotSentTo($u, AssinaturaRenovadaNotification::class);
});

it('a página de planos mostra os quatro; com a venda desligada ela não existe', function () {
    $r = $this->get($this->h.'/planos?plano=ficha_entrada')->assertOk()->assertSee('Essencial')->assertSee('Corretor')->assertSee('Imobiliária')->assertSee('Empresarial')
        ->assertSee('R$ 99')->assertSee('R$ 1.199');
    expect($r->getContent())->not->toContain('—');

    config(['app.ficha_compra' => false]);
    $this->get($this->h.'/planos')->assertNotFound();
});

it('a contratação mostra a mensalidade e o crédito total vigentes sem somar um bônus', function () {
    SubscriptionPlan::where('codigo', 'ficha_corretor')->update(['preco_mensal_centavos' => 15900, 'creditos_inclusos' => 203]);
    $this->get($this->h.'/planos?plano=ficha_corretor')->assertOk()
        ->assertSeeInOrder(['Recomendado', '>Corretor<', 'R$ 159', 'Crédito mensal total', 'R$ 203', 'data-plano="ficha_corretor"'], false)
        ->assertDontSee('extras todo mês')->assertDontSee('extras por mês');
});

it('visitante assina: cria a conta da Ficha e vai para a fatura do Asaas', function () {
    $this->postJson($this->h.'/planos/ficha_corretor/assinar', [
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25'], 'aceite_termos' => '1',
    ])->assertOk()->assertJson(['url' => 'https://www.asaas.com/i/novo']);

    expect(User::where('email', 'ana@exemplo.com')->value('origem_cadastro'))->toBe('ficha');
});

it('Meu plano pede login, mostra o crédito e cancela no fim do período', function () {
    $this->get($this->h.'/app/plano')->assertRedirect($this->h.'/entrar');

    $u = planoFichaConta();
    $sub = planoFichaAtivo($u);
    planoFichaConceder($sub, primeira: true);
    $this->actingAs($u)->get($this->h.'/app/plano')->assertOk()->assertSee('Corretor')->assertSee('R$ 199,00')->assertSee('Cancelar');

    $this->actingAs($u)->post($this->h.'/app/plano/cancelar')->assertRedirect($this->h.'/app/plano');
    expect($sub->fresh()->cancelamentoAgendado())->toBeTrue();
});

it('assinante logado pede sem preencher os dados de comprador', function () {
    $u = planoFichaConta();
    planoFichaConceder(planoFichaAtivo($u), primeira: true);

    $this->actingAs($u)->postJson($this->h.'/produtos/posso-comprar/cotar', planoFichaPedido())
        ->assertOk()->assertJson(['total' => 'R$ 153,75', 'pix' => 'R$ 44,10']);
    $this->actingAs($u)->postJson($this->h.'/produtos/posso-comprar/pagar', planoFichaPedido() + ['aceite_termos' => '1', 'aceite_interesse' => '1'])
        ->assertOk()->assertJsonStructure(['url']);

    expect(FichaPedido::where('user_id', $u->id)->count())->toBe(1)->and(User::where('origem_cadastro', 'ficha')->count())->toBe(1);
});

it('recusa CPF e telefone inválidos do comprador antes de abrir a assinatura', function () {
    $this->mock(AssinaturaFicha::class)->shouldNotReceive('assinar');

    $this->postJson($this->h.'/planos/ficha_corretor/assinar', [
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '52998224726', 'telefone' => '1234'],
        'aceite_termos' => '1',
    ])->assertUnprocessable()->assertJsonValidationErrors(['comprador.documento', 'comprador.telefone']);
});
