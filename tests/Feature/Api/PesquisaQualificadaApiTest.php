<?php

use App\Jobs\AndarPesquisaQualificadaJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\Contracts\EspecificacaoRotaPropria;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\PesquisaQualificada as Q;
use App\Services\SaldoService;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Pesquisa qualificada pela API pública (08/12/2026): o orçamento abre a cotação no robô (R$ 0), o pedido com a `versao`
 * debita uma vez pela regra da tela, e o GET do pedido acompanha a situação que o robô lê na listagem do ONR.
 * Robô falso: a cotação e o protocolo são gravados à mão, como no teste da tela.
 */

/** @return array{0: \App\Models\Account, 1: User, 2: string} */
function qaApiConta(float $saldo = 500.0, array $escopos = ['consultas:todas']): array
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

function qaApiH(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function qaApiDados(array $mais = []): array
{
    return $mais + ['cpf_cnpj' => '529.982.247-25', 'imovel_uf' => 'SP', 'imovel_municipio' => 'Sao Paulo', 'cartorios' => [2, 1]];
}

function qaApiCotar(CertidaoPedido $p, array $ordinais = [1, 2], float $cada = 7.62): CertidaoPedido
{
    app(Q::class)->registrarCotacao($p, ['estado' => 'SUCESSO', 'total' => round($cada * count($ordinais), 2), 'saldo' => 200.0,
        'cartorios' => array_map(fn ($n) => ['numero' => $n, 'nome' => sprintf('%02dº RI - SÃO PAULO - SP', $n), 'total' => $cada], $ordinais)]);

    return $p->fresh();
}

/** Orçamento pela API e cotação do robô: devolve o pedido cotado. */
function qaApiCotado(object $teste, string $t, array $mais = []): CertidaoPedido
{
    $id = (int) $teste->postJson('/v1/orcamento/pesquisa-qualificada', qaApiDados($mais), qaApiH($t))->assertStatus(202)->json('data.0.pedido');

    return qaApiCotar(CertidaoPedido::findOrFail($id));
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Mail::fake();
    Storage::fake('local');
    config(['consultas.registradores.qualificada.habilitado' => true, 'consultas.registradores.qualificada.somente_admin' => false,
        'consultas.registradores.qualificada.limite_pedidos' => -1]);
    User::factory()->create(['is_admin' => true, 'email' => 'equipe@exemplo.test']);
    Route::middleware('api')->group(base_path('routes/api_publica.php'));
    app('router')->getRoutes()->refreshNameLookups();
});

it('abre na API junto com a tela, com rotas próprias, e fecha com ela', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('pesquisa-qualificada');
    expect($spec)->toBeInstanceOf(EspecificacaoRotaPropria::class)
        ->and($spec->integravel())->toBeTrue()
        ->and($spec->estado())->toBe(EspecificacaoApi::BETA);

    config(['consultas.registradores.qualificada.somente_admin' => true]);
    expect($spec->integravel())->toBeFalse();
});

it('o orçamento abre a cotação sem cobrar e o GET mostra o preço do canal API com os cartórios', function () {
    [, $owner, $t] = qaApiConta();

    $r = $this->postJson('/v1/orcamento/pesquisa-qualificada', qaApiDados(), qaApiH($t))
        ->assertStatus(202)->assertJsonPath('header.billable', false)->assertJsonPath('header.price', 0.0)
        ->assertJsonPath('data.0.status', 'cotando');
    $id = (int) $r->json('data.0.pedido');
    $p = CertidaoPedido::findOrFail($id);
    expect($r->json('data.0.consultar_em'))->toBe("/v1/consultas/pesquisa-qualificada/{$id}")
        ->and($p->correlacao['canal'] ?? null)->toBe(MargemOnrResolver::CANAL_API)
        ->and($p->alvo_documento)->toBe('52998224725')
        ->and($p->alvo_contexto['cartorios'])->toBe([1, 2]);
    Queue::assertPushed(AndarPesquisaQualificadaJob::class, fn ($j) => $j->passo === 'cotar' && $j->pedidoId === $id);
    $this->getJson("/v1/consultas/pesquisa-qualificada/{$id}", qaApiH($t))->assertStatus(202)->assertJsonPath('data.0.status', 'cotando');

    qaApiCotar($p);
    $api = PrecoOnr::detalhar('pesquisa_previa_bens', 15.24, 0.0, ['user_id' => $owner->id, 'canal' => MargemOnrResolver::CANAL_API]);
    $g = $this->getJson("/v1/consultas/pesquisa-qualificada/{$id}", qaApiH($t))->assertOk()->assertJsonPath('data.0.status', 'cotada');
    expect($g->json('data.0.orcamento.emolumento'))->toEqual(15.24)
        ->and($g->json('data.0.orcamento.total'))->toEqual($api['total'])
        ->and($g->json('data.0.orcamento.taxa'))->toEqual(round($api['total'] - 15.24, 2))
        ->and($g->json('data.0.orcamento.cartorios.1'))->toBe(['numero' => 2, 'nome' => '02º RI - SÃO PAULO - SP', 'valor' => 7.62])
        ->and($g->json('data.0.orcamento.versao'))->toBe($p->fresh()->correlacao['versao'])
        ->and(round((float) $owner->fresh()->credits, 2))->toBe(500.0);

    $this->travel(61)->minutes();
    $this->getJson("/v1/consultas/pesquisa-qualificada/{$id}", qaApiH($t))->assertOk()->assertJsonPath('data.0.status', 'vencida');
});

it('o pedido com a versão debita uma vez, abre lote da API, e o GET acompanha a resposta dos cartórios', function () {
    [, $owner, $t] = qaApiConta();
    $p = qaApiCotado($this, $t);
    $total = (float) $p->alvo_contexto['preco']['total'];
    $corpo = ['pedido' => $p->id, 'versao' => $p->correlacao['versao']];

    $this->postJson('/v1/consultas/pesquisa-qualificada', $corpo, qaApiH($t))
        ->assertStatus(202)->assertJsonPath('header.billable', true)->assertJsonPath('header.price', $total)
        ->assertJsonPath('data.0.status', 'enviando');
    $this->postJson('/v1/consultas/pesquisa-qualificada', $corpo, qaApiH($t))->assertStatus(202);
    expect(round((float) $owner->fresh()->credits, 2))->toBe(round(500 - $total, 2))
        ->and(ConsultaLote::count())->toBe(1)->and(ConsultaLote::first()->origem)->toBe('api');

    app(Q::class)->registrarProtocolo($p->fresh(), '123456');
    $this->getJson("/v1/consultas/pesquisa-qualificada/{$p->id}", qaApiH($t))->assertStatus(202)
        ->assertJsonPath('data.0.status', 'aguardando')->assertJsonPath('data.0.protocolo_onr', '123456')
        ->assertJsonPath('data.0.situacao', 'processando');

    app(Q::class)->atualizarStatus($p->fresh(), ['status' => 'Com respostas']);
    $this->getJson("/v1/consultas/pesquisa-qualificada/{$p->id}", qaApiH($t))->assertStatus(202)
        ->assertJsonPath('data.0.situacao', 'com_respostas')->assertJsonPath('data.0.status_onr', 'Com respostas');

    app(Q::class)->atualizarStatus($p->fresh(), ['status' => 'Disponível']);
    $this->getJson("/v1/consultas/pesquisa-qualificada/{$p->id}", qaApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'respondida')->assertJsonPath('data.0.situacao', 'disponivel');
});

it('nenhuma ocorrência é a resposta final, sem depender da equipe', function () {
    [, , $t] = qaApiConta();
    $p = qaApiCotado($this, $t);
    $this->postJson('/v1/consultas/pesquisa-qualificada', ['pedido' => $p->id, 'versao' => $p->correlacao['versao']], qaApiH($t))->assertStatus(202);
    app(Q::class)->registrarProtocolo($p->fresh(), '123457');
    app(Q::class)->atualizarStatus($p->fresh(), ['status' => 'Sem ocorrências']);

    $g = $this->getJson("/v1/consultas/pesquisa-qualificada/{$p->id}", qaApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'respondida')->assertJsonPath('data.0.situacao', 'sem_ocorrencias');
    expect($g->json('data.0.mensagem'))->toContain('Nenhum cartório');
});

it('documento inválido, cartório fora da cidade, versão errada e pedido inexistente são recusados sem cobrar', function () {
    [, $owner, $t] = qaApiConta();

    $this->postJson('/v1/orcamento/pesquisa-qualificada', qaApiDados(['cpf_cnpj' => '111.111.111-11']), qaApiH($t))->assertStatus(422);
    $this->postJson('/v1/orcamento/pesquisa-qualificada', qaApiDados(['cartorios' => [999]]), qaApiH($t))->assertStatus(422)
        ->assertJsonPath('errors.0', 'Escolha os cartórios da lista desta cidade.');
    $this->postJson('/v1/orcamento/pesquisa-qualificada', qaApiDados(['cartorios' => []]), qaApiH($t))->assertStatus(422);
    $p = qaApiCotado($this, $t);
    $this->postJson('/v1/consultas/pesquisa-qualificada', ['pedido' => $p->id, 'versao' => '00000000-0000-4000-8000-000000000000'], qaApiH($t))
        ->assertStatus(409);
    $this->postJson('/v1/consultas/pesquisa-qualificada', ['pedido' => $p->id + 99, 'versao' => $p->correlacao['versao']], qaApiH($t))
        ->assertNotFound();

    expect(ConsultaLote::count())->toBe(0)->and(round((float) $owner->fresh()->credits, 2))->toBe(500.0);
});

it('saldo curto responde 402 e nada muda', function () {
    [, , $t] = qaApiConta(1.0);
    $p = qaApiCotado($this, $t);

    $this->postJson('/v1/consultas/pesquisa-qualificada', ['pedido' => $p->id, 'versao' => $p->correlacao['versao']], qaApiH($t))->assertStatus(402);
    expect($p->fresh()->estado)->toBe(Q::COTADA)->and(ConsultaLote::count())->toBe(0);
});

it('pedido da tela e de outra conta não aparecem na API, e a cotação da tela não é devolvida ao orçamento da API', function () {
    [, $owner, $t] = qaApiConta();
    $tela = app(Q::class)->pedirCotacao($owner, ['documento' => '52998224725', 'uf' => 'SP', 'municipio' => 'São Paulo', 'cartorios' => [1, 2]]);

    $this->getJson("/v1/consultas/pesquisa-qualificada/{$tela->id}", qaApiH($t))->assertNotFound();
    $p = qaApiCotado($this, $t);
    expect($p->id)->not->toBe($tela->id);

    app('auth')->forgetGuards();
    [, , $outro] = qaApiConta();
    $this->getJson("/v1/consultas/pesquisa-qualificada/{$p->id}", qaApiH($outro))->assertNotFound();
});

it('o preço é o do canal API: plano de investigação paga pela API o mesmo que o Gratuito', function () {
    [, $owner, $t] = qaApiConta();
    $ctx = ['user_id' => $owner->id, 'canal' => MargemOnrResolver::CANAL_API];
    $gratuito = PrecoOnr::detalhar('pesquisa_previa_bens', 15.24, 0.0, $ctx)['total'];
    assinarPlanoTeste($owner, (string) array_key_first((array) config('planos.investigativos')));
    $api = PrecoOnr::detalhar('pesquisa_previa_bens', 15.24, 0.0, $ctx);
    // Investigativo paga o ONR pela tabela do Gratuito, na tela e na API (Felipe, 17/12/2026).
    expect($api['total'])->toEqual($gratuito);

    expect((float) qaApiCotado($this, $t)->alvo_contexto['preco']['total'])->toEqual($api['total']);
    // Prova de que o plano é lido: um plano com degrau de cartório paga menos que o Gratuito.
    assinarPlanoTeste($owner, 'essencial');
    expect(PrecoOnr::detalhar('pesquisa_previa_bens', 15.24, 0.0, $ctx)['total'])->toBeLessThan($gratuito);
});

it('token de outra API não abre a qualificada', function () {
    [, , $outro] = qaApiConta(0, ['consultas:cndt']);
    $this->postJson('/v1/orcamento/pesquisa-qualificada', qaApiDados(), qaApiH($outro))->assertForbidden();
    expect(CertidaoPedido::count())->toBe(0);
});

it('a documentação ensina orçamento, pedido e acompanhamento, sem travessão e sem Idempotency-Key', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('pesquisa-qualificada');
    $doc = json_encode([$spec->descricao(), $spec->notas(), $spec->parametros(), $spec->exemploRequisicao(), $spec->exemploResposta(),
        $spec->camposResposta()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    expect($doc)->toContain('POST /v1/orcamento/pesquisa-qualificada')->toContain('POST /v1/consultas/pesquisa-qualificada')
        ->toContain('GET /v1/consultas/pesquisa-qualificada/{pedido}')->toContain('versao')
        ->not->toContain('—')->not->toContain('Idempotency')->not->toContain('Em breve');
    expect(array_column($spec->parametros(), 'nome'))->toBe(['cpf_cnpj', 'imovel_uf', 'imovel_municipio', 'cartorios', 'pedido', 'versao']);
});
