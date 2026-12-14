<?php

use App\Jobs\AndarPesquisaQualificadaJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\ProvedorCusto;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\Cartorio\PesquisaQualificada as Q;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config([
        'consultas.registradores.qualificada.habilitado' => true,
        'consultas.registradores.qualificada.somente_admin' => false,
        'consultas.registradores.qualificada.limite_pedidos' => -1,
    ]);
});

function pqDono(float $saldo = 500.0, bool $deposito = true, bool $admin = false): User
{
    $u = User::factory()->create(['credits' => $saldo, 'cnpj' => '19131243000197', 'cpf' => null, 'is_admin' => $admin]);
    if ($deposito) {
        SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => $saldo, 'balance_after' => $saldo]);
    }

    return $u;
}

function pqDados(array $mais = []): array
{
    return $mais + ['documento' => '529.982.247-25', 'uf' => 'sp', 'municipio' => 'São Paulo', 'cartorios' => [2, 1]];
}

function pqPreparo(array $ordinais = [1, 2], float $cada = 7.62): array
{
    return ['estado' => 'SUCESSO', 'total' => round($cada * count($ordinais), 2), 'saldo' => 200.0, 'pedido_permitido' => false,
        'cartorios' => array_map(fn ($n) => ['cidade' => 'SÃO PAULO - CAPITAL', 'numero' => $n, 'nome' => sprintf('%02dº Cartório', $n),
            'valor' => $cada - 0.09, 'iss' => 0.09, 'total' => $cada], $ordinais)];
}

function pqCotada(User $u, array $dados = [], array $ordinais = [1, 2]): CertidaoPedido
{
    $p = app(Q::class)->pedirCotacao($u, pqDados($dados));
    app(Q::class)->registrarCotacao($p, pqPreparo($ordinais));

    return $p->fresh();
}

function pqDebitos(User $u): float
{
    return (float) SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->sum('amount');
}

it('lê o ordinal do rótulo do ONR e deixa de fora o rótulo sem ordinal', function () {
    expect(Q::ordinaisDe(['01º RI - SÃO PAULO - SP', '10º RI - SÃO PAULO - SP', 'RI - SEM NÚMERO - SP']))
        ->toBe([1 => '01º RI - SÃO PAULO - SP', 10 => '10º RI - SÃO PAULO - SP']);
});

it('acha os cartórios da cidade sem depender de acento nem de caixa', function () {
    $c = Q::cartoriosDaCidade('sp', 'sao paulo');
    expect(array_keys($c))->toBe(range(1, 18))->and($c[1])->toBe('01º RI - SÃO PAULO - SP')
        ->and(Q::cartoriosDaCidade('SP', 'Cidade Que Não Existe'))->toBe([]);
});

it('recusa sem criar pedido', function (Closure $ajuste, array $dados) {
    $u = pqDono();
    $ajuste($u);
    expect(fn () => app(Q::class)->pedirCotacao($u, pqDados($dados)))->toThrow(ValidationException::class)
        ->and(CertidaoPedido::where('tipo', Q::TIPO)->count())->toBe(0);
})->with([
    'portão fechado' => [fn () => config(['consultas.registradores.qualificada.habilitado' => false]), []],
    'só admin' => [fn () => config(['consultas.registradores.qualificada.somente_admin' => true]), []],
    // O `tests/Pest.php` esvazia a lista do 1º depósito em todo teste: aqui ela volta só para esta fonte.
    'sem depósito' => [function (User $u) {
        config(['advocacia.fontes_exigem_deposito' => [Q::TIPO]]);
        SaldoTransacao::where('user_id', $u->id)->delete();
    }, []],
    'documento inválido' => [fn () => null, ['documento' => '111.111.111-11']],
    'UF inválida' => [fn () => null, ['uf' => 'XX']],
    'cidade fora do rol' => [fn () => null, ['municipio' => 'Cidade Que Não Existe']],
    'cartório fora do rol' => [fn () => null, ['cartorios' => [1, 19]]],
    'cartório repetido' => [fn () => null, ['cartorios' => [1, 1]]],
    'sem cartório' => [fn () => null, ['cartorios' => []]],
]);

it('admin passa com somente_admin ligado', function () {
    config(['consultas.registradores.qualificada.somente_admin' => true]);
    expect(app(Q::class)->pedirCotacao(pqDono(admin: true), pqDados())->estado)->toBe(Q::COTANDO);
});

it('pedir cotação não cobra, não abre lote e despacha a cotação', function () {
    $u = pqDono();
    $p = app(Q::class)->pedirCotacao($u, pqDados());

    expect($p->estado)->toBe(Q::COTANDO)->and($p->tipo)->toBe(Q::TIPO)->and($p->user_id)->toBe($u->id)
        ->and($p->alvo_documento)->toBe('52998224725')->and($p->alvo_tipo)->toBe('participante')->and($p->participante_id)->not->toBeNull()
        ->and($p->alvo_contexto)->toMatchArray(['uf' => 'SP', 'municipio' => 'SÃO PAULO', 'cartorios' => [1, 2], 'finalidade' => '2'])
        ->and($p->correlacao['chave_idempotencia'])->toMatch('/^[0-9a-f-]{36}$/')
        ->and(ConsultaLote::where('user_id', $u->id)->count())->toBe(0)->and(pqDebitos($u))->toBe(0.0);
    Queue::assertPushed(AndarPesquisaQualificadaJob::class, fn ($j) => $j->pedidoId === $p->id && $j->passo === 'cotar');
});

it('o mesmo pedido aberto volta, em qualquer ordem de cartórios', function () {
    $u = pqDono();
    $a = app(Q::class)->pedirCotacao($u, pqDados(['cartorios' => [1, 2]]));
    $b = app(Q::class)->pedirCotacao($u, pqDados(['cartorios' => [2, 1], 'documento' => '52998224725']));
    expect($b->id)->toBe($a->id)->and(CertidaoPedido::where('tipo', Q::TIPO)->count())->toBe(1);
});

it('cotação sem resposta há mais de 10 min falha e nasce outra', function () {
    $u = pqDono();
    $a = app(Q::class)->pedirCotacao($u, pqDados());
    $this->travel(11)->minutes();
    $b = app(Q::class)->pedirCotacao($u, pqDados());
    expect($b->id)->not->toBe($a->id)->and($a->fresh()->estado)->toBe(CertidaoPedido::FALHOU);
});

it('a cotação fixa o preço: Gratuito em SP, 1 cartório, R$ 37,52', function () {
    $p = pqCotada(pqDono(), ['cartorios' => [1]], [1]);
    expect($p->estado)->toBe(Q::COTADA)
        ->and($p->alvo_contexto['preco']['total'])->toBe(37.52)
        ->and($p->alvo_contexto['preco']['taxa_servico'])->toBe(29.9)
        ->and($p->alvo_contexto['preco']['emolumento'])->toBe(7.62)
        ->and($p->correlacao['versao'])->toMatch('/^[0-9a-f-]{36}$/');
});

it('cotação que não traz todos os cartórios pedidos não vale', function () {
    $p = app(Q::class)->pedirCotacao(pqDono(), pqDados());
    expect(fn () => app(Q::class)->registrarCotacao($p, pqPreparo([1])))->toThrow(RuntimeException::class)
        ->and($p->fresh()->estado)->toBe(Q::COTANDO);
});

it('falhar a cotação encerra sem cobrança', function () {
    $u = pqDono();
    $p = app(Q::class)->pedirCotacao($u, pqDados());
    app(Q::class)->falharCotacao($p, 'O ONR não cotou: cartório 2 não atende.');
    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and($p->fresh()->erro)->toContain('cartório 2')->and(pqDebitos($u))->toBe(0.0);
});

it('confirmar debita uma vez, abre lote concluído e despacha o envio', function () {
    $u = pqDono();
    $p = pqCotada($u);
    $total = $p->alvo_contexto['preco']['total'];

    $a = app(Q::class)->confirmar($p, $u, $p->correlacao['versao']);
    $b = app(Q::class)->confirmar($p->fresh(), $u, $p->correlacao['versao']);

    $lote = ConsultaLote::find($a->consulta_lote_id);
    expect($a->estado)->toBe(Q::ENVIANDO)->and($a->correlacao['qualif_fase'])->toBe('preparacao')->and($b->id)->toBe($a->id)
        ->and(pqDebitos($u))->toBe(-$total)
        ->and($lote->status)->toBe(ConsultaLote::STATUS_CONCLUIDO)->and((float) $lote->creditos_cobrados)->toBe($total)
        ->and($lote->fontes_selecionadas)->toBe([Q::TIPO])
        ->and(ConsultaResultado::where('consulta_lote_id', $lote->id)->first()->resultado_dados[Q::TIPO]['status_consulta'])->toBe('ENVIANDO');
    Queue::assertPushed(AndarPesquisaQualificadaJob::class, fn ($j) => $j->pedidoId === $p->id && $j->passo === 'enviar');
});

it('confirmar recusa sem debitar', function (Closure $ajuste) {
    $u = pqDono();
    $p = pqCotada($u);
    $versao = $ajuste($this, $u, $p) ?? $p->correlacao['versao'];
    expect(fn () => app(Q::class)->confirmar($p->fresh(), $u, $versao))->toThrow(ValidationException::class)
        ->and(pqDebitos($u))->toBe(0.0)->and($p->fresh()->estado)->toBe(Q::COTADA);
})->with([
    'versão velha' => [fn () => '00000000-0000-4000-8000-000000000000'],
    'cotação vencida' => [function ($t) {
        $t->travel(61)->minutes();
    }],
    'saldo insuficiente' => [function ($t, User $u) {
        $u->update(['credits' => 10]);
    }],
    'portão fechado depois' => [function () {
        config(['consultas.registradores.qualificada.habilitado' => false]);
    }],
]);

/*
 * 🔴 Desde 07/12/2026 o freio conta só envio TRAVADO (decisão do Felipe): uma rajada normal não é pane.
 */
it('rajada normal passa: pedido recém-enviado não segura vaga', function () {
    config(['consultas.registradores.qualificada.limite_pedidos' => 1]);
    $u = pqDono();
    $a = pqCotada($u, ['cartorios' => [1]], [1]);
    app(Q::class)->confirmar($a, $u, $a->correlacao['versao']);
    $b = pqCotada($u, ['cartorios' => [3]], [3]);

    expect(app(Q::class)->confirmar($b, $u, $b->correlacao['versao'])->estado)->toBe(Q::ENVIANDO);
});

it('o freio barra quando há envio travado: parado além do tempo ou em conferência humana', function (string $travado) {
    config(['consultas.registradores.qualificada.limite_pedidos' => 1, 'consultas.registradores.qualificada.travado_minutos' => 30]);
    $u = pqDono();
    $a = pqCotada($u, ['cartorios' => [1]], [1]);
    $a = app(Q::class)->confirmar($a, $u, $a->correlacao['versao']);
    $c = (array) $a->fresh()->correlacao;
    if ($travado === 'parado') {
        $c['confirmado_em'] = now()->subMinutes(31)->toIso8601String();
    } else {
        $c['qualif_conferencia_humana'] = true;
    }
    $a->fresh()->update(['correlacao' => $c]);
    $b = pqCotada($u, ['cartorios' => [3]], [3]);

    expect(fn () => app(Q::class)->confirmar($b, $u, $b->correlacao['versao']))->toThrow(ValidationException::class)
        ->and(pqDebitos($u))->toBe(-37.52);

    config(['consultas.registradores.qualificada.limite_pedidos' => -1]);
    expect(app(Q::class)->confirmar($b->fresh(), $u, $b->correlacao['versao'])->estado)->toBe(Q::ENVIANDO);
})->with(['parado', 'conferencia']);

it('pedido protocolado esperando os cartórios não segura vaga: o freio conta só o envio sem protocolo', function () {
    config(['consultas.registradores.qualificada.limite_pedidos' => 1]);
    $u = pqDono();
    $a = pqCotada($u, ['cartorios' => [1]], [1]);
    $a = app(Q::class)->confirmar($a, $u, $a->correlacao['versao']);
    app(Q::class)->registrarProtocolo($a, '123456');
    expect($a->fresh()->estado)->toBe(Q::AGUARDA);

    $b = pqCotada($u, ['cartorios' => [3]], [3]);
    expect(app(Q::class)->confirmar($b, $u, $b->correlacao['versao'])->estado)->toBe(Q::ENVIANDO);
});

it('estorno sem ato devolve uma vez só e não toca pedido protocolado', function () {
    $u = pqDono();
    $p = pqCotada($u, ['cartorios' => [1]], [1]);
    app(Q::class)->confirmar($p, $u, $p->correlacao['versao']);

    expect(app(Q::class)->estornarSemAto($p->fresh(), 'captcha não resolvido'))->toBeTrue()
        ->and(app(Q::class)->estornarSemAto($p->fresh(), 'captcha não resolvido'))->toBeFalse();

    $refund = SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_refund');
    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and($refund->count())->toBe(1)
        ->and((float) $refund->sum('amount'))->toBe(37.52)->and($p->fresh()->erro)->toContain('voltou ao seu saldo');

    $q = pqCotada($u, ['cartorios' => [3]], [3]);
    app(Q::class)->confirmar($q, $u, $q->correlacao['versao']);
    app(Q::class)->registrarProtocolo($q->fresh(), '123456');
    app(Q::class)->estornarSemAto($q->fresh(), 'tarde demais');
    expect($q->fresh()->estado)->toBe(Q::AGUARDA)->and($refund->count())->toBe(1);
});

it('protocolo grava uma vez, registra o custo e nunca troca', function () {
    $u = pqDono();
    $p = pqCotada($u, ['cartorios' => [1]], [1]);
    app(Q::class)->confirmar($p, $u, $p->correlacao['versao']);

    app(Q::class)->registrarProtocolo($p->fresh(), '123456', 192.78);
    app(Q::class)->registrarProtocolo($p->fresh(), '123456');

    $p = $p->fresh();
    expect($p->estado)->toBe(Q::AGUARDA)->and($p->correlacao['numero_pedido'])->toBe('123456')
        ->and($p->correlacao['qualif_fase'])->toBe('confirmado')
        ->and(ProvedorCusto::where('fonte_chave', Q::TIPO)->count())->toBe(1)
        ->and((float) ProvedorCusto::where('fonte_chave', Q::TIPO)->value('custo_reais'))->toBe(7.62)
        ->and(ConsultaResultado::where('consulta_lote_id', $p->consulta_lote_id)->first()->resultado_dados[Q::TIPO]['mensagem'])->toContain('123456')
        ->and(fn () => app(Q::class)->registrarProtocolo($p, '654321'))->toThrow(LogicException::class)
        ->and(fn () => app(Q::class)->registrarProtocolo($p, 'P26100250427D'))->toThrow(LogicException::class);
});

it('o mesmo protocolo não serve a dois pedidos', function () {
    $u = pqDono();
    foreach ([[1], [3]] as $i => $c) {
        $p[$i] = pqCotada($u, ['cartorios' => $c], $c);
        app(Q::class)->confirmar($p[$i], $u, $p[$i]->correlacao['versao']);
    }
    app(Q::class)->registrarProtocolo($p[0]->fresh(), '123456');
    expect(fn () => app(Q::class)->registrarProtocolo($p[1]->fresh(), '123456'))->toThrow(LogicException::class);
});

it('pesquisa igual aguardando os cartórios há menos de 10 dias não é pedida de novo', function () {
    $u = pqDono();
    $p = pqCotada($u);
    app(Q::class)->confirmar($p, $u, $p->correlacao['versao']);
    app(Q::class)->registrarProtocolo($p->fresh(), '123456');

    $this->travel(3)->days();
    expect(fn () => app(Q::class)->pedirCotacao($u, pqDados()))->toThrow(ValidationException::class, 'já pediu esta pesquisa');
    $this->travel(8)->days();
    expect(app(Q::class)->pedirCotacao($u, pqDados())->estado)->toBe(Q::COTANDO);
});

it('cancelar só antes do débito', function () {
    $u = pqDono();
    $p = pqCotada($u);
    app(Q::class)->cancelar($p);
    expect($p->fresh()->estado)->toBe(Q::CANCELADA);

    $q = pqCotada($u, ['cartorios' => [5]], [5]);
    app(Q::class)->confirmar($q, $u, $q->correlacao['versao']);
    expect(fn () => app(Q::class)->cancelar($q->fresh()))->toThrow(ValidationException::class);
});

it('conferência humana trava o estorno automático', function () {
    $u = pqDono();
    $p = pqCotada($u);
    app(Q::class)->confirmar($p, $u, $p->correlacao['versao']);
    app(Q::class)->marcarConferenciaHumana($p->fresh(), 'AMBIGUO sem protocolo');
    app(Q::class)->estornarSemAto($p->fresh(), 'não pode');

    expect($p->fresh()->correlacao['qualif_conferencia_humana'])->toBeTrue()->and($p->fresh()->estado)->toBe(Q::ENVIANDO)
        ->and(SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_refund')->count())->toBe(0);
});

it('depois da fase de envio, só com prova do robô o valor volta', function () {
    $u = pqDono();
    $p = pqCotada($u);
    app(Q::class)->confirmar($p, $u, $p->correlacao['versao']);
    $p = $p->fresh();
    $p->update(['correlacao' => array_replace($p->correlacao, ['qualif_fase' => 'envio'])]);

    expect(app(Q::class)->estornarSemAto($p->fresh(), 'captcha'))->toBeFalse()->and($p->fresh()->estado)->toBe(Q::ENVIANDO)
        ->and(app(Q::class)->estornarSemAto($p->fresh(), 'NAO_ENVIADO', comProva: true))->toBeTrue()
        ->and($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU);
});

// Desconto por volume no mês (07/12/2026): a qualificada confirmada ocupa uma posição no contador do cartório.
it('volume: confirmar a qualificada registra a posição', function () {
    $u = pqDono();
    $p = pqCotada($u);
    $a = app(Q::class)->confirmar($p, $u, $p->correlacao['versao']);

    expect(\App\Models\FranquiaConsumoRegistro::find($a->correlacao['volume_registro_id'] ?? 0)?->eixo)
        ->toBe(\App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO);
});
