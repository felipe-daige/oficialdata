<?php

use App\Jobs\AndarMonitorRegistralJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\Contracts\EspecificacaoRotaPropria;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\MonitorRegistral as M;
use App\Services\Consultas\Cartorio\MonitorRegistralRobo;
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use App\Services\SaldoService;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/*
 * Monitor Registral pela API pública (06/12/2026): o orçamento abre a cotação no robô (R$ 0), o GET do pedido mostra o
 * preço do canal API, o pedido com a `versao` debita uma vez, e o mesmo GET acompanha o monitoramento até o fim.
 */

/** Robô de mentira: respostas por método, nunca rede. */
function mrApiRobo(array $respostas = []): RpaClient
{
    $robo = new class($respostas + ['riMrPreparar' => ['estado' => 'SUCESSO', 'valor' => 70.40, 'inicio' => '06/12/2026', 'termino' => '05/01/2027']]) extends RpaClient
    {
        public function __construct(public array $respostas) {}

        public function riMrPreparar(array $pedido): array
        {
            return $this->respostas['riMrPreparar'];
        }

        public function riMrPedido(array $pedido): array
        {
            return $this->respostas['riMrPedido'] ?? ['estado' => 'FALHA'];
        }

        public function riMrEstado(string $chave): array
        {
            return $this->respostas['riMrEstado'] ?? ['estado' => 'FALHA'];
        }

        public function riMrListagem(?string $protocolo = null): array
        {
            return $this->respostas['riMrListagem'] ?? ['estado' => 'FALHA'];
        }
    };
    app()->instance(RpaClient::class, $robo);

    return $robo;
}

/** @return array{0: \App\Models\Account, 1: User, 2: string} */
function mrApiConta(float $saldo = 500.0): array
{
    $owner = User::factory()->create(['empresa' => 'Conta API', 'cnpj' => '11222333000181', 'cpf' => null]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $texto = app(TokenApiService::class)->emitir($conta->fresh(), $owner, 'ERP', ['consultas:todas'])['texto'];
    if ($saldo > 0) {
        app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');
    }

    return [$conta->fresh(), $owner, $texto];
}

function mrApiH(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function mrApiImovel(array $mais = []): array
{
    return $mais + ['imovel_uf' => 'SC', 'imovel_municipio' => 'Florianopolis', 'imovel_cartorio' => 1, 'imovel_matricula' => '1.000'];
}

/** Orçamento pela API e cotação do robô: devolve o pedido cotado. */
function mrApiCotado(object $teste, string $t): CertidaoPedido
{
    $id = (int) $teste->postJson('/v1/orcamento/monitor-registral', mrApiImovel(), mrApiH($t))->assertStatus(202)->json('data.0.pedido');
    app(MonitorRegistralRobo::class)->cotar(CertidaoPedido::findOrFail($id));

    return CertidaoPedido::findOrFail($id);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Mail::fake();
    config(['consultas.registradores.monitor.habilitado' => true, 'consultas.registradores.monitor.somente_admin' => false]);
    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => null]));
    app()->instance(AutorizacaoAtoPago::class, new class extends AutorizacaoAtoPago
    {
        public function __construct() {}

        public function autorizar(string $rota, string $chave, ?int $loteId, ?float $valorMaximo): bool
        {
            return $loteId !== null;
        }
    });
    User::factory()->create(['is_admin' => true, 'email' => 'equipe@exemplo.test']);
    Route::middleware('api')->group(base_path('routes/api_publica.php'));
    app('router')->getRoutes()->refreshNameLookups();
});

it('abre na API junto com a tela, com rotas próprias, e fecha com ela', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('monitor-registral');
    expect($spec)->toBeInstanceOf(EspecificacaoRotaPropria::class)
        ->and($spec->integravel())->toBeTrue()
        ->and($spec->estado())->toBe(EspecificacaoApi::BETA);

    config(['consultas.registradores.monitor.somente_admin' => true]);
    expect($spec->integravel())->toBeFalse();
});

it('o orçamento abre a cotação no robô sem cobrar, e o GET mostra o preço do canal API', function () {
    mrApiRobo();
    [, $owner, $t] = mrApiConta();

    $r = $this->postJson('/v1/orcamento/monitor-registral', mrApiImovel(), mrApiH($t))
        ->assertStatus(202)->assertJsonPath('header.billable', false)->assertJsonPath('header.price', 0.0)
        ->assertJsonPath('data.0.status', 'cotando');
    $id = (int) $r->json('data.0.pedido');
    expect($r->json('data.0.consultar_em'))->toBe("/v1/consultas/monitor-registral/{$id}")
        ->and(CertidaoPedido::findOrFail($id)->correlacao['canal'] ?? null)->toBe(MargemOnrResolver::CANAL_API);
    Queue::assertPushed(AndarMonitorRegistralJob::class, fn ($j) => $j->passo === 'cotar' && $j->pedidoId === $id);

    $this->getJson("/v1/consultas/monitor-registral/{$id}", mrApiH($t))->assertStatus(202)->assertJsonPath('data.0.status', 'cotando');

    app(MonitorRegistralRobo::class)->cotar(CertidaoPedido::findOrFail($id));
    $api = PrecoOnr::detalhar('registradores_certidao', 70.4, 0.0, ['user_id' => $owner->id, 'canal' => MargemOnrResolver::CANAL_API]);
    $g = $this->getJson("/v1/consultas/monitor-registral/{$id}", mrApiH($t))->assertOk()
        ->assertJsonPath('header.billable', false)->assertJsonPath('data.0.status', 'cotada');
    expect($g->json('data.0.orcamento.emolumento'))->toEqual(70.4)
        ->and($g->json('data.0.orcamento.total'))->toEqual($api['total'])
        ->and($g->json('data.0.orcamento.termino'))->toBe('2027-01-05')
        ->and($g->json('data.0.orcamento.versao'))->toBe(CertidaoPedido::findOrFail($id)->correlacao['versao'])
        ->and($g->json('data.0.pedir_em'))->toBe('/v1/consultas/monitor-registral')
        ->and(round((float) $owner->fresh()->credits, 2))->toBe(500.0);
});

it('o pedido com a versão debita uma vez, abre lote da API, e o GET acompanha até o encerramento', function () {
    $robo = mrApiRobo(['riMrPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'MR0012345'],
        'riMrListagem' => ['estado' => 'SUCESSO', 'pedidos' => [['protocolo' => 'MR0012345', 'status' => 'Ativo']]]]);
    [, $owner, $t] = mrApiConta();
    $p = mrApiCotado($this, $t);
    $ctx = $p->alvo_contexto;
    $ctx['cotacao']['termino'] = now('America/Sao_Paulo')->addDays(20)->format('d/m/Y');
    $p->update(['alvo_contexto' => $ctx]);
    $total = (float) $p->alvo_contexto['preco']['total'];
    $corpo = ['pedido' => $p->id, 'versao' => $p->correlacao['versao']];

    $this->postJson('/v1/consultas/monitor-registral', $corpo, mrApiH($t))
        ->assertStatus(202)->assertJsonPath('header.billable', true)->assertJsonPath('header.price', $total)
        ->assertJsonPath('data.0.pedido', $p->id)->assertJsonPath('data.0.status', 'enviando');
    $this->postJson('/v1/consultas/monitor-registral', $corpo, mrApiH($t))->assertStatus(202);
    expect(round((float) $owner->fresh()->credits, 2))->toBe(round(500 - $total, 2))
        ->and(ConsultaLote::count())->toBe(1)
        ->and(ConsultaLote::first()->origem)->toBe('api');

    app(MonitorRegistralRobo::class)->enviar($p->fresh());
    $this->getJson("/v1/consultas/monitor-registral/{$p->id}", mrApiH($t))->assertStatus(202)
        ->assertJsonPath('header.billable', false)->assertJsonPath('data.0.status', 'monitorando')
        ->assertJsonPath('data.0.protocolo_onr', 'MR0012345');

    $robo->respostas['riMrListagem'] = ['estado' => 'SUCESSO', 'pedidos' => [['protocolo' => 'MR0012345', 'status' => 'Finalizado']]];
    app(MonitorRegistralRobo::class)->acompanhar($p->fresh());
    $fim = $this->getJson("/v1/consultas/monitor-registral/{$p->id}", mrApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'encerrado')->assertJsonPath('data.0.motivo', 'ocorrencia');
    expect($fim->json('data.0.mensagem'))->toContain('mudança');
});

it('estado fora da lista, matrícula com letras, versão errada e pedido inexistente são recusados sem cobrar', function () {
    mrApiRobo();
    [, $owner, $t] = mrApiConta();

    $this->postJson('/v1/orcamento/monitor-registral', mrApiImovel(['imovel_uf' => 'AC']), mrApiH($t))->assertStatus(422);
    $this->postJson('/v1/orcamento/monitor-registral', mrApiImovel(['imovel_matricula' => '12A']), mrApiH($t))->assertStatus(422);
    $p = mrApiCotado($this, $t);
    $this->postJson('/v1/consultas/monitor-registral', ['pedido' => $p->id, 'versao' => '00000000-0000-4000-8000-000000000000'], mrApiH($t))
        ->assertStatus(409);
    $this->postJson('/v1/consultas/monitor-registral', ['pedido' => $p->id + 99, 'versao' => $p->correlacao['versao']], mrApiH($t))
        ->assertNotFound();

    expect(ConsultaLote::count())->toBe(0)->and(round((float) $owner->fresh()->credits, 2))->toBe(500.0);
});

it('a cotação que falha no cartório diz que nada foi cobrado', function () {
    mrApiRobo(['riMrPreparar' => ['estado' => 'CIDADE_INDISPONIVEL']]);
    [, , $t] = mrApiConta();
    $p = mrApiCotado($this, $t);

    $this->getJson("/v1/consultas/monitor-registral/{$p->id}", mrApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'falhou')->assertJsonPath('data.0.mensagem', 'O monitor registral não atende esta cidade. Nada foi cobrado.');
});

it('saldo curto responde 402 e nada muda', function () {
    mrApiRobo();
    [, , $t] = mrApiConta(1.0);
    $p = mrApiCotado($this, $t);

    $this->postJson('/v1/consultas/monitor-registral', ['pedido' => $p->id, 'versao' => $p->correlacao['versao']], mrApiH($t))->assertStatus(402);
    expect($p->fresh()->estado)->toBe(M::COTADA)->and(ConsultaLote::count())->toBe(0);
});

it('pedido da tela e de outra conta não aparecem na API', function () {
    mrApiRobo();
    [, $owner, $t] = mrApiConta();
    $tela = app(M::class)->pedirCotacao($owner, ['uf' => 'SC', 'municipio' => 'Florianópolis', 'cartorio' => 1, 'matricula' => '2000']);
    app(MonitorRegistralRobo::class)->cotar($tela);

    $this->getJson("/v1/consultas/monitor-registral/{$tela->id}", mrApiH($t))->assertNotFound();
    $this->postJson('/v1/consultas/monitor-registral', ['pedido' => $tela->id, 'versao' => $tela->fresh()->correlacao['versao']], mrApiH($t))
        ->assertNotFound();

    $p = mrApiCotado($this, $t);
    app('auth')->forgetGuards();
    [, , $outro] = mrApiConta();
    $this->getJson("/v1/consultas/monitor-registral/{$p->id}", mrApiH($outro))->assertNotFound();
});

it('o preço é o do canal API: plano de investigação paga pela API o mesmo que o Gratuito', function () {
    mrApiRobo();
    [, $owner, $t] = mrApiConta();
    $ctx = ['user_id' => $owner->id, 'canal' => MargemOnrResolver::CANAL_API];
    $gratuito = PrecoOnr::detalhar('registradores_certidao', 70.4, 0.0, $ctx)['total'];
    assinarPlanoTeste($owner, (string) array_key_first((array) config('planos.investigativos')));
    $api = PrecoOnr::detalhar('registradores_certidao', 70.4, 0.0, $ctx);
    // Investigativo paga o ONR pela tabela do Gratuito, na tela e na API (Felipe, 17/12/2026).
    expect($api['total'])->toEqual($gratuito);

    $p = mrApiCotado($this, $t);
    expect((float) $p->alvo_contexto['preco']['total'])->toEqual($api['total']);
    // Prova de que o plano é lido: um plano com degrau de cartório paga menos que o Gratuito.
    assinarPlanoTeste($owner, 'essencial');
    expect(PrecoOnr::detalhar('registradores_certidao', 70.4, 0.0, $ctx)['total'])->toBeLessThan($gratuito);
});

it('a documentação ensina orçamento, pedido e acompanhamento, sem travessão e sem Idempotency-Key', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('monitor-registral');
    $doc = json_encode([$spec->descricao(), $spec->notas(), $spec->parametros(), $spec->exemploRequisicao(), $spec->exemploResposta(),
        $spec->camposResposta()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    expect($doc)->toContain('POST /v1/orcamento/monitor-registral')->toContain('GET /v1/consultas/monitor-registral/{pedido}')
        ->toContain('versao')->not->toContain('—')->not->toContain('Idempotency');
    expect(array_column($spec->parametros(), 'nome'))
        ->toBe(['imovel_uf', 'imovel_municipio', 'imovel_cartorio', 'imovel_matricula', 'pedido', 'versao']);
});
