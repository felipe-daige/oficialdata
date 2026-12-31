<?php

use App\Models\AdminActionLog;
use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Services\Nfse\ConferenciaTomador;
use App\Services\Nfse\EmissaoRecusada;
use App\Services\Nfse\EmissorNfse;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Notas fiscais de serviço emitidas pelo console, SOB PEDIDO (docs/produtos/admin/notas-fiscais.md).
 *
 * A primeira nota da empresa saiu à mão em 08/12/2026: o CNPJ do pagamento era de
 * uma filial baixada e a nota foi para a matriz, num cliente Asaas novo, sem tocar no do pagador.
 * Estes testes prendem esse caminho e as travas contra nota em dobro.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.asaas.recebimento_ambiente' => 'producao',
        'services.asaas.api_key' => 'chave-prod',
        'consultas.providers.minhareceita.base_url' => 'https://minhareceita.org',
    ]);
});

it('monta o taxes da nota a partir do config', function () {
    expect(config('nfse.tributos'))->toMatchArray([
        'retainIss' => false,
        'iss' => 5,
        'pis' => 0,
        'cofins' => 0,
        'csll' => 0,
        'inss' => 0,
        'ir' => 0,
        'pisCofinsTaxStatus' => 'STANDARD_TAXABLE_OPERATION',
        'operationPis' => 0.65,
        'operationCofins' => 3,
        'nbsCode' => '1.1506.21.00',
        'federalServiceTaxCode' => '010501',
        'taxSituationCode' => '000',
        'taxClassificationCode' => '000001',
        'operationIndicatorCode' => '100301',
    ])
        ->and(config('nfse.servico.codigo'))->toBe('01.05.01')
        ->and(config('nfse.servico.codigo_federal'))->toBe('010501');
});

it('avisa filial baixada e sugere a matriz', function () {
    Http::fake(['minhareceita.org/11222333000262' => Http::response([
        'razao_social' => 'EMPRESA FICTICIA LTDA',
        'descricao_situacao_cadastral' => 'BAIXADA',
        'logradouro' => 'RUA DAS FLORES',
        'numero' => '66',
        'bairro' => 'CENTRO',
        'cep' => '01001000',
        'municipio' => 'RIO DE JANEIRO',
        'uf' => 'RJ',
    ])]);

    $r = app(ConferenciaTomador::class)->conferir('11.222.333/0002-62');

    expect($r['tipo'])->toBe('cnpj')
        ->and($r['valido'])->toBeTrue()
        ->and($r['ativa'])->toBeFalse()
        ->and($r['razao_social'])->toBe('EMPRESA FICTICIA LTDA')
        ->and($r['matriz_sugerida'])->toBe('11222333000181')
        ->and($r['aviso'])->toContain('baixad');
});

it('aceita CPF sem consultar a Receita', function () {
    Http::fake();

    $r = app(ConferenciaTomador::class)->conferir('52998224725');

    expect($r['tipo'])->toBe('cpf')->and($r['valido'])->toBeTrue();
    Http::assertNothingSent();
});

it('recusa documento inválido', function () {
    Http::fake();

    expect(app(ConferenciaTomador::class)->conferir('11111111111111')['valido'])->toBeFalse();
    Http::assertNothingSent();
});

function pagamentoNfse(array $sobre = []): MercadoPagoPayment
{
    return MercadoPagoPayment::create(array_replace([
        'user_id' => User::factory()->create(['name' => 'Cliente Pagador'])->id,
        'tipo' => 'avulso',
        'gateway' => MercadoPagoPayment::GATEWAY_ASAAS,
        'pacote' => 'custom',
        'mp_payment_id' => 'pay_teste1',
        'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
        'status' => MercadoPagoPayment::STATUS_APPROVED,
        'payment_method' => 'credit_card',
        'valor' => 100,
        'creditos' => 100,
        'credited_at' => now()->subDays(12),
        'payload' => ['cobranca' => ['id' => 'pay_teste1', 'customer' => 'cus_pagador', 'value' => 100]],
    ], $sobre));
}

/**
 * Asaas simulado por método + caminho. `$notas` é o que `GET /v3/invoices` devolve por referência.
 *
 * @param  array<string, list<array<string, mixed>>>  $notas
 */
function fakeAsaasNfse(array $notas = [], ?Closure $criarNota = null, array $tomadores = []): void
{
    Http::fake(function (\Illuminate\Http\Client\Request $r) use ($notas, $criarNota, $tomadores) {
        $url = parse_url($r->url());
        $caminho = $url['path'] ?? '';
        parse_str($url['query'] ?? '', $q);

        return match (true) {
            $r->method() === 'GET' && $caminho === '/v3/invoices' => Http::response([
                'data' => isset($q['externalReference']) ? ($notas[$q['externalReference']] ?? []) : array_merge(...array_values($notas ?: [[]])),
                'hasMore' => false,
            ]),
            $r->method() === 'GET' && $caminho === '/v3/customers/cus_pagador' => Http::response([
                'id' => 'cus_pagador', 'name' => 'FILIAL BAIXADA LTDA', 'cpfCnpj' => '11222333000262', 'email' => 'pagador@exemplo.com',
            ]),
            // Por documento o Asaas acha o cliente do CHECKOUT de outra conta: a nota não pode usá-lo.
            $r->method() === 'GET' && $caminho === '/v3/customers' => Http::response(['data' => isset($q['externalReference'])
                ? ($tomadores[$q['externalReference']] ?? [])
                : [['id' => 'cus_checkout_outro', 'cpfCnpj' => $q['cpfCnpj'] ?? '', 'externalReference' => 'user:77']]]),
            $r->method() === 'POST' && $caminho === '/v3/customers' => Http::response(['id' => 'cus_novo'] + $r->data()),
            $r->method() === 'POST' && $caminho === '/v3/invoices' => $criarNota
                ? $criarNota($r)
                : Http::response(['id' => 'inv_1', 'status' => 'SCHEDULED', 'number' => null]),
            $r->method() === 'POST' && $caminho === '/v3/invoices/inv_1/authorize' => Http::response(['id' => 'inv_1', 'status' => 'SYNCHRONIZED']),
            $r->method() === 'POST' && $caminho === '/v3/invoices/inv_1/cancel' => Http::response(['id' => 'inv_1', 'status' => 'PROCESSING_CANCELLATION']),
            default => Http::response(['erro' => 'rota não simulada: '.$r->method().' '.$caminho], 599),
        };
    });
}

/** @return array<string, mixed> */
function dadosEmissao(array $sobre = []): array
{
    return array_replace([
        'documento' => '11222333000181',
        'nome' => 'MATRIZ ATIVA LTDA',
        'email' => 'financeiro@exemplo.com',
        'endereco' => ['logradouro' => 'Rua das Acacias', 'numero' => '90', 'complemento' => 'Sala 1401', 'bairro' => 'Centro', 'cep' => '01002000'],
        'valor' => 100.0,
        'descricao' => config('nfse.descricao_padrao'),
        'observacoes' => 'Referente ao pagamento de R$ 100,00.',
    ], $sobre);
}

it('emite para outro CNPJ sem mexer no cliente do pagamento', function () {
    $p = pagamentoNfse();
    $admin = User::factory()->create(['is_admin' => true]);
    fakeAsaasNfse();

    $nota = app(EmissorNfse::class)->emitir($p, dadosEmissao(), $admin);

    expect($nota['status'])->toBe('SYNCHRONIZED');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/v3/customers')
        && $r['cpfCnpj'] === '11222333000181' && $r['notificationDisabled'] === true
        && $r['externalReference'] === 'nfse:tomador:11222333000181');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/v3/invoices')
        && $r['customer'] === 'cus_novo'
        && $r['externalReference'] === 'pagamento:'.$p->id
        && $r['municipalServiceCode'] === '01.05.01'
        && $r['taxes']['iss'] === 5
        && (float) $r['value'] === 100.0);
    Http::assertNotSent(fn ($r) => in_array($r->method(), ['PUT', 'POST'], true) && str_contains($r->url(), 'cus_pagador'));
    expect(AdminActionLog::where('acao', 'nfse_emitida')->where('admin_user_id', $admin->id)->exists())->toBeTrue();
});

it('emite para o próprio pagador sem criar cliente', function () {
    $p = pagamentoNfse();
    fakeAsaasNfse();

    app(EmissorNfse::class)->emitir($p, dadosEmissao(['documento' => '11.222.333/0002-62']), User::factory()->create(['is_admin' => true]));

    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/v3/invoices') && $r['customer'] === 'cus_pagador');
    Http::assertNotSent(fn ($r) => $r->method() === 'POST' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/v3/customers'));
});

it('emite até 28/02/2027 e recusa a partir de 01/03, quando os impostos mudam', function () {
    $p = pagamentoNfse();
    $admin = User::factory()->create(['is_admin' => true]);
    fakeAsaasNfse();

    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-03-01 00:00', 'America/Sao_Paulo'));
    expect(fn () => app(EmissorNfse::class)->emitir($p, dadosEmissao(), $admin))->toThrow(EmissaoRecusada::class, 'impostos da nota mudaram');
    Http::assertNothingSent();

    // 23h59 de 28/02 em Brasília já é 01/03 em UTC.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-02-28 23:59', 'America/Sao_Paulo'));
    expect(app(EmissorNfse::class)->emitir($p, dadosEmissao(), $admin)['status'])->toBe('SYNCHRONIZED');
});

it('recusa segunda nota para o mesmo pagamento', function () {
    $p = pagamentoNfse();
    fakeAsaasNfse(['deposito:'.$p->id => [['id' => 'inv_velha', 'status' => 'AUTHORIZED', 'number' => '1', 'externalReference' => 'deposito:'.$p->id]]]);

    expect(fn () => app(EmissorNfse::class)->emitir($p, dadosEmissao(), User::factory()->create(['is_admin' => true])))
        ->toThrow(EmissaoRecusada::class, 'nº 1');
    Http::assertNotSent(fn ($r) => $r->method() === 'POST' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/v3/invoices'));
});

it('nota cancelada não impede nova emissão', function () {
    $p = pagamentoNfse();
    fakeAsaasNfse(['pagamento:'.$p->id => [['id' => 'inv_velha', 'status' => 'CANCELED', 'number' => '1', 'externalReference' => 'pagamento:'.$p->id]]]);

    $nota = app(EmissorNfse::class)->emitir($p, dadosEmissao(), User::factory()->create(['is_admin' => true]));

    expect($nota['id'])->toBe('inv_1');
});

it('mostra o motivo quando o Asaas recusa', function () {
    $p = pagamentoNfse();
    fakeAsaasNfse(criarNota: fn () => Http::response(['errors' => [['code' => 'failed', 'description' => 'A série da NF precisa ser informada.']]], 400));

    expect(fn () => app(EmissorNfse::class)->emitir($p, dadosEmissao(), User::factory()->create(['is_admin' => true])))
        ->toThrow(EmissaoRecusada::class, 'A série da NF precisa ser informada.');
    expect(AdminActionLog::where('acao', 'nfse_emitida')->exists())->toBeFalse();
});

it('cancela e registra o motivo', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    fakeAsaasNfse();

    $nota = app(EmissorNfse::class)->cancelar('inv_1', 'Tomador errado na nota', $admin);

    expect($nota['status'])->toBe('PROCESSING_CANCELLATION');
    $log = AdminActionLog::where('acao', 'nfse_cancelada')->first();
    expect($log)->not->toBeNull()->and($log->motivo)->toBe('Tomador errado na nota');
});

it('exige admin na tela', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/app/admin/notas-fiscais')
        ->assertForbidden();
});

it('lista pagamentos e mostra a nota emitida', function () {
    $p = pagamentoNfse();
    fakeAsaasNfse(['deposito:'.$p->id => [[
        'id' => 'inv_velha', 'status' => 'AUTHORIZED', 'number' => '1', 'value' => 100,
        'effectiveDate' => '2026-12-08', 'externalReference' => 'deposito:'.$p->id,
        'pdfUrl' => 'https://www.asaas.com/nota-1.pdf', 'customer' => 'cus_novo',
    ]]]);

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('app.admin.dinheiro', ['gaveta' => 'notas-fiscais']))
        ->assertOk()
        ->assertSee('Cliente Pagador')
        ->assertSee('1, Emitida')
        ->assertSee('https://www.asaas.com/nota-1.pdf', false);
});

it('mostra aviso quando o Asaas está fora', function () {
    pagamentoNfse();
    Http::fake(['*' => Http::response(['errors' => []], 503)]);

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('app.admin.dinheiro', ['gaveta' => 'notas-fiscais']))
        ->assertOk()
        ->assertSee('Notas indisponíveis')
        ->assertSee('Cliente Pagador');
});

it('não abre emissão de pagamento não aprovado ou de outro gateway', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $pendente = pagamentoNfse(['status' => MercadoPagoPayment::STATUS_PENDING]);
    $mp = pagamentoNfse(['gateway' => MercadoPagoPayment::GATEWAY_MERCADOPAGO, 'mp_payment_id' => 'mp_1']);

    $this->actingAs($admin)->get(route('app.admin.dinheiro', ['nota' => $pendente->id]))->assertNotFound();
    $this->actingAs($admin)->get(route('app.admin.dinheiro', ['nota' => $mp->id]))->assertNotFound();
});

it('abre o formulário com o tomador do pagamento', function () {
    $p = pagamentoNfse();
    fakeAsaasNfse();

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('app.admin.dinheiro', ['nota' => $p->id]))
        ->assertOk()
        ->assertSee('FILIAL BAIXADA LTDA')
        ->assertSee('11.222.333/0002-62')
        ->assertSee('01.05.01');
});

it('confere o tomador pela tela', function () {
    Http::fake(['minhareceita.org/*' => Http::response(['razao_social' => 'X LTDA', 'descricao_situacao_cadastral' => 'ATIVA'])]);

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->postJson('/app/admin/notas-fiscais/conferir', ['documento' => '11222333000181'])
        ->assertOk()
        ->assertJson(['ativa' => true, 'razao_social' => 'X LTDA']);
});

it('confirma emissão e volta com sucesso', function () {
    $p = pagamentoNfse();
    fakeAsaasNfse();

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->post('/app/admin/notas-fiscais/emitir/'.$p->id, dadosEmissao())
        ->assertRedirect('/app/admin/notas-fiscais')
        ->assertSessionHas('sucesso', fn ($m) => str_contains($m, 'emitida'));
});

it('recusa valor acima do pago', function () {
    $p = pagamentoNfse();
    fakeAsaasNfse();

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->post('/app/admin/notas-fiscais/emitir/'.$p->id, dadosEmissao(['valor' => 150]))
        ->assertSessionHasErrors('valor');
    Http::assertNotSent(fn ($r) => $r->method() === 'POST' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/v3/invoices'));
});

it('leva a lista antiga de notas à gaveta de Dinheiro', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/app/admin/notas-fiscais')
        ->assertRedirect(route('app.admin.dinheiro', ['gaveta' => 'notas-fiscais']));
});

it('reusa o tomador criado antes para nota', function () {
    $p = pagamentoNfse();
    fakeAsaasNfse(tomadores: ['nfse:tomador:11222333000181' => [['id' => 'cus_tomador', 'externalReference' => 'nfse:tomador:11222333000181']]]);

    app(EmissorNfse::class)->emitir($p, dadosEmissao(), User::factory()->create(['is_admin' => true]));

    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/v3/invoices') && $r['customer'] === 'cus_tomador');
    Http::assertNotSent(fn ($r) => $r->method() === 'POST' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/v3/customers'));
});

it('checkout não usa cliente criado para nota fiscal', function () {
    Http::fake(['*/v3/customers*' => Http::response(['data' => [
        ['id' => 'cus_nfse', 'externalReference' => 'nfse:tomador:11222333000181'],
        ['id' => 'cus_checkout', 'externalReference' => 'user:5'],
    ]])]);

    expect((new \App\Services\Asaas\AsaasClient('producao'))->clientePorDocumento('11222333000181')['id'])->toBe('cus_checkout');
});

it('recusa emissão enquanto outra do mesmo pagamento está em andamento', function () {
    $p = pagamentoNfse();
    fakeAsaasNfse();
    \Illuminate\Support\Facades\Cache::lock('nfse:pagamento:'.$p->id, 120)->get();

    expect(fn () => app(EmissorNfse::class)->emitir($p, dadosEmissao(), User::factory()->create(['is_admin' => true])))
        ->toThrow(EmissaoRecusada::class, 'em andamento');
    Http::assertNotSent(fn ($r) => $r->method() === 'POST' && str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/v3/invoices'));
});

it('acha o pagador em pagamento de assinatura', function () {
    // A cobrança de assinatura guarda a cobrança do Asaas direto no payload, sem o envelope `cobranca`.
    $p = pagamentoNfse(['tipo' => 'subscription', 'payload' => ['id' => 'pay_ass', 'customer' => 'cus_pagador', 'value' => 100]]);
    fakeAsaasNfse();

    expect(app(EmissorNfse::class)->tomadorDoPagamento($p)['customer_id'])->toBe('cus_pagador');
});

it('ignora nota de outro pagamento se o filtro do Asaas falhar', function () {
    $p = pagamentoNfse();
    fakeAsaasNfse(['pagamento:'.$p->id => [['id' => 'inv_outra', 'status' => 'AUTHORIZED', 'number' => '7', 'externalReference' => 'pagamento:999']]]);

    $nota = app(EmissorNfse::class)->emitir($p, dadosEmissao(), User::factory()->create(['is_admin' => true]));

    expect($nota['id'])->toBe('inv_1');
});
