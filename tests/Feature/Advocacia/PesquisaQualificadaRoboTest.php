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
use Carbon\Carbon;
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

    public function riCeListagem(?string $protocolo = null): array
    {
        return $this->responder('riCeListagem', ['protocolo' => $protocolo]);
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
    $this->duranteCaptcha = null;
    app()->instance(RecaptchaV2Cascata::class, new class($this) extends RecaptchaV2Cascata
    {
        public array $pedidos = [];

        public function __construct(private $teste) {}

        public function resolver(string $siteKey, string $pageUrl, ?array $solvers = null, ?int $tetoSegundos = null): ?string
        {
            $this->pedidos[] = [$siteKey, $pageUrl];

            if ($this->teste->duranteCaptcha) {
                ($this->teste->duranteCaptcha)();
            }

            return $this->teste->captcha;
        }
    });
    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => null]));
    app()->instance(AutorizacaoAtoPago::class, new class($this->autorizacoes) extends AutorizacaoAtoPago
    {
        public function __construct(private string $dir) {}

        public function autorizar(string $rota, string $chave, ?int $loteId, ?float $valorMaximo): bool
        {
            $fase = CertidaoPedido::where('correlacao->chave_idempotencia', $chave)->first()?->correlacao['qualif_fase'] ?? null;
            File::put($this->dir.'/'.$chave.'.json', json_encode(compact('rota', 'chave', 'loteId', 'valorMaximo', 'fase')));

            return $loteId !== null && ! file_exists($this->dir.'/negar');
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

    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and($p->fresh()->erro)->toContain('Nada foi cobrado')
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
        // Autoriza só quem já venceu a fase: uma segunda execução não pode renovar o prazo da autorização.
        ->and($aut)->toMatchArray(['rota' => 'ce-pedido', 'valorMaximo' => 7.62, 'loteId' => $p->consulta_lote_id, 'fase' => 'envio'])
        ->and($p->fresh()->estado)->toBe(Q::AGUARDA)->and($p->fresh()->correlacao['numero_pedido'])->toBe('987654')
        ->and(app(RecaptchaV2Cascata::class)->pedidos[0])->toBe([PesquisaQualificadaRobo::SITEKEY, 'https://ridigital.org.br/CE/NewPesquisaPreviaCE.aspx?UF=SP']);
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
    'preparo do envio falha' => [function ($t, $robo) {
        $robo->respostas['riCePreparar'] = ['estado' => 'FALHA'];
    }],
    'captcha não resolvido' => [function ($t) {
        $t->captcha = null;
    }],
    'sem autorização de ato pago' => [function ($t) {
        File::put($t->autorizacoes.'/negar', '');
    }],
]);

// Falta de crédito NOSSO no ONR (Felipe, 11/12/2026): o envio espera até 24 h, sem ato nem estorno, fora do
// "envio perdido"; com a espera desligada, a recusa de antes (EsperaCaixaOnr).
it('sem crédito nosso no ONR o envio espera, sem ato nem estorno; com a espera desligada, recusa', function (Closure $ajuste) {
    $robo = pqrRobo([]);
    $ajuste($robo);
    $p = pqrConfirmado($u = pqrDono());
    app(PesquisaQualificadaRobo::class)->enviar($p);

    expect($robo->chamadas['riCePedido'])->toHaveCount(0)->and($p->fresh()->estado)->toBe(Q::ENVIANDO)
        ->and(\App\Services\Consultas\Cartorio\EsperaCaixaOnr::aguardando($p->fresh()))->toBeTrue()->and(pqrRefunds($u))->toBe(0);
    $this->travel(40)->minutes();
    $this->artisan('onr:conferir-qualificadas')->assertSuccessful();
    expect($p->fresh()->estado)->toBe(Q::ENVIANDO)->and(pqrRefunds($u))->toBe(0);

    config(['rpa.onr.espera_caixa_horas' => 0]);
    $q = pqrConfirmado($u2 = pqrDono());
    app(PesquisaQualificadaRobo::class)->enviar($q);
    expect($q->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(pqrRefunds($u2))->toBe(1);
})->with([
    'saldo do ONR não cobre' => [function ($robo) {
        $robo->respostas['riCePreparar'] = pqrPreparo(mais: ['saldo' => 5.0]);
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

    expect($p->fresh()->estado)->toBe(Q::ENVIANDO)->and(pqrRefunds($u))->toBe(0)->and($robo->chamadas['riCePedido'])->toHaveCount(1)
        ->and(Carbon::parse($p->fresh()->correlacao['reconciliar_em'])->isFuture())->toBeTrue();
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
    $c['reconciliar_em'] = now()->subSecond()->toIso8601String();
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

    app(PesquisaQualificadaRobo::class)->reconciliar($p);

    expect(pqrRefunds($u))->toBe($estorna ? 1 : 0)->and($robo->chamadas['riCePedido'])->toHaveCount(0)
        ->and($p->fresh()->estado)->toBe($estorna ? CertidaoPedido::FALHOU : Q::ENVIANDO);
    if (! $estorna) {
        expect(Carbon::parse($p->fresh()->correlacao['reconciliar_em'])->isFuture())->toBeTrue()
            ->and($p->fresh()->correlacao['reconciliacoes'])->toBe(1);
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

    app(PesquisaQualificadaRobo::class)->reconciliar($p->fresh());

    expect($p->fresh()->correlacao['qualif_conferencia_humana'])->toBeTrue()->and(pqrRefunds($u))->toBe(0)
        ->and($p->fresh()->correlacao['reconciliar_em'])->toBeNull();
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

// ---- Correções da revisão de 01/12/2026 ----

it('a tela nunca mostra o erro cru do robô', function (array $resposta, string $esperado) {
    pqrRobo(['riCePreparar' => $resposta]);
    $p = app(Q::class)->pedirCotacao(pqrDono(), ['documento' => '52998224725', 'uf' => 'SP', 'municipio' => 'São Paulo', 'cartorios' => [1]]);
    app(PesquisaQualificadaRobo::class)->cotar($p);
    expect($p->fresh()->erro)->toContain($esperado)->not->toContain('http')->not->toContain('—')->not->toContain('artisan')->not->toContain('LAYOUT');
})->with([
    'rede interna' => [['estado' => 'FALHA', 'codigo' => 'RPA_INALCANCAVEL', 'mensagem' => 'cURL error 28 for http://rpa-onr:3000/onr/ce/preparar'], 'não respondeu'],
    'sessão caída' => [['estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA', 'mensagem' => 'sessão caiu — rode php artisan onr:login'], 'não respondeu'],
    'cartório que não atende' => [['estado' => 'FALHA', 'codigo' => 'FORMA_INESPERADA', 'mensagem' => 'LAYOUT_DESCONHECIDO: cartório 7 ausente na cidade'], '7º cartório não atende'],
    'cidade que não atende' => [['estado' => 'FALHA', 'codigo' => 'FORMA_INESPERADA', 'mensagem' => 'LAYOUT_DESCONHECIDO: cidade ausente na lista'], 'cidade não atende'],
]);

it('cotação acima do limite do robô para antes do débito', function () {
    config(['rpa.onr.teto_emolumento' => 150.0]);
    pqrRobo(['riCePreparar' => pqrPreparo(156.54)]);
    $p = app(Q::class)->pedirCotacao(pqrDono(), ['documento' => '52998224725', 'uf' => 'SP', 'municipio' => 'São Paulo', 'cartorios' => [1]]);
    app(PesquisaQualificadaRobo::class)->cotar($p);
    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and($p->fresh()->erro)->toContain('R$ 156,54')->toContain('R$ 150,00')->toContain('menos cartórios');
});

it('outra execução que já foi para o envio: a atrasada não estorna nem pede', function (?string $captcha) {
    $robo = pqrRobo(['riCePedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => '1234567']]);
    $p = pqrConfirmado($u = pqrDono());
    $this->captcha = $captcha;
    $this->duranteCaptcha = function () use ($p) {
        $t = $p->fresh();
        $t->update(['correlacao' => array_replace($t->correlacao, ['qualif_fase' => 'envio', 'envio_em' => now()->toIso8601String()])]);
    };

    app(PesquisaQualificadaRobo::class)->enviar($p);

    expect($robo->chamadas['riCePedido'])->toHaveCount(0)->and(pqrRefunds($u))->toBe(0)->and($p->fresh()->estado)->toBe(Q::ENVIANDO);
    Notification::assertNotSentTo(User::where('is_admin', true)->first(), PesquisaQualificadaAdmin::class, fn ($n) => $n->evento === 'recusado');
})->with(['recusada no captcha' => [null], 'chegou até o ato' => ['tok']]);

it('protocolo que não pode ser gravado vira conferência da equipe, com aviso', function () {
    pqrRobo(['riCePedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => '1234567']]);
    $a = pqrConfirmado(pqrDono());
    app(PesquisaQualificadaRobo::class)->enviar($a);
    $b = pqrConfirmado($v = pqrDono());

    app(PesquisaQualificadaRobo::class)->enviar($b);

    $c = $b->fresh()->correlacao;
    expect($c['qualif_conferencia_humana'])->toBeTrue()->and($c['qualif_protocolo_observado'])->toBe('1234567')
        ->and($c)->not->toHaveKey('numero_pedido')->and(pqrRefunds($v))->toBe(0);
    Notification::assertSentTo(User::where('is_admin', true)->first(), PesquisaQualificadaAdmin::class, fn ($n) => $n->evento === 'conferencia_humana');
});

it('protocolo que chega depois do estorno não some', function () {
    $p = pqrConfirmado($u = pqrDono());
    pqrRobo(['riCePedido' => function () use ($p) {
        app(Q::class)->estornarSemAto($p->fresh(), 'corrida', comProva: true);

        return ['estado' => 'PROTOCOLADO', 'protocolo' => '7654321'];
    }]);

    app(PesquisaQualificadaRobo::class)->enviar($p);

    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and($p->fresh()->correlacao['qualif_protocolo_observado'])->toBe('7654321');
    Notification::assertSentTo(User::where('is_admin', true)->first(), PesquisaQualificadaAdmin::class, fn ($n) => $n->evento === 'conferencia_humana');
});

it('reconciliar não apaga o protocolo gravado durante a leitura', function () {
    $p = pqrEmDuvida(pqrDono());
    pqrRobo(['riCeEstado' => function () use ($p) {
        app(Q::class)->registrarProtocolo($p->fresh(), '7777777');

        return ['estado' => 'AMBIGUO'];
    }]);

    app(PesquisaQualificadaRobo::class)->reconciliar($p);

    expect($p->fresh()->estado)->toBe(Q::AGUARDA)->and($p->fresh()->correlacao['numero_pedido'])->toBe('7777777')
        ->and($p->fresh()->correlacao['qualif_custo_registrado'])->toBeTrue();
    app(Q::class)->marcarConferenciaHumana($p->fresh(), 'tarde');
    expect($p->fresh()->correlacao)->not->toHaveKey('qualif_conferencia_humana');
});

it('reconciliar fora de hora não lê o nó', function () {
    $p = pqrEmDuvida(pqrDono());
    $c = $p->correlacao;
    $c['reconciliar_em'] = now()->addMinutes(3)->toIso8601String();
    $p->update(['correlacao' => $c]);
    $robo = pqrRobo(['riCeEstado' => ['estado' => 'NAO_ENVIADO']]);
    app(PesquisaQualificadaRobo::class)->reconciliar($p->fresh());
    expect($robo->chamadas['riCeEstado'])->toHaveCount(0);
});

it('reconciliar roda mesmo com outro passo do pedido preso na trava da fila', function () {
    $p = pqrEmDuvida(pqrDono());
    pqrRobo(['riCeEstado' => ['estado' => 'AMBIGUO', 'protocolo' => '5551234']]);
    $job = new AndarPesquisaQualificadaJob($p->id, 'reconciliar');
    $meios = method_exists($job, 'middleware') ? $job->middleware() : [];
    foreach ($meios as $m) {
        Illuminate\Support\Facades\Cache::lock($m->getLockKey($job), 600)->get();
    }

    app(Illuminate\Pipeline\Pipeline::class)->send($job)->through($meios)
        ->then(fn ($j) => $j->handle(app(PesquisaQualificadaRobo::class)));

    expect($p->fresh()->estado)->toBe(Q::AGUARDA);
});

it('a varredura revive o que ficou parado, mesmo com o portão fechado', function () {
    pqrRobo(['riCePedido' => ['estado' => 'AMBIGUO']]);
    $duvida = pqrEmDuvida($u1 = pqrDono());
    $perdido = pqrConfirmado($u2 = pqrDono());
    $novo = pqrConfirmado($u3 = pqrDono());
    $c = $perdido->correlacao;
    $c['confirmado_em'] = now()->subMinutes(31)->toIso8601String();
    $perdido->update(['correlacao' => $c]);
    $cotando = app(Q::class)->pedirCotacao($u3, ['documento' => '52998224725', 'uf' => 'SP', 'municipio' => 'São Paulo', 'cartorios' => [4]]);
    CertidaoPedido::whereKey($cotando->id)->update(['created_at' => now()->subMinutes(11)]);
    $humano = pqrEmDuvida(pqrDono());
    app(Q::class)->marcarConferenciaHumana($humano, 'teste');
    config(['consultas.registradores.qualificada.habilitado' => false]);
    Queue::fake();

    $this->artisan('onr:conferir-qualificadas')->assertSuccessful();
    $this->artisan('onr:conferir-qualificadas')->assertSuccessful();

    Queue::assertPushed(AndarPesquisaQualificadaJob::class, 1);
    Queue::assertPushed(AndarPesquisaQualificadaJob::class, fn ($j) => $j->passo === 'reconciliar' && $j->pedidoId === $duvida->id);
    expect($perdido->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(pqrRefunds($u2))->toBe(1)
        ->and($novo->fresh()->estado)->toBe(Q::ENVIANDO)->and(pqrRefunds($u3))->toBe(0)
        ->and($cotando->fresh()->estado)->toBe(CertidaoPedido::FALHOU)
        ->and(pqrRefunds($u1))->toBe(0)->and($humano->fresh()->estado)->toBe(Q::ENVIANDO);
});

it('a varredura está agendada', function () {
    $linhas = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => $e->command);
    expect($linhas->contains(fn ($c) => str_contains((string) $c, 'onr:conferir-qualificadas')))->toBeTrue();
});

it('conferência humana tem saída: protocolo achado ou nada enviado', function () {
    $a = pqrEmDuvida($u = pqrDono());
    $b = pqrEmDuvida($v = pqrDono());
    foreach ([$a, $b] as $p) {
        $this->artisan('onr:resolver-qualificada', ['pedido' => $p->id, '--sem-ato' => true])->assertFailed();
        app(Q::class)->marcarConferenciaHumana($p->fresh(), 'teste');
    }

    $this->artisan('onr:resolver-qualificada', ['pedido' => $a->id])->assertFailed();
    $this->artisan('onr:resolver-qualificada', ['pedido' => $a->id, '--protocolo' => '888777', '--sem-ato' => true])->assertFailed();
    $this->artisan('onr:resolver-qualificada', ['pedido' => $a->id, '--protocolo' => '888777'])->assertSuccessful();
    $this->artisan('onr:resolver-qualificada', ['pedido' => $b->id, '--sem-ato' => true])->assertSuccessful();
    $this->artisan('onr:resolver-qualificada', ['pedido' => $b->id, '--sem-ato' => true])->assertFailed();

    expect($a->fresh()->estado)->toBe(Q::AGUARDA)->and($a->fresh()->correlacao['numero_pedido'])->toBe('888777')->and(pqrRefunds($u))->toBe(0)
        ->and($b->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(pqrRefunds($v))->toBe(1);
});

/** Pedido enviado e protocolado no ONR com o número `987654`. */
function pqrProtocolado(User $u, PqRoboFalso $robo): CertidaoPedido
{
    $p = pqrConfirmado($u);
    app(PesquisaQualificadaRobo::class)->enviar($p);

    return $p->fresh();
}

function pqrLinha(string $status, bool $resposta = false): array
{
    return ['estado' => 'SUCESSO', 'pedidos' => [['protocolo' => '987654', 'data' => '07/12/2026', 'status' => $status, 'valor_total' => 7.62, 'resposta' => $resposta]]];
}

it('depois do envio, o acompanhamento lê a situação na listagem do ONR até todos os cartórios responderem', function () {
    $robo = pqrRobo(['riCePedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => '987654', 'saldo_depois' => 192.38], 'riCeListagem' => pqrLinha('Processando')]);
    $p = pqrProtocolado(pqrDono(), $robo);
    expect($p->proxima_verificacao_em)->not->toBeNull();

    app(PesquisaQualificadaRobo::class)->acompanhar($p);
    expect($robo->chamadas['riCeListagem'][0]['protocolo'])->toBe('987654')
        ->and($p->fresh()->correlacao['status_onr'])->toBe('Processando')
        ->and(Q::rotulo($p->fresh()))->toBe('Os cartórios estão buscando');

    $robo->respostas['riCeListagem'] = pqrLinha('Com Respostas', true);
    app(PesquisaQualificadaRobo::class)->acompanhar($p->fresh());
    expect(Q::rotulo($p->fresh()))->toBe('Parte dos cartórios respondeu')->and($p->fresh()->correlacao['qualif_resposta'])->toBeTrue();

    $robo->respostas['riCeListagem'] = pqrLinha('Disponível', true);
    app(PesquisaQualificadaRobo::class)->acompanhar($p->fresh());
    $f = $p->fresh();
    expect(Q::rotulo($f))->toBe('Todos os cartórios responderam')->and($f->correlacao['qualif_final'])->toBeTrue()
        ->and($f->proxima_verificacao_em)->toBeNull();
    Notification::assertSentTo(User::where('is_admin', true)->first(), PesquisaQualificadaAdmin::class, fn ($n) => $n->evento === 'situacao');

    app(PesquisaQualificadaRobo::class)->acompanhar($f);
    expect(count($robo->chamadas['riCeListagem']))->toBe(3);
});

it('sem ocorrências em nenhum cartório também encerra o acompanhamento', function () {
    $robo = pqrRobo(['riCePedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => '987654', 'saldo_depois' => 192.38], 'riCeListagem' => pqrLinha('Sem Ocorrências')]);
    $p = pqrProtocolado(pqrDono(), $robo);

    app(PesquisaQualificadaRobo::class)->acompanhar($p);
    expect(Q::rotulo($p->fresh()))->toBe('Nenhum cartório encontrou ocorrência')->and($p->fresh()->correlacao['qualif_final'])->toBeTrue();
});

it('listagem fora do ar ou sem a linha não muda nada e tenta de novo mais tarde', function () {
    $robo = pqrRobo(['riCePedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => '987654', 'saldo_depois' => 192.38], 'riCeListagem' => ['estado' => 'FALHA']]);
    $p = pqrProtocolado(pqrDono(), $robo);
    $p->update(['proxima_verificacao_em' => now()->subMinute()]);

    app(PesquisaQualificadaRobo::class)->acompanhar($p);
    expect($p->fresh()->correlacao['status_onr'] ?? null)->toBeNull()
        ->and($p->fresh()->proxima_verificacao_em->between(now()->addMinutes(50), now()->addMinutes(70)))->toBeTrue();

    $robo->respostas['riCeListagem'] = ['estado' => 'SUCESSO', 'pedidos' => []];
    app(PesquisaQualificadaRobo::class)->acompanhar($p->fresh());
    expect($p->fresh()->proxima_verificacao_em->between(now()->addHours(2), now()->addHours(4)))->toBeTrue();
});

it('o vigia despacha o acompanhamento só quando vence, e nunca para pesquisa encerrada', function () {
    $robo = pqrRobo(['riCePedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => '987654', 'saldo_depois' => 192.38]]);
    $p = pqrProtocolado(pqrDono(), $robo);
    Queue::fake();

    $p->update(['proxima_verificacao_em' => now()->addHour()]);
    $this->artisan('onr:conferir-qualificadas')->assertSuccessful();
    Queue::assertNotPushed(AndarPesquisaQualificadaJob::class, fn ($j) => $j->passo === 'acompanhar');

    $p->update(['proxima_verificacao_em' => now()->subMinute()]);
    $this->artisan('onr:conferir-qualificadas')->assertSuccessful();
    Queue::assertPushed(AndarPesquisaQualificadaJob::class, fn ($j) => $j->passo === 'acompanhar' && $j->pedidoId === $p->id);
    expect($p->fresh()->proxima_verificacao_em->isFuture())->toBeTrue();

    Queue::fake();
    $p->update(['proxima_verificacao_em' => now()->subMinute(), 'correlacao' => ['qualif_final' => true] + (array) $p->fresh()->correlacao]);
    $this->artisan('onr:conferir-qualificadas')->assertSuccessful();
    Queue::assertNotPushed(AndarPesquisaQualificadaJob::class, fn ($j) => $j->passo === 'acompanhar');
});
