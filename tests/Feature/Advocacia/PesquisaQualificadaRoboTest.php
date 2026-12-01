<?php

use App\Jobs\AndarPesquisaQualificadaJob;
use App\Models\CertidaoPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\PesquisaQualificadaAdmin;
use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\PesquisaQualificada as Q;
use App\Services\Consultas\Cartorio\PesquisaQualificadaRobo;
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/** Robô de mentira: respostas roteiradas por método e contagem de chamadas. Nunca toca rede. */
class PqRoboFalso extends RpaClient
{
    public array $chamadas = ['riCePreparar' => [], 'riCePedido' => [], 'riCeEstado' => []];

    public function __construct(public array $respostas = []) {}

    private function responder(string $metodo, array $corpo): array
    {
        $this->chamadas[$metodo][] = $corpo;
        $r = $this->respostas[$metodo] ?? ['estado' => 'FALHA'];
        if ($r instanceof Throwable) {
            throw $r;
        }
        $r = $r instanceof Closure ? $r($corpo) : $r;

        return is_array($r) && array_is_list($r) ? $r[count($this->chamadas[$metodo]) - 1] ?? end($r) : $r;
    }

    public function riCePreparar(array $pedido): array
    {
        return $this->responder('riCePreparar', $pedido);
    }

    public function riCePedido(array $pedido): array
    {
        return $this->responder('riCePedido', $pedido);
    }

    public function riCeEstado(string $chave): array
    {
        return $this->responder('riCeEstado', ['chave_idempotencia' => $chave]);
    }
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Notification::fake();
    config([
        'consultas.registradores.qualificada.habilitado' => true,
        'consultas.registradores.qualificada.somente_admin' => false,
        'consultas.registradores.qualificada.limite_pedidos' => -1,
    ]);
    $this->autorizacoes = storage_path('framework/testing/atos-'.uniqid());
    File::ensureDirectoryExists($this->autorizacoes);
    $this->captcha = 'tok';
    app()->instance(RecaptchaV2Cascata::class, new class($this) extends RecaptchaV2Cascata
    {
        public array $pedidos = [];

        public function __construct(private $teste) {}

        public function resolver(string $siteKey, string $pageUrl, ?array $solvers = null, ?int $tetoSegundos = null): ?string
        {
            $this->pedidos[] = [$siteKey, $pageUrl];

            return $this->teste->captcha;
        }
    });
    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => null]));
    app()->instance(AutorizacaoAtoPago::class, new class($this->autorizacoes) extends AutorizacaoAtoPago
    {
        public function __construct(private string $dir) {}

        public function autorizar(string $rota, string $chave, ?int $loteId, ?float $valorMaximo): bool
        {
            File::put($this->dir.'/'.$chave.'.json', json_encode(compact('rota', 'chave', 'loteId', 'valorMaximo')));

            return $loteId !== null;
        }
    });
    User::factory()->create(['is_admin' => true, 'email' => 'equipe@exemplo.test']);
});

afterEach(fn () => File::deleteDirectory($this->autorizacoes));

function pqrDono(): User
{
    $u = User::factory()->create(['credits' => 500, 'cnpj' => '19131243000197', 'cpf' => null]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);

    return $u;
}

function pqrPreparo(float $total = 7.62, array $mais = []): array
{
    return $mais + ['estado' => 'SUCESSO', 'total' => $total, 'saldo' => 200.0, 'pedido_permitido' => true,
        'cartorios' => [['cidade' => 'SÃO PAULO - CAPITAL', 'numero' => 1, 'nome' => '01º Cartório', 'valor' => 7.53, 'iss' => 0.09, 'total' => $total]]];
}

function pqrRobo(array $respostas): PqRoboFalso
{
    $r = new PqRoboFalso($respostas + ['riCePreparar' => pqrPreparo()]);
    app()->instance(RpaClient::class, $r);

    return $r;
}

/** Pedido confirmado (débito feito), pronto para o passo `enviar`. */
function pqrConfirmado(User $u): CertidaoPedido
{
    $q = app(Q::class);
    $p = $q->pedirCotacao($u, ['documento' => '52998224725', 'uf' => 'SP', 'municipio' => 'São Paulo', 'cartorios' => [1]]);
    $q->registrarCotacao($p, pqrPreparo());
    $p = $p->fresh();

    return $q->confirmar($p, $u, $p->correlacao['versao'])->fresh();
}

function pqrRefunds(User $u): int
{
    return SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_refund')->count();
}

it('cotar com sucesso deixa o preço na tela', function () {
    $robo = pqrRobo([]);
    $u = pqrDono();
    $p = app(Q::class)->pedirCotacao($u, ['documento' => '52998224725', 'uf' => 'SP', 'municipio' => 'São Paulo', 'cartorios' => [1]]);

    app(PesquisaQualificadaRobo::class)->cotar($p);

    expect($p->fresh()->estado)->toBe(Q::COTADA)->and($p->fresh()->alvo_contexto['preco']['total'])->toBe(37.52)
        ->and($robo->chamadas['riCePreparar'][0])->toBe(['uf' => 'SP', 'municipio' => 'SÃO PAULO', 'cartorios' => ['1']]);
});

it('cotar que falha encerra com o motivo e sem cobrança', function (mixed $resposta) {
    pqrRobo(['riCePreparar' => $resposta]);
    $u = pqrDono();
    $p = app(Q::class)->pedirCotacao($u, ['documento' => '52998224725', 'uf' => 'SP', 'municipio' => 'São Paulo', 'cartorios' => [1]]);

    app(PesquisaQualificadaRobo::class)->cotar($p);

    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and($p->fresh()->erro)->toContain('O ONR não cotou')
        ->and(SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->count())->toBe(0);
})->with([
    'falha do robô' => [['estado' => 'FALHA', 'mensagem' => 'LAYOUT_DESCONHECIDO: cartório 1 ausente']],
    'cotação sem o cartório' => [pqrPreparo(mais: ['cartorios' => []])],
    'exceção' => [new RuntimeException('rede')],
]);

it('enviar feliz: um pedido pago, autorizado até o total cotado, e o protocolo', function () {
    $robo = pqrRobo(['riCePedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => '987654', 'saldo_depois' => 192.38]]);
    $p = pqrConfirmado($u = pqrDono());

    app(PesquisaQualificadaRobo::class)->enviar($p);

    $corpo = $robo->chamadas['riCePedido'][0];
    $aut = json_decode(File::get($this->autorizacoes.'/'.$p->correlacao['chave_idempotencia'].'.json'), true);
    expect($robo->chamadas['riCePedido'])->toHaveCount(1)
        ->and($corpo)->toMatchArray(['chave_idempotencia' => $p->correlacao['chave_idempotencia'], 'uf' => 'SP', 'municipio' => 'SÃO PAULO',
            'cartorios' => ['1'], 'documento' => '52998224725', 'finalidade' => '2', 'captcha_token' => 'tok', 'total_autorizado' => 7.62])
        ->and($aut)->toMatchArray(['rota' => 'ce-pedido', 'valorMaximo' => 7.62, 'loteId' => $p->consulta_lote_id])
        ->and($p->fresh()->estado)->toBe(Q::AGUARDA)->and($p->fresh()->correlacao['numero_pedido'])->toBe('987654')
        ->and(app(RecaptchaV2Cascata::class)->pedidos[0])->toBe([PesquisaQualificadaRobo::SITEKEY, 'https://ridigital.org.br/CE/NewPesquisaPreviaCE.aspx?UF=SP']);
    Queue::assertPushed(AndarPesquisaQualificadaJob::class, fn ($j) => $j->passo === 'reconciliar' && $j->pedidoId === $p->id);
    Notification::assertSentTo(User::where('is_admin', true)->first(), PesquisaQualificadaAdmin::class, fn ($n) => $n->evento === 'protocolado');
});

it('enviar duas vezes faz um pedido só', function () {
    $robo = pqrRobo(['riCePedido' => ['estado' => 'AMBIGUO']]);
    $p = pqrConfirmado(pqrDono());

    app(PesquisaQualificadaRobo::class)->enviar($p);
    app(PesquisaQualificadaRobo::class)->enviar($p->fresh());
    app(PesquisaQualificadaRobo::class)->enviar($p);

    expect($robo->chamadas['riCePedido'])->toHaveCount(1)->and($p->fresh()->correlacao['qualif_fase'])->toBe('envio');
});

it('recusa antes do ato devolve o valor e não pede', function (Closure $ajuste) {
    $robo = pqrRobo([]);
    $ajuste($this, $robo);
    $p = pqrConfirmado($u = pqrDono());

    app(PesquisaQualificadaRobo::class)->enviar($p);

    expect($robo->chamadas['riCePedido'])->toHaveCount(0)->and($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)
        ->and(pqrRefunds($u))->toBe(1);
    Notification::assertSentTo(User::where('is_admin', true)->first(), PesquisaQualificadaAdmin::class, fn ($n) => $n->evento === 'recusado');
})->with([
    'preço mudou um centavo' => [function ($t, $robo) {
        $robo->respostas['riCePreparar'] = pqrPreparo(7.63);
    }],
    'robô com portão fechado' => [function ($t, $robo) {
        $robo->respostas['riCePreparar'] = pqrPreparo(mais: ['pedido_permitido' => false]);
    }],
    'saldo do ONR não cobre' => [function ($t, $robo) {
        $robo->respostas['riCePreparar'] = pqrPreparo(mais: ['saldo' => 5.0]);
    }],
    'preparo do envio falha' => [function ($t, $robo) {
        $robo->respostas['riCePreparar'] = ['estado' => 'FALHA'];
    }],
    'captcha não resolvido' => [function ($t) {
        $t->captcha = null;
    }],
    'caixa do ONR' => [function () {
        app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => 'sem caixa']));
    }],
]);

it('desfecho do robô que prova "sem ato" estorna uma vez', function (string $estado) {
    pqrRobo(['riCePedido' => ['estado' => $estado]]);
    $p = pqrConfirmado($u = pqrDono());

    app(PesquisaQualificadaRobo::class)->enviar($p);

    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(pqrRefunds($u))->toBe(1);
})->with(['PEDIDO_INVALIDO', 'PROTOCOLO_DESLIGADO', 'NAO_AUTORIZADO', 'ABANDONADO', 'NAO_ENVIADO', 'COTACAO_DIVERGENTE',
    'ACIMA_DO_TETO', 'SALDO_INSUFICIENTE']);

it('dúvida depois do envio não estorna nem repete', function (mixed $resposta) {
    $robo = pqrRobo(['riCePedido' => $resposta]);
    $p = pqrConfirmado($u = pqrDono());

    app(PesquisaQualificadaRobo::class)->enviar($p);

    expect($p->fresh()->estado)->toBe(Q::ENVIANDO)->and(pqrRefunds($u))->toBe(0)->and($robo->chamadas['riCePedido'])->toHaveCount(1);
    Queue::assertPushed(AndarPesquisaQualificadaJob::class, fn ($j) => $j->passo === 'reconciliar');
    Notification::assertSentTo(User::where('is_admin', true)->first(), PesquisaQualificadaAdmin::class, fn ($n) => $n->evento === 'ambiguo');
})->with([
    'AMBIGUO' => [['estado' => 'AMBIGUO']],
    'CHAVE_DIVERGENTE' => [['estado' => 'CHAVE_DIVERGENTE']],
    'FALHA' => [['estado' => 'FALHA']],
    'PROTOCOLADO sem protocolo válido' => [['estado' => 'PROTOCOLADO', 'protocolo' => 'P123D']],
    'exceção' => [new RuntimeException('timeout')],
]);

/** Pedido em envio sem protocolo, como o robô deixou depois de uma dúvida. */
function pqrEmDuvida(User $u, int $minutosAtras = 0): CertidaoPedido
{
    pqrRobo(['riCePedido' => ['estado' => 'AMBIGUO']]);
    $p = pqrConfirmado($u);
    app(PesquisaQualificadaRobo::class)->enviar($p);
    $p = $p->fresh();
    $c = $p->correlacao;
    $c['envio_em'] = now()->subMinutes($minutosAtras)->toIso8601String();
    $p->update(['correlacao' => $c]);

    return $p->fresh();
}

it('reconciliar com protocolo gravado cedo confirma o pedido', function () {
    $p = pqrEmDuvida($u = pqrDono());
    $robo = pqrRobo(['riCeEstado' => ['estado' => 'AMBIGUO', 'protocolo' => '555123']]);

    app(PesquisaQualificadaRobo::class)->reconciliar($p);

    expect($p->fresh()->estado)->toBe(Q::AGUARDA)->and($p->fresh()->correlacao['numero_pedido'])->toBe('555123')
        ->and($robo->chamadas['riCePedido'])->toHaveCount(0)->and(pqrRefunds($u))->toBe(0);
});

it('reconciliar decide pelo estado guardado', function (array $estado, int $minutos, bool $estorna) {
    $p = pqrEmDuvida($u = pqrDono(), $minutos);
    $robo = pqrRobo(['riCeEstado' => $estado]);
    Queue::fake();

    app(PesquisaQualificadaRobo::class)->reconciliar($p);

    expect(pqrRefunds($u))->toBe($estorna ? 1 : 0)->and($robo->chamadas['riCePedido'])->toHaveCount(0)
        ->and($p->fresh()->estado)->toBe($estorna ? CertidaoPedido::FALHOU : Q::ENVIANDO);
    if (! $estorna) {
        Queue::assertPushed(AndarPesquisaQualificadaJob::class, fn ($j) => $j->passo === 'reconciliar');
    }
})->with([
    'NAO_ENVIADO estorna' => [['estado' => 'NAO_ENVIADO'], 1, true],
    'AUSENTE cedo espera' => [['estado' => 'AUSENTE'], 10, false],
    'AUSENTE depois de 35 min estorna' => [['estado' => 'AUSENTE'], 36, true],
    'AMBIGUO sem protocolo espera' => [['estado' => 'AMBIGUO'], 60, false],
    'robô fora espera' => [['estado' => 'FALHA'], 60, false],
]);

it('na 24ª reconciliação sem prova vai para a equipe, sem estorno', function () {
    $p = pqrEmDuvida($u = pqrDono());
    $c = $p->correlacao;
    $c['reconciliacoes'] = 23;
    $p->update(['correlacao' => $c]);
    pqrRobo(['riCeEstado' => ['estado' => 'AMBIGUO']]);
    Queue::fake();

    app(PesquisaQualificadaRobo::class)->reconciliar($p->fresh());

    expect($p->fresh()->correlacao['qualif_conferencia_humana'])->toBeTrue()->and(pqrRefunds($u))->toBe(0);
    Queue::assertNotPushed(AndarPesquisaQualificadaJob::class);
    Notification::assertSentTo(User::where('is_admin', true)->first(), PesquisaQualificadaAdmin::class, fn ($n) => $n->evento === 'conferencia_humana');
});

it('falha do job: antes do envio estorna, depois do envio não', function () {
    pqrRobo([]);
    $a = pqrConfirmado($u = pqrDono());
    (new AndarPesquisaQualificadaJob($a->id, 'enviar'))->failed(new RuntimeException('worker morreu'));
    expect($a->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(pqrRefunds($u))->toBe(1);

    $b = pqrEmDuvida($v = pqrDono());
    (new AndarPesquisaQualificadaJob($b->id, 'enviar'))->failed(new RuntimeException('worker morreu'));
    expect($b->fresh()->estado)->toBe(Q::ENVIANDO)->and(pqrRefunds($v))->toBe(0);
});

it('falha do job de cotação encerra a cotação', function () {
    pqrRobo([]);
    $p = app(Q::class)->pedirCotacao(pqrDono(), ['documento' => '52998224725', 'uf' => 'SP', 'municipio' => 'São Paulo', 'cartorios' => [1]]);
    (new AndarPesquisaQualificadaJob($p->id, 'cotar'))->failed(new RuntimeException('worker morreu'));
    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU);
});
