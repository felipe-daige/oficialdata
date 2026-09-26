<?php

use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Services\Rpa\Dto\PesquisaPreviaConsulta;
use App\Services\Rpa\PesquisaPreviaService;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O consumo pelo Laravel — e o que ele existe para impedir.
 *
 * Todo teste aqui nasceu de um fato de 2026-08-19: dois pedidos saíram do saldo (R$ 15,24) sem o
 * nosso lado ter onde guardar os ids, e um `422` veio COM o dinheiro debitado.
 */
beforeEach(function () {
    config()->set('rpa.token', 'token-de-teste');
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.onr.permitir_protocolo', true);
});

function consultaTeste(): PesquisaPreviaConsulta
{
    return new PesquisaPreviaConsulta(cpfCnpj: '442.273.048-73', uf: 'SP', nomePessoa: 'JOAO PEDRO');
}

it('grava protocolo, slug e cobrança ANTES de qualquer pagamento', function () {
    Http::fake(['rpa:3000/onr/pnb/criar' => Http::response([
        'estado' => 'SUCESSO', 'protocolo' => 'PB2608000TESTE',
        'slug' => '3520a964-fd5a-46de-8e3a-6f5cc66c283f',
        'cobrancaId' => 'e70c1bc9-b494-47cf-bb95-d709a8e018b3',
        'total' => 7.62, 'saldo' => 99.64,
    ], 200)]);

    $pedido = app(PesquisaPreviaService::class)->criar(User::factory()->create(), consultaTeste());

    expect($pedido->estado)->toBe(PesquisaPreviaPedido::CRIADO)
        ->and($pedido->protocolo)->toBe('PB2608000TESTE')
        ->and($pedido->cobranca_uuid)->toBe('e70c1bc9-b494-47cf-bb95-d709a8e018b3')
        ->and((float) $pedido->valor_orcado)->toBe(7.62)
        ->and($pedido->valor_pago)->toBeNull();
});

/**
 * O pior caso da criação: o pedido nasce no portal e a cobrança falha. Sem gravar, esse pendente
 * fica invisível para nós e vence em 5 dias sem ninguém saber.
 */
it('grava o pendente mesmo quando a criação falha DEPOIS de o pedido existir no portal', function () {
    Http::fake(['rpa:3000/onr/pnb/criar' => Http::response([
        'estado' => 'FALHA', 'codigo' => 'FORMA_INESPERADA', 'mensagem' => 'SIPE recusou',
        'contexto' => ['protocolo' => 'PB2608000ORFAO', 'slug' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'],
    ], 200)]);

    expect(fn () => app(PesquisaPreviaService::class)->criar(User::factory()->create(), consultaTeste()))
        ->toThrow(RuntimeException::class);

    expect(PesquisaPreviaPedido::where('protocolo', 'PB2608000ORFAO')->exists())->toBeTrue();
});

/**
 * 🔴 O caso que custou dinheiro: erro do portal COM débito. Retentar aqui pagaria duas vezes.
 */
it('marca DIVERGENTE quando o pagamento falha mas o saldo caiu', function () {
    $pedido = PesquisaPreviaPedido::create([
        'user_id' => User::factory()->create()->id, 'documento' => '44227304873', 'uf' => 'SP',
        'estado' => PesquisaPreviaPedido::CRIADO, 'protocolo' => 'PB2608000X',
        'pesquisa_slug' => '3520a964-fd5a-46de-8e3a-6f5cc66c283f',
        'cobranca_uuid' => 'e70c1bc9-b494-47cf-bb95-d709a8e018b3',
    ]);

    Http::fake(['rpa:3000/onr/pnb/pagar' => Http::response([
        'estado' => 'FALHA', 'codigo' => 'FORMA_INESPERADA', 'mensagem' => 'devolveu 422',
        'contexto' => ['saldoAntes' => 99.64, 'saldoDepois' => 92.02, 'debitouMesmoComErro' => true],
    ], 200)]);

    $depois = app(PesquisaPreviaService::class)->pagar($pedido);

    expect($depois->estado)->toBe(PesquisaPreviaPedido::DIVERGENTE)
        ->and($depois->debitou())->toBeTrue();
});

it('não paga um pedido que não está pendente — pagar duas vezes é cobrar duas vezes', function () {
    $pedido = PesquisaPreviaPedido::create([
        'user_id' => User::factory()->create()->id, 'documento' => '44227304873', 'uf' => 'SP',
        'estado' => PesquisaPreviaPedido::PAGO, 'protocolo' => 'PB2608000Y',
    ]);

    Http::fake();

    expect(fn () => app(PesquisaPreviaService::class)->pagar($pedido))->toThrow(RuntimeException::class);

    Http::assertNothingSent();
});

/**
 * A reconciliação do caso `PB260800065219`: cobrança Efetivada e pedido que a origem não lista.
 */
it('a reconciliação marca DIVERGENTE quando a origem cobrou e não tem o pedido', function () {
    $pedido = PesquisaPreviaPedido::create([
        'user_id' => User::factory()->create()->id, 'documento' => '44227304873', 'uf' => 'SP',
        'estado' => PesquisaPreviaPedido::PAGO, 'protocolo' => 'PB260800065219',
        'cobranca_uuid' => '7b34472a-9e69-46b4-98c4-8e68f65ffb92',
    ]);

    Http::fake([
        'rpa:3000/onr/pnb/cobranca' => Http::response(['estado' => 'SUCESSO', 'status' => 'Efetivado'], 200),
        'rpa:3000/onr/pnb/listagem' => Http::response(['estado' => 'SUCESSO', 'total' => 0, 'pedidos' => []], 200),
    ]);

    $depois = app(PesquisaPreviaService::class)->conferir($pedido);

    expect($depois->estado)->toBe(PesquisaPreviaPedido::DIVERGENTE)
        ->and($depois->status_pagamento)->toBe('Efetivado')
        ->and($depois->conferido_em)->not->toBeNull();
});

it('a reconciliação promove para respondido quando a origem entrega', function () {
    $pedido = PesquisaPreviaPedido::create([
        'user_id' => User::factory()->create()->id, 'documento' => '44227304873', 'uf' => 'SP',
        'estado' => PesquisaPreviaPedido::PAGO, 'protocolo' => 'PB260800060888',
        'cobranca_uuid' => '01e18b9d-29ee-4b16-b882-3d1b5d2b6a27',
    ]);

    Http::fake([
        'rpa:3000/onr/pnb/cobranca' => Http::response(['estado' => 'SUCESSO', 'status' => 'Efetivado'], 200),
        'rpa:3000/onr/pnb/listagem' => Http::response(['estado' => 'SUCESSO', 'total' => 1, 'pedidos' => [
            ['protocolo' => 'PB260800060888', 'status' => 'Respondido', 'valor' => 7.62],
        ]], 200),
    ]);

    $depois = app(PesquisaPreviaService::class)->conferir($pedido);

    expect($depois->estado)->toBe(PesquisaPreviaPedido::RESPONDIDO)
        ->and((float) $depois->valor_pago)->toBe(7.62);
});

/**
 * O caso `PB260800065245`: a origem LISTA o pedido como pendente, mas o saldo caiu e a cobrança não
 * está quitada. Deixar isso como "criado" convidaria a pagar de novo — duas cobranças, um pedido.
 */
it('a reconciliação marca DIVERGENTE quando o saldo caiu e a cobrança segue em aberto', function () {
    $pedido = PesquisaPreviaPedido::create([
        'user_id' => User::factory()->create()->id, 'documento' => '44227304873', 'uf' => 'SP',
        'estado' => PesquisaPreviaPedido::CRIADO, 'protocolo' => 'PB260800065245',
        'cobranca_uuid' => 'e70c1bc9-b494-47cf-bb95-d709a8e018b3',
        'saldo_antes' => 99.64, 'saldo_depois' => 92.02,
    ]);

    Http::fake([
        'rpa:3000/onr/pnb/cobranca' => Http::response(['estado' => 'SUCESSO', 'status' => 'Pagamento em aberto'], 200),
        'rpa:3000/onr/pnb/listagem' => Http::response(['estado' => 'SUCESSO', 'total' => 1, 'pedidos' => [
            ['protocolo' => 'PB260800065245', 'status' => 'Aguardando pagamento', 'valor' => 7.62],
        ]], 200),
    ]);

    expect(app(PesquisaPreviaService::class)->conferir($pedido)->estado)
        ->toBe(PesquisaPreviaPedido::DIVERGENTE);
});

/**
 * 2026-09-25: os R$ 24,52 dos pedidos #12/#13 saíram do ONR sem linha em `provedor_custos` — a
 * matrícula registra o emolumento no `CertidaoPedidoService`, a pesquisa prévia não registrava em
 * lugar nenhum. O saldo derivado ficou R$ 24,52 acima do real (divergência do marco #7).
 */
it('pagamento aceito grava o emolumento no ledger do ONR', function () {
    $pedido = PesquisaPreviaPedido::create([
        'user_id' => User::factory()->create()->id, 'documento' => '44227304873', 'uf' => 'SP',
        'estado' => PesquisaPreviaPedido::CRIADO, 'protocolo' => 'PB2609000OK',
        'pesquisa_slug' => '3520a964-fd5a-46de-8e3a-6f5cc66c283f',
        'cobranca_uuid' => 'e70c1bc9-b494-47cf-bb95-d709a8e018b3', 'valor_orcado' => 7.62,
    ]);

    Http::fake(['rpa:3000/onr/pnb/pagar' => Http::response([
        'estado' => 'SUCESSO', 'status' => 'Respondido', 'respondido' => true,
        'pagamento' => ['status' => 'Efetivada', 'valor' => 7.62, 'saldoAntes' => 80.84, 'saldoDepois' => 73.22],
    ], 200)]);

    app(PesquisaPreviaService::class)->pagar($pedido);

    $linha = \App\Models\ProvedorCusto::where('provedor', 'ridigital')->sole();
    expect($linha->slug)->toBe('emolumento/pesquisa_previa_bens')
        ->and((float) $linha->custo_reais)->toBe(7.62);
});

it('pagamento com erro MAS com débito também grava — pela queda de saldo', function () {
    $pedido = PesquisaPreviaPedido::create([
        'user_id' => User::factory()->create()->id, 'documento' => '44227304873', 'uf' => 'SP',
        'estado' => PesquisaPreviaPedido::CRIADO, 'protocolo' => 'PB2609000DIV',
        'pesquisa_slug' => '3520a964-fd5a-46de-8e3a-6f5cc66c283f',
        'cobranca_uuid' => 'e70c1bc9-b494-47cf-bb95-d709a8e018b3', 'valor_orcado' => 7.62,
    ]);

    Http::fake(['rpa:3000/onr/pnb/pagar' => Http::response([
        'estado' => 'FALHA', 'codigo' => 'FORMA_INESPERADA', 'mensagem' => 'devolveu 422',
        'contexto' => ['saldoAntes' => 99.64, 'saldoDepois' => 92.02, 'debitouMesmoComErro' => true],
    ], 200)]);

    app(PesquisaPreviaService::class)->pagar($pedido);

    expect((float) \App\Models\ProvedorCusto::where('provedor', 'ridigital')->sole()->custo_reais)->toBe(7.62);
});

it('pagamento recusado SEM débito não grava nada', function () {
    $pedido = PesquisaPreviaPedido::create([
        'user_id' => User::factory()->create()->id, 'documento' => '44227304873', 'uf' => 'SP',
        'estado' => PesquisaPreviaPedido::CRIADO, 'protocolo' => 'PB2609000NAO',
        'pesquisa_slug' => '3520a964-fd5a-46de-8e3a-6f5cc66c283f',
        'cobranca_uuid' => 'e70c1bc9-b494-47cf-bb95-d709a8e018b3', 'valor_orcado' => 7.62,
    ]);

    Http::fake(['rpa:3000/onr/pnb/pagar' => Http::response([
        'estado' => 'FALHA', 'codigo' => 'SALDO', 'mensagem' => 'sem saldo',
        'contexto' => ['saldoAntes' => 3.00, 'saldoDepois' => 3.00, 'debitouMesmoComErro' => false],
    ], 200)]);

    app(PesquisaPreviaService::class)->pagar($pedido);

    expect(\App\Models\ProvedorCusto::where('provedor', 'ridigital')->count())->toBe(0);
});

it('o emolumento vai para o ledger com o LOTE que pediu — é por ele que a Trilha soma', function () {
    $user = User::factory()->create();
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1,
        'creditos_cobrados' => 7.62, 'fontes_selecionadas' => ['pesquisa_previa_bens'],
    ]);

    \Illuminate\Support\Facades\Queue::fake();

    $pedido = app(PesquisaPreviaService::class)->enfileirar($user, consultaTeste(), 'cliente', 1, $lote->id);
    $pedido->update([
        'estado' => PesquisaPreviaPedido::CRIADO, 'protocolo' => 'PB2609000LOTE',
        'pesquisa_slug' => '3520a964-fd5a-46de-8e3a-6f5cc66c283f',
        'cobranca_uuid' => 'e70c1bc9-b494-47cf-bb95-d709a8e018b3',
    ]);

    Http::fake(['rpa:3000/onr/pnb/pagar' => Http::response([
        'estado' => 'SUCESSO', 'status' => 'Respondido', 'respondido' => true,
        'pagamento' => ['status' => 'Efetivada', 'valor' => 7.62],
    ], 200)]);

    app(PesquisaPreviaService::class)->pagar($pedido->refresh());

    expect(\App\Models\ProvedorCusto::where('provedor', 'ridigital')->sole()->consulta_lote_id)->toBe($lote->id);
});
