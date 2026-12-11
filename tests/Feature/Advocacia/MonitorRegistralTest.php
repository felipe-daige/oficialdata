<?php

use App\Jobs\AndarMonitorRegistralJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ProvedorCusto;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\MonitorRegistral as M;
use App\Services\Consultas\Cartorio\MonitorRegistralRobo;
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** Robô de mentira do monitor: respostas por método, contagem de chamadas, nunca rede. */
class MrRoboFalso extends RpaClient
{
    public array $chamadas = ['riMrPreparar' => [], 'riMrPedido' => [], 'riMrEstado' => [], 'riMrListagem' => []];

    public function __construct(public array $respostas = []) {}

    private function responder(string $metodo, array $corpo): array
    {
        $this->chamadas[$metodo][] = $corpo;
        $r = $this->respostas[$metodo] ?? ['estado' => 'FALHA'];

        return $r instanceof Closure ? $r($corpo) : $r;
    }

    public function riMrPreparar(array $pedido): array
    {
        return $this->responder('riMrPreparar', $pedido);
    }

    public function riMrPedido(array $pedido): array
    {
        return $this->responder('riMrPedido', $pedido);
    }

    public function riMrEstado(string $chave): array
    {
        return $this->responder('riMrEstado', ['chave_idempotencia' => $chave]);
    }

    public function riMrListagem(?string $protocolo = null): array
    {
        return $this->responder('riMrListagem', ['protocolo' => $protocolo]);
    }
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Mail::fake();
    config(['consultas.registradores.monitor.habilitado' => true, 'consultas.registradores.monitor.somente_admin' => false]);
    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => null]));
    $this->autorizacoes = [];
    $registro = &$this->autorizacoes;
    app()->instance(AutorizacaoAtoPago::class, new class($registro) extends AutorizacaoAtoPago
    {
        public function __construct(private array &$registro) {}

        public function autorizar(string $rota, string $chave, ?int $loteId, ?float $valorMaximo): bool
        {
            $this->registro[] = compact('rota', 'chave', 'loteId', 'valorMaximo');

            return $loteId !== null;
        }
    });
    User::factory()->create(['is_admin' => true, 'email' => 'equipe@exemplo.test']);
});

function mrDono(): User
{
    $u = User::factory()->create(['credits' => 500, 'cnpj' => '19131243000197', 'cpf' => null]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);

    return $u;
}

function mrDados(array $mais = []): array
{
    return $mais + ['uf' => 'sc', 'municipio' => 'Florianópolis', 'cartorio' => 1, 'matricula' => '1.000'];
}

function mrRobo(array $respostas): MrRoboFalso
{
    $r = new MrRoboFalso($respostas + ['riMrPreparar' => ['estado' => 'SUCESSO', 'valor' => 70.40, 'inicio' => '04/12/2026', 'termino' => '03/01/2027', 'saldo' => 225.4]]);
    app()->instance(RpaClient::class, $r);

    return $r;
}

function mrCotado(User $u): CertidaoPedido
{
    $p = app(M::class)->pedirCotacao($u, mrDados());
    app(MonitorRegistralRobo::class)->cotar($p);

    return $p->fresh();
}

function mrDebitos(User $u): float
{
    return -(float) SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->sum('amount');
}

function mrDevolvido(User $u): float
{
    return (float) SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_refund')->sum('amount');
}

it('fechado: tela some e a cotação é recusada', function () {
    config(['consultas.registradores.monitor.habilitado' => false]);
    $u = mrDono();
    $this->actingAs($u)->get('/app/consultas/monitor-registral')->assertNotFound();
    expect(fn () => app(M::class)->pedirCotacao($u, mrDados()))->toThrow(ValidationException::class)->and(CertidaoPedido::count())->toBe(0);
});

it('cotação só nas 15 UFs, com cidade e cartório da lista e matrícula numérica; nada é cobrado', function () {
    $u = mrDono();
    foreach ([['uf' => 'AC'], ['matricula' => '12A'], ['cartorio' => 98], ['municipio' => 'Atlântida Perdida']] as $errado) {
        expect(fn () => app(M::class)->pedirCotacao($u, mrDados($errado)))->toThrow(ValidationException::class);
    }
    $p = app(M::class)->pedirCotacao($u, mrDados());
    expect($p->estado)->toBe(M::COTANDO)->and($p->alvo_contexto['matricula'])->toBe('1000')->and(mrDebitos($u))->toBe(0.0);
    Queue::assertPushed(AndarMonitorRegistralJob::class, fn ($j) => $j->passo === 'cotar' && $j->pedidoId === $p->id);
});

it('cotação: valor do cartório + taxa do inteiro teor; cidade fora do serviço falha sem cobrar', function () {
    mrRobo([]);
    $u = mrDono();
    $p = mrCotado($u);
    expect($p->estado)->toBe(M::COTADA)
        ->and($p->alvo_contexto['preco']['emolumento'])->toBe(70.4)
        ->and($p->alvo_contexto['preco']['total'])->toBe(\App\Support\Consultas\PrecoOnr::detalhar('registradores_certidao', 70.4, 0.0, ['user_id' => $u->id])['total'])
        ->and($p->alvo_contexto['cotacao']['termino'])->toBe('03/01/2027');

    mrRobo(['riMrPreparar' => ['estado' => 'CIDADE_INDISPONIVEL']]);
    $q = app(M::class)->pedirCotacao($u, mrDados(['matricula' => '2000']));
    app(MonitorRegistralRobo::class)->cotar($q);
    expect($q->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and($q->fresh()->erro)->toContain('não atende esta cidade')->and(mrDebitos($u))->toBe(0.0);
});

it('confirmar debita uma vez, mesmo com duplo clique, e despacha o envio', function () {
    mrRobo([]);
    $u = mrDono();
    $p = mrCotado($u);
    expect(fn () => app(M::class)->confirmar($p, $u, '00000000-0000-4000-8000-000000000000'))->toThrow(ValidationException::class);
    expect(mrDebitos($u))->toBe(0.0);
    app(M::class)->confirmar($p, $u, $p->correlacao['versao']);
    app(M::class)->confirmar($p->fresh(), $u, $p->correlacao['versao']);
    expect(mrDebitos($u))->toBe((float) $p->alvo_contexto['preco']['total'])
        ->and($p->fresh()->estado)->toBe(M::ENVIANDO)->and($p->fresh()->correlacao['mr_fase'])->toBe('preparacao')
        ->and(ConsultaLote::count())->toBe(1);
    Queue::assertPushed(AndarMonitorRegistralJob::class, fn ($j) => $j->passo === 'enviar');
});

it('envio protocolado: autoriza com o valor do cartório, grava o protocolo e o custo, e começa a monitorar', function () {
    $robo = mrRobo(['riMrPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'MR0012345']]);
    $u = mrDono();
    $p = mrCotado($u);
    app(M::class)->confirmar($p, $u, $p->correlacao['versao']);
    app(MonitorRegistralRobo::class)->enviar($p->fresh());

    $f = $p->fresh();
    expect($f->estado)->toBe(M::ATIVO)->and($f->correlacao['numero_pedido'])->toBe('MR0012345')
        ->and($this->autorizacoes[0]['rota'])->toBe('mr-pedido')->and($this->autorizacoes[0]['valorMaximo'])->toBe(70.4)
        ->and($robo->chamadas['riMrPedido'][0]['valor_autorizado'])->toBe(70.4)
        ->and(ProvedorCusto::where('fonte_chave', M::TIPO)->count())->toBe(1)
        ->and(mrDevolvido($u))->toBe(0.0);
    app(MonitorRegistralRobo::class)->enviar($f);
    expect(count($robo->chamadas['riMrPedido']))->toBe(1);
});

it('recusa provada antes do clique devolve tudo; dúvida depois do clique não devolve e vai à equipe', function () {
    mrRobo(['riMrPedido' => ['estado' => 'SALDO_INSUFICIENTE']]);
    $u = mrDono();
    $p = mrCotado($u);
    app(M::class)->confirmar($p, $u, $p->correlacao['versao']);
    app(MonitorRegistralRobo::class)->enviar($p->fresh());
    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(mrDevolvido($u))->toBe(mrDebitos($u));

    mrRobo(['riMrPedido' => ['estado' => 'AMBIGUO'], 'riMrEstado' => ['estado' => 'AMBIGUO']]);
    $v = mrDono();
    $q = mrCotado($v);
    app(M::class)->confirmar($q, $v, $q->correlacao['versao']);
    app(MonitorRegistralRobo::class)->enviar($q->fresh());
    app(MonitorRegistralRobo::class)->reconciliar($q->fresh());
    expect($q->fresh()->estado)->toBe(M::ENVIANDO)->and($q->fresh()->correlacao['mr_conferencia_humana'])->toBeTrue()
        ->and(mrDevolvido($v))->toBe(0.0);
});

it('envio que não começou volta inteiro na reconciliação', function () {
    mrRobo([]);
    $u = mrDono();
    $p = mrCotado($u);
    app(M::class)->confirmar($p, $u, $p->correlacao['versao']);
    app(MonitorRegistralRobo::class)->reconciliar($p->fresh());
    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(mrDevolvido($u))->toBe(mrDebitos($u));
});

it('acompanhamento: ativo segue; finalizado antes do fim do período encerra como mudança na matrícula', function () {
    $robo = mrRobo(['riMrPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'MR0012345'],
        'riMrListagem' => ['estado' => 'SUCESSO', 'pedidos' => [['protocolo' => 'MR0012345', 'status' => 'Ativo']]]]);
    $u = mrDono();
    $p = mrCotado($u);
    $ctx = $p->alvo_contexto;
    $ctx['cotacao']['termino'] = now('America/Sao_Paulo')->addDays(20)->format('d/m/Y');
    $p->update(['alvo_contexto' => $ctx]);
    app(M::class)->confirmar($p->fresh(), $u, $p->correlacao['versao']);
    app(MonitorRegistralRobo::class)->enviar($p->fresh());
    app(MonitorRegistralRobo::class)->acompanhar($p->fresh());
    expect($p->fresh()->estado)->toBe(M::ATIVO)->and($p->fresh()->correlacao['status_onr'])->toBe('Ativo');

    $robo->respostas['riMrListagem'] = ['estado' => 'SUCESSO', 'pedidos' => [['protocolo' => 'MR0012345', 'status' => 'Finalizado']]];
    app(MonitorRegistralRobo::class)->acompanhar($p->fresh());
    expect($p->fresh()->estado)->toBe(M::ENCERRADO)->and($p->fresh()->correlacao['mr_encerramento'])->toBe('ocorrencia')
        ->and(M::rotulo($p->fresh()))->toContain('mudança');
});

it('a tela lista o monitoramento com o andamento', function () {
    mrRobo([]);
    $u = mrDono();
    $p = mrCotado($u);
    $this->actingAs($u)->get('/app/consultas/monitor-registral')->assertOk()
        ->assertSee('Monitor registral')->assertSee('#'.$p->id)->assertSee('Valor pronto para confirmar');
    $this->actingAs($u)->getJson('/app/consultas/monitor-registral/cartorios/sc')->assertOk()->assertJsonPath('uf', 'SC');
    $this->actingAs($u)->getJson('/app/consultas/monitor-registral/cartorios/ac')->assertStatus(422);
});

// Falta de crédito NOSSO no ONR (Felipe, 11/12/2026): o envio espera, a varredura não devolve, e a retomada
// envia quando o crédito volta (EsperaCaixaOnr).
it('sem crédito nosso no ONR o envio espera e a retomada envia quando o crédito volta', function () {
    $robo = mrRobo(['riMrPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'MR0012345']]);
    $u = mrDono();
    $p = mrCotado($u);
    app(M::class)->confirmar($p, $u, $p->correlacao['versao']);
    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => 'sem caixa']));
    app(MonitorRegistralRobo::class)->enviar($p->fresh());

    expect($robo->chamadas['riMrPedido'])->toHaveCount(0)->and($p->fresh()->estado)->toBe(M::ENVIANDO)
        ->and(\App\Services\Consultas\Cartorio\EsperaCaixaOnr::aguardando($p->fresh()))->toBeTrue()->and(mrDevolvido($u))->toBe(0.0);
    $this->travel(40)->minutes();
    $this->artisan('onr:conferir-monitores')->assertSuccessful();
    Queue::assertNotPushed(AndarMonitorRegistralJob::class, fn ($j) => $j->passo === 'reconciliar');

    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => null]));
    app(\App\Jobs\RetomarPedidoOnrJob::class, ['pedidoId' => $p->id])->handle(app(\App\Services\Consultas\Cartorio\EsperaCaixaOnr::class),
        app(CaixaOnr::class), app(\App\Services\Consultas\CertidaoPedidoService::class));
    expect($robo->chamadas['riMrPedido'])->toHaveCount(1)->and($p->fresh()->estado)->toBe(M::ATIVO)->and(mrDevolvido($u))->toBe(0.0);
});
