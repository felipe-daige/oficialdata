<?php

use App\Actions\Asaas\ProcessarDepositoAsaas;
use App\Models\AccountSubscription;
use App\Models\FichaPedido;
use App\Models\RelatorioPedido;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\Ficha\PedidoFichaAtencaoAdmin;
use App\Notifications\Ficha\RelatorioFichaProntoNotification;
use App\Services\Ficha\PedidoFichaService;
use App\Services\Relatorios\PedidoRelatorioImovel;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\SaldoService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/* Papel ficha: todo relatório sai pela API da OficialData, nunca pelo motor deste processo. */

function motorResposta(array $data, int $code = 200): array
{
    return ['code' => $code, 'header' => ['price' => 0, 'billable' => false], 'data' => [$data], 'errors' => []];
}

/** A API falsa: lê o estado de `$GLOBALS['motor']`, que cada teste muda no meio do caminho. */
function motorApi(array $s = []): void
{
    $GLOBALS['motor'] = array_replace($GLOBALS['motor'], $s);
}

function motorDados(array $s = []): array
{
    return array_replace_recursive(['imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'],
        'vendedor' => ['documento' => '111.444.777-35', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1970-01-01'],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25', 'telefone' => '']], $s);
}

function motorPagar(FichaPedido $p): void
{
    app(ProcessarDepositoAsaas::class)->execute(['id' => 'pay_f', 'status' => 'RECEIVED', 'billingType' => 'PIX',
        'value' => $p->valor, 'externalReference' => 'ficha:deposito:'.$p->pagamento_id]);
}

function motorPedido(): FichaPedido
{
    $p = app(PedidoFichaService::class)->criar(motorDados(), '10.0.0.1', 'teste');
    motorPagar($p);

    return $p->refresh();
}

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    config(['app.papel' => 'ficha', 'app.ficha_compra' => true, 'app.ficha_motor.url' => 'https://motor.teste', 'app.ficha_motor.token' => 'tok',
        'services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'x']);
    $GLOBALS['motor'] = ['orcamento' => ['nosso' => 129.0, 'emolumento' => 44.1, 'total' => 173.1, 'desconto_sobre' => 129.0, 'piso' => 8.0, 'liberado' => true, 'motivo' => null],
        'pedir' => [202, motorResposta(['protocolo' => '900', 'status' => 'fila'], 202)], 'cair' => false,
        'cotacao' => ['cotacao' => 77, 'status' => 'cotada', 'taxa' => 39.9, 'execucao' => 0.0, 'nosso' => 39.9, 'emolumento' => 57.57, 'total' => 97.47,
            'desconto_sobre' => 39.9, 'piso' => 19.9, 'versao' => 'v1', 'prazo' => 'em até 5 dias úteis', 'liberado' => true, 'motivo' => null],
        'pedir_cert' => [202, motorResposta(['protocolo' => '900', 'status' => 'processando'], 202)],
        'pedir_cadeia' => [202, motorResposta(['protocolo' => '900', 'referencia' => 'x', 'status' => 'aguardando_orcamento'], 202)],
        'aprovar' => [202, motorResposta(['protocolo' => '900', 'status' => 'processando'], 202)],
        'status' => ['protocolo' => '900', 'status' => 'processando', 'motivo' => null, 'devolvido' => 0, 'preco' => 173.1, 'em_conferencia' => false, 'documento_url' => null, 'documento_expira_em' => null]];
    Http::preventStrayRequests();
    Http::fake(function ($r) {
        $u = $r->url();
        $m = $GLOBALS['motor'];
        if (str_starts_with($u, 'https://motor.teste') && $m['cair']) {
            throw new ConnectionException('fora do ar');
        }

        return match (true) {
            str_ends_with($u, '/v1/documentos/cadeia') => Http::response($m['pedir_cadeia'][1], $m['pedir_cadeia'][0]),
            str_ends_with($u, '/v1/orcamento/documento/pesquisa-qualificada') => Http::response(motorResposta(['cotacao' => 78, 'status' => 'cotando'], 202), 202),
            str_ends_with($u, '/v1/orcamento/documento/monitor-registral') => Http::response(motorResposta(['cotacao' => 77, 'status' => 'cotando'], 202), 202),
            str_ends_with($u, '/v1/orcamento/documento/protocolo-eletronico') => Http::response(motorResposta(['cotacao' => 79, 'status' => 'cotando'], 202), 202),
            str_ends_with($u, '/v1/anexos') => Http::response(motorResposta(['anexo' => '0b6f2c1e-6a4d-4c1b-9d7e-2f3a4b5c6d7e', 'nome' => 'titulo.pdf'])),
            str_ends_with($u, '/v1/documentos/pesquisa-qualificada') => Http::response($m['pedir_cert'][1], $m['pedir_cert'][0]),
            str_ends_with($u, '/v1/documentos/900/aprovar') => Http::response($m['aprovar'][1], $m['aprovar'][0]),
            str_contains($u, '/v1/orcamento/certidao/cotacoes/') => Http::response(motorResposta($m['cotacao'])),
            str_contains($u, '/v1/orcamento/certidao/') => Http::response(motorResposta(['cotacao' => 77, 'status' => 'cotando'], 202), 202),
            str_contains($u, '/v1/documentos/certidao/') => Http::response($m['pedir_cert'][1], $m['pedir_cert'][0]),
            str_contains($u, '/v1/documentos/900/arquivo') => Http::response('%PDF-1.4 documento', 200, ['Content-Type' => 'application/pdf']),
            str_contains($u, '/v1/documentos/leitura-matricula/900/arquivo') => Http::response('%PDF-1.4 a matricula do cliente', 200, ['Content-Type' => 'application/pdf']),
            str_contains($u, '/v1/documentos/leitura-matricula/900') => Http::response(motorResposta($m['status'])),
            str_contains($u, '/v1/documentos/900') => Http::response(motorResposta($m['status'])),
            str_contains($u, '/v1/documentos/') => Http::response($m['pedir'][1], $m['pedir'][0]),
            str_contains($u, '/v1/orcamento/') => Http::response(motorResposta($m['orcamento'])),
            str_ends_with($u, '/v1/relatorios/opcoes') => Http::response(motorResposta(['cidades_iptu' => [['valor' => 'bh', 'rotulo' => 'Belo Horizonte']], 'precos_por_uf' => ['SP' => 37.52],
                'escritura_ufs' => ['RJ' => ['acesa' => true, 'vem' => ['Certidão de inteiro teor da matrícula'], 'nao_vem_agora' => []]]])),
            str_contains($u, '/v1/relatorios/relatorio-') => Http::response($m['pedir'][1], $m['pedir'][0]),
            str_ends_with($u, '/documento') => Http::response('%PDF-1.4 ficha', 200, ['Content-Type' => 'application/pdf']),
            str_contains($u, '/v1/relatorios/900') => Http::response(motorResposta($m['status'])),
            str_contains($u, '/v3/customers?') => Http::response(['data' => []]),
            str_ends_with($u, '/v3/customers') => Http::response(['id' => 'cus_f']),
            str_contains($u, 'pixQrCode') => Http::response(['success' => true, 'encodedImage' => 'QkFT', 'payload' => '00020101PIX']),
            str_ends_with($u, '/v3/payments') => Http::response(['id' => 'pay_f', 'status' => 'PENDING', 'billingType' => 'PIX']),
            default => Http::response([], 500),
        };
    });
    $this->mock(PedidoRelatorioImovel::class)->shouldNotReceive('abrir', 'orcar');
    $this->partialMock(RelatorioPedidoService::class)->shouldNotReceive('abrir', 'precificar');
    $this->admin = User::factory()->create(['is_admin' => true, 'origem_cadastro' => 'ficha']);
    $this->svc = app(PedidoFichaService::class);
});

it('cota pela API, com o token da conta parceira, sem criar conta nem cobrança', function () {
    expect($this->svc->cotar(motorDados()))->toMatchArray(['nosso' => 129.0, 'emolumento' => 44.1, 'total' => 173.1, 'pix' => 173.1]);
    Http::assertSent(fn ($r) => $r->url() === 'https://motor.teste/v1/orcamento/relatorio-imovel' && $r->hasHeader('Authorization', 'Bearer tok')
        && $r['modo'] === 'compra' && $r['imovel']['matricula'] === '555' && $r['vendedores'][0]['documento'] === '11144477735');
    expect(User::where('email', 'ana@exemplo.com')->exists())->toBeFalse();
});

it('o desconto do plano da Ficha vale só sobre a parte certa, nunca abaixo do piso', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'credits' => 0, 'cpf' => '52998224725']);
    app(App\Services\Accounts\AccountService::class)->ensureForOwner($u);
    $plano = SubscriptionPlan::where('codigo', 'ficha_rede')->firstOrFail();
    AccountSubscription::create(['user_id' => $u->id, 'subscription_plan_id' => $plano->id, 'status' => AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal',
        'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => 1199, 'asaas_subscription_id' => 'sub_f', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);

    // 25% de 129.
    expect($this->svc->cotar(motorDados(), 'posso-comprar', $u)['nosso'])->toBe(96.75);
    // Bens: 49 leva desconto, a taxa do estado (29,90) não.
    motorApi(['orcamento' => ['nosso' => 78.9, 'emolumento' => 7.62, 'total' => 86.52, 'desconto_sobre' => 49.0, 'piso' => 45.0, 'liberado' => true, 'motivo' => null]]);
    $bens = ['pessoa' => ['documento' => '11144477735', 'nome' => 'MARIA', 'finalidade' => 'Inventário do meu pai'], 'ufs' => ['SP']];
    expect($this->svc->cotar($bens, 'imoveis-da-pessoa', $u))->toMatchArray(['nosso' => 74.9, 'emolumento' => 7.62, 'total' => 82.52]);
});

it('venda travada na OficialData recusa antes do Pix, sem conta e sem vazar o texto interno', function () {
    motorApi(['orcamento' => ['liberado' => false, 'motivo' => 'Caixa do ONR baixo.'] + $GLOBALS['motor']['orcamento']]);
    expect(fn () => $this->svc->criar(motorDados(), null, null))->toThrow(RuntimeException::class, 'Não conseguimos vender o relatório deste imóvel agora');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/v3/payments'));
    expect(User::where('email', 'ana@exemplo.com')->exists())->toBeFalse();
});

it('API fora do ar na cotação vira mensagem simples', function () {
    motorApi(['cair' => true]);
    expect(fn () => $this->svc->cotar(motorDados()))->toThrow(RuntimeException::class, 'Não conseguimos calcular o preço agora. Tente de novo em instantes.');
});

it('pago debita o cliente da Ficha e pede o relatório uma vez, com a marca, a referência e o teto do cartório', function () {
    $p = motorPedido();
    motorPagar($p);

    expect($p->fresh()->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->fresh()->protocolo_oficialdata)->toBe(900)
        ->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(0.0)->and(RelatorioPedido::count())->toBe(0);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/relatorios/relatorio-imovel') && $r['referencia'] === 'ficha-'.$p->id
        && $r['marca'] === 'ficha' && (float) $r['emolumento_max'] === 44.1);
    expect(collect(Http::recorded(fn ($r) => str_contains($r->url(), '/v1/relatorios/relatorio-')))->count())->toBe(1);
});

it('API fora do ar depois do pagamento: o pedido espera em produção e o reenvio pede de novo com a mesma referência', function () {
    $p = app(PedidoFichaService::class)->criar(motorDados(), null, null);
    motorApi(['cair' => true]);
    motorPagar($p);
    expect($p->fresh()->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->fresh()->protocolo_oficialdata)->toBeNull()
        ->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(0.0);

    motorApi(['cair' => false]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    expect($p->fresh()->protocolo_oficialdata)->toBe(900)->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(0.0);
    Notification::assertNotSentTo($this->admin, PedidoFichaAtencaoAdmin::class);
});

it('recusa definitiva da OficialData devolve ao saldo e pede atenção, uma vez', function () {
    motorApi(['pedir' => [422, ['code' => 422, 'data' => [], 'errors' => ['O valor do cartório subiu.']]]]);
    $p = motorPedido();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect($p->fresh()->status)->toBe(FichaPedido::ATENCAO)->and($p->fresh()->motivo_atencao)->toContain('O valor do cartório subiu.')
        ->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(173.1)->and($p->fresh()->devolvido)->toBe(173.1);
    Notification::assertSentToTimes($this->admin, PedidoFichaAtencaoAdmin::class, 1);
});

it('token ou conta parceira com problema não devolve: espera e tenta de novo', function () {
    motorApi(['pedir' => [403, ['code' => 403, 'data' => [], 'errors' => ['Relatórios não liberados.']]]]);
    $p = motorPedido();
    expect($p->status)->toBe(FichaPedido::EM_PRODUCAO)->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(0.0);
});

it('pago com saldo e recusado na hora: o pedido some, o dinheiro volta e a tela avisa', function () {
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'credits' => 0, 'cpf' => '52998224725']);
    app(App\Services\Accounts\AccountService::class)->ensureForOwner($u);
    app(SaldoService::class)->add($u, 300, type: 'purchase', description: 'saldo');
    motorApi(['pedir' => [422, ['code' => 422, 'data' => [], 'errors' => ['Duplicata.']]]]);

    expect(fn () => $this->svc->criar(motorDados(), null, null, 'posso-comprar', $u->fresh()))->toThrow(RuntimeException::class, 'Não conseguimos vender');
    expect(FichaPedido::count())->toBe(0)->and(app(SaldoService::class)->getBalance($u->fresh()))->toEqual(300.0);

    motorApi(['pedir' => [202, motorResposta(['protocolo' => '900', 'status' => 'fila'], 202)]]);
    $p = $this->svc->criar(motorDados(), null, null, 'posso-comprar', $u->fresh());
    expect($p->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->protocolo_oficialdata)->toBe(900)->and(app(SaldoService::class)->getBalance($u->fresh()))->toEqual(126.9);
});

it('pronto: o PDF vem para a Ficha, o cliente baixa dela e recebe o e-mail', function () {
    $p = motorPedido();
    motorApi(['status' => ['status' => 'pronto', 'documento_url' => '/v1/relatorios/900/documento', 'documento_expira_em' => now()->addMonths(6)->toIso8601String()] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    $p->refresh();
    expect($p->status)->toBe(FichaPedido::PRONTO);
    Storage::disk('local')->assertExists($p->arquivo_path);
    Notification::assertSentToTimes($p->user, RelatorioFichaProntoNotification::class, 1);
    $this->get('https://fichadoimovel.com.br/pedidos/'.$p->token.'/documento')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get('https://fichadoimovel.com.br/pedidos/'.$p->token)->assertSee('O relatório está pronto');

    // No prazo, a cópia da Ficha também some.
    $this->travel(7)->months();
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();
    Storage::disk('local')->assertMissing($p->arquivo_path);
    $this->get('https://fichadoimovel.com.br/pedidos/'.$p->token)->assertSee('Este relatório foi apagado');
});

it('falhou: devolve ao cliente o que a OficialData devolveria, e o cartório em conferência fica para o admin', function (float $devolvido, bool $conferencia, float $saldo) {
    $p = motorPedido();
    motorApi(['status' => ['status' => 'falhou', 'motivo' => 'A matrícula não veio.', 'devolvido' => $devolvido, 'em_conferencia' => $conferencia] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect($p->fresh()->status)->toBe(FichaPedido::ATENCAO)->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual($saldo);
    Notification::assertSentToTimes($this->admin, PedidoFichaAtencaoAdmin::class, 1);
})->with(['tudo' => [173.1, false, 173.1], 'cartório em conferência' => [129.0, true, 129.0]]);

it('com desconto do plano, a devolução parcial é proporcional ao que o cliente pagou pelo relatório', function () {
    $p = motorPedido();
    // O cliente pagou 103,20 pelo relatório (20% de desconto) e 44,10 de cartório; a OficialData cobraria 129 + 44,10.
    FichaPedido::whereKey($p->id)->update(['valor' => 147.3]);
    motorApi(['status' => ['status' => 'falhou', 'devolvido' => 129.0, 'em_conferencia' => true] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    // Devolve o relatório inteiro que ele pagou, e nada do cartório, que segue em conferência.
    expect($p->fresh()->devolvido)->toBe(103.2)->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(103.2);

    // Depois, o cartório comprovado volta inteiro.
    motorApi(['status' => ['status' => 'falhou', 'devolvido' => 173.1, 'em_conferencia' => false] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    expect($p->fresh()->devolvido)->toBe(147.3);
});

it('com desconto do plano, o cartório que volta volta inteiro, e só o serviço leva a proporção', function () {
    $p = motorPedido();
    FichaPedido::whereKey($p->id)->update(['valor' => 147.3]);
    // Voltaram o cartório (44,10) e a leitura (25) juntos: a OficialData diz qual parte é cartório.
    motorApi(['status' => ['status' => 'falhou', 'devolvido' => 69.1, 'devolvido_cartorio' => 44.1, 'em_conferencia' => false] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    // 44,10 inteiro + 25 x 103,20/129 = 64,10. Sem a separação saíam 55,28: o assinante perdia 20% do cartório.
    expect($p->fresh()->devolvido)->toBe(64.1);
});

it('devolução que chega depois de pronto também vai para o cliente, uma vez', function () {
    $p = motorPedido();
    $pronto = ['status' => 'pronto', 'documento_url' => '/x'] + $GLOBALS['motor']['status'];
    motorApi(['status' => $pronto]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    motorApi(['status' => ['devolvido' => 25.0] + $pronto]);
    $this->travel(61)->minutes();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->travel(61)->minutes();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(25.0)->and($p->fresh()->devolvido)->toBe(25.0);
});

it('o formulário e a vitrine leem as opções da API', function () {
    $this->get('https://fichadoimovel.com.br/produtos/posso-comprar/pedir')->assertOk()->assertSee('Belo Horizonte');
    expect(app(App\Services\Ficha\Motor\MotorRelatorios::class)->opcoes()['precos_por_uf'])->toBe(['SP' => 37.52]);
    motorApi(['cair' => true]);
    $this->get('https://fichadoimovel.com.br/')->assertOk();
});

it('a etapa e o resultado da API ficam no pedido: a área mostra o andamento, o carimbo e os motivos', function () {
    $p = motorPedido();
    motorApi(['status' => ['status' => 'processando', 'etapa' => 'principal'] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->get('https://fichadoimovel.com.br/pedidos/'.$p->token)->assertOk()->assertSee('Lendo e traduzindo os registros');

    motorApi(['status' => ['status' => 'pronto', 'etapa' => 'montagem', 'documento_url' => '/v1/relatorios/900/documento', 'documento_expira_em' => now()->addMonths(6)->toIso8601String(),
        'resultado' => ['semaforo' => 'vermelho', 'gatilhos' => [['cor' => 'vermelho', 'texto' => 'Penhora em vigor (Av.12).'], ['cor' => 'amarelo', 'texto' => 'Vendedor MARIA DA SILVA: pontos de atenção nas certidões e processos.']], 'iptu_negativa' => true, 'paginas' => 44]] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->get('https://fichadoimovel.com.br/pedidos/'.$p->token)->assertOk()->assertSee('Vermelho')->assertSee('Penhora em vigor (Av.12).')
        ->assertSee('PDF de 44 páginas')->assertSee('Leve o PDF a um advogado')->assertDontSee('Certidão negativa de débitos de IPTU');

    // No prazo, os motivos (que citam o vendedor) saem junto com os dados dele.
    $this->travel(7)->months();
    $this->artisan('ficha:apagar-dados-vencidos')->assertSuccessful();
    expect((string) json_encode($p->fresh()->dados))->not->toContain('MARIA')->and($p->fresh()->dados['motor']['resultado']['semaforo'])->toBe('vermelho');
});

it('pedir de novo com o relatório já em andamento devolve o mesmo pedido, sem pagar outro', function () {
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'credits' => 400, 'cpf' => '52998224725']);
    $a = $this->svc->criar(motorDados(), null, null, 'posso-comprar', $u->fresh());
    motorApi(['status' => ['status' => 'processando', 'etapa' => 'principal'] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    expect($a->fresh()->dados)->toHaveKey('motor');

    $b = $this->svc->criar(motorDados(), null, null, 'posso-comprar', $u->fresh());
    expect($b->id)->toBe($a->id)->and(FichaPedido::count())->toBe(1);
});

function motorDocDados(array $s = []): array
{
    return array_replace_recursive(['imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25', 'telefone' => '']], $s);
}

function motorDocOrcamento(): void
{
    motorApi(['orcamento' => ['taxa' => 29.9, 'execucao' => 0.48, 'nosso' => 30.38, 'emolumento' => 44.1, 'total' => 74.48, 'desconto_sobre' => 29.9,
        'piso' => 14.9, 'liberado' => true, 'motivo' => null],
        'status' => ['protocolo' => '900', 'status' => 'processando', 'motivo' => null, 'devolvido' => 0, 'preco' => 74.48, 'em_conferencia' => false, 'prazo' => null, 'documento_url' => null]]);
}

function motorDocPedido(): FichaPedido
{
    motorDocOrcamento();
    $p = app(PedidoFichaService::class)->criar(motorDocDados(), '10.0.0.1', 'teste', 'documento-matricula');
    motorPagar($p);

    return $p->refresh();
}

it('orça o documento com o desconto do plano só na taxa', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'credits' => 0, 'cpf' => '52998224725']);
    app(App\Services\Accounts\AccountService::class)->ensureForOwner($u);
    AccountSubscription::create(['user_id' => $u->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'ficha_imobiliaria')->value('id'),
        'status' => AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => 499,
        'asaas_subscription_id' => 'sub_d', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);
    motorDocOrcamento();

    expect($this->svc->cotar(motorDocDados(), 'documento-matricula', $u))->toMatchArray(['nosso' => 24.4, 'emolumento' => 44.1, 'total' => 68.5]);
    Http::assertSent(fn ($r) => $r->url() === 'https://motor.teste/v1/orcamento/documento/matricula' && $r['imovel']['matricula'] === '555');
});

it('envia o documento com a referência, o teto do cartório e quem pede', function () {
    $p = motorDocPedido();

    expect($p->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->protocolo_oficialdata)->toBe(900)->and($p->valor)->toBe(74.48)
        ->and($p->dados['tipo'])->toBe('documento')->and($p->dados['documento'])->toBe('matricula')
        ->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(0.0);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/matricula') && $r['referencia'] === 'ficha-'.$p->id
        && (float) $r['emolumento_max'] === 44.1 && $r['solicitante']['documento'] === '52998224725' && $r['solicitante']['nome'] === 'Ana Souza'
        && $r['leitura'] === true);
});

it('documento que falhou devolve o valor inteiro e pede atenção', function () {
    $p = motorDocPedido();
    motorApi(['status' => ['status' => 'falhou', 'motivo' => 'O cartório não entregou o documento.', 'devolvido' => 74.48, 'em_conferencia' => false] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect($p->fresh()->status)->toBe(FichaPedido::ATENCAO)->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(74.48);
    Notification::assertSentToTimes($this->admin, PedidoFichaAtencaoAdmin::class, 1);
});

it('documento pronto baixa o arquivo para o disco da Ficha e avisa o cliente', function () {
    $p = motorDocPedido();
    motorApi(['status' => ['status' => 'pronto', 'documento_url' => '/v1/documentos/900/arquivo'] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    $p->refresh();
    expect($p->status)->toBe(FichaPedido::PRONTO)->and(Storage::disk('local')->get($p->arquivo_path))->toBe('%PDF-1.4 documento');
    Notification::assertSentToTimes($p->user, RelatorioFichaProntoNotification::class, 1);
    Notification::assertSentTo($p->user, RelatorioFichaProntoNotification::class,
        fn ($n) => $n->toMail($p->user)->subject === 'Matrícula do imóvel ficou pronta' && ! str_contains($n->toMail($p->user)->actionText, 'relatório'));
});

it('conta sem CPF ou CNPJ pede o documento informando quem pede; sem isso, recusa', function () {
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'credits' => 0, 'cpf' => null, 'cnpj' => null, 'name' => 'Bruno']);
    app(App\Services\Accounts\AccountService::class)->ensureForOwner($u);
    motorDocOrcamento();
    $semComprador = array_diff_key(motorDocDados(), ['comprador' => 1]);

    expect(fn () => $this->svc->criar($semComprador, '10.0.0.1', 'teste', 'documento-matricula', $u))
        ->toThrow(RuntimeException::class, 'Informe o seu CPF ou CNPJ para pedir o documento.');
    expect(FichaPedido::count())->toBe(0);

    $p = $this->svc->criar($semComprador + ['solicitante' => ['documento' => '111.444.777-35', 'nome' => 'Bruno Corretor']], '10.0.0.1', 'teste', 'documento-matricula', $u);
    expect($p->dados['solicitante'])->toEqual(['documento' => '11144477735', 'nome' => 'Bruno Corretor'])->and($p->pagamento_id)->not->toBeNull();
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v3/customers') && preg_replace('/\D/', '', (string) $r['cpfCnpj']) === '11144477735');
});

it('cota e paga a matrícula avulsa pela tela, no Pix', function () {
    motorDocOrcamento();
    $h = 'https://fichadoimovel.com.br';
    $dados = ['imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']];

    $this->postJson($h.'/documentos/matricula/cotar', $dados)->assertOk()
        ->assertJson(['nosso' => 'R$ 30,38', 'cartorio' => 'R$ 44,10', 'total' => 'R$ 74,48', 'pix' => 'R$ 74,48']);
    $this->postJson($h.'/documentos/matricula/pagar', $dados)->assertStatus(422);
    $url = $this->postJson($h.'/documentos/matricula/pagar', $dados + ['aceite_termos' => '1',
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25']])->assertOk()->json('url');

    $p = FichaPedido::firstOrFail();
    expect($url)->toBe($h.'/pedidos/'.$p->token)->and($p->produto)->toBe('documento-matricula')->and($p->valor)->toBe(74.48)
        ->and($p->dados['solicitante']['documento'])->toBe('52998224725');
    $this->get($url)->assertOk()->assertSee('Matrícula do imóvel')->assertSee('Pague R$ 74,48 no Pix');
});

it('pesquisa prévia avulsa pede pessoa, estado e finalidade', function () {
    motorApi(['orcamento' => ['taxa' => 29.9, 'execucao' => 0.0, 'nosso' => 29.9, 'emolumento' => 7.62, 'total' => 37.52, 'desconto_sobre' => 29.9,
        'piso' => 9.9, 'liberado' => true, 'motivo' => null]]);
    $h = 'https://fichadoimovel.com.br';

    $this->postJson($h.'/documentos/pesquisa-previa/cotar', ['uf' => 'SP'])->assertStatus(422);
    $this->postJson($h.'/documentos/pesquisa-previa/cotar', ['uf' => 'SP', 'pessoa' => ['documento' => '111.444.777-35', 'nome' => 'MARIA DA SILVA',
        'finalidade' => 'Inventário do meu pai']])->assertOk()->assertJson(['total' => 'R$ 37,52']);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/orcamento/documento/pesquisa-previa') && $r['uf'] === 'SP'
        && $r['documento'] === '11144477735' && $r['finalidade'] === 'Inventário do meu pai');
});

/* Pesquisa prévia no Brasil inteiro (09/12/2026): a pessoa e os estados marcados, a taxa da prévia uma vez e o cartório de cada estado. */
function motorNacionalOrcamento(): void
{
    motorApi(['orcamento' => ['taxa' => 29.9, 'execucao' => 0.0, 'nosso' => 29.9, 'emolumento' => 24.52, 'total' => 54.42, 'desconto_sobre' => 29.9,
        'piso' => 9.9, 'liberado' => true, 'motivo' => null, 'estados' => [['uf' => 'MS', 'valor' => 16.9], ['uf' => 'SP', 'valor' => 7.62]]],
        'status' => ['protocolo' => '900', 'status' => 'processando', 'motivo' => null, 'devolvido' => 0, 'preco' => 54.42, 'em_conferencia' => false, 'prazo' => null, 'documento_url' => null]]);
}

function motorNacionalDados(array $s = []): array
{
    return array_replace_recursive(['ufs' => ['SP', 'MS'], 'pessoa' => ['documento' => '111.444.777-35', 'nome' => 'MARIA DA SILVA', 'finalidade' => 'Inventário do meu pai'],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25', 'telefone' => '']], $s);
}

it('Brasil inteiro: o formulário marca os estados, orça pela API e o pedido pago envia a pessoa e os estados com a referência', function () {
    motorNacionalOrcamento();
    $h = 'https://fichadoimovel.com.br';

    $this->get($h.'/documentos/pesquisa-nacional/pedir')->assertOk()->assertSee('name="ufs[]"', false)->assertSee('Pesquisa prévia no Brasil inteiro');
    $semEstado = array_diff_key(motorNacionalDados(), ['ufs' => 1, 'comprador' => 1]);
    $this->postJson($h.'/documentos/pesquisa-nacional/cotar', $semEstado)->assertStatus(422);
    $this->postJson($h.'/documentos/pesquisa-nacional/cotar', array_diff_key(motorNacionalDados(), ['comprador' => 1]))->assertOk()->assertJson(['total' => 'R$ 54,42']);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/orcamento/documento/pesquisa-nacional') && $r['ufs'] === ['MS', 'SP']
        && $r['documento'] === '11144477735' && $r['finalidade'] === 'Inventário do meu pai');

    $p = $this->svc->criar(motorNacionalDados(), '10.0.0.1', 'teste', 'documento-pesquisa-nacional');
    motorPagar($p);
    $p->refresh();
    expect($p->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->valor)->toBe(54.42)->and($p->emolumento)->toBe(24.52)
        ->and($p->dados['ufs'])->toBe(['MS', 'SP'])->and($p->protocolo_oficialdata)->toBe(900);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/pesquisa-nacional') && $r['referencia'] === 'ficha-'.$p->id
        && (float) $r['emolumento_max'] === 24.52 && $r['ufs'] === ['MS', 'SP'] && $r['documento'] === '11144477735');
});

it('Brasil inteiro: pronto baixa o PDF dos estados e o estado que não saiu devolve o cartório dele inteiro', function () {
    motorNacionalOrcamento();
    $p = $this->svc->criar(motorNacionalDados(), '10.0.0.1', 'teste', 'documento-pesquisa-nacional');
    motorPagar($p);
    motorApi(['status' => ['status' => 'pronto', 'documento_url' => '/v1/documentos/900/arquivo', 'devolvido' => 16.9, 'devolvido_cartorio' => 16.9]
        + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    $p->refresh();
    expect($p->status)->toBe(FichaPedido::PRONTO)->and(Storage::disk('local')->get($p->arquivo_path))->toBe('%PDF-1.4 documento')
        ->and((float) $p->devolvido)->toBe(16.9);
});

/* Monitor da matrícula (09/12/2026): cotação no robô como a certidão, e acompanhamento sem PDF até o fim do período. */
function motorMonDados(array $s = []): array
{
    return array_replace_recursive(['monitor' => ['uf' => 'SP', 'municipio' => 'São Paulo', 'cartorio' => '1', 'matricula' => '12345'],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25', 'telefone' => '']], $s);
}

function motorMonPedido(): FichaPedido
{
    $GLOBALS['motor']['cotacao'] = ['cotacao' => 77, 'status' => 'cotada', 'taxa' => 39.9, 'execucao' => 0.0, 'nosso' => 39.9, 'emolumento' => 70.4,
        'total' => 110.3, 'desconto_sobre' => 39.9, 'piso' => 19.9, 'versao' => 'v1', 'prazo' => 'de 09/12/2026 a 08/01/2027', 'liberado' => true, 'motivo' => null];
    $p = app(PedidoFichaService::class)->criar(motorMonDados(['cotacao' => 77]), '10.0.0.1', 'teste', 'documento-monitor-registral');
    motorPagar($p);

    return $p->refresh();
}

it('monitor: o formulário pede o imóvel, cota no robô, paga com a cotação e envia com quem pede', function () {
    $h = 'https://fichadoimovel.com.br';
    $this->get($h.'/documentos/monitor-registral/pedir')->assertOk()->assertSee('name="monitor[matricula]"', false)->assertSee('Monitor da matrícula');
    $r = $this->postJson($h.'/documentos/monitor-registral/cotar', array_diff_key(motorMonDados(), ['comprador' => 1]))->assertOk()->assertJson(['cotando' => true]);
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/v1/orcamento/documento/monitor-registral') && $req['matricula'] === '12345'
        && $req['uf'] === 'SP' && (int) $req['cartorio'] === 1);

    $p = motorMonPedido();
    expect($p->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->valor)->toBe(110.3)->and($p->emolumento)->toBe(70.4)->and($p->protocolo_oficialdata)->toBe(900);
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/v1/documentos/monitor-registral') && (int) $req['cotacao'] === 77
        && $req['referencia'] === 'ficha-'.$p->id && (float) $req['emolumento_max'] === 70.4 && $req['solicitante']['documento'] === '52998224725');
});

it('monitor: monitorando fica em produção sem alarme de parado; a mudança na matrícula avisa o cliente e fecha sem PDF', function () {
    $p = motorMonPedido();
    $monitor = ['protocolo_onr' => 'MR123456', 'inicio' => '09/12/2026', 'termino' => '08/01/2027', 'encerramento' => null, 'status_onr' => null];
    motorApi(['status' => ['status' => 'monitorando', 'monitor' => $monitor] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->travel(5)->days();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    $p->refresh();
    expect($p->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->alertado_em)->toBeNull()->and($p->dados['motor']['monitor']['termino'])->toBe('08/01/2027');
    Notification::assertNotSentTo($this->admin, PedidoFichaAtencaoAdmin::class);

    motorApi(['status' => ['status' => 'concluido', 'monitor' => ['encerramento' => 'ocorrencia'] + $monitor] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    $p->refresh();
    expect($p->status)->toBe(FichaPedido::PRONTO)->and($p->arquivo_path)->toBeNull();
    Notification::assertSentToTimes($p->user, App\Notifications\Ficha\MonitorFichaEncerradoNotification::class, 1);
    Notification::assertSentTo($p->user, App\Notifications\Ficha\MonitorFichaEncerradoNotification::class,
        fn ($n) => str_contains($n->toMail($p->user)->subject, 'mudança') && str_contains((string) $n->toMail($p->user)->viewData['texto'], '12345'));
    Notification::assertNotSentTo($p->user, RelatorioFichaProntoNotification::class);
});

it('monitor pelo vigia: o formulário chega com o imóvel preenchido e o pedido fica ligado ao vigia', function () {
    $vigia = FichaPedido::create(['token' => str_repeat('v', 40), 'produto' => 'vigia-ate-a-escritura', 'user_id' => $this->admin->id,
        'status' => FichaPedido::EM_PRODUCAO, 'valor' => 109.0, 'emolumento' => 60.0, 'dados' => ['modo' => 'vigia']]);
    $h = 'https://fichadoimovel.com.br';
    $this->get($h.'/documentos/monitor-registral/pedir?'.http_build_query(['uf' => 'SP', 'municipio' => 'São Paulo', 'cartorio' => '1',
        'matricula' => '12345', 'vigia' => $vigia->token]))->assertOk()
        ->assertSee('data-municipio="São Paulo"', false)->assertSee('data-cartorio="1"', false)->assertSee('value="12345"', false)
        ->assertSee('name="vigia" value="'.$vigia->token.'"', false);

    $GLOBALS['motor']['cotacao'] = ['cotacao' => 77, 'status' => 'cotada', 'taxa' => 39.9, 'execucao' => 0.0, 'nosso' => 39.9, 'emolumento' => 70.4,
        'total' => 110.3, 'desconto_sobre' => 39.9, 'piso' => 19.9, 'versao' => 'v1', 'prazo' => 'de 09/12/2026 a 08/01/2027', 'liberado' => true, 'motivo' => null];
    $p = $this->svc->criar(motorMonDados(['cotacao' => 77, 'vigia' => $vigia->token]), '10.0.0.1', 'teste', 'documento-monitor-registral');
    expect($p->dados['vigia'])->toBe($vigia->id);
    // Código de vigia inventado não liga nada (o Asaas falso devolve sempre o mesmo número de cobrança).
    Illuminate\Support\Facades\DB::table('mercado_pago_payments')->delete();
    $outro = $this->svc->criar(motorMonDados(['cotacao' => 77, 'vigia' => str_repeat('x', 40), 'monitor' => ['matricula' => '999']]), '10.0.0.1', 'teste', 'documento-monitor-registral');
    expect($outro->dados)->not->toHaveKey('vigia');
});

it('monitor: fim do período sem mudança também avisa, com o texto certo', function () {
    $p = motorMonPedido();
    motorApi(['status' => ['status' => 'concluido', 'monitor' => ['protocolo_onr' => 'MR1', 'inicio' => '09/12/2026', 'termino' => '08/01/2027',
        'encerramento' => 'prazo', 'status_onr' => 'Finalizado']] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    Notification::assertSentTo($p->user, App\Notifications\Ficha\MonitorFichaEncerradoNotification::class,
        fn ($n) => str_contains($n->toMail($p->user)->subject, 'sem mudança'));
});

/* e-Protocolo (09/12/2026): o título sobe pela API de anexos, a prenotação é cotada no robô e o acompanhamento segue o cartório. */
function motorEpDados(array $s = []): array
{
    return array_replace_recursive(['eprotocolo' => ['uf' => 'SC', 'municipio' => 'Florianópolis', 'cartorio' => '1', 'servico' => '1', 'tipo_documento' => '2',
        'data_titulo' => '2026-12-01', 'livro' => '', 'folhas' => '', 'titulo' => '0b6f2c1e-6a4d-4c1b-9d7e-2f3a4b5c6d7e',
        'outorgantes' => [['nome' => 'MARIA DA SILVA', 'documento' => '111.444.777-35']], 'outorgados' => [['nome' => 'ANA SOUZA', 'documento' => '529.982.247-25']]],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25', 'telefone' => '']], $s);
}

function motorEpPedido(): FichaPedido
{
    $GLOBALS['motor']['cotacao'] = ['cotacao' => 79, 'status' => 'cotada', 'taxa' => 59.9, 'execucao' => 0.0, 'nosso' => 59.9, 'emolumento' => 65.14,
        'total' => 125.04, 'desconto_sobre' => 59.9, 'piso' => 19.9, 'versao' => 'v1', 'prazo' => 'a prenotação', 'liberado' => true, 'motivo' => null];
    $p = app(PedidoFichaService::class)->criar(motorEpDados(['cotacao' => 79]), '10.0.0.1', 'teste', 'documento-protocolo-eletronico');
    motorPagar($p);

    return $p->refresh();
}

it('e-protocolo: o título sobe pela API, a prenotação é cotada no robô e o pedido pago envia título, partes e data', function () {
    $h = 'https://fichadoimovel.com.br';
    $this->get($h.'/documentos/protocolo-eletronico/pedir')->assertOk()->assertSee('Registro da escritura no cartório')
        ->assertSee('name="eprotocolo[outorgantes][0][nome]"', false)->assertSee('type="file"', false);
    $this->post($h.'/documentos/protocolo-eletronico/titulo', ['arquivo' => Illuminate\Http\UploadedFile::fake()->createWithContent('escritura.pdf', "%PDF-1.4\n%%EOF\n")],
        ['Accept' => 'application/json'])->assertOk()->assertJson(['titulo' => '0b6f2c1e-6a4d-4c1b-9d7e-2f3a4b5c6d7e']);
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/v1/anexos'));

    $this->postJson($h.'/documentos/protocolo-eletronico/cotar', array_diff_key(motorEpDados(), ['comprador' => 1]))->assertOk()->assertJson(['cotando' => true]);
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/v1/orcamento/documento/protocolo-eletronico') && $req['data_titulo'] === '01/12/2026'
        && $req['titulo'] === '0b6f2c1e-6a4d-4c1b-9d7e-2f3a4b5c6d7e' && $req['outorgantes'][0]['documento'] === '11144477735' && (int) $req['cartorio'] === 1);

    $p = motorEpPedido();
    expect($p->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->valor)->toBe(125.04)->and($p->emolumento)->toBe(65.14)->and($p->protocolo_oficialdata)->toBe(900);
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/v1/documentos/protocolo-eletronico') && (int) $req['cotacao'] === 79
        && $req['referencia'] === 'ficha-'.$p->id && (float) $req['emolumento_max'] === 65.14 && $req['solicitante']['documento'] === '52998224725');
});

it('e-protocolo: no cartório fica em produção sem alarme; exigência avisa o cliente e a equipe uma vez; registrado fecha sem PDF', function () {
    $p = motorEpPedido();
    $prot = ['protocolo_onr' => 'EP12345678', 'situacao' => 'andamento', 'status_cartorio' => 'Em análise'];
    motorApi(['status' => ['status' => 'protocolado', 'protocolo_cartorio' => $prot] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->travel(3)->days();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    expect($p->fresh()->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->fresh()->alertado_em)->toBeNull()
        ->and($p->fresh()->dados['motor']['protocolo']['protocolo_onr'])->toBe('EP12345678');
    Notification::assertNotSentTo($this->admin, PedidoFichaAtencaoAdmin::class);

    motorApi(['status' => ['status' => 'protocolado', 'protocolo_cartorio' => ['situacao' => 'exigencia', 'status_cartorio' => 'Nota de Exigência'] + $prot]
        + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    Notification::assertSentToTimes($p->user, App\Notifications\Ficha\EProtocoloFichaNotification::class, 1);
    Notification::assertSentTo($p->user, App\Notifications\Ficha\EProtocoloFichaNotification::class,
        fn ($n) => str_contains($n->toMail($p->user)->subject, 'exigência'));
    Notification::assertSentToTimes($this->admin, PedidoFichaAtencaoAdmin::class, 1);

    motorApi(['status' => ['status' => 'concluido', 'protocolo_cartorio' => ['situacao' => 'registrado', 'status_cartorio' => 'Registrado /Averbado'] + $prot]
        + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    expect($p->fresh()->status)->toBe(FichaPedido::PRONTO)->and($p->fresh()->arquivo_path)->toBeNull();
    Notification::assertSentTo($p->user, App\Notifications\Ficha\EProtocoloFichaNotification::class,
        fn ($n) => str_contains($n->toMail($p->user)->subject, 'registrad'));
    Notification::assertNotSentTo($p->user, RelatorioFichaProntoNotification::class);
});

function motorCertDados(array $s = []): array
{
    return array_replace_recursive(['certidao' => ['uf' => 'SP', 'municipio' => 'São Paulo', 'cartorio' => '1', 'pedido_por' => '4', 'campos' => ['matricula' => '019.097'], 'finalidade' => '2'],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25', 'telefone' => '']], $s);
}

it('certidão: cotar abre a cotação no robô e devolve cotando', function () {
    expect($this->svc->cotar(motorCertDados(), 'documento-certidao-onus'))->toMatchArray(['cotando' => true, 'cotacao' => 77]);
    Http::assertSent(fn ($r) => $r->url() === 'https://motor.teste/v1/orcamento/certidao/registradores_certidao_onus' && $r['uf'] === 'SP'
        && (int) $r['cartorio'] === 1 && $r['pedido_por'] === '4' && $r['campos']['matricula'] === '019.097');
});

it('certidão: a cotação pronta vem com o desconto do plano só na taxa', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'credits' => 0, 'cpf' => '52998224725']);
    app(App\Services\Accounts\AccountService::class)->ensureForOwner($u);
    AccountSubscription::create(['user_id' => $u->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'ficha_imobiliaria')->value('id'),
        'status' => AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => 499,
        'asaas_subscription_id' => 'sub_c', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);

    expect($this->svc->cotacao('documento-certidao-onus', 77, $u))->toMatchArray(['nosso' => 31.92, 'emolumento' => 57.57, 'total' => 89.49]);
    motorApi(['cotacao' => ['cotacao' => 77, 'status' => 'cotando']]);
    expect($this->svc->cotacao('documento-certidao-onus', 77, $u))->toMatchArray(['cotando' => true]);
});

it('certidão: paga com a cotação; enquanto a OficialData cota, o pedido espera e o conferir reenvia até o protocolo', function () {
    motorApi(['pedir_cert' => [202, motorResposta(['protocolo' => null, 'referencia' => 'x', 'status' => 'cotando'], 202)]]);
    $p = $this->svc->criar(motorCertDados(['cotacao' => 77]), '10.0.0.1', 'teste', 'documento-certidao-onus');
    expect($p->valor)->toBe(97.47)->and($p->emolumento)->toBe(57.57)->and($p->dados['certidao']['chave'])->toBe('registradores_certidao_onus');
    motorPagar($p);

    expect($p->fresh()->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->fresh()->protocolo_oficialdata)->toBeNull();
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/certidao/registradores_certidao_onus') && $r['referencia'] === 'ficha-'.$p->id
        && (int) $r['cotacao'] === 77 && (float) $r['emolumento_max'] === 57.57 && $r['solicitante']['documento'] === '52998224725');

    motorApi(['pedir_cert' => [202, motorResposta(['protocolo' => '900', 'status' => 'processando'], 202)]]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    expect($p->fresh()->protocolo_oficialdata)->toBe(900);
});

it('certidão: cotação vencida ou que falhou não vira Pix', function (array $cotacao, string $msg) {
    motorApi(['cotacao' => $cotacao]);

    expect(fn () => $this->svc->criar(motorCertDados(['cotacao' => 77]), '10.0.0.1', 'teste', 'documento-certidao-onus'))->toThrow(RuntimeException::class, $msg);
    expect(FichaPedido::count())->toBe(0);
})->with([
    'vencida' => [['cotacao' => 77, 'status' => 'vencida'], 'O preço venceu'],
    'falhou' => [['cotacao' => 77, 'status' => 'falhou', 'motivo' => 'Este cartório calcula o valor depois do pedido.'], 'Este cartório calcula o valor depois do pedido.'],
]);

it('outras certidões: a certidão escolhida tem de ser uma das abertas da lista', function () {
    // A trava é toggle de `.env`, e o da OficialData (montado no app-test) abre tudo: fixa o padrão da Ficha.
    config(['consultas.registradores.certidoes_tipo.fechadas' => ['registradores_certidao_quesitos', 'registradores_certidao_negativa_penhor', 'registradores_certidao_usucapiao']]);
    expect($this->svc->cotar(motorCertDados(['certidao' => ['chave' => 'registradores_certidao_pacto']]), 'documento-outras-certidoes'))->toMatchArray(['cotando' => true]);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/orcamento/certidao/registradores_certidao_pacto'));

    expect(fn () => $this->svc->cotar(motorCertDados(['certidao' => ['chave' => 'registradores_certidao_onus']]), 'documento-outras-certidoes'))
        ->toThrow(RuntimeException::class, 'Escolha a certidão.');
    expect(fn () => $this->svc->cotar(motorCertDados(['certidao' => ['chave' => 'registradores_certidao_quesitos']]), 'documento-outras-certidoes'))
        ->toThrow(RuntimeException::class, 'Escolha a certidão.');
});

it('certidão pela tela: cotar responde cotando com o endereço da consulta, que devolve o preço; pagar usa a cotação', function () {
    $h = 'https://fichadoimovel.com.br';
    $dados = ['certidao' => ['uf' => 'SP', 'municipio' => 'São Paulo', 'cartorio' => '1', 'pedido_por' => '4', 'campos' => ['matricula' => '019.097'], 'finalidade' => '2']];

    $this->postJson($h.'/documentos/certidao-onus/cotar', $dados)->assertOk()
        ->assertJson(['cotando' => true, 'url' => $h.'/documentos/certidao-onus/cotacao/77']);
    $this->getJson($h.'/documentos/certidao-onus/cotacao/77')->assertOk()
        ->assertJson(['nosso' => 'R$ 39,90', 'cartorio' => 'R$ 57,57', 'total' => 'R$ 97,47', 'pix' => 'R$ 97,47', 'cotacao' => 77]);

    $url = $this->postJson($h.'/documentos/certidao-onus/pagar', $dados + ['cotacao' => 77, 'aceite_termos' => '1',
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25']])->assertOk()->json('url');
    expect(FichaPedido::sole()->dados['cotacao'])->toBe(77)->and($url)->toContain('/pedidos/');

    motorApi(['cotacao' => ['cotacao' => 77, 'status' => 'cotando']]);
    $this->getJson($h.'/documentos/certidao-onus/cotacao/77')->assertOk()->assertJson(['cotando' => true]);
    motorApi(['cotacao' => ['cotacao' => 77, 'status' => 'vencida']]);
    $this->getJson($h.'/documentos/certidao-onus/cotacao/77')->assertStatus(422)->assertJson(['erro' => 'O preço venceu. Veja o valor de novo.']);
});

function motorCadeiaDados(): array
{
    return ['imovel' => ['matricula' => '1000', 'cartorio' => '1', 'municipio' => 'Taquaritinga', 'uf' => 'SP'],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25', 'telefone' => '']];
}

function motorCadeiaOrcado(array $s = []): void
{
    motorApi(['status' => array_replace(['protocolo' => '900', 'status' => 'orcado', 'motivo' => null, 'devolvido' => 0, 'preco' => 214.34, 'em_conferencia' => false,
        'prazo' => null, 'documento_url' => null, 'orcamento' => ['taxa' => 59.9, 'execucao' => 0.48, 'nosso' => 60.38, 'emolumento' => 153.96, 'total' => 214.34,
            'desconto_sobre' => 59.9, 'piso' => 29.9, 'versao' => 'v9', 'vence_em' => now()->addDays(2)->toIso8601String()]], $s)]);
}

it('cadeia: pedir o orçamento cria o pedido sem Pix e manda à OficialData na hora', function () {
    $p = $this->svc->pedirOrcamento(motorCadeiaDados(), '10.0.0.1', 'teste');

    expect($p->status)->toBe(FichaPedido::AGUARDANDO_ORCAMENTO)->and($p->valor)->toBe(0.0)->and($p->pagamento_id)->toBeNull()
        ->and($p->fresh()->protocolo_oficialdata)->toBe(900)->and($p->produto)->toBe('documento-quem-foi-dono');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/cadeia') && $r['referencia'] === 'ficha-'.$p->id
        && $r['imovel']['matricula'] === '1000' && $r['solicitante']['documento'] === '52998224725');
    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/v3/payments'));
    Notification::assertSentTo($p->autor, App\Notifications\Ficha\OrcamentoFichaNotification::class, fn ($n) => $n->tipo === 'pedido');
});

it('cadeia: o orçamento chega, vira orçado com o desconto do plano e avisa uma vez', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'credits' => 0, 'cpf' => '52998224725']);
    app(App\Services\Accounts\AccountService::class)->ensureForOwner($u);
    AccountSubscription::create(['user_id' => $u->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'ficha_imobiliaria')->value('id'),
        'status' => AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => 499,
        'asaas_subscription_id' => 'sub_cad', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);
    $p = $this->svc->pedirOrcamento(array_diff_key(motorCadeiaDados(), ['comprador' => 1]), '10.0.0.1', 'teste', $u);
    motorCadeiaOrcado();

    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    $p->refresh();
    expect($p->status)->toBe(FichaPedido::ORCADO)->and($p->valor)->toBe(202.36)->and($p->emolumento)->toBe(153.96)
        ->and($p->dados['orcamento']['versao'])->toBe('v9');
    Notification::assertSentToTimes($u, App\Notifications\Ficha\OrcamentoFichaNotification::class, 2); // o pedido e o orçamento
});

it('cadeia: aprovar gera o Pix; pago, debita e aprova na OficialData uma vez, com a versão e o teto', function () {
    $p = $this->svc->pedirOrcamento(motorCadeiaDados(), '10.0.0.1', 'teste');
    motorCadeiaOrcado();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    $p = $this->svc->aprovar($p->fresh());
    expect($p->status)->toBe(FichaPedido::AGUARDANDO_PAGAMENTO)->and($p->valor)->toBe(214.34)->and((float) $p->pagamento->valor)->toBe(214.34);
    motorPagar($p);
    motorApi(['status' => ['protocolo' => '900', 'status' => 'processando', 'motivo' => null, 'devolvido' => 0, 'preco' => 214.34, 'em_conferencia' => false]]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect($p->fresh()->status)->toBe(FichaPedido::EM_PRODUCAO)->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(0.0);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/900/aprovar') && $r['versao'] === 'v9' && (float) $r['emolumento_max'] === 153.96);
    expect(collect(Http::recorded(fn ($r) => str_ends_with($r->url(), '/aprovar')))->count())->toBe(1);
});

it('cadeia: aprovação recusada depois do Pix devolve tudo e pede atenção', function () {
    $p = $this->svc->pedirOrcamento(motorCadeiaDados(), '10.0.0.1', 'teste');
    motorCadeiaOrcado();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $p = $this->svc->aprovar($p->fresh());
    motorApi(['aprovar' => [422, ['code' => 422, 'errors' => ['O orçamento venceu. Faça um novo pedido.']]]]);
    motorPagar($p);

    expect($p->fresh()->status)->toBe(FichaPedido::ATENCAO)->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(214.34);
    Notification::assertSentToTimes($this->admin, PedidoFichaAtencaoAdmin::class, 1);
});

it('cadeia: vencido sem aprovação ou cancelado no cartório expira sem cobrança', function () {
    $p = $this->svc->pedirOrcamento(motorCadeiaDados(), '10.0.0.1', 'teste');
    motorApi(['status' => ['protocolo' => '900', 'status' => 'cancelado', 'motivo' => 'O orçamento venceu sem aprovação.', 'devolvido' => 0, 'preco' => 0, 'em_conferencia' => false]]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect($p->fresh()->status)->toBe(FichaPedido::EXPIRADO)->and(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(0.0);
    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/v3/payments'));
});

it('cadeia: aprovar antes do orçamento, ou com o orçamento vencido, recusa sem Pix', function () {
    $p = $this->svc->pedirOrcamento(motorCadeiaDados(), '10.0.0.1', 'teste');
    expect(fn () => $this->svc->aprovar($p->fresh()))->toThrow(RuntimeException::class, 'O cartório ainda não informou o valor.');

    motorCadeiaOrcado(['orcamento' => ['taxa' => 59.9, 'execucao' => 0.48, 'nosso' => 60.38, 'emolumento' => 153.96, 'total' => 214.34,
        'desconto_sobre' => 59.9, 'piso' => 29.9, 'versao' => 'v9', 'vence_em' => now()->addHour()->toIso8601String()]]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->travel(2)->hours();
    expect(fn () => $this->svc->aprovar($p->fresh()))->toThrow(RuntimeException::class, 'O orçamento venceu');
    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/v3/payments'));
});

it('cadeia pela tela: pede o orçamento, espera o cartório, aprova e cai no Pix', function () {
    $h = 'https://fichadoimovel.com.br';
    $url = $this->postJson($h.'/documentos/quem-foi-dono/orcamento', motorCadeiaDados() + ['aceite_termos' => '1'])->assertOk()->json('url');
    $p = FichaPedido::sole();
    expect($url)->toBe($h.'/pedidos/'.$p->token)->and($p->status)->toBe(FichaPedido::AGUARDANDO_ORCAMENTO);
    $this->get($url)->assertOk()->assertSee('Pedimos o orçamento ao cartório')->assertSee('Quem foi dono antes')->assertDontSee('Pague');

    motorCadeiaOrcado();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->get($url)->assertOk()->assertSee('O cartório informou o valor')->assertSee('Aprovar e pagar R$ 214,34')
        ->assertSee('action="'.$url.'/aprovar"', false);

    $this->post($url.'/aprovar')->assertRedirect($url);
    expect($p->fresh()->status)->toBe(FichaPedido::AGUARDANDO_PAGAMENTO);
    $this->get($url)->assertOk()->assertSee('Pague R$ 214,34 no Pix');
});

it('cadeia pela tela: aprovar o orçamento vencido volta com o aviso, sem Pix', function () {
    $h = 'https://fichadoimovel.com.br';
    $url = $this->postJson($h.'/documentos/quem-foi-dono/orcamento', motorCadeiaDados() + ['aceite_termos' => '1'])->json('url');
    motorCadeiaOrcado();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $p = FichaPedido::sole();
    $p->update(['dados' => array_merge((array) $p->dados, ['orcamento' => ['versao' => 'v9', 'vence_em' => now()->subMinute()->toIso8601String(), 'emolumento' => 153.96]])]);

    $this->post($url.'/aprovar')->assertRedirect($url);
    $this->get($url)->assertSee('O orçamento venceu. Peça um novo orçamento.');
    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/v3/payments'));
});

function motorQualDados(array $s = []): array
{
    return array_replace_recursive(['uf' => 'SP', 'pessoa' => ['documento' => '111.444.777-35', 'nome' => 'MARIA DA SILVA', 'finalidade' => 'Inventário do meu pai'],
        'qualificada' => ['municipio' => 'São Paulo', 'cartorios' => ['2', '1']],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25', 'telefone' => '']], $s);
}

function motorQualCotacao(): array
{
    return ['cotacao' => 78, 'status' => 'cotada', 'taxa' => 29.9, 'execucao' => 0.0, 'nosso' => 29.9, 'emolumento' => 15.24, 'total' => 45.14,
        'desconto_sobre' => 29.9, 'piso' => 9.9, 'versao' => 'v1', 'prazo' => 'em até 5 dias úteis', 'liberado' => true, 'motivo' => null,
        'cartorios' => [['numero' => 1, 'nome' => '01º Cartório', 'total' => 7.62], ['numero' => 2, 'nome' => '02º Cartório', 'total' => 7.62]]];
}

it('qualificada: cotar abre a cotação no robô com a pessoa, a cidade e os cartórios', function () {
    expect($this->svc->cotar(motorQualDados(), 'documento-pesquisa-qualificada'))->toMatchArray(['cotando' => true, 'cotacao' => 78]);
    Http::assertSent(fn ($r) => $r->url() === 'https://motor.teste/v1/orcamento/documento/pesquisa-qualificada' && $r['documento'] === '11144477735'
        && $r['nome'] === 'MARIA DA SILVA' && $r['uf'] === 'SP' && $r['municipio'] === 'São Paulo' && $r['cartorios'] === [1, 2]);
});

it('qualificada: paga com a cotação e envia com a referência e o teto dos cartórios; a pessoa fica onde a retenção apaga', function () {
    motorApi(['cotacao' => motorQualCotacao()]);
    $p = $this->svc->criar(motorQualDados(['cotacao' => 78]), '10.0.0.1', 'teste', 'documento-pesquisa-qualificada');
    expect($p->valor)->toBe(45.14)->and($p->emolumento)->toBe(15.24)->and($p->dados['pessoa']['documento'])->toBe('11144477735')
        ->and($p->dados['qualificada'])->toEqual(['municipio' => 'São Paulo', 'cartorios' => [1, 2]]);
    motorPagar($p);

    expect($p->fresh()->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->fresh()->protocolo_oficialdata)->toBe(900);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/pesquisa-qualificada') && $r['referencia'] === 'ficha-'.$p->id
        && (int) $r['cotacao'] === 78 && (float) $r['emolumento_max'] === 15.24 && $r['documento'] === '11144477735' && $r['cartorios'] === [1, 2]);
});

it('qualificada pela tela: cotar exige pessoa, finalidade, cidade e cartórios; a cotação devolve o preço; pagar usa a cotação', function () {
    $h = 'https://fichadoimovel.com.br';
    $dados = array_diff_key(motorQualDados(), ['comprador' => 1]);

    $this->postJson($h.'/documentos/pesquisa-qualificada/cotar', array_diff_key($dados, ['qualificada' => 1]))->assertStatus(422);
    $this->postJson($h.'/documentos/pesquisa-qualificada/cotar', $dados)->assertOk()
        ->assertJson(['cotando' => true, 'url' => $h.'/documentos/pesquisa-qualificada/cotacao/78']);
    motorApi(['cotacao' => motorQualCotacao()]);
    $this->getJson($h.'/documentos/pesquisa-qualificada/cotacao/78')->assertOk()
        ->assertJson(['nosso' => 'R$ 29,90', 'cartorio' => 'R$ 15,24', 'total' => 'R$ 45,14', 'cotacao' => 78]);

    $this->postJson($h.'/documentos/pesquisa-qualificada/pagar', $dados + ['cotacao' => 78, 'aceite_termos' => '1',
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25']])->assertOk();
    expect(FichaPedido::sole()->dados['cotacao'])->toBe(78);
});

/* Posso alugar? (R4 com fiador): o corpo da API de relatórios, tipo inquilino. */

function motorLocacao(array $s = [], bool $comFiador = true): array
{
    $d = array_replace_recursive(['pessoa' => ['documento' => '529.982.247-25', 'nome' => 'PEDRO INQUILINO'], 'uf' => 'ms', 'aluguel' => '2500', 'aceite_interesse' => '1',
        'fiador' => ['documento' => '111.444.777-35', 'nome' => 'JOAO FIADOR', 'nascimento' => '1970-01-01',
            'imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'ms']],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25', 'telefone' => '']], $s);
    if (! $comFiador) {
        unset($d['fiador']);
    }

    return $d;
}

function motorOrcamentoLocacao(): void
{
    motorApi(['orcamento' => ['nosso' => 68.0, 'emolumento' => 22.95, 'total' => 90.95, 'desconto_sobre' => 68.0, 'piso' => 30.0, 'liberado' => true, 'motivo' => null]]);
}

it('posso-alugar cota inquilino e fiador pelo motor e o Pix cobre o total', function () {
    motorOrcamentoLocacao();
    expect($this->svc->cotar(motorLocacao(), 'posso-alugar'))->toMatchArray(['nosso' => 68.0, 'emolumento' => 22.95, 'total' => 90.95, 'pix' => 90.95]);
    Http::assertSent(fn ($r) => $r->url() === 'https://motor.teste/v1/orcamento/relatorio-inquilino' && $r['documento'] === '52998224725'
        && $r['fiador']['imovel']['matricula'] === '555');

    $p = $this->svc->criar(motorLocacao(), '10.0.0.1', 'teste', 'posso-alugar');
    expect($p->valor)->toBe(90.95)->and((float) $p->emolumento)->toBe(22.95)->and($p->produto)->toBe('posso-alugar')
        ->and($p->dados['tipo'])->toBe('locacao')->and($p->dados['pessoa']['documento'])->toBe('52998224725')
        ->and($p->dados['fiador']['imovel']['uf'])->toBe('MS')->and($p->descricao())->toBe('Locação em MS, com fiador');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v3/payments') && (float) $r['value'] === 90.95);
});

it('MotorApi manda relatorio-inquilino com o corpo do FormatoLocacao', function () {
    motorOrcamentoLocacao();
    $p = $this->svc->criar(motorLocacao(), '10.0.0.1', 'teste', 'posso-alugar');
    motorPagar($p);

    expect($p->fresh()->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->fresh()->protocolo_oficialdata)->toBe(900);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/relatorios/relatorio-inquilino') && $r['documento'] === '52998224725'
        && $r['nome'] === 'PEDRO INQUILINO' && $r['uf'] === 'MS' && (float) $r['aluguel'] === 2500.0 && $r['aceite'] === true
        && $r['finalidade'] === config('relatorios.inquilino.finalidade_padrao')
        // jsonb reordena as chaves: compara o conteúdo.
        && $r['fiador'] == ['documento' => '11144477735', 'nome' => 'JOAO FIADOR', 'nascimento' => '1970-01-01',
            'imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']]
        && ! isset($r['pessoa']) && ! isset($r['tipo']) && $r['referencia'] === 'ficha-'.$p->id && $r['marca'] === 'ficha' && (float) $r['emolumento_max'] === 22.95);
});

it('posso-alugar sem fiador manda só o inquilino', function () {
    motorApi(['orcamento' => ['nosso' => 29.0, 'emolumento' => 0.0, 'total' => 29.0, 'desconto_sobre' => 29.0, 'piso' => 10.0, 'liberado' => true, 'motivo' => null]]);
    $p = $this->svc->criar(motorLocacao([], false), '10.0.0.1', 'teste', 'posso-alugar');
    motorPagar($p);

    expect($p->descricao())->toBe('Locação em MS');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/relatorios/relatorio-inquilino') && ! array_key_exists('fiador', $r->data()));
});

it('Posso alugar? pronto: a área mostra o veredito do inquilino, o fiador e a garantia', function () {
    motorOrcamentoLocacao();
    $p = $this->svc->criar(motorLocacao(), '10.0.0.1', 'teste', 'posso-alugar');
    motorPagar($p);
    motorApi(['status' => ['status' => 'processando', 'etapa' => 'principal'] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->get('https://fichadoimovel.com.br/pedidos/'.$p->token)->assertOk()->assertSee('Consultando crédito e certidões');

    motorApi(['status' => ['status' => 'pronto', 'etapa' => 'montagem', 'documento_url' => '/v1/relatorios/900/documento', 'documento_expira_em' => now()->addMonths(6)->toIso8601String(),
        'resultado' => ['semaforo' => 'amarelo', 'rotulo' => 'Aprovado com ressalvas', 'gatilhos' => [['cor' => 'amarelo', 'texto' => '1 protesto de R$ 870.']],
            'fiador' => ['cor' => 'vermelho', 'rotulo' => 'Fiador não serve como garantia', 'gatilhos' => [['cor' => 'vermelho', 'texto' => 'Penhora em vigor (Av.3): o imóvel não serve de garantia como está.']]],
            'garantia' => 'O fiador não serve como garantia como está: peça outro fiador, seguro-fiança ou caução.', 'paginas' => 12]] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    $html = $this->get('https://fichadoimovel.com.br/pedidos/'.$p->token)->assertOk()
        ->assertSee('Aprovado com ressalvas')->assertSee('1 protesto de R$ 870.')->assertSee('Fiador não serve como garantia')
        ->assertSee('Penhora em vigor (Av.3)')->assertSee('peça outro fiador, seguro-fiança ou caução')->assertSee('PDF de 12 páginas')
        ->assertDontSee('Antes de assinar, peça')->assertDontSee('Matrícula ,')->getContent();
    expect($html)->not->toContain('—');
});

it('Posso alugar? com a matrícula do fiador em conferência: avisa o admin uma vez, segue acompanhando e avisa a devolução e a matrícula tardia', function () {
    motorOrcamentoLocacao();
    $p = $this->svc->criar(motorLocacao(), '10.0.0.1', 'teste', 'posso-alugar');
    motorPagar($p);
    $pronto = ['status' => 'pronto', 'etapa' => 'montagem', 'documento_url' => '/v1/relatorios/900/documento', 'documento_expira_em' => now()->addMonths(6)->toIso8601String(),
        'preco' => 90.95, 'resultado' => ['semaforo' => 'verde', 'rotulo' => 'Aprovar', 'gatilhos' => [], 'paginas' => 10]];
    motorApi(['status' => $pronto + ['fiador_em_conferencia' => true] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    expect($p->fresh()->status)->toBe(FichaPedido::PRONTO);
    Notification::assertSentTimes(PedidoFichaAtencaoAdmin::class, 1);
    Notification::assertSentTo($this->admin, PedidoFichaAtencaoAdmin::class, fn ($n) => str_contains($n->motivo, 'matrícula do imóvel do fiador ficou em conferência'));

    // Passou a semana da devolução tardia: o pedido em conferência segue acompanhado. Cartório não pago: volta a matrícula e a leitura.
    $this->travel(10)->days();
    Illuminate\Support\Facades\Cache::forget('ficha-devolucao-tardia');
    motorApi(['status' => $pronto + ['fiador_em_conferencia' => false, 'devolvido' => 32.85] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    expect((float) $p->fresh()->devolvido)->toBe(32.85);
    Notification::assertSentTo($this->admin, PedidoFichaAtencaoAdmin::class, fn ($n) => str_contains($n->motivo, 'devolva pelo Asaas') && str_contains($n->motivo, 'R$ 32,85'));

    // Outro pedido: a matrícula chegou depois do PDF.
    Illuminate\Support\Facades\Cache::forget('ficha-devolucao-tardia');
    $q = FichaPedido::create(['token' => Illuminate\Support\Str::random(40), 'produto' => 'posso-alugar', 'user_id' => $p->user_id, 'status' => FichaPedido::PRONTO,
        'valor' => 90.95, 'emolumento' => 22.95, 'protocolo_oficialdata' => 900, 'pago_em' => now()->subDays(10), 'avisado_pronto_em' => now()->subDays(10),
        'dados' => ['tipo' => 'locacao', 'uf' => 'MS', 'motor' => ['fiador_conferencia' => true]]]);
    motorApi(['status' => $pronto + ['fiador_em_conferencia' => false, 'fiador_documento_tardio' => true, 'devolvido' => 0] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    Notification::assertSentTo($this->admin, PedidoFichaAtencaoAdmin::class, fn ($n) => $n->pedido->id === $q->id && str_contains($n->motivo, 'chegou depois do PDF'));
    expect(collect(Notification::sent($this->admin, PedidoFichaAtencaoAdmin::class))->filter(fn ($n) => $n->pedido->id === $q->id)->count())->toBe(1);
});

/* Certidão de IPTU avulsa (07/12/2026): da prefeitura, R$ 7,90 fechado, sem cartório. */

function motorIptuDados(array $s = []): array
{
    return array_replace_recursive(['iptu' => ['prefeitura' => 'es:vila-velha', 'inscricao' => '01.02.0003.0004.001'],
        'proprietario' => ['documento' => '111.444.777-35', 'nome' => 'MARIA DA SILVA']], $s);
}

function motorIptuOrcamento(): void
{
    Illuminate\Support\Facades\Cache::put('ficha-motor-opcoes', ['cidades_iptu' => [['valor' => 'es:vila-velha', 'label' => 'Vila Velha/ES']], 'precos_por_uf' => []], 60);
    motorApi(['orcamento' => ['taxa' => 7.9, 'execucao' => 0.0, 'nosso' => 7.9, 'emolumento' => 0.0, 'total' => 7.9, 'desconto_sobre' => 0.0,
        'piso' => 7.9, 'liberado' => true, 'motivo' => null],
        'status' => ['protocolo' => '900', 'status' => 'processando', 'motivo' => null, 'devolvido' => 0, 'preco' => 7.9, 'em_conferencia' => false, 'prazo' => null, 'documento_url' => null]]);
}

it('certidão de IPTU: o formulário pede a cidade da lista, a inscrição e o dono, sem cartório', function () {
    motorIptuOrcamento();
    $html = $this->get('https://fichadoimovel.com.br/documentos/certidao-iptu/pedir')->assertOk()
        ->assertSee('name="iptu[prefeitura]"', false)->assertSee('<option value="es:vila-velha">Vila Velha/ES</option>', false)
        ->assertSee('name="iptu[inscricao]"', false)->assertSee('name="proprietario[documento]"', false)
        ->assertDontSee('name="imovel[matricula]"', false)->assertSee('&quot;semCartorio&quot;:true', false)->getContent();
    expect($html)->not->toContain('—');
});

it('certidão de IPTU: cota e paga pela tela; o pedido vai à API com a inscrição e o dono', function () {
    motorIptuOrcamento();
    $h = 'https://fichadoimovel.com.br';

    $this->postJson($h.'/documentos/certidao-iptu/cotar', motorIptuDados(['iptu' => ['prefeitura' => 'sp:inventada']]))->assertStatus(422);
    $this->postJson($h.'/documentos/certidao-iptu/cotar', motorIptuDados(['proprietario' => ['documento' => '123']]))->assertStatus(422)
        ->assertJsonValidationErrors(['proprietario.documento' => 'Informe um CPF ou CNPJ válido.']);
    $this->postJson($h.'/documentos/certidao-iptu/cotar', motorIptuDados())->assertOk()
        ->assertJson(['nosso' => 'R$ 7,90', 'cartorio' => 'R$ 0,00', 'total' => 'R$ 7,90', 'pix' => 'R$ 7,90']);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/orcamento/documento/certidao-iptu') && $r['imovel']['prefeitura'] === 'es:vila-velha'
        && $r['imovel']['inscricao'] === '01.02.0003.0004.001' && $r['proprietario']['documento'] === '11144477735');

    $this->postJson($h.'/documentos/certidao-iptu/pagar', motorIptuDados() + ['aceite_termos' => '1',
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25']])->assertOk();
    $p = FichaPedido::firstOrFail();
    expect($p->produto)->toBe('documento-certidao-iptu')->and($p->valor)->toBe(7.9)->and((float) $p->emolumento)->toBe(0.0)
        ->and($p->dados['iptu'])->toMatchArray(['prefeitura' => 'es:vila-velha', 'municipio' => 'Vila Velha', 'uf' => 'ES'])
        ->and($p->descricao())->toBe('IPTU, inscrição 01.02.0003.0004.001, Vila Velha, ES');

    motorPagar($p);
    expect($p->fresh()->protocolo_oficialdata)->toBe(900);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/certidao-iptu') && $r['referencia'] === 'ficha-'.$p->id
        && (float) $r['emolumento_max'] === 0.0 && $r['proprietario']['nome'] === 'MARIA DA SILVA' && ! isset($r['solicitante']));
    $this->get($h.'/pedidos/'.$p->token)->assertOk()->assertSee('Inscrição 01.02.0003.0004.001')->assertSee('A prefeitura está emitindo a certidão')
        ->assertDontSee('Taxa do cartório');
});

/* "Já tenho a matrícula" (15/12/2026): o cliente envia o PDF e recebe explicado. R$ 14,90 fechado, sem cartório. */

const MOTOR_ANEXO = '0b6f2c1e-6a4d-4c1b-9d7e-2f3a4b5c6d7e';

function motorJaTenho(): array
{
    return ['leitura' => ['anexo' => MOTOR_ANEXO, 'nome' => 'matricula 48213.pdf']];
}

it('já tenho a matrícula: o formulário pede só o PDF, sem cartório e sem imóvel', function () {
    $html = $this->get('https://fichadoimovel.com.br/documentos/leitura-matricula/pedir')->assertOk()
        // O campo de PDF da Ficha, com o limite que o servidor aceita, e não o botão cru do navegador.
        ->assertSee('data-campo-pdf', false)->assertSee('class="arquivo-andamento" data-modo="enviar"', false)->assertSee('data-limite-mb="'.App\Support\Onr\AnexosOnr::LIMITE_ARQUIVO_MB.'"', false)
        ->assertSee('Escolher o PDF')->assertSee('js/campo-arquivo.js', false)
        ->assertSee('/documentos/leitura-matricula/arquivo"', false)->assertSee('name="leitura[anexo]"', false)->assertSee('&quot;semCartorio&quot;:true', false)
        ->assertDontSee('name="imovel[matricula]"', false)->getContent();
    expect($html)->not->toContain('—');
});

it('já tenho a matrícula: o PDF sobe pela API de anexos e volta o código', function () {
    $pdf = Illuminate\Http\UploadedFile::fake()->createWithContent('matricula 48213.pdf', '%PDF-1.4 x');

    $this->postJson('https://fichadoimovel.com.br/documentos/leitura-matricula/arquivo', ['arquivo' => $pdf])->assertOk()
        ->assertJson(['anexo' => MOTOR_ANEXO, 'nome' => 'matricula 48213.pdf']);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/anexos'));
});

it('já tenho a matrícula: R$ 14,90 fechado, sem perguntar preço à API; sem o PDF, recusa', function () {
    $h = 'https://fichadoimovel.com.br';
    $this->postJson($h.'/documentos/leitura-matricula/cotar', [])->assertStatus(422)->assertJsonValidationErrors(['leitura.anexo' => 'Envie a matrícula em PDF.']);
    $this->postJson($h.'/documentos/leitura-matricula/cotar', motorJaTenho())->assertOk()
        ->assertJson(['nosso' => 'R$ 14,90', 'cartorio' => 'R$ 0,00', 'total' => 'R$ 14,90']);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/v1/orcamento/'));
});

it('já tenho a matrícula: pago, pede a leitura; pronta, guarda o PDF e mostra a matrícula explicada', function () {
    $h = 'https://fichadoimovel.com.br';
    $this->postJson($h.'/documentos/leitura-matricula/pagar', motorJaTenho() + ['aceite_termos' => '1',
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25']])->assertOk();
    $p = FichaPedido::firstOrFail();
    expect($p->produto)->toBe('documento-leitura-matricula')->and($p->valor)->toBe(14.9)->and((float) $p->emolumento)->toBe(0.0);

    motorPagar($p);
    expect($p->fresh()->protocolo_oficialdata)->toBe(900);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/leitura-matricula') && $r['anexo'] === MOTOR_ANEXO && $r['referencia'] === 'ficha-'.$p->id);
    $this->get($h.'/pedidos/'.$p->token)->assertOk()->assertSee('Lendo a matrícula')->assertDontSee('cartório está preparando')
        ->assertSee('class="arquivo-andamento" data-modo="ler"', false);

    motorApi(['status' => ['status' => 'pronto', 'documento_url' => '/v1/documentos/leitura-matricula/900/arquivo', 'leitura' => ['estado' => 'concluida',
        'imovel' => ['matricula' => '48213'], 'donos' => [['nome' => 'MARIA SOUZA PRADO', 'documento' => null, 'fracao' => '100%', 'estado_civil' => null, 'regime_bens' => null, 'ato' => 'R.4', 'falecido' => false, 'conjuge' => null]],
        'onus_vigentes' => [], 'onus_cancelados' => [], 'transmissoes' => 1, 'alertas' => [], 'ressalva' => 'Só a certidão do cartório tem fé pública.']] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    $p->refresh();
    expect($p->status)->toBe(FichaPedido::PRONTO)->and(Storage::disk('local')->get($p->arquivo_path))->toBe('%PDF-1.4 a matricula do cliente');
    $this->get($h.'/pedidos/'.$p->token)->assertOk()->assertSee('Matrícula 48213')->assertSee('O PDF que você enviou')
        ->assertSee('Quem é dono hoje')->assertSee('MARIA SOUZA PRADO');
});

it('já tenho a matrícula: PDF ilegível volta o valor inteiro', function () {
    $this->postJson('https://fichadoimovel.com.br/documentos/leitura-matricula/pagar', motorJaTenho() + ['aceite_termos' => '1',
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25']])->assertOk();
    $p = FichaPedido::firstOrFail();
    motorPagar($p);
    motorApi(['status' => ['status' => 'falhou', 'motivo' => 'Não conseguimos ler este PDF com segurança. O valor volta inteiro.', 'devolvido' => 14.9, 'preco' => 14.9,
        'leitura' => ['estado' => 'indisponivel']] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();

    expect(app(SaldoService::class)->getBalance($p->user->fresh()))->toEqual(14.9);
});

/* Kit da escritura: o pedido vai ao motor como relatório do imóvel no modo escritura, com até 4 vendedores. */

function kitFichaDados(array $s = []): array
{
    return array_replace_recursive(['imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Rio de Janeiro', 'uf' => 'RJ'],
        'vendedores' => [['documento' => '111.444.777-35', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1970-01-01', 'uf' => ''],
            ['documento' => '390.533.447-05', 'nome' => 'JOAO DA SILVA', 'nascimento' => '1968-05-02', 'uf' => 'sp']],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25', 'telefone' => '']], $s);
}

it('kit pede ao motor modo escritura com os vendedores', function () {
    motorApi(['orcamento' => ['nosso' => 128.0, 'emolumento' => 76.98, 'total' => 204.98, 'desconto_sobre' => 128.0, 'piso' => 9.0, 'liberado' => true, 'motivo' => null]]);

    expect($this->svc->cotar(kitFichaDados(), 'kit-da-escritura'))->toMatchArray(['total' => 204.98, 'pix' => 204.98]);
    Http::assertSent(fn ($r) => $r->url() === 'https://motor.teste/v1/orcamento/relatorio-imovel' && $r['modo'] === 'escritura'
        && count($r['vendedores']) === 2 && $r['vendedores'][0] === ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1970-01-01', 'uf' => null]
        && $r['vendedores'][1]['uf'] === 'SP' && $r['imovel']['uf'] === 'RJ');

    $p = $this->svc->criar(kitFichaDados(), '10.0.0.1', 'teste', 'kit-da-escritura');
    motorPagar($p);
    Http::assertSent(fn ($r) => $r->url() === 'https://motor.teste/v1/relatorios/relatorio-imovel' && $r['modo'] === 'escritura' && count($r['vendedores']) === 2);
    expect(app(App\Services\Ficha\Motor\MotorRelatorios::class)->opcoes()['escritura_ufs']['RJ']['acesa'])->toBeTrue();
});

/* Consultas avulsas de pessoa (entrega 2 da ficha da pessoa): a pessoa e o estado; preço das opções; devolução por fonte. */

function pessoaFichaDados(array $s = []): array
{
    return array_replace_recursive(['pessoa' => ['documento' => '111.444.777-35', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1980-05-10'], 'uf' => 'SP',
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25', 'telefone' => '']], $s);
}

function pessoaFichaOrcamento(array $orcamento = []): void
{
    app()->instance('ficha.consultas_pessoa', ['certidao-trabalhista' => ['SP' => ['PF' => 4.9, 'PJ' => 4.9]], 'processos' => ['MG' => ['PF' => 7.8, 'PJ' => 7.8]]]);
    motorApi(['orcamento' => $orcamento + ['taxa' => 4.9, 'execucao' => 0.0, 'nosso' => 4.9, 'emolumento' => 0.0, 'total' => 4.9, 'desconto_sobre' => 4.9,
        'piso' => 0.4, 'liberado' => true, 'motivo' => null],
        'status' => ['protocolo' => '900', 'status' => 'processando', 'motivo' => null, 'devolvido' => 0, 'preco' => 4.9, 'em_conferencia' => false, 'prazo' => null, 'documento_url' => null]]);
}

it('consulta de pessoa: o formulário pede nome, documento, nascimento e só os estados que vendem', function () {
    pessoaFichaOrcamento();
    $html = $this->get('https://fichadoimovel.com.br/documentos/certidao-trabalhista/pedir')->assertOk()
        ->assertSee('name="pessoa[nome]"', false)->assertSee('name="pessoa[documento]"', false)->assertSee('name="pessoa[nascimento]"', false)
        ->assertSee('>SP</option>', false)->assertDontSee('>MG</option>', false)
        ->assertDontSee('name="pessoa[finalidade]"', false)->assertDontSee('name="imovel[matricula]"', false)
        ->assertSee('&quot;semCartorio&quot;:true', false)->getContent();
    expect($html)->not->toContain('—');
    // O recibo sem cartório era só do IPTU: a nota e o destino do pedido vêm do formulário, não "prefeitura".
    $recibo = json_decode(html_entity_decode((string) preg_replace('/.*data-recibo="([^"]*)".*/s', '$1', $html)), true);
    expect($recibo['notaFechada'])->toBe('O preço muda com o estado e com o tipo de pessoa. Você vê o valor exato antes de pagar.')
        ->and($recibo['destinoPedido'])->toBe('a consulta começa');
    expect(file_get_contents(public_path('js/ficha-compra.js')))->toContain('r.notaFechada')->toContain('r.destinoPedido');
    // Sem preço, nem formulário nem cotação.
    $this->get('https://fichadoimovel.com.br/documentos/protestos/pedir')->assertNotFound();
    $this->postJson('https://fichadoimovel.com.br/documentos/protestos/cotar', pessoaFichaDados())->assertNotFound();
});

it('consulta de pessoa: cota com a pessoa, o estado e o nascimento, sem cartório e sem finalidade', function () {
    pessoaFichaOrcamento();
    $this->postJson('https://fichadoimovel.com.br/documentos/certidao-trabalhista/cotar', pessoaFichaDados())->assertOk()
        ->assertJson(['nosso' => 'R$ 4,90', 'cartorio' => 'R$ 0,00', 'total' => 'R$ 4,90']);

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/orcamento/documento/certidao-trabalhista') && $r['documento'] === '11144477735'
        && $r['nome'] === 'MARIA DA SILVA' && $r['uf'] === 'SP' && $r['nascimento'] === '1980-05-10' && ! isset($r['finalidade']));
});

it('consulta de pessoa: CPF sem nascimento e estado que não vende recusam sem chamar a API; CNPJ segue sem a data', function () {
    pessoaFichaOrcamento();
    $h = 'https://fichadoimovel.com.br/documentos/certidao-trabalhista/cotar';

    $this->postJson($h, pessoaFichaDados(['pessoa' => ['nascimento' => '']]))->assertStatus(422)->assertJson(['erro' => 'Informe a data de nascimento.']);
    $this->postJson($h, pessoaFichaDados(['uf' => 'MG']))->assertStatus(422);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/v1/orcamento/'));

    $this->postJson($h, pessoaFichaDados(['pessoa' => ['documento' => '11.222.333/0001-81', 'nascimento' => '']]))->assertOk();
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/orcamento/documento/certidao-trabalhista') && $r['documento'] === '11222333000181'
        && ! isset($r['nascimento']));
});

it('consulta de pessoa: o motivo da API aparece na cotação', function () {
    pessoaFichaOrcamento(['liberado' => false, 'motivo' => 'Esta consulta não está disponível para este CPF ou CNPJ neste estado.']);

    $this->postJson('https://fichadoimovel.com.br/documentos/certidao-trabalhista/cotar', pessoaFichaDados())->assertStatus(422)
        ->assertJson(['erro' => 'Esta consulta não está disponível para este CPF ou CNPJ neste estado.']);
});

it('consulta de pessoa: paga, envia com a referência, entrega e devolve a parte que não respondeu', function () {
    pessoaFichaOrcamento();
    $p = app(PedidoFichaService::class)->criar(pessoaFichaDados(), '10.0.0.1', 'teste', 'documento-certidao-trabalhista');
    motorPagar($p);
    $p->refresh();

    expect($p->status)->toBe(FichaPedido::EM_PRODUCAO)->and($p->protocolo_oficialdata)->toBe(900)->and($p->valor)->toBe(4.9)
        ->and((float) $p->emolumento)->toBe(0.0)->and($p->dados['uf'])->toBe('SP')
        // A pessoa, com o nascimento, fica em `pessoa`, que a retenção apaga.
        ->and($p->dados['pessoa'])->toEqual(['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1980-05-10'])
        ->and($p->descricao())->toBe('Consulta em SP');
    // O total cotado vai junto: fonte que sair do ar até o pedido volta no `devolvido` da API.
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/certidao-trabalhista') && $r['referencia'] === 'ficha-'.$p->id
        && $r['nascimento'] === '1980-05-10' && (float) $r['emolumento_max'] === 0.0 && (float) ($r['preco_cotado'] ?? -1) === 4.9 && ($r['marca'] ?? null) === 'ficha');

    // O Pix abaixo do mínimo do Asaas deixa a sobra no saldo: conta só o que a devolução somou.
    $antes = app(SaldoService::class)->getBalance($p->user->fresh());
    motorApi(['status' => ['status' => 'pronto', 'devolvido' => 2.0, 'documento_url' => '/v1/documentos/900/arquivo'] + $GLOBALS['motor']['status']]);
    $this->artisan('ficha:conferir-pedidos')->assertSuccessful();
    $p->refresh();
    expect($p->status)->toBe(FichaPedido::PRONTO)->and(Storage::disk('local')->get($p->arquivo_path))->toBe('%PDF-1.4 documento')
        ->and(round(app(SaldoService::class)->getBalance($p->user->fresh()) - $antes, 2))->toEqual(2.0);
    $this->get('https://fichadoimovel.com.br/pedidos/'.$p->token)->assertOk();
});

it('consulta de pessoa: processos é a busca nacional, sem estado no pedido', function () {
    pessoaFichaOrcamento();
    app()->instance('ficha.consultas_pessoa', ['certidao-trabalhista' => ['SP' => ['PF' => 4.9, 'PJ' => 4.9]],
        'processos' => array_fill_keys(App\Services\Relatorios\ComposicaoEssencial::UFS, ['PF' => 4.9, 'PJ' => 4.9])]);
    $semUf = fn (array $d) => array_diff_key($d, ['uf' => 1]);

    // O formulário não pergunta o estado; o recibo diz que o preço é fechado.
    $pedir = $this->get('https://fichadoimovel.com.br/documentos/processos/pedir')->assertOk()->assertDontSee('name="uf"', false)->getContent();
    $recibo = json_decode(html_entity_decode((string) preg_replace('/.*data-recibo="([^"]*)".*/s', '$1', $pedir)), true);
    expect($recibo['notaFechada'])->toBe('Preço fechado. A busca é em todo o Brasil.');
    $this->get('https://fichadoimovel.com.br/documentos/certidao-trabalhista/pedir')->assertOk()->assertSee('name="uf"', false);

    $this->postJson('https://fichadoimovel.com.br/documentos/processos/cotar', $semUf(pessoaFichaDados()))->assertOk();
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/orcamento/documento/processos') && ! isset($r['uf']) && $r['nascimento'] === '1980-05-10');
    $this->postJson('https://fichadoimovel.com.br/documentos/certidao-trabalhista/cotar', $semUf(pessoaFichaDados()))->assertStatus(422);

    $p = app(PedidoFichaService::class)->criar($semUf(pessoaFichaDados()), '10.0.0.1', 'teste', 'documento-processos');
    expect($p->dados['uf'])->toBe('')->and($p->descricao())->toBe('Busca nacional de processos');
});

it('e-protocolo recusa data futura antes de cotar', function (string $campo) {
    $this->postJson('https://fichadoimovel.com.br/documentos/protocolo-eletronico/cotar', motorEpDados([
        'eprotocolo' => $campo === 'data_titulo'
            ? ['data_titulo' => now('America/Sao_Paulo')->addDay()->toDateString()]
            : ['tipo_documento' => '1', 'tabeliao' => ['data_lavratura' => now('America/Sao_Paulo')->addDay()->toDateString()]],
    ]))->assertUnprocessable()->assertJsonValidationErrors('eprotocolo.'.$campo);

    Http::assertNothingSent();
})->with(['data_titulo', 'tabeliao.data_lavratura']);

it('certidão recusa data futura em português antes de cotar', function () {
    $amanha = now('America/Sao_Paulo')->addDay()->toDateString();
    $dados = ['certidao' => ['uf' => 'SP', 'municipio' => 'São Paulo', 'cartorio' => '1', 'pedido_por' => '4',
        'campos' => ['matricula' => '019.097', 'data' => $amanha, 'data_casamento' => $amanha], 'finalidade' => '2']];

    $this->postJson('https://fichadoimovel.com.br/documentos/certidao-onus/cotar', $dados)->assertUnprocessable()
        ->assertJson(['errors' => [
            'certidao.campos.data' => ['Confira a data.'],
            'certidao.campos.data_casamento' => ['Confira a data do casamento.'],
        ]]);

    Http::assertNothingSent();
});

it('assinante com a marca da imobiliária: o relatório sai só com a marca da Ficha (a dele vem pelo botão, 16/12/2026)', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $p = motorPedido();
    $plan = SubscriptionPlan::where('codigo', 'ficha_corretor')->firstOrFail();
    AccountSubscription::create(['user_id' => $p->user_id, 'subscription_plan_id' => $plan->id, 'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => 0, 'asaas_subscription_id' => 'sub_m', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);
    app(App\Services\Ficha\MarcaImobiliaria::class)->salvar($p->user->fresh(), ['nome' => 'Imobiliária Centro', 'contato' => 'CRECI 1234-J'], Illuminate\Http\UploadedFile::fake()->image('logo.png', 300, 100));
    $p->update(['protocolo_oficialdata' => null]);
    app(App\Services\Ficha\Motor\MotorApi::class)->enviar($p->fresh());

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/relatorios/relatorio-imovel') && $r['marca'] === 'ficha' && ! isset($r['marca_cliente']));
});

it('documento do cartório sai sem a marca da imobiliária, mesmo de assinante com marca', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'email' => 'ana@exemplo.com', 'cpf' => '52998224725']);
    $plan = SubscriptionPlan::where('codigo', 'ficha_corretor')->firstOrFail();
    AccountSubscription::create(['user_id' => $u->id, 'subscription_plan_id' => $plan->id, 'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => 0, 'asaas_subscription_id' => 'sub_d', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);
    app(App\Services\Ficha\MarcaImobiliaria::class)->salvar($u, ['nome' => 'Imobiliária Centro'], null);

    $p = motorDocPedido();
    expect($p->user_id)->toBe($u->id);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/matricula'));
    expect(collect(Http::recorded(fn ($r) => str_contains($r->url(), '/v1/documentos/') && isset($r['marca_cliente'])))->count())->toBe(0);
});

it('consulta de pessoa de assinante com marca: o pedido sai só com a marca da Ficha (a da imobiliária vem no botão)', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    pessoaFichaOrcamento();
    $u = User::factory()->create(['origem_cadastro' => 'ficha', 'email' => 'ana@exemplo.com', 'cpf' => '52998224725']);
    AccountSubscription::create(['user_id' => $u->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'ficha_corretor')->firstOrFail()->id, 'status' => AccountSubscription::STATUS_ATIVA,
        'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => 0, 'asaas_subscription_id' => 'sub_p', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);
    app(App\Services\Ficha\MarcaImobiliaria::class)->salvar($u, ['nome' => 'Imobiliária Centro'], null);

    $p = app(PedidoFichaService::class)->criar(pessoaFichaDados(), '10.0.0.1', 'teste', 'documento-certidao-trabalhista');
    $p->update(['user_id' => $u->id, 'protocolo_oficialdata' => null]);
    app(App\Services\Ficha\Motor\MotorApi::class)->enviar($p->fresh());

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/certidao-trabalhista') && $r['marca'] === 'ficha' && ! isset($r['marca_cliente']));
});

/* Da página da pessoa (15/12/2026): "Tirar uma certidão" e "Usar numa ficha" levam a pessoa. A tela mostra o nome e o
 * documento escondido; o número inteiro só o servidor usa, e só se a pessoa for da conta. */

function contaComPessoa(): array
{
    $u = User::factory()->create(['origem_cadastro' => 'ficha']);
    app(App\Services\Accounts\AccountService::class)->ensureForOwner($u);
    $p = App\Models\FichaPessoa::create(['user_id' => $u->id, 'documento' => '11144477735', 'tipo' => 'PF', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1980-05-10']);

    return [$u->fresh(), $p];
}

it('da pessoa: os botões levam a pessoa e os formulários a mostram sem o CPF inteiro', function () {
    pessoaFichaOrcamento();
    [$u, $p] = contaComPessoa();
    $h = 'https://fichadoimovel.com.br';
    $abrir = fn (string $c) => $this->actingAs($u)->get($h.$c)->assertOk()->getContent();

    expect($abrir('/app/pessoas/'.$p->id))->toContain('href="'.$h.'/app/certidoes?aba=consulta&amp;pessoa='.$p->id.'"')
        ->toContain('href="'.$h.'/app/relatorios/posso-comprar/pedir?pessoa='.$p->id.'"');

    $certidoes = $abrir('/app/certidoes?aba=consulta&pessoa='.$p->id);
    expect($certidoes)->toContain('MARIA DA SILVA')->toContain('•••.444.777-••')->toContain('/app/certidoes/certidao-trabalhista/pedir?pessoa='.$p->id.'"')
        ->not->toContain('11144477735')->not->toContain('111.444.777-35');

    foreach (['/app/certidoes/certidao-trabalhista/pedir?pessoa=' => 'pessoa', '/app/relatorios/posso-comprar/pedir?pessoa=' => 'vendedor'] as $c => $campo) {
        $html = $abrir($c.$p->id);
        expect($html)->toContain('MARIA DA SILVA')->toContain('•••.444.777-••')->toContain('name="da_pessoa['.$campo.']" value="'.$p->id.'"')
            ->not->toContain('name="'.$campo.'[documento]"')->not->toContain('11144477735')->not->toContain('111.444.777-35')->not->toContain('—');
    }
    // Sem a pessoa, ou com a de outra conta, o formulário é o de sempre.
    [, $alheia] = contaComPessoa();
    foreach (['', '?pessoa='.$alheia->id] as $q) {
        expect($abrir('/app/certidoes/certidao-trabalhista/pedir'.$q))->toContain('name="pessoa[documento]"')->not->toContain('da_pessoa');
    }
});

it('da pessoa: cota e pede com o documento guardado; pessoa de outra conta é recusada sem chamar a API', function () {
    pessoaFichaOrcamento();
    [$u, $p] = contaComPessoa();
    $h = 'https://fichadoimovel.com.br';

    $this->actingAs($u)->postJson($h.'/documentos/certidao-trabalhista/cotar', ['da_pessoa' => ['pessoa' => $p->id], 'uf' => 'SP'])->assertOk();
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/orcamento/documento/certidao-trabalhista') && $r['documento'] === '11144477735'
        && $r['nome'] === 'MARIA DA SILVA' && $r['nascimento'] === '1980-05-10');

    $this->actingAs($u)->postJson($h.'/produtos/posso-comprar/cotar', ['da_pessoa' => ['vendedor' => $p->id]] + Illuminate\Support\Arr::except(motorDados(), ['vendedor']))->assertOk();
    Http::assertSent(fn ($r) => str_contains($r->url(), '/v1/orcamento/') && str_contains($r->body(), '11144477735') && ! str_contains($r->url(), 'certidao-trabalhista'));

    [, $alheia] = contaComPessoa();
    $antes = count(Http::recorded());
    $this->actingAs($u)->postJson($h.'/documentos/certidao-trabalhista/cotar', ['da_pessoa' => ['pessoa' => $alheia->id], 'uf' => 'SP'])->assertStatus(422)
        ->assertJsonFragment(['Essa pessoa não está na sua conta. Preencha os dados de novo.']);
    app('auth')->forgetGuards(); // sem login: o teste guarda o da conta entre as requisições
    $this->postJson($h.'/documentos/certidao-trabalhista/cotar', ['da_pessoa' => ['pessoa' => $p->id], 'uf' => 'SP'])->assertStatus(422);
    expect(count(Http::recorded()))->toBe($antes);
});

it('consulta nacional sem UF no formulário, na cotação e no pedido', function (string $slug) {
    pessoaFichaOrcamento();
    app()->instance('ficha.consultas_pessoa', [$slug => ['SP' => ['PF' => 4.9, 'PJ' => 4.9]]]);
    $url = 'https://fichadoimovel.com.br/documentos/'.$slug;
    $dados = pessoaFichaDados();
    unset($dados['uf']);
    $this->get($url.'/pedir')->assertOk()->assertDontSee('name="uf"', false)->assertSee('Consulta nacional');
    $this->postJson($url.'/cotar', $dados)->assertOk();
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/orcamento/documento/'.$slug) && ! isset($r['uf']));
    $p = app(PedidoFichaService::class)->criar($dados, '10.0.0.1', 'teste', 'documento-'.$slug);
    expect($p->dados['uf'])->toBe('')->and($p->descricao())->toBe('Consulta nacional');
})->with(['protestos', 'dividas', 'sancoes']);
