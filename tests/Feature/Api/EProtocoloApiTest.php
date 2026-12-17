<?php

use App\Jobs\AndarEProtocoloJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\Contracts\EspecificacaoRotaPropria;
use App\Services\Api\TokenApiService;
use App\Services\Captcha\RecaptchaV2Cascata;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\EProtocolo as E;
use App\Services\Consultas\Cartorio\EProtocoloRobo;
use App\Services\Rpa\AutorizacaoAtoPago;
use App\Services\Rpa\RpaClient;
use App\Services\SaldoService;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * e-Protocolo pela API pública (07/12/2026): o título sobe em `POST /v1/anexos`, o orçamento abre a cotação no robô
 * (R$ 0, prenotação), o pedido com a `versao` debita uma vez, e o GET do pedido acompanha a situação no cartório.
 */

function epApiRobo(array $respostas = []): RpaClient
{
    $robo = new class($respostas + ['riEpPreparar' => ['estado' => 'SUCESSO', 'valor' => 45.30]]) extends RpaClient
    {
        public function __construct(public array $respostas) {}

        public function riEpPreparar(array $pedido): array
        {
            return $this->respostas['riEpPreparar'];
        }

        public function riEpPedido(array $pedido): array
        {
            return $this->respostas['riEpPedido'] ?? ['estado' => 'FALHA'];
        }

        public function riEpEstado(string $chave): array
        {
            return $this->respostas['riEpEstado'] ?? ['estado' => 'FALHA'];
        }

        public function riEpListagem(?string $protocolo = null): array
        {
            return $this->respostas['riEpListagem'] ?? ['estado' => 'FALHA'];
        }
    };
    app()->instance(RpaClient::class, $robo);

    return $robo;
}

/** @return array{0: \App\Models\Account, 1: User, 2: string} */
function epApiConta(float $saldo = 500.0, array $escopos = ['consultas:todas']): array
{
    $owner = User::factory()->create(['empresa' => 'Conta API', 'cnpj' => '11222333000181', 'cpf' => null]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $texto = $escopos === ['consultas:todas']
        ? app(TokenApiService::class)->emitir($conta->fresh(), $owner, 'ERP', ['consultas:todas'])['texto']
        : $conta->fresh()->createToken('Escopo', $escopos)->plainTextToken;
    if ($saldo > 0) {
        app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');
    }

    return [$conta->fresh(), $owner, $texto];
}

function epApiH(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function epApiTitulo(object $teste, string $t): string
{
    return (string) $teste->post('/v1/anexos', ['arquivo' => UploadedFile::fake()->createWithContent('titulo.pdf', "%PDF-1.4\n1 0 obj << >> endobj\n%%EOF\n")],
        epApiH($t))->assertOk()->json('data.0.anexo');
}

function epApiTituloDados(string $titulo, array $mais = []): array
{
    return $mais + ['imovel_uf' => 'SC', 'imovel_municipio' => 'Florianopolis', 'imovel_cartorio' => 1, 'servico' => '1', 'tipo_documento' => '2',
        'data_titulo' => '01/12/2026', 'titulo' => $titulo];
}

/** Título, orçamento e cotação do robô: devolve o pedido cotado. */
function epApiCotado(object $teste, string $t, array $mais = []): CertidaoPedido
{
    $id = (int) $teste->postJson('/v1/orcamento/protocolo-eletronico', epApiTituloDados(epApiTitulo($teste, $t), $mais), epApiH($t))
        ->assertStatus(202)->json('data.0.pedido');
    app(EProtocoloRobo::class)->cotar(CertidaoPedido::findOrFail($id));

    return CertidaoPedido::findOrFail($id);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Mail::fake();
    Storage::fake('local');
    config(['consultas.registradores.eprotocolo.habilitado' => true, 'consultas.registradores.eprotocolo.somente_admin' => false]);
    app()->instance(CaixaOnr::class, Mockery::mock(CaixaOnr::class, ['motivoSemCaixa' => null]));
    app()->instance(RecaptchaV2Cascata::class, Mockery::mock(RecaptchaV2Cascata::class, ['resolver' => str_repeat('t', 40)]));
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
    $spec = app(CatalogoApisProprias::class)->porSlug('protocolo-eletronico');
    expect($spec)->toBeInstanceOf(EspecificacaoRotaPropria::class)
        ->and($spec->integravel())->toBeTrue()
        ->and($spec->estado())->toBe(EspecificacaoApi::BETA);

    config(['consultas.registradores.eprotocolo.somente_admin' => true]);
    expect($spec->integravel())->toBeFalse();
});

it('o título sobe em /v1/anexos, o orçamento abre a cotação sem cobrar e o GET mostra o preço do canal API', function () {
    epApiRobo();
    [, $owner, $t] = epApiConta();
    $titulo = epApiTitulo($this, $t);

    $r = $this->postJson('/v1/orcamento/protocolo-eletronico', epApiTituloDados($titulo), epApiH($t))
        ->assertStatus(202)->assertJsonPath('header.billable', false)->assertJsonPath('header.price', 0.0)
        ->assertJsonPath('data.0.status', 'cotando');
    $id = (int) $r->json('data.0.pedido');
    expect($r->json('data.0.consultar_em'))->toBe("/v1/consultas/protocolo-eletronico/{$id}")
        ->and(CertidaoPedido::findOrFail($id)->correlacao['canal'] ?? null)->toBe(MargemOnrResolver::CANAL_API);
    Queue::assertPushed(AndarEProtocoloJob::class, fn ($j) => $j->passo === 'cotar' && $j->pedidoId === $id);

    app(EProtocoloRobo::class)->cotar(CertidaoPedido::findOrFail($id));
    $api = PrecoOnr::detalhar(PrecoOnr::CADEIA, 45.3, 0.0, ['user_id' => $owner->id, 'canal' => MargemOnrResolver::CANAL_API]);
    $g = $this->getJson("/v1/consultas/protocolo-eletronico/{$id}", epApiH($t))->assertOk()->assertJsonPath('data.0.status', 'cotada');
    expect($g->json('data.0.orcamento.prenotacao'))->toEqual(45.3)
        ->and($g->json('data.0.orcamento.total'))->toEqual($api['total'])
        ->and($g->json('data.0.orcamento.versao'))->toBe(CertidaoPedido::findOrFail($id)->correlacao['versao'])
        ->and(round((float) $owner->fresh()->credits, 2))->toBe(500.0);
});

it('o pedido com a versão debita uma vez, abre lote da API, e o GET acompanha a situação no cartório', function () {
    $robo = epApiRobo(['riEpPedido' => ['estado' => 'PROTOCOLADO', 'protocolo' => 'EP12345678']]);
    [, $owner, $t] = epApiConta();
    $p = epApiCotado($this, $t);
    $total = (float) $p->alvo_contexto['preco']['total'];
    $corpo = ['pedido' => $p->id, 'versao' => $p->correlacao['versao']];

    $this->postJson('/v1/consultas/protocolo-eletronico', $corpo, epApiH($t))
        ->assertStatus(202)->assertJsonPath('header.billable', true)->assertJsonPath('header.price', $total)
        ->assertJsonPath('data.0.status', 'enviando');
    $this->postJson('/v1/consultas/protocolo-eletronico', $corpo, epApiH($t))->assertStatus(202);
    expect(round((float) $owner->fresh()->credits, 2))->toBe(round(500 - $total, 2))
        ->and(ConsultaLote::count())->toBe(1)->and(ConsultaLote::first()->origem)->toBe('api');

    app(EProtocoloRobo::class)->enviar($p->fresh());
    $this->getJson("/v1/consultas/protocolo-eletronico/{$p->id}", epApiH($t))->assertStatus(202)
        ->assertJsonPath('data.0.status', 'protocolado')->assertJsonPath('data.0.protocolo_onr', 'EP12345678')
        ->assertJsonPath('data.0.situacao', 'andamento');

    $linha = fn ($status) => ['estado' => 'SUCESSO', 'pedidos' => [['protocolo' => 'EP12345678', 'status' => $status, 'pagamentos' => false,
        'nota_exigencia' => $status === 'Nota de Exigência', 'mensagem' => false]]];
    $robo->respostas['riEpListagem'] = $linha('Nota de Exigência');
    app(EProtocoloRobo::class)->acompanhar($p->fresh());
    $this->getJson("/v1/consultas/protocolo-eletronico/{$p->id}", epApiH($t))->assertStatus(202)
        ->assertJsonPath('data.0.situacao', 'exigencia')->assertJsonPath('data.0.status_cartorio', 'Nota de Exigência');

    $robo->respostas['riEpListagem'] = $linha('Registrado /Averbado');
    app(EProtocoloRobo::class)->acompanhar($p->fresh());
    $this->getJson("/v1/consultas/protocolo-eletronico/{$p->id}", epApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'registrado');
});

it('estado fora da lista, título que não é da conta, versão errada e pedido inexistente são recusados sem cobrar', function () {
    epApiRobo();
    [, $owner, $t] = epApiConta();
    $titulo = epApiTitulo($this, $t);

    $this->postJson('/v1/orcamento/protocolo-eletronico', epApiTituloDados($titulo, ['imovel_uf' => 'AC']), epApiH($t))->assertStatus(422);
    $this->postJson('/v1/orcamento/protocolo-eletronico', epApiTituloDados('00000000-0000-4000-8000-000000000000'), epApiH($t))->assertStatus(422);
    $p = epApiCotado($this, $t);
    $this->postJson('/v1/consultas/protocolo-eletronico', ['pedido' => $p->id, 'versao' => '00000000-0000-4000-8000-000000000000'], epApiH($t))
        ->assertStatus(409);
    $this->postJson('/v1/consultas/protocolo-eletronico', ['pedido' => $p->id + 99, 'versao' => $p->correlacao['versao']], epApiH($t))
        ->assertNotFound();

    expect(ConsultaLote::count())->toBe(0)->and(round((float) $owner->fresh()->credits, 2))->toBe(500.0);
});

it('saldo curto responde 402 e nada muda', function () {
    epApiRobo();
    [, , $t] = epApiConta(1.0);
    $p = epApiCotado($this, $t);

    $this->postJson('/v1/consultas/protocolo-eletronico', ['pedido' => $p->id, 'versao' => $p->correlacao['versao']], epApiH($t))->assertStatus(402);
    expect($p->fresh()->estado)->toBe(E::COTADA)->and(ConsultaLote::count())->toBe(0);
});

it('pedido da tela e de outra conta não aparecem na API', function () {
    epApiRobo();
    [, $owner, $t] = epApiConta();
    $titulo = \App\Support\Onr\AnexosOnr::guardar($owner, UploadedFile::fake()->createWithContent('t.pdf', "%PDF-1.4\n%%EOF\n"))['token'];
    $tela = app(E::class)->pedirCotacao($owner, ['uf' => 'SC', 'municipio' => 'Florianópolis', 'cartorio' => 1, 'servico' => '1', 'tipo_documento' => '2',
        'data_titulo' => '01/12/2026', 'livro' => '', 'folhas' => '', 'titulo' => $titulo, 'outorgantes' => [], 'outorgados' => []]);

    $this->getJson("/v1/consultas/protocolo-eletronico/{$tela->id}", epApiH($t))->assertNotFound();

    $p = epApiCotado($this, $t);
    app('auth')->forgetGuards();
    [, , $outro] = epApiConta();
    $this->getJson("/v1/consultas/protocolo-eletronico/{$p->id}", epApiH($outro))->assertNotFound();
});

it('o preço é o do canal API: plano de investigação paga pela API o mesmo que o Gratuito', function () {
    epApiRobo();
    [, $owner, $t] = epApiConta();
    $ctx = ['user_id' => $owner->id, 'canal' => MargemOnrResolver::CANAL_API];
    $gratuito = PrecoOnr::detalhar(PrecoOnr::CADEIA, 45.3, 0.0, $ctx)['total'];
    assinarPlanoTeste($owner, (string) array_key_first((array) config('planos.investigativos')));
    $api = PrecoOnr::detalhar(PrecoOnr::CADEIA, 45.3, 0.0, $ctx);
    // Investigativo paga o ONR pela tabela do Gratuito, na tela e na API (Felipe, 17/12/2026).
    expect($api['total'])->toEqual($gratuito);

    expect((float) epApiCotado($this, $t)->alvo_contexto['preco']['total'])->toEqual($api['total']);
    // Prova de que o plano é lido: um plano com degrau de cartório paga menos que o Gratuito.
    assinarPlanoTeste($owner, 'essencial');
    expect(PrecoOnr::detalhar(PrecoOnr::CADEIA, 45.3, 0.0, $ctx)['total'])->toBeLessThan($gratuito);
});

it('token só do e-Protocolo sobe o título; token de outra API não', function () {
    [, , $eprot] = epApiConta(0, ['consultas:protocolo-eletronico']);
    epApiTitulo($this, $eprot);

    app('auth')->forgetGuards();
    [, , $outro] = epApiConta(0, ['consultas:cndt']);
    $this->post('/v1/anexos', ['arquivo' => UploadedFile::fake()->createWithContent('t.pdf', "%PDF-1.4\n%%EOF\n")], epApiH($outro))->assertForbidden();
});

it('a documentação ensina título, orçamento, pedido e acompanhamento, sem travessão e sem Idempotency-Key', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('protocolo-eletronico');
    $doc = json_encode([$spec->descricao(), $spec->notas(), $spec->parametros(), $spec->exemploRequisicao(), $spec->exemploResposta(),
        $spec->camposResposta()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    expect($doc)->toContain('POST /v1/anexos')->toContain('POST /v1/orcamento/protocolo-eletronico')
        ->toContain('GET /v1/consultas/protocolo-eletronico/{pedido}')->toContain('versao')
        ->not->toContain('—')->not->toContain('Idempotency');
    expect(array_column($spec->parametros(), 'nome'))->toBe(['imovel_uf', 'imovel_municipio', 'imovel_cartorio', 'servico', 'tipo_documento',
        'data_titulo', 'livro', 'folhas', 'titulo', 'outorgantes', 'outorgados', 'tabeliao', 'pedido', 'versao']);
});
