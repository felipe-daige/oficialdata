<?php

use App\Jobs\AndarCertidaoRiTipoJob;
use App\Models\CertidaoPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\CertidaoRiTipoAdmin;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido as T;
use App\Services\Consultas\Cartorio\CertidaoRiTipoRobo;
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/** Robô de mentira: respostas roteiradas por método e contagem de chamadas. Nunca toca rede. */
class CtRoboFalso extends RpaClient
{
    public array $chamadas = ['riCertidaoTipoPreparar' => [], 'riCertidaoTipoPedido' => [], 'riCertidaoTipoEstado' => []];

    public function __construct(public array $respostas = []) {}

    private function responder(string $metodo, array $corpo): array
    {
        $this->chamadas[$metodo][] = $corpo;
        $r = $this->respostas[$metodo] ?? ['estado' => 'FALHA'];
        if ($r instanceof Throwable) {
            throw $r;
        }

        return $r instanceof Closure ? $r($corpo) : $r;
    }

    public function riCertidaoTipoPreparar(array $pedido): array
    {
        return $this->responder('riCertidaoTipoPreparar', $pedido);
    }

    public function riCertidaoTipoPedido(array $pedido): array
    {
        return $this->responder('riCertidaoTipoPedido', $pedido);
    }

    public function riCertidaoTipoEstado(string $chave): array
    {
        return $this->responder('riCertidaoTipoEstado', ['chave_idempotencia' => $chave]);
    }
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Notification::fake();
    config([
        'consultas.registradores.certidoes_tipo.habilitado' => true,
        'consultas.registradores.certidoes_tipo.somente_admin' => false,
        'consultas.registradores.certidoes_tipo.limite_pedidos' => -1,
        'rpa.onr.teto_emolumento' => 150.0,
    ]);
    $this->autorizacoes = storage_path('framework/testing/atos-ct-'.uniqid());
    File::ensureDirectoryExists($this->autorizacoes);
    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => null]));
    app()->instance(AutorizacaoAtoPago::class, new class($this->autorizacoes) extends AutorizacaoAtoPago
    {
        public function __construct(private string $dir) {}

        public function autorizar(string $rota, string $chave, ?int $loteId, ?float $valorMaximo): bool
        {
            $fase = CertidaoPedido::where('correlacao->chave_idempotencia', $chave)->first()?->correlacao['ctipo_fase'] ?? null;
            File::put($this->dir.'/'.$chave.'.json', json_encode(compact('rota', 'chave', 'loteId', 'valorMaximo', 'fase')));

            return $loteId !== null && ! file_exists($this->dir.'/negar');
        }
    });
    User::factory()->create(['is_admin' => true, 'email' => 'equipe@exemplo.test']);
});

afterEach(fn () => File::deleteDirectory($this->autorizacoes));

function ctrDono(): User
{
    $u = User::factory()->create(['credits' => 500, 'cnpj' => '19131243000197', 'cpf' => null]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);

    return $u;
}

function ctrPreparo(float $emolumento = 57.57, array $mais = []): array
{
    return $mais + ['estado' => 'SUCESSO', 'modo' => 'tabelado', 'emolumento' => $emolumento, 'prazo' => '5 Dia(s) útel(eis)',
        'saldo' => 200.0, 'credito_disponivel' => true, 'cns' => '111450', 'pedido_permitido' => true, 'finalidades' => ['1', '2', '3', '4', '5']];
}

function ctrRobo(array $respostas): CtRoboFalso
{
    $r = new CtRoboFalso($respostas + ['riCertidaoTipoPreparar' => ctrPreparo()]);
    app()->instance(RpaClient::class, $r);

    return $r;
}

function ctrDados(): array
{
    return ['produto' => 'registradores_certidao_onus', 'uf' => 'SP', 'municipio' => 'São Paulo', 'cartorio' => 1,
        'pedido_por' => '4', 'campos' => ['matricula' => '19097']];
}

function ctrConfirmado(User $u): CertidaoPedido
{
    $s = app(T::class);
    $p = $s->pedirCotacao($u, ctrDados());
    $s->registrarCotacao($p, ctrPreparo());
    $p = $p->fresh();

    return $s->confirmar($p, $u, $p->correlacao['versao'])->fresh();
}

function ctrRefunds(User $u): int
{
    return SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_refund')->count();
}

function ctrAdmin(): User
{
    return User::where('is_admin', true)->first();
}

it('cotar com sucesso deixa o preço na tela', function () {
    $robo = ctrRobo([]);
    $p = app(T::class)->pedirCotacao(ctrDono(), ctrDados());
    app(CertidaoRiTipoRobo::class)->cotar($p);

    expect($p->fresh()->estado)->toBe(T::COTADA)->and($p->fresh()->alvo_contexto['preco']['total'])->toBe(97.47)
        ->and($robo->chamadas['riCertidaoTipoPreparar'][0])->toBe(['uf' => 'SP', 'municipio' => 'SÃO PAULO', 'cartorio' => 1,
            'tipo' => '6', 'pedido_por' => '4', 'campos' => ['matricula' => '19097'], 'finalidade' => '2']);
});

it('cotar que não serve encerra sem cobrança, com texto ao cliente e nada técnico', function (mixed $resposta, string $esperado) {
    ctrRobo(['riCertidaoTipoPreparar' => $resposta]);
    $u = ctrDono();
    $p = app(T::class)->pedirCotacao($u, ctrDados());
    app(CertidaoRiTipoRobo::class)->cotar($p);

    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and($p->fresh()->erro)->toContain($esperado)->toContain('Nada foi cobrado')
        ->not->toContain('http')->not->toContain('—')->not->toContain('LAYOUT')
        ->and(SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->count())->toBe(0);
})->with([
    'cartório orça depois' => [ctrPreparo(0, ['modo' => 'orcamento']), 'calculado pelo cartório'],
    'cartório sem o tipo' => [['estado' => 'TIPO_INDISPONIVEL'], 'não oferece'],
    'dado recusado' => [['estado' => 'DADOS_RECUSADOS', 'mensagem' => 'O campo Matrícula não foi informado'], 'recusou os dados'],
    'acima do teto' => [ctrPreparo(156.54), 'acima do limite'],
    'robô fora' => [['estado' => 'FALHA', 'codigo' => 'RPA_INALCANCAVEL', 'mensagem' => 'cURL error 28 for http://rpa-onr:3000'], 'não respondeu'],
    'exceção' => [new RuntimeException('rede'), 'não respondeu'],
]);

it('enviar feliz: um pedido pago, autorizado até o emolumento, e a entrega na conferência', function () {
    $robo = ctrRobo(['riCertidaoTipoPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'P26120100001D', 'saldo_depois' => 142.43]]);
    $p = ctrConfirmado(ctrDono());

    app(CertidaoRiTipoRobo::class)->enviar($p);

    $corpo = $robo->chamadas['riCertidaoTipoPedido'][0];
    $aut = json_decode(File::get($this->autorizacoes.'/'.$p->correlacao['chave_idempotencia'].'.json'), true);
    expect($robo->chamadas['riCertidaoTipoPedido'])->toHaveCount(1)
        ->and($corpo)->toMatchArray(['chave_idempotencia' => $p->correlacao['chave_idempotencia'], 'uf' => 'SP', 'cartorio' => 1,
            'tipo' => '6', 'pedido_por' => '4', 'campos' => ['matricula' => '19097'], 'finalidade' => '2', 'emolumento' => 57.57])
        ->and($aut)->toMatchArray(['rota' => 'certidao-tipo', 'valorMaximo' => 57.57, 'loteId' => $p->consulta_lote_id, 'fase' => 'envio'])
        ->and($p->fresh()->estado)->toBe(CertidaoPedido::SOLICITADA)->and($p->fresh()->correlacao['numero_pedido'])->toBe('P26120100001D');
    Notification::assertSentTo(ctrAdmin(), CertidaoRiTipoAdmin::class, fn ($n) => $n->evento === 'protocolado');
});

it('enviar duas vezes faz um pedido só', function () {
    $robo = ctrRobo(['riCertidaoTipoPedido' => ['estado' => 'AMBIGUO']]);
    $p = ctrConfirmado(ctrDono());
    app(CertidaoRiTipoRobo::class)->enviar($p);
    app(CertidaoRiTipoRobo::class)->enviar($p->fresh());

    expect($robo->chamadas['riCertidaoTipoPedido'])->toHaveCount(1)->and($p->fresh()->correlacao['ctipo_fase'])->toBe('envio')
        ->and(Carbon::parse($p->fresh()->correlacao['reconciliar_em'])->isFuture())->toBeTrue();
});

it('recusa antes do ato devolve o valor e não pede', function (Closure $ajuste) {
    $robo = ctrRobo([]);
    $ajuste($this, $robo);
    $p = ctrConfirmado($u = ctrDono());
    app(CertidaoRiTipoRobo::class)->enviar($p);

    expect($robo->chamadas['riCertidaoTipoPedido'])->toHaveCount(0)->and($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)
        ->and(ctrRefunds($u))->toBe(1);
    Notification::assertSentTo(ctrAdmin(), CertidaoRiTipoAdmin::class, fn ($n) => $n->evento === 'recusado');
})->with([
    'preço mudou um centavo' => [function ($t, $robo) {
        $robo->respostas['riCertidaoTipoPreparar'] = ctrPreparo(57.58);
    }],
    'virou orçamento' => [function ($t, $robo) {
        $robo->respostas['riCertidaoTipoPreparar'] = ctrPreparo(0, ['modo' => 'orcamento']);
    }],
    'robô com portão fechado' => [function ($t, $robo) {
        $robo->respostas['riCertidaoTipoPreparar'] = ctrPreparo(mais: ['pedido_permitido' => false]);
    }],
    'preparo do envio falha' => [function ($t, $robo) {
        $robo->respostas['riCertidaoTipoPreparar'] = ['estado' => 'FALHA'];
    }],
    'sem autorização de ato pago' => [function ($t) {
        File::put($t->autorizacoes.'/negar', '');
    }],
]);

// Falta de crédito NOSSO no ONR (Felipe, 10/12/2026): o pedido pago espera até 24 h, sem ato e sem estorno,
// fora do "envio perdido"; com a espera desligada, a recusa de antes (EsperaCaixaOnr).
it('sem crédito nosso no ONR o envio espera, sem ato nem estorno; com a espera desligada, recusa', function (Closure $ajuste) {
    $robo = ctrRobo([]);
    $ajuste($robo);
    $p = ctrConfirmado($u = ctrDono());
    app(CertidaoRiTipoRobo::class)->enviar($p);

    expect($robo->chamadas['riCertidaoTipoPedido'] ?? [])->toHaveCount(0)
        ->and($p->fresh()->estado)->toBe(T::ENVIANDO)
        ->and(\App\Services\Consultas\Cartorio\EsperaCaixaOnr::aguardando($p->fresh()))->toBeTrue()
        ->and(ctrRefunds($u))->toBe(0);
    $this->travel(40)->minutes();
    $this->artisan('onr:conferir-certidoes-tipo')->assertSuccessful();
    expect($p->fresh()->estado)->toBe(T::ENVIANDO)->and(ctrRefunds($u))->toBe(0);

    config(['rpa.onr.espera_caixa_horas' => 0]);
    $q = ctrConfirmado($u2 = ctrDono());
    app(CertidaoRiTipoRobo::class)->enviar($q);
    expect($q->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(ctrRefunds($u2))->toBe(1);
})->with([
    'saldo do ONR não cobre' => [function ($robo) {
        $robo->respostas['riCertidaoTipoPreparar'] = ctrPreparo(mais: ['saldo' => 5.0]);
    }],
    'caixa do ONR' => [function () {
        app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => 'sem caixa']));
    }],
]);

it('a retomada envia quando o crédito volta e devolve passado o prazo', function () {
    $robo = ctrRobo(['riCertidaoTipoPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'P26121012345D', 'saldo_depois' => 142.43]]);
    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => 'sem caixa']));
    $p = ctrConfirmado(ctrDono());
    app(CertidaoRiTipoRobo::class)->enviar($p);
    $q = ctrConfirmado($u2 = ctrDono());
    app(CertidaoRiTipoRobo::class)->enviar($q);

    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => null]));
    app(\App\Jobs\RetomarPedidoOnrJob::class, ['pedidoId' => $p->id])->handle(app(\App\Services\Consultas\Cartorio\EsperaCaixaOnr::class),
        app(CaixaOnr::class), app(\App\Services\Consultas\CertidaoPedidoService::class));
    expect($robo->chamadas['riCertidaoTipoPedido'])->toHaveCount(1)
        ->and(\App\Services\Consultas\Cartorio\EsperaCaixaOnr::aguardando($p->fresh()))->toBeFalse();

    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => 'sem caixa']));
    $this->travel(25)->hours();
    app(\App\Jobs\RetomarPedidoOnrJob::class, ['pedidoId' => $q->id])->handle(app(\App\Services\Consultas\Cartorio\EsperaCaixaOnr::class),
        app(CaixaOnr::class), app(\App\Services\Consultas\CertidaoPedidoService::class));
    expect($q->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(ctrRefunds($u2))->toBe(1)
        ->and($robo->chamadas['riCertidaoTipoPedido'])->toHaveCount(1);
});

it('desfecho do robô que prova "sem ato" estorna uma vez', function (string $estado) {
    ctrRobo(['riCertidaoTipoPedido' => ['estado' => $estado]]);
    $p = ctrConfirmado($u = ctrDono());
    app(CertidaoRiTipoRobo::class)->enviar($p);

    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(ctrRefunds($u))->toBe(1);
})->with(['PEDIDO_INVALIDO', 'PROTOCOLO_DESLIGADO', 'NAO_AUTORIZADO', 'ABANDONADO', 'NAO_ENVIADO', 'COTACAO_DIVERGENTE', 'TETO_EXCEDIDO',
    'SEM_SALDO', 'CREDITO_INDISPONIVEL', 'MODO_DIVERGENTE', 'TIPO_INDISPONIVEL', 'DADOS_RECUSADOS', 'PAR_NAO_MEDIDO']);

it('dúvida depois do envio não estorna nem repete', function (mixed $resposta) {
    $robo = ctrRobo(['riCertidaoTipoPedido' => $resposta]);
    $p = ctrConfirmado($u = ctrDono());
    app(CertidaoRiTipoRobo::class)->enviar($p);

    expect($p->fresh()->estado)->toBe(T::ENVIANDO)->and(ctrRefunds($u))->toBe(0)->and($robo->chamadas['riCertidaoTipoPedido'])->toHaveCount(1);
    Notification::assertSentTo(ctrAdmin(), CertidaoRiTipoAdmin::class, fn ($n) => $n->evento === 'ambiguo');
})->with([
    'AMBIGUO' => [['estado' => 'AMBIGUO']],
    'CHAVE_DIVERGENTE' => [['estado' => 'CHAVE_DIVERGENTE']],
    'FALHA' => [['estado' => 'FALHA']],
    'protocolo fora do formato' => [['estado' => 'PROTOCOLADO', 'protocolo' => '123456']],
    'exceção' => [new RuntimeException('timeout')],
]);

it('outra execução que já foi para o envio: a atrasada não estorna nem pede', function () {
    $p = ctrConfirmado($u = ctrDono());
    $robo = ctrRobo(['riCertidaoTipoPreparar' => function () use ($p) {
        $t = $p->fresh();
        $t->update(['correlacao' => array_replace($t->correlacao, ['ctipo_fase' => 'envio', 'envio_em' => now()->toIso8601String()])]);

        return ctrPreparo(57.58); // e ainda diria "preço mudou"
    }, 'riCertidaoTipoPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'P26120100001D']]);

    app(CertidaoRiTipoRobo::class)->enviar($p);

    expect($robo->chamadas['riCertidaoTipoPedido'])->toHaveCount(0)->and(ctrRefunds($u))->toBe(0)->and($p->fresh()->estado)->toBe(T::ENVIANDO);
});

it('protocolo que não pode ser gravado vira conferência da equipe, com aviso', function () {
    ctrRobo(['riCertidaoTipoPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'P26120100001D']]);
    app(CertidaoRiTipoRobo::class)->enviar(ctrConfirmado(ctrDono()));
    $b = ctrConfirmado($v = ctrDono());
    app(CertidaoRiTipoRobo::class)->enviar($b);

    $c = $b->fresh()->correlacao;
    expect($c['ctipo_conferencia_humana'])->toBeTrue()->and($c['ctipo_protocolo_observado'])->toBe('P26120100001D')
        ->and($c)->not->toHaveKey('numero_pedido')->and(ctrRefunds($v))->toBe(0);
    Notification::assertSentTo(ctrAdmin(), CertidaoRiTipoAdmin::class, fn ($n) => $n->evento === 'conferencia_humana');
});

/** Pedido em envio sem protocolo, como o robô deixou depois de uma dúvida. */
function ctrEmDuvida(User $u, int $minutosAtras = 0): CertidaoPedido
{
    ctrRobo(['riCertidaoTipoPedido' => ['estado' => 'AMBIGUO']]);
    $p = ctrConfirmado($u);
    app(CertidaoRiTipoRobo::class)->enviar($p);
    $p = $p->fresh();
    $p->update(['correlacao' => array_replace($p->correlacao, ['envio_em' => now()->subMinutes($minutosAtras)->toIso8601String(),
        'reconciliar_em' => now()->subSecond()->toIso8601String()])]);

    return $p->fresh();
}

it('reconciliar decide pelo estado guardado e nunca pede', function (array $estado, int $minutos, string $fim) {
    $p = ctrEmDuvida($u = ctrDono(), $minutos);
    $robo = ctrRobo(['riCertidaoTipoEstado' => $estado]);
    app(CertidaoRiTipoRobo::class)->reconciliar($p);

    expect($p->fresh()->estado)->toBe($fim)->and($robo->chamadas['riCertidaoTipoPedido'])->toHaveCount(0)
        ->and(ctrRefunds($u))->toBe($fim === CertidaoPedido::FALHOU ? 1 : 0);
    if ($fim === T::ENVIANDO) {
        expect(Carbon::parse($p->fresh()->correlacao['reconciliar_em'])->isFuture())->toBeTrue();
    }
})->with([
    'protocolo gravado cedo' => [['estado' => 'AMBIGUO', 'protocolo' => 'P26120100005D'], 1, CertidaoPedido::SOLICITADA],
    'PROTOCOLADO' => [['estado' => 'PROTOCOLADO', 'protocolo' => 'P26120100006D'], 1, CertidaoPedido::SOLICITADA],
    'AUSENTE cedo espera' => [['estado' => 'AUSENTE'], 10, T::ENVIANDO],
    'AUSENTE depois de 35 min estorna' => [['estado' => 'AUSENTE'], 36, CertidaoPedido::FALHOU],
    'AMBIGUO sem protocolo espera' => [['estado' => 'AMBIGUO'], 60, T::ENVIANDO],
    'robô fora espera' => [['estado' => 'FALHA'], 60, T::ENVIANDO],
]);

it('na 24ª reconciliação sem prova vai para a equipe; fora de hora não lê; não apaga protocolo gravado no meio', function () {
    $p = ctrEmDuvida(ctrDono());
    $p->update(['correlacao' => array_replace($p->correlacao, ['reconciliacoes' => 23])]);
    ctrRobo(['riCertidaoTipoEstado' => ['estado' => 'AMBIGUO']]);
    app(CertidaoRiTipoRobo::class)->reconciliar($p->fresh());
    expect($p->fresh()->correlacao['ctipo_conferencia_humana'])->toBeTrue();
    Notification::assertSentTo(ctrAdmin(), CertidaoRiTipoAdmin::class, fn ($n) => $n->evento === 'conferencia_humana');

    $q = ctrEmDuvida(ctrDono());
    $q->update(['correlacao' => array_replace($q->correlacao, ['reconciliar_em' => now()->addMinutes(3)->toIso8601String()])]);
    $robo = ctrRobo(['riCertidaoTipoEstado' => ['estado' => 'AUSENTE']]);
    app(CertidaoRiTipoRobo::class)->reconciliar($q->fresh());
    expect($robo->chamadas['riCertidaoTipoEstado'])->toHaveCount(0);

    $r = ctrEmDuvida(ctrDono());
    ctrRobo(['riCertidaoTipoEstado' => function () use ($r) {
        app(T::class)->registrarProtocolo($r->fresh(), 'P26120100007D');

        return ['estado' => 'AMBIGUO'];
    }]);
    app(CertidaoRiTipoRobo::class)->reconciliar($r);
    expect($r->fresh()->estado)->toBe(CertidaoPedido::SOLICITADA)->and($r->fresh()->correlacao['numero_pedido'])->toBe('P26120100007D');
});

it('falha do job: antes do envio estorna, depois não; a da cotação encerra a cotação', function () {
    ctrRobo([]);
    $a = ctrConfirmado($u = ctrDono());
    (new AndarCertidaoRiTipoJob($a->id, 'enviar'))->failed(new RuntimeException('worker morreu'));
    expect($a->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(ctrRefunds($u))->toBe(1);

    $b = ctrEmDuvida($v = ctrDono());
    (new AndarCertidaoRiTipoJob($b->id, 'enviar'))->failed(new RuntimeException('worker morreu'));
    expect($b->fresh()->estado)->toBe(T::ENVIANDO)->and(ctrRefunds($v))->toBe(0);

    $c = app(T::class)->pedirCotacao(ctrDono(), ctrDados());
    (new AndarCertidaoRiTipoJob($c->id, 'cotar'))->failed(new RuntimeException('x'));
    expect($c->fresh()->estado)->toBe(CertidaoPedido::FALHOU);
});

it('a varredura revive o que ficou parado, mesmo com o portão fechado, e está agendada', function () {
    $duvida = ctrEmDuvida(ctrDono());
    ctrRobo([]);
    $perdido = ctrConfirmado($u2 = ctrDono());
    $perdido->update(['correlacao' => array_replace($perdido->correlacao, ['confirmado_em' => now()->subMinutes(31)->toIso8601String()])]);
    $novo = ctrConfirmado($u3 = ctrDono());
    $cotando = app(T::class)->pedirCotacao(ctrDono(), ctrDados());
    CertidaoPedido::whereKey($cotando->id)->update(['created_at' => now()->subMinutes(11)]);
    $humano = ctrEmDuvida(ctrDono());
    app(T::class)->marcarConferenciaHumana($humano, 'teste');
    config(['consultas.registradores.certidoes_tipo.habilitado' => false]);
    Queue::fake();

    $this->artisan('onr:conferir-certidoes-tipo')->assertSuccessful();
    $this->artisan('onr:conferir-certidoes-tipo')->assertSuccessful();

    Queue::assertPushed(AndarCertidaoRiTipoJob::class, 1);
    Queue::assertPushed(AndarCertidaoRiTipoJob::class, fn ($j) => $j->passo === 'reconciliar' && $j->pedidoId === $duvida->id);
    expect($perdido->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(ctrRefunds($u2))->toBe(1)
        ->and($novo->fresh()->estado)->toBe(T::ENVIANDO)->and(ctrRefunds($u3))->toBe(0)
        ->and($cotando->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and($humano->fresh()->estado)->toBe(T::ENVIANDO);
    $linhas = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => (string) $e->command);
    expect($linhas->contains(fn ($c) => str_contains($c, 'onr:conferir-certidoes-tipo')))->toBeTrue();
});

it('conferência humana tem saída: protocolo achado ou nada enviado', function () {
    $a = ctrEmDuvida($u = ctrDono());
    $b = ctrEmDuvida($v = ctrDono());
    foreach ([$a, $b] as $p) {
        $this->artisan('onr:resolver-certidao-tipo', ['pedido' => $p->id, '--sem-ato' => true])->assertFailed();
        app(T::class)->marcarConferenciaHumana($p->fresh(), 'teste');
    }
    $this->artisan('onr:resolver-certidao-tipo', ['pedido' => $a->id])->assertFailed();
    $this->artisan('onr:resolver-certidao-tipo', ['pedido' => $a->id, '--protocolo' => 'P26120100008D', '--sem-ato' => true])->assertFailed();
    $this->artisan('onr:resolver-certidao-tipo', ['pedido' => $a->id, '--protocolo' => 'P26120100008D'])->assertSuccessful();
    $this->artisan('onr:resolver-certidao-tipo', ['pedido' => $b->id, '--sem-ato' => true])->assertSuccessful();

    expect($a->fresh()->estado)->toBe(CertidaoPedido::SOLICITADA)->and(ctrRefunds($u))->toBe(0)
        ->and($b->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(ctrRefunds($v))->toBe(1);
});
