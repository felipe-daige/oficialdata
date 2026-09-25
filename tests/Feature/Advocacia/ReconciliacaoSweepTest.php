<?php

use App\Models\CartorioDocumentoPedido;
use App\Models\CertidaoPedido;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Cartorio\DuvidasReconciliacaoCartorio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

/**
 * A fila das dúvidas que a reconciliação em processo não fechou.
 *
 * 🔴 É o último desfecho do `605` que ainda custava dinheiro. Quando a lista da origem também está
 * muda, o cliente é estornado sob incerteza — e se o pedido existia, o emolumento saiu do nosso
 * caixa e o documento fica órfão. Antes de 2026-08-21 isso ia para um `Log::warning` que ninguém lê:
 * a dúvida existia e não tinha dono.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.registradores.login', 'conta@exemplo.com');
    config()->set('consultas.registradores.senha', 'segredo');
});

function duvidaDeCartorio(array $contextoImovel = [], array $marcas = []): ConsultaResultado
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 43.0, 'fontes_selecionadas' => ['registradores_matricula'],
    ]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'ALVO LTDA', 'ativo' => true,
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => 'erro',
        'resultado_dados' => [
            '_alvo_contexto' => array_merge([
                'documento' => '11444777000161',
                'imovel_matricula' => '21916',
                'imovel_cartorio' => '1',
                'imovel_municipio' => 'Taquaritinga',
                'imovel_uf' => 'SP',
            ], $contextoImovel),
            '_fontes_erro' => ['registradores_matricula' => array_merge([
                'origem' => 'integracao', 'status' => 'retry', 'codigo' => 605, 'tentativas' => 0,
            ], $marcas)],
        ],
        'consultado_em' => now(),
    ]);
}

function fakeLista(array $pedidos, int $code = 200): void
{
    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => $code,
        'header' => ['billable' => true, 'price' => '0.2'],
        'errors' => [],
        'data' => [['informacoes_conta' => [], 'pedidos' => $pedidos]],
    ], 200)]);
}

it('a dúvida aberta entra na fila; a já conferida não', function () {
    duvidaDeCartorio();
    duvidaDeCartorio(marcas: ['reconciliado' => true]);

    $fila = app(DuvidasReconciliacaoCartorio::class)->abertas();

    expect($fila)->toHaveCount(1)
        ->and($fila->first()['fonte'])->toBe('registradores_matricula');
});

it('só o 605 é dúvida — 620 já declarou que nada foi descontado', function () {
    duvidaDeCartorio(marcas: ['codigo' => 620]);

    expect(app(DuvidasReconciliacaoCartorio::class)->abertas())->toBeEmpty();
});

it('sem dúvida na fila o sweep não toca na origem — custo zero no dia normal', function () {
    Http::fake();

    $this->artisan('consulta:reconciliar-cartorio')
        ->expectsOutputToContain('Nenhuma dúvida')
        ->assertSuccessful();

    Http::assertNothingSent();
});

it('--pendentes lista sem chamar nada', function () {
    duvidaDeCartorio();
    Http::fake();

    $this->artisan('consulta:reconciliar-cartorio --pendentes')->assertSuccessful();

    Http::assertNothingSent();
    // A dúvida continua aberta: listar não é conferir.
    expect(app(DuvidasReconciliacaoCartorio::class)->abertas())->toHaveCount(1);
});

it('acha o pedido pago e agenda a entrega, sem recobrar o cliente', function () {
    $resultado = duvidaDeCartorio();
    $saldoAntes = $resultado->lote->creditos_cobrados;

    fakeLista([[
        'protocolo' => 'VM030158741',
        'data' => now('America/Sao_Paulo')->format('d/m/Y'),
        'matricula' => '21916',
        'cartorio' => '01º - TAQUARITINGA - SP',
    ]]);

    $this->artisan('consulta:reconciliar-cartorio')->assertSuccessful();

    // Documento pago volta a ter dono: a etapa 2 entrega e o gate de venda conhece o protocolo.
    $pedido = CertidaoPedido::where('tipo', 'registradores_matricula')->first();
    expect($pedido)->not->toBeNull()
        ->and($pedido->correlacao['numero_pedido'])->toBe('VM030158741')
        ->and(CartorioDocumentoPedido::where('numero_pedido', 'VM030158741')->exists())->toBeTrue()
        // 🔴 NÃO recobra: o estorno já aconteceu e cobrar dias depois por algo que o cliente não
        // pediu de novo é pior que absorver o emolumento.
        ->and($resultado->lote->fresh()->creditos_cobrados)->toBe($saldoAntes);

    // Dúvida encerrada.
    expect(app(DuvidasReconciliacaoCartorio::class)->abertas())->toBeEmpty();
});

it('lista vazia encerra a dúvida como "nada protocolado"', function () {
    $resultado = duvidaDeCartorio();
    fakeLista([]);

    $this->artisan('consulta:reconciliar-cartorio')->assertSuccessful();

    $erro = ((array) $resultado->fresh()->resultado_dados)['_fontes_erro']['registradores_matricula'];
    expect($erro['reconciliado'])->toBeTrue()
        ->and(CertidaoPedido::count())->toBe(0);
});

it('origem muda conta tentativa e desiste no teto — a dúvida vira fila do humano', function () {
    $resultado = duvidaDeCartorio(marcas: [
        'reconciliacao_tentativas' => DuvidasReconciliacaoCartorio::TETO_TENTATIVAS - 1,
    ]);

    fakeLista([], code: 608);

    $this->artisan('consulta:reconciliar-cartorio')->assertFailed();

    $erro = ((array) $resultado->fresh()->resultado_dados)['_fontes_erro']['registradores_matricula'];
    expect($erro['reconciliacao_desistiu'])->toBeTrue()
        // Nunca marca conferido: ninguém conferiu.
        ->and($erro)->not->toHaveKey('reconciliado')
        // Sai da fila automática, entra na do admin.
        ->and(app(DuvidasReconciliacaoCartorio::class)->abertas())->toBeEmpty()
        ->and(app(DuvidasReconciliacaoCartorio::class)->abertas(incluirDesistidas: true))->toHaveCount(1);
});

it('lote velho sem identificadores do imóvel não é chutado', function () {
    // Anterior a 2026-08-21: `_alvo_contexto` sem os `imovel_*`. Não há o que casar — e casar por
    // aproximação entregaria o documento de um cliente a outro.
    $resultado = duvidaDeCartorio(contextoImovel: [
        'imovel_matricula' => '', 'imovel_cartorio' => '',
        'imovel_municipio' => '', 'imovel_uf' => '',
    ]);

    fakeLista([[
        'protocolo' => 'VM030158741',
        'data' => now('America/Sao_Paulo')->format('d/m/Y'),
        'matricula' => '21916',
        'cartorio' => '01º - TAQUARITINGA - SP',
    ]]);

    $this->artisan('consulta:reconciliar-cartorio')->assertSuccessful();

    expect(CertidaoPedido::count())->toBe(0);
    $erro = ((array) $resultado->fresh()->resultado_dados)['_fontes_erro']['registradores_matricula'];
    expect($erro)->not->toHaveKey('reconciliado')
        ->and($erro['reconciliacao_tentativas'])->toBe(1);
});

it('uma chamada confere a fila inteira', function () {
    duvidaDeCartorio();
    duvidaDeCartorio();
    duvidaDeCartorio();

    fakeLista([]);

    $this->artisan('consulta:reconciliar-cartorio')->assertSuccessful();

    // O `matric/lista` é da CONTA, não do imóvel: 3 dúvidas, 1 chamada, R$ 0,20 no total.
    expect(Http::recorded()->count())->toBe(1)
        ->and(app(DuvidasReconciliacaoCartorio::class)->abertas())->toBeEmpty();
});

it('resposta muda (codigo 0) também é dúvida — o ato pode ter sido protocolado', function () {
    // Lote #773: corpo sem JSON, `codigo 0`, gravado como `fatal`. Ficava fora da fila e o
    // emolumento, se saiu, ficava órfão para sempre.
    duvidaDeCartorio(marcas: ['codigo' => 0, 'status' => 'fatal']);

    expect(app(DuvidasReconciliacaoCartorio::class)->abertas())->toHaveCount(1);
});
