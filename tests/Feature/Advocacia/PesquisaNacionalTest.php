<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\PesquisaPreviaPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\PesquisaNacional as N;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake();
    // Reabrir o lote de um estado exige a pesquisa prévia pronta (robô ligado), como em produção.
    ligarRpaTeste();
    config([
        'consultas.registradores.previa_nacional.habilitado' => true,
        'consultas.registradores.previa_nacional.somente_admin' => false,
        'rpa.onr.cobertura_por_uf' => ['SP' => ['valor' => 7.62], 'RJ' => ['valor' => 52.18], 'MA' => ['valor' => 0]],
    ]);
    $caixa = Mockery::mock(CaixaOnr::class);
    $caixa->shouldReceive('motivoSemCaixa')->andReturn(null)->byDefault();
    app()->instance(CaixaOnr::class, $caixa);
});

function pnDono(float $saldo = 500.0): User
{
    $u = User::factory()->create(['credits' => $saldo, 'cnpj' => '19131243000197', 'cpf' => null]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => $saldo, 'balance_after' => $saldo]);

    return $u;
}

function pnDados(User $u, array $mais = []): array
{
    return $mais + ['documento' => '529.982.247-25', 'ufs' => ['SP', 'RJ'], 'versao' => app(N::class)->precos($u)['versao'],
        'chave' => (string) Str::uuid()];
}

function pnDebitos(User $u): float
{
    return (float) SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->sum('amount');
}

function pnDevolvido(User $u): float
{
    return (float) SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_refund')->sum('amount');
}

function pnPrevia(CertidaoPedido $p, string $uf, string $estado, array $mais = []): PesquisaPreviaPedido
{
    return PesquisaPreviaPedido::create($mais + [
        'user_id' => $p->user_id, 'conta' => 'principal', 'idempotency_key' => (string) Str::uuid(), 'documento' => '52998224725',
        'uf' => $uf, 'finalidade' => 2, 'estado' => $estado, 'referencia_tipo' => 'consulta_lote',
        'referencia_id' => $p->correlacao['lotes'][$uf],
    ]);
}

it('fechada: a tela some e o serviço recusa sem cobrar', function () {
    config(['consultas.registradores.previa_nacional.habilitado' => false]);
    $u = pnDono();
    $this->actingAs($u)->get('/app/consultas/pesquisa-nacional')->assertNotFound();
    expect(fn () => app(N::class)->confirmar($u, pnDados($u)))->toThrow(ValidationException::class)
        ->and(pnDebitos($u))->toBe(0.0)->and(CertidaoPedido::count())->toBe(0);
});

it('preço: a taxa entra uma vez, cada estado leva o próprio emolumento e estado sem valor fica fora', function () {
    $u = pnDono();
    $p = app(N::class)->precos($u);
    expect(array_keys($p['ufs']))->toBe(['RJ', 'SP'])
        ->and($p['ufs']['SP'])->toBeGreaterThanOrEqual(7.62)->and($p['ufs']['RJ'])->toBeGreaterThanOrEqual(52.18)
        ->and($p['taxa'])->toBeGreaterThan(0.0)
        ->and(N::total($p, ['SP', 'RJ']))->toBe(round($p['taxa'] + $p['ufs']['SP'] + $p['ufs']['RJ'], 2))
        ->and(N::total($p, ['SP']))->toBe(round($p['taxa'] + $p['ufs']['SP'], 2));
});

it('a prévia nacional usa a taxa do Gratuito em todos os planos de investigação', function (string $plano) {
    $u = usuarioNoPlano($plano);
    foreach ([null, 'api'] as $canal) {
        $precos = app(N::class)->precos($u, $canal);

        expect($precos)->toBe(N::precosDe(0, $canal))
            ->and($precos['taxa'])->toBe(29.90)
            ->and(N::total($precos, ['SP', 'RJ']))->toBe(89.70);
    }
})->with(['investigacao_50', 'investigacao_100', 'investigacao_ilimitado']);

it('confirmar debita a taxa e cada estado à parte, abre um lote a R$ 0 por estado e não cobra de novo no duplo clique', function () {
    $u = pnDono();
    $dados = pnDados($u);
    $precos = app(N::class)->precos($u);
    $p = app(N::class)->confirmar($u, $dados);

    $total = N::total($precos, ['SP', 'RJ']);
    expect(-pnDebitos($u))->toBe($total)
        ->and(SaldoTransacao::where('source_type', CertidaoPedido::class)->where('source_id', $p->id)->where('type', 'consulta_lote')->count())->toBe(3)
        ->and($p->tipo)->toBe(N::TIPO)->and($p->estado)->toBe(N::PROCESSANDO)
        ->and(array_keys($p->correlacao['lotes']))->toEqualCanonicalizing(['SP', 'RJ']);
    $lotes = ConsultaLote::whereIn('id', array_values($p->correlacao['lotes']))->get();
    expect($lotes)->toHaveCount(2)
        ->and($lotes->pluck('origem')->unique()->all())->toBe([ConsultaLote::ORIGEM_PREVIA_NACIONAL])
        ->and((float) $lotes->sum('creditos_cobrados'))->toBe(0.0);

    $outra = app(N::class)->confirmar($u, $dados);
    expect($outra->id)->toBe($p->id)->and(-pnDebitos($u))->toBe($total)->and(ConsultaLote::count())->toBe(2);
});

it('recusa sem cobrar nem abrir pedido', function (Closure $ajuste) {
    $u = pnDono();
    $dados = $ajuste($u, pnDados($u));
    expect(fn () => app(N::class)->confirmar($u, $dados))->toThrow(ValidationException::class)
        ->and(SaldoTransacao::where('source_type', CertidaoPedido::class)->count())->toBe(0)
        ->and(CertidaoPedido::count())->toBe(0)->and(ConsultaLote::count())->toBe(0);
})->with([
    'preço mudou' => [fn ($u, $d) => ['versao' => str_repeat('a', 40)] + $d],
    'estado sem valor medido' => [fn ($u, $d) => ['ufs' => ['SP', 'MA']] + $d],
    'nenhum estado' => [fn ($u, $d) => ['ufs' => []] + $d],
    'documento inválido' => [fn ($u, $d) => ['documento' => '111.111.111-11'] + $d],
    'sem saldo' => [function ($u, $d) {
        SaldoTransacao::create(['user_id' => $u->id, 'type' => 'consulta_lote', 'amount' => -490, 'balance_after' => 10]);
        $u->update(['credits' => 10]);

        return $d;
    }],
    'caixa do ONR não cobre, com a espera desligada' => [function ($u, $d) {
        config(['rpa.onr.espera_caixa_horas' => 0]);
        $caixa = Mockery::mock(CaixaOnr::class);
        $caixa->shouldReceive('motivoSemCaixa')->andReturn(CaixaOnr::MENSAGEM);
        app()->instance(CaixaOnr::class, $caixa);

        return $d;
    }],
]);

// Falta de crédito NOSSO no ONR (Felipe, 11/12/2026): cada estado vira uma pesquisa prévia, que espera o
// crédito até 24 h (EsperaCaixaOnr). A nacional não recusa mais na confirmação.
it('sem crédito nosso no ONR a nacional é confirmada e os estados esperam na fila das prévias', function () {
    $caixa = Mockery::mock(CaixaOnr::class);
    $caixa->shouldReceive('motivoSemCaixa')->andReturn(CaixaOnr::MENSAGEM);
    app()->instance(CaixaOnr::class, $caixa);
    $u = pnDono();

    $p = app(N::class)->confirmar($u, pnDados($u));
    expect($p->exists)->toBeTrue()->and(pnDebitos($u))->toBeLessThan(0);
});

it('conferência devolve só o estado sem pagamento provado, uma vez, e fecha quando todos terminam', function () {
    $u = pnDono();
    $precos = app(N::class)->precos($u);
    $p = app(N::class)->confirmar($u, pnDados($u));
    pnPrevia($p, 'SP', PesquisaPreviaPedido::FALHA);
    pnPrevia($p, 'RJ', PesquisaPreviaPedido::RESPONDIDO, ['valor_pago' => 52.18, 'pago_em' => now()]);

    app(N::class)->conferir($p);
    app(N::class)->conferir($p->fresh());

    expect(pnDevolvido($u))->toBe($precos['ufs']['SP'])
        ->and($p->fresh()->estado)->toBe(N::CONCLUIDA)
        ->and($p->fresh()->correlacao['estornos'])->toBe(['SP' => $precos['ufs']['SP']]);
});

it('estado em andamento ou com pagamento sem prova não é devolvido', function () {
    $u = pnDono();
    $p = app(N::class)->confirmar($u, pnDados($u));
    pnPrevia($p, 'SP', PesquisaPreviaPedido::FALHA, ['protocolo' => 'P123', 'saldo_antes' => null, 'saldo_depois' => null]);
    pnPrevia($p, 'RJ', PesquisaPreviaPedido::PAGO);

    app(N::class)->conferir($p);

    expect(pnDevolvido($u))->toBe(0.0)->and($p->fresh()->estado)->toBe(N::PROCESSANDO);
});

it('todos os estados sem pagamento: devolve também a taxa', function () {
    $u = pnDono();
    $precos = app(N::class)->precos($u);
    $p = app(N::class)->confirmar($u, pnDados($u));
    pnPrevia($p, 'SP', PesquisaPreviaPedido::FALHA);
    pnPrevia($p, 'RJ', PesquisaPreviaPedido::FALHA);

    app(N::class)->conferir($p);

    expect(pnDevolvido($u))->toBe(N::total($precos, ['SP', 'RJ']))->and($p->fresh()->estado)->toBe(N::CONCLUIDA);
});

it('estado que ficou sem lote: reabre na conferência; depois de 30 min sem lote, devolve', function () {
    $u = pnDono();
    $precos = app(N::class)->precos($u);
    $p = app(N::class)->confirmar($u, pnDados($u));
    $c = $p->correlacao;
    unset($c['lotes']['RJ']);
    $p->update(['correlacao' => $c]);

    app(N::class)->conferir($p->fresh());
    expect($p->fresh()->correlacao['lotes'])->toHaveKey('RJ')->and(pnDevolvido($u))->toBe(0.0);

    $p = $p->fresh();
    $c = $p->correlacao;
    unset($c['lotes']['RJ']);
    $p->update(['correlacao' => $c, 'solicitado_em' => now()->subMinutes(31)]);
    app(N::class)->conferir($p->fresh());
    expect(pnDevolvido($u))->toBe($precos['ufs']['RJ'])->and($p->fresh()->correlacao['lotes'])->not->toHaveKey('RJ');
});

it('tela: lista o preço por estado e o pedido com o andamento de cada um', function () {
    $u = pnDono();
    $p = app(N::class)->confirmar($u, pnDados($u));
    pnPrevia($p, 'RJ', PesquisaPreviaPedido::RESPONDIDO);
    $this->actingAs($u)->get('/app/consultas/pesquisa-nacional')->assertOk()
        ->assertSee('Pesquisa prévia nacional')->assertSee('Rio de Janeiro')->assertDontSee('Maranhão')
        ->assertSee('#'.$p->id)->assertSee(route('app.consulta.lote.show', $p->correlacao['lotes']['RJ']), false);
});

// Desconto por volume no mês (07/12/2026): a taxa do pedido é UM ato no contador, por mais estados que tenha.
it('volume: o pedido nacional ocupa uma posição só', function () {
    $u = pnDono();
    $p = app(N::class)->confirmar($u, pnDados($u));

    expect(\App\Models\FranquiaConsumoRegistro::where('eixo', \App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO)
        ->where('alvo_chave', 'pedido:'.$p->id)->count())->toBe(1)
        ->and($p->fresh()->correlacao['volume_registro_id'] ?? null)->toBeInt();
});
