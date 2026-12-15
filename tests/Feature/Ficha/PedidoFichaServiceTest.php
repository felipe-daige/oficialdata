<?php

use App\Actions\Asaas\ProcessarDepositoAsaas;
use App\Models\FichaPedido;
use App\Models\MercadoPagoPayment;
use App\Models\RelatorioPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\CompraConfirmadaNotification;
use App\Notifications\Ficha\PedidoFichaAtencaoAdmin;
use App\Notifications\Ficha\RelatorioFichaProntoNotification;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Ficha\PedidoFichaService;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/** Emolumento e trava falsos; nenhuma chamada paga. @param list<?string> $bloqueios */
function fichaFonte(float $emolumento = 44.10, array $bloqueios = [null]): void
{
    $fonte = Mockery::mock(RegistradoresMatriculaFonte::class);
    $fonte->shouldReceive('contextoPedido')->andReturn(['preco' => ['emolumento' => $emolumento]]);
    $fonte->shouldReceive('motivoVendaBloqueada')->andReturn(...$bloqueios);
    $registry = Mockery::mock(FonteRegistry::class)->makePartial();
    $registry->shouldReceive('get')->with('registradores_matricula')->andReturn($fonte);
    app()->instance(FonteRegistry::class, $registry);
}

function fichaDados(array $s = []): array
{
    return array_replace_recursive([
        'imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'],
        'vendedor' => ['documento' => '111.444.777-35', 'nome' => 'MARIA DA SILVA'],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25', 'telefone' => ''],
    ], $s);
}

function fichaCriar(array $s = []): FichaPedido
{
    return app(PedidoFichaService::class)->criar(fichaDados($s), '10.0.0.1', 'teste');
}

function fichaPagar(FichaPedido $p, string $status = 'RECEIVED'): void
{
    app(ProcessarDepositoAsaas::class)->execute(['id' => 'pay_f', 'status' => $status, 'billingType' => 'PIX',
        'value' => $p->valor, 'externalReference' => 'deposito:'.$p->pagamento_id]);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Notification::fake();
    config(['services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'x', 'relatorios.imovel.liberado_para' => 'todos']);
    Http::fake([
        '*/v3/customers?*' => Http::response(['data' => []]),
        '*/v3/customers' => Http::response(['id' => 'cus_f']),
        '*/v3/payments' => Http::response(['id' => 'pay_f', 'status' => 'PENDING', 'billingType' => 'PIX']),
        '*/v3/payments/pay_f/pixQrCode' => Http::response(['success' => true, 'encodedImage' => 'QkFT', 'payload' => '00020101PIX']),
    ]);
    $cat = Mockery::mock(CatalogoFontesAvulsas::class);
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['cnd_federal', 'cndt', 'protestos_resumo']);
    $cat->shouldReceive('aceitaTipo')->andReturn(true);
    $cat->shouldReceive('fonteDe')->andReturn(null);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
    fichaFonte();
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('cota sem criar conta nem cobrança: R$ 129 mais o cartório', function () {
    $c = app(PedidoFichaService::class)->cotar(fichaDados());

    expect($c['nosso'])->toBe(129.0)->and($c['emolumento'])->toBe(44.1)->and($c['total'])->toBe(173.1)
        ->and(User::where('origem_cadastro', 'ficha')->count())->toBe(0)->and(FichaPedido::count())->toBe(0);
    Http::assertNothingSent();
});

it('cria o Pix no valor do servidor, só Pix, e ignora preço vindo de fora', function () {
    $p = fichaCriar(['valor' => 1, 'total' => 1]);

    expect($p->valor)->toBe(173.1)->and($p->emolumento)->toBe(44.1)->and($p->status)->toBe(FichaPedido::AGUARDANDO_PAGAMENTO)
        ->and(strlen($p->token))->toBe(40)->and($p->user->origem_cadastro)->toBe('ficha');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v3/payments') && $r['billingType'] === 'PIX'
        && (float) $r['value'] === 173.1 && ! str_contains($r['description'], 'saldo'));
});

it('o IPTU informado chega ao relatório: a página promete essa parte', function () {
    $vistos = null;
    $r2 = Mockery::mock(App\Services\Relatorios\PedidoRelatorioImovel::class);
    $r2->shouldReceive('orcar')->andReturnUsing(function ($u, $d) use (&$vistos) {
        $vistos = $d;

        return ['preco' => ['nosso' => 129, 'emolumento' => 1, 'total' => 130]];
    });
    app()->instance(App\Services\Relatorios\PedidoRelatorioImovel::class, $r2);
    app(PedidoFichaService::class)->cotar(fichaDados(['iptu_prefeitura' => 'bh', 'iptu_inscricao' => '123']));

    expect($vistos)->toMatchArray(['iptu_prefeitura' => 'bh', 'iptu_inscricao' => '123']);
});

it('venda travada recusa antes do Pix, sem conta e sem vazar o texto interno', function () {
    fichaFonte(44.10, ['Este PDF está em Meus Arquivos.']);

    expect(fn () => fichaCriar())->toThrow(RuntimeException::class, 'Não conseguimos vender');
    expect(FichaPedido::count())->toBe(0)->and(User::where('origem_cadastro', 'ficha')->count())->toBe(0);
    Http::assertNothingSent();
});

it('clicar duas vezes devolve o mesmo pedido e um Pix só', function () {
    expect(fichaCriar()->id)->toBe(fichaCriar()->id)->and(MercadoPagoPayment::count())->toBe(1);
});

it('recusa do Asaas não deixa pedido pendurado', function () {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(['*/v3/customers?*' => Http::response(['data' => [['id' => 'cus_f']]]), '*/v3/payments' => Http::response(['errors' => [['description' => 'Recusado']]], 400)]);

    expect(fn () => fichaCriar())->toThrow(RuntimeException::class);
    expect(FichaPedido::count())->toBe(0);
});

it('pago abre UM relatório, zera o saldo e não manda recibo da OficialData, mesmo com webhook repetido', function () {
    $p = fichaCriar();
    fichaPagar($p);
    fichaPagar($p);
    $p->refresh();

    expect($p->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->pago_em)->not->toBeNull()
        ->and(RelatorioPedido::count())->toBe(1)->and($p->relatorio->preco_cobrado + 0)->toEqual(173.1)
        ->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(0.0)
        ->and(SaldoTransacao::where('type', 'purchase')->count())->toBe(1);
    Notification::assertNotSentTo($p->user, CompraConfirmadaNotification::class);
});

it('webhook repetido depois de pronto não abre outro nem gasta o saldo da conta', function () {
    $p = fichaCriar();
    fichaPagar($p);
    $p->refresh()->relatorio->update(['status' => RelatorioPedido::STATUS_PRONTO]);
    app(SaldoService::class)->add($p->user, 500, 'manual_add', 'saldo do próprio cliente');
    fichaPagar($p);

    expect(RelatorioPedido::count())->toBe(1)->and($p->fresh()->status)->toBe(FichaPedido::EM_PRODUCAO)
        ->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(500.0);
});

it('o relatório aberto pela Ficha leva a marca dela e mantém o resto da composição', function () {
    $p = fichaCriar();
    fichaPagar($p);
    $comp = $p->refresh()->relatorio->composicao;

    expect($p->relatorio->finalidade)->toBe('Análise para compra de imóvel (due diligence imobiliária)');
    expect($comp['marca'])->toBe('ficha')->and($comp['ficha_pedido'])->toBe($p->id)->and(data_get($comp, 'opcoes.imovel.matricula'))->toBe('555')->and(data_get($comp, 'preco.total'))->toEqual(173.1);
});

it('Pronto para anunciar: cota R$ 59 mais o cartório, cobra com o nome dele e abre o relatório no modo leve', function () {
    $svc = app(PedidoFichaService::class);
    expect($svc->cotar(fichaDados(), 'pronto-para-anunciar')['total'])->toBe(103.1);

    $p = $svc->criar(fichaDados(), '10.0.0.1', 'teste', 'pronto-para-anunciar');
    expect($p->produto)->toBe('pronto-para-anunciar')->and($p->valor)->toBe(103.1)->and($p->dados['modo'])->toBe('anunciar');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v3/payments') && str_contains((string) $r['description'], 'Pronto para anunciar'));

    fichaPagar($p);
    $r = $p->refresh()->relatorio;
    expect(data_get($r->composicao, 'opcoes.modo'))->toBe('anunciar')->and((float) $r->preco_cobrado)->toBe(103.1)
        ->and($r->finalidade)->toBe('Análise para anunciar imóvel à venda');
});

it('conta da Ficha tem cliente próprio no Asaas: acha pela referência, nunca pelo CPF digitado', function () {
    $p = fichaCriar();

    Http::assertSent(fn ($r) => $r->method() === 'GET' && str_contains($r->url(), '/v3/customers?')
        && ($r->data()['externalReference'] ?? null) === 'ficha:user:'.$p->user_id);
    Http::assertNotSent(fn ($r) => $r->method() === 'GET' && str_contains($r->url(), '/v3/customers?') && isset($r->data()['cpfCnpj']));
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v3/customers')
        && $r['externalReference'] === 'ficha:user:'.$p->user_id && $r['cpfCnpj'] === '52998224725');
});

it('o CPF digitado na Ficha não vira o cliente do Asaas da conta da OficialData', function () {
    $user = User::factory()->create(['cpf' => '52998224725']);
    $deles = ['id' => 'cus_intruso', 'cpfCnpj' => '52998224725', 'externalReference' => 'ficha:user:9', 'email' => 'intruso@exemplo.com'];
    $garantir = function (array $clientes) use ($user) {
        Http::swap(new Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['*/v3/customers?*' => Http::response(['data' => $clientes]), '*/v3/customers' => Http::response(['id' => 'cus_novo'])]);

        return app(App\Services\Asaas\ClienteAsaas::class)->garantir($user, null);
    };

    // O Asaas lista o mais novo primeiro: o criado pela Ficha não pode ganhar do antigo.
    expect($garantir([$deles, ['id' => 'cus_dele', 'cpfCnpj' => '52998224725', 'externalReference' => 'user:'.$user->id]]))->toBe('cus_dele')
        // Só existe o da Ficha: a conta ganha o próprio, com o e-mail dela.
        ->and($garantir([$deles]))->toBe('cus_novo');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['email'] === $user->email && $r['externalReference'] === 'user:'.$user->id);
});

it('conta da OficialData segue achando o cliente do Asaas pelo CPF', function () {
    $user = User::factory()->create(['cpf' => '52998224725']);
    expect(app(App\Services\Asaas\ClienteAsaas::class)->garantir($user, null))->toBe('cus_f');

    Http::assertSent(fn ($r) => $r->method() === 'GET' && ($r->data()['cpfCnpj'] ?? null) === '52998224725');
});

it('produto que não se vende pela Ficha é recusado no serviço', function () {
    expect(fn () => app(PedidoFichaService::class)->cotar(fichaDados(), 'leilao-do-imovel'))->toThrow(RuntimeException::class);
});

function fichaDadosBens(array $s = []): array
{
    return array_replace_recursive([
        'pessoa' => ['documento' => '111.444.777-35', 'nome' => 'MARIA DA SILVA', 'finalidade' => 'Inventário do meu pai, para achar os imóveis dele.'],
        'ufs' => ['SP'],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25', 'telefone' => ''],
    ], $s);
}

function fichaBensPronto(): void
{
    // Como em produção: R1 e Busca de bens liberados para todos (o phpunit.xml força admin).
    config(['rpa.onr.cobertura_por_uf.SP.valor' => 7.62, 'rpa.onr.cobertura_por_uf.MG.valor' => 14.16,
        'relatorios.bens.liberado_para' => 'todos', 'relatorios.liberado_para' => 'todos']);
    $cat = Mockery::mock(CatalogoFontesAvulsas::class);
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['pesquisa_previa_bens', 'spu_dados_imoveis', 'sigef_parcelas', 'cnd_federal', 'cndt', 'protestos_resumo']);
    $cat->shouldReceive('aceitaTipo')->andReturn(true);
    $cat->shouldReceive('fonteDe')->andReturn(null);
    $cat->shouldReceive('precificar')->andReturnUsing(fn () => ['precos' => [], 'total' => 0.0, 'bruto' => 0.0, 'desconto_reais' => 0.0, 'kit' => null]);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
    $onr = Mockery::mock(App\Services\Rpa\SaldoOnr::class);
    $onr->shouldReceive('comporta')->andReturn(true);
    app()->instance(App\Services\Rpa\SaldoOnr::class, $onr);
}

it('Busca de bens: cota o mesmo preço da OficialData, por estado, com o cartório discriminado', function () {
    fichaBensPronto();
    $svc = app(PedidoFichaService::class);
    $um = $svc->cotar(fichaDadosBens(), 'imoveis-da-pessoa');
    $dois = $svc->cotar(fichaDadosBens(['ufs' => ['SP', 'MG']]), 'imoveis-da-pessoa');
    $oficial = app(App\Services\Relatorios\RelatorioPedidoService::class)->precificar(new User, 'PF', ['SP'], null, 'bens');

    expect($um['total'])->toBe((float) $oficial['total'])->and($um['emolumento'])->toBe(7.62)
        ->and($dois['emolumento'])->toBe(21.78)->and($dois['total'])->toBeGreaterThan($um['total']);
});

it('Busca de bens: cria o Pix, e pago abre o relatório de bens com a marca da Ficha', function () {
    fichaBensPronto();
    $p = app(PedidoFichaService::class)->criar(fichaDadosBens(), '10.0.0.1', 'teste', 'imoveis-da-pessoa');
    expect($p->produto)->toBe('imoveis-da-pessoa')->and($p->dados['tipo'])->toBe('bens')->and($p->emolumento)->toBe(7.62);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v3/payments') && str_contains((string) $r['description'], 'Quais imóveis'));

    fichaPagar($p);
    $r = $p->refresh()->relatorio;
    expect($p->status)->toBe(FichaPedido::EM_PRODUCAO)->and($r->tipo)->toBe('bens')->and($r->ufs)->toBe(['SP'])
        ->and($r->documento)->toBe('11144477735')->and((float) $r->preco_cobrado)->toBe($p->valor)
        ->and(data_get($r->composicao, 'marca'))->toBe('ficha')->and(data_get($r->composicao, 'ficha_pedido'))->toBe($p->id);
});

it('Busca de bens fechada para o público não vende pela Ficha', function () {
    fichaBensPronto();
    config(['relatorios.bens.liberado_para' => 'admin']);

    expect(fn () => app(PedidoFichaService::class)->criar(fichaDadosBens(), '10.0.0.1', 'teste', 'imoveis-da-pessoa'))->toThrow(RuntimeException::class);
    Http::assertNothingSent();
});

it('Busca de bens: sem caixa no cartório recusa antes do Pix', function () {
    fichaBensPronto();
    $onr = Mockery::mock(App\Services\Rpa\SaldoOnr::class);
    $onr->shouldReceive('comporta')->andReturn(false);
    app()->instance(App\Services\Rpa\SaldoOnr::class, $onr);

    expect(fn () => app(PedidoFichaService::class)->criar(fichaDadosBens(), '10.0.0.1', 'teste', 'imoveis-da-pessoa'))->toThrow(RuntimeException::class);
    expect(FichaPedido::count())->toBe(0);
    Http::assertNothingSent();
});

it('o Pix da Ficha sai no valor exato do pedido, mesmo abaixo do depósito mínimo da OficialData', function () {
    app(App\Services\Admin\ComercialParametroService::class)->definir('minimum_deposit', 500, null);
    $p = fichaCriar();

    expect($p->pagamento->valor + 0)->toEqual(173.1);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v3/payments') && (float) $r['value'] === 173.1);
});

it('o depósito comum da OficialData continua exigindo o mínimo', function () {
    app(App\Services\Admin\ComercialParametroService::class)->definir('minimum_deposit', 500, null);
    $u = User::factory()->create(['cpf' => '24971563792']);

    expect(fn () => app(App\Actions\Asaas\CriarDepositoAsaas::class)->execute($u, 173.1, null, 'pix'))->toThrow(RuntimeException::class, 'mínimo');
});

it('o valor exato vale só para Pix: no cartão volta o mínimo de recarga', function () {
    app(App\Services\Admin\ComercialParametroService::class)->definir('minimum_deposit', 500, null);
    $u = User::factory()->create(['cpf' => '24971563792']);

    expect(fn () => app(App\Actions\Asaas\CriarDepositoAsaas::class)->execute($u, 173.1, null, 'cartao', pedidoExato: true))->toThrow(RuntimeException::class, 'mínimo');
});

it('Pix pendente não abre nada', function () {
    $p = fichaCriar();
    fichaPagar($p, 'PENDING');

    expect($p->fresh()->status)->toBe(FichaPedido::AGUARDANDO_PAGAMENTO)->and(RelatorioPedido::count())->toBe(0);
});

it('preço que subiu depois do Pix nunca debita a mais: para e avisa', function () {
    $p = fichaCriar();
    app(SaldoService::class)->add($p->user, 500, 'manual_add', 'saldo do próprio cliente');
    fichaFonte(60.00);
    fichaPagar($p);

    expect($p->fresh()->status)->toBe(FichaPedido::ATENCAO)->and(RelatorioPedido::count())->toBe(0)
        ->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(673.1);
    Notification::assertSentTo($this->admin, PedidoFichaAtencaoAdmin::class);
});

it('venda travada entre o Pix e a abertura para e avisa, sem quebrar o webhook', function () {
    $p = fichaCriar();
    fichaFonte(44.10, ['Este PDF está em Meus Arquivos.']);
    fichaPagar($p);

    expect($p->fresh()->status)->toBe(FichaPedido::ATENCAO)->and($p->fresh()->pago_em)->not->toBeNull()
        ->and(MercadoPagoPayment::sole()->credited_at)->not->toBeNull()->and(RelatorioPedido::count())->toBe(0);
    Notification::assertSentTo($this->admin, PedidoFichaAtencaoAdmin::class);
});

it('relatório igual já aberto não engole o segundo pagamento', function () {
    $p = fichaCriar();
    RelatorioPedido::create(['user_id' => $p->user_id, 'tipo' => 'imovel', 'documento' => '11144477735', 'tipo_pessoa' => 'PF', 'finalidade' => 'x',
        'status' => RelatorioPedido::STATUS_FILA, 'composicao' => ['opcoes' => ['imovel' => fichaDados()['imovel']]]]);
    fichaPagar($p);

    expect($p->fresh()->status)->toBe(FichaPedido::ATENCAO)->and($p->fresh()->relatorio_pedido_id)->toBeNull();
});

it('pagamento que não é da Ficha segue como sempre, com recibo', function () {
    $u = User::factory()->create(['cpf' => '24971563792']);
    $pay = MercadoPagoPayment::create(['user_id' => $u->id, 'gateway' => 'asaas', 'tipo' => 'avulso', 'pacote' => 'custom', 'status' => 'pending',
        'valor' => 100, 'creditos' => 100, 'idempotency_key' => 'k1']);
    app(ProcessarDepositoAsaas::class)->execute(['id' => 'pay_o', 'status' => 'RECEIVED', 'billingType' => 'PIX', 'value' => 100, 'externalReference' => 'deposito:'.$pay->id]);

    Notification::assertSentTo($u, CompraConfirmadaNotification::class);
    expect(app(SaldoService::class)->getBalance($u->fresh()))->toEqual(100.0);
});

it('com a Ficha desligada, depósito e scheduler não dependem da tabela nova', function () {
    config(['app.ficha_url' => '']);
    Illuminate\Support\Facades\Schema::drop('ficha_pessoa_pedidos'); // depende de ficha_pedidos (página Pessoas)
    Illuminate\Support\Facades\Schema::drop('ficha_pedidos');
    $u = User::factory()->create(['cpf' => '24971563792']);
    $pay = MercadoPagoPayment::create(['user_id' => $u->id, 'gateway' => 'asaas', 'tipo' => 'avulso', 'pacote' => 'custom', 'status' => 'pending',
        'valor' => 100, 'creditos' => 100, 'idempotency_key' => 'k2']);
    app(ProcessarDepositoAsaas::class)->execute(['id' => 'pay_d', 'status' => 'RECEIVED', 'billingType' => 'PIX', 'value' => 100, 'externalReference' => 'deposito:'.$pay->id]);

    expect(app(SaldoService::class)->getBalance($u->fresh()))->toEqual(100.0);
    Notification::assertSentTo($u, CompraConfirmadaNotification::class);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
});

it('com a Ficha ligada e a tabela ausente, o depósito segue com recibo e o conferir não quebra', function () {
    Illuminate\Support\Facades\Schema::drop('ficha_pessoa_pedidos'); // depende de ficha_pedidos (página Pessoas)
    Illuminate\Support\Facades\Schema::drop('ficha_pedidos');
    $u = User::factory()->create(['cpf' => '24971563792']);
    $pay = MercadoPagoPayment::create(['user_id' => $u->id, 'gateway' => 'asaas', 'tipo' => 'avulso', 'pacote' => 'custom', 'status' => 'pending',
        'valor' => 100, 'creditos' => 100, 'idempotency_key' => 'k3']);
    app(ProcessarDepositoAsaas::class)->execute(['id' => 'pay_t', 'status' => 'RECEIVED', 'billingType' => 'PIX', 'value' => 100, 'externalReference' => 'deposito:'.$pay->id]);

    expect(app(SaldoService::class)->getBalance($u->fresh()))->toEqual(100.0);
    Notification::assertSentTo($u, CompraConfirmadaNotification::class);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
});

it('pagamento creditado e depois devolvido não abre relatório com o saldo de outra compra', function () {
    $p = fichaCriar();
    app(SaldoService::class)->add($p->user, 500, 'manual_add', 'saldo do próprio cliente');
    $p->pagamento->update(['status' => MercadoPagoPayment::STATUS_REFUNDED, 'credited_at' => now()]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect(RelatorioPedido::count())->toBe(0)->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(500.0);
});

it('relatório parado pedindo dado ou parado há horas avisa o admin uma vez, sem mudar o que o comprador vê', function (string $situacao) {
    $p = fichaCriar();
    fichaPagar($p);
    $p->refresh();
    if ($situacao === 'dados') {
        $p->relatorio->update(['status' => RelatorioPedido::STATUS_AGUARDANDO_DADOS, 'erro' => 'Informe a data.']);
    } else {
        FichaPedido::whereKey($p->id)->update(['pago_em' => now()->subHours(13)]);
    }
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect($p->fresh()->status)->toBe(FichaPedido::EM_PRODUCAO);
    Notification::assertSentToTimes($this->admin, PedidoFichaAtencaoAdmin::class, 1);
})->with(['dados', 'horas']);

it('pedido em atenção que depois fica pronto avisa o comprador', function () {
    $p = fichaCriar();
    fichaPagar($p);
    $p->refresh();
    FichaPedido::whereKey($p->id)->update(['status' => FichaPedido::ATENCAO]);
    $p->relatorio->update(['status' => RelatorioPedido::STATUS_PRONTO]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect($p->fresh()->status)->toBe(FichaPedido::PRONTO);
    Notification::assertSentToTimes($p->user, RelatorioFichaProntoNotification::class, 1);
});

it('sobra no saldo quando fica pronto avisa o admin para devolver', function () {
    $p = fichaCriar();
    fichaPagar($p);
    $p->refresh()->relatorio->update(['status' => RelatorioPedido::STATUS_PRONTO]);
    app(SaldoService::class)->add($p->user, 14.90, 'relatorio_estorno', 'leitura não entregue');
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    Notification::assertSentTo($this->admin, PedidoFichaAtencaoAdmin::class, fn ($n) => str_contains((string) $n->motivo, '14,90'));
});

it('relatório que falha diz ao admin quanto já voltou ao saldo', function () {
    $p = fichaCriar();
    fichaPagar($p);
    $p->refresh();
    app(SaldoService::class)->add($p->user, 129.00, 'relatorio_estorno', 'serviço não entregue');
    $p->relatorio->update(['status' => RelatorioPedido::STATUS_FALHOU, 'erro' => 'x', 'composicao' => ['estorno_reconciliacao' => ['motivo' => 'x']]]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    Notification::assertSentTo($this->admin, PedidoFichaAtencaoAdmin::class,
        fn ($n) => str_contains((string) $n->motivo, 'R$ 129,00') && str_contains((string) $n->motivo, 'conferência'));
});

it('Pix não pago em 24 h expira e cancela a cobrança; pago depois disso vira atenção', function () {
    Http::fake(['*/v3/payments/pay_f' => Http::response(['deleted' => true])]);
    $p = fichaCriar();
    FichaPedido::whereKey($p->id)->update(['created_at' => now()->subHours(25)]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect($p->fresh()->status)->toBe(FichaPedido::EXPIRADO);
    Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/v3/payments/pay_f'));

    fichaPagar($p);
    expect($p->fresh()->status)->toBe(FichaPedido::ATENCAO)->and(RelatorioPedido::count())->toBe(0);
});

it('teto diário de pedidos novos protege contra robô', function () {
    config(['app.ficha_teto_pedidos_dia' => 1]);
    fichaCriar();

    expect(fn () => fichaCriar(['comprador' => ['email' => 'outra@exemplo.com', 'documento' => '11222333000181']]))->toThrow(RuntimeException::class, 'Muitos pedidos');
});

it('relatório pronto avisa o comprador uma vez; falho para e avisa o admin da devolução', function () {
    $p = fichaCriar();
    fichaPagar($p);
    $p->refresh()->relatorio->update(['status' => RelatorioPedido::STATUS_PRONTO]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect($p->fresh()->status)->toBe(FichaPedido::PRONTO);
    Notification::assertSentToTimes($p->user, RelatorioFichaProntoNotification::class, 1);

    FichaPedido::whereKey($p->id)->update(['status' => FichaPedido::EM_PRODUCAO]);
    $p->relatorio->update(['status' => RelatorioPedido::STATUS_FALHOU, 'erro' => 'x']);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect($p->fresh()->status)->toBe(FichaPedido::ATENCAO);
    Notification::assertSentTo($this->admin, PedidoFichaAtencaoAdmin::class);
});

it('conferência retoma o pago que o webhook não conseguiu abrir', function () {
    $p = fichaCriar();
    app(SaldoService::class)->add($p->user, $p->valor, 'purchase', 'x');
    $p->pagamento->update(['status' => MercadoPagoPayment::STATUS_APPROVED, 'credited_at' => now()]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect($p->fresh()->status)->toBe(FichaPedido::EM_PRODUCAO)->and(RelatorioPedido::count())->toBe(1);
});

it('no papel oficialdata o documento avulso recusa antes do Pix', function () {
    expect(fn () => app(PedidoFichaService::class)->cotar(['imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']], 'documento-matricula'))
        ->toThrow(RuntimeException::class, 'Este documento ainda não está à venda.');
});

it('no papel oficialdata a cadeia dominial recusa antes de pedir o orçamento', function () {
    expect(fn () => app(PedidoFichaService::class)->pedirOrcamento(['imovel' => ['matricula' => '1000', 'cartorio' => '1', 'municipio' => 'Taquaritinga', 'uf' => 'SP'],
        'comprador' => ['nome' => 'Ana', 'email' => 'ana@exemplo.com', 'documento' => '52998224725']], '10.0.0.1', 'teste'))
        ->toThrow(RuntimeException::class, 'Este documento ainda não está à venda.');
    expect(App\Models\FichaPedido::count())->toBe(0);
});

it('no papel oficialdata o Posso alugar? recusa antes do Pix', function () {
    $dados = ['pessoa' => ['documento' => '529.982.247-25', 'nome' => 'PEDRO'], 'uf' => 'MS', 'aluguel' => 2500,
        'comprador' => fichaDados()['comprador']];
    expect(fn () => app(PedidoFichaService::class)->criar($dados, null, null, 'posso-alugar'))->toThrow(RuntimeException::class, 'Este relatório ainda não está à venda.');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/v3/payments'));
    expect(FichaPedido::count())->toBe(0);
});

/* Vigia até a escritura: a cotação leva a data e o celular; o acompanhamento manda um e-mail por aviso novo. */

it('cotação do vigia leva ao motor o imóvel, os vendedores, a data e o celular', function () {
    $motor = Mockery::mock(App\Services\Ficha\Motor\MotorRelatorios::class);
    $motor->shouldReceive('orcar')->once()->with(Mockery::any(), Mockery::on(fn ($p) => $p === [
        'modo' => 'vigia',
        'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Belo Horizonte', 'uf' => 'MG'],
        'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA'], ['documento' => '52998224725', 'nome' => 'JOSE DA SILVA']],
        'escritura_em' => '2026-12-28',
        'aviso' => ['telefone' => '67999844366'],
    ]))->andReturn(['nosso' => 68.0, 'emolumento' => 60.0, 'total' => 128.0]);
    app()->instance(App\Services\Ficha\Motor\MotorRelatorios::class, $motor);

    $c = app(PedidoFichaService::class)->cotar(['imovel' => ['matricula' => ' 48213 ', 'cartorio' => '4', 'municipio' => 'Belo Horizonte', 'uf' => 'mg'],
        'vendedores' => [['documento' => '111.444.777-35', 'nome' => 'MARIA DA SILVA'], ['documento' => '529.982.247-25', 'nome' => 'JOSE DA SILVA']],
        'escritura_em' => '2026-12-28', 'aviso' => ['telefone' => '(67) 99984-4366'], 'comprador' => ['nome' => 'x']], 'vigia-ate-a-escritura');

    expect($c['total'])->toBe(128.0);
});

function vigiaFichaPedido(User $u): FichaPedido
{
    return FichaPedido::create(['token' => Illuminate\Support\Str::random(40), 'produto' => 'vigia-ate-a-escritura', 'user_id' => $u->id, 'autor_user_id' => $u->id,
        'status' => FichaPedido::EM_PRODUCAO, 'dados' => ['modo' => 'vigia', 'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Belo Horizonte', 'uf' => 'MG'],
            'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA']], 'escritura_em' => '2027-01-29'],
        'valor' => 109.0, 'emolumento' => 60.0, 'protocolo_oficialdata' => 777, 'pago_em' => now()->subDays(20)]);
}

function vigiaFichaMotor(array &$alertas): void
{
    $motor = Mockery::mock(App\Services\Ficha\Motor\MotorRelatorios::class);
    $motor->shouldReceive('situacao')->andReturnUsing(function () use (&$alertas) {
        return ['status' => 'vigiando', 'motivo' => null, 'em_conferencia' => false, 'fiador_conferencia' => false, 'fiador_tardio' => false,
            'devolvido' => 0.0, 'preco' => 109.0, 'devolvido_cartorio' => 0.0, 'etapa' => 'vigia', 'resultado' => null, 'orcamento' => null,
            'vigia' => ['escritura_em' => '2027-01-29', 'proxima_rodada' => '2026-12-22T13:00:00+00:00', 'rodadas' => [], 'alertas' => $alertas]];
    });
    app()->instance(App\Services\Ficha\Motor\MotorRelatorios::class, $motor);
}

it('vigiando: aviso novo manda um e-mail, repetido nenhum, e semanas vigiando não avisam o admin', function () {
    $u = User::factory()->create(['origem_cadastro' => 'ficha']);
    $p = vigiaFichaPedido($u);
    $alertas = [['id' => 'a1', 'tipo' => 'processo', 'vendedor' => 'MARIA DA SILVA', 'texto' => 'MARIA DA SILVA: processo que não aparecia na primeira consulta.', 'data' => '2026-12-15T13:05:00+00:00']];
    vigiaFichaMotor($alertas);

    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->travel(16)->minutes();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    Notification::assertSentToTimes($u, App\Notifications\Ficha\VigiaAlertaFichaNotification::class, 1);
    Notification::assertNotSentTo($this->admin, PedidoFichaAtencaoAdmin::class);
    expect($p->fresh()->status)->toBe(FichaPedido::EM_PRODUCAO)
        ->and(data_get($p->fresh()->dados, 'vigia_avisados'))->toBe(['a1'])
        ->and(data_get($p->fresh()->dados, 'motor.vigia.escritura_em'))->toBe('2027-01-29');

    $alertas[] = ['id' => 'a2', 'tipo' => 'protesto', 'vendedor' => 'MARIA DA SILVA', 'texto' => 'MARIA DA SILVA: protesto que não aparecia na primeira consulta.', 'data' => '2026-12-22T13:05:00+00:00'];
    $this->travel(16)->minutes();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    Notification::assertSentToTimes($u, App\Notifications\Ficha\VigiaAlertaFichaNotification::class, 2);
});

it('vigiando é lido de 15 em 15 minutos, não a cada minuto', function () {
    $u = User::factory()->create(['origem_cadastro' => 'ficha']);
    vigiaFichaPedido($u);
    $alertas = [];
    $motor = Mockery::mock(App\Services\Ficha\Motor\MotorRelatorios::class);
    $motor->shouldReceive('situacao')->twice()->andReturn(['status' => 'vigiando', 'motivo' => null, 'em_conferencia' => false, 'devolvido' => 0.0,
        'preco' => 109.0, 'devolvido_cartorio' => 0.0, 'etapa' => 'vigia', 'resultado' => null, 'orcamento' => null, 'vigia' => ['alertas' => []]]);
    app()->instance(App\Services\Ficha\Motor\MotorRelatorios::class, $motor);

    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->travel(5)->minutes();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->travel(11)->minutes();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
});
