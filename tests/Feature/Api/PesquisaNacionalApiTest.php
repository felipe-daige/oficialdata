<?php

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\Contracts\EspecificacaoRotaPropria;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\CaixaOnr;
use App\Services\Consultas\Cartorio\PesquisaNacional as N;
use App\Services\SaldoService;
use App\Support\Consultas\MargemOnrResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/*
 * Pesquisa Prévia NACIONAL pela API pública (05/12/2026): orçamento na hora (o valor de cada estado é tabela), pedido
 * com a `versao` do orçamento, um lote da prévia por estado, e o acompanhamento do pedido aponta o protocolo de cada um.
 */

function pnApiAbrir(): void
{
    config([
        'consultas.registradores.previa_nacional.habilitado' => true,
        'consultas.registradores.previa_nacional.somente_admin' => false,
        'rpa.onr.cobertura_por_uf' => ['SP' => ['valor' => 7.62], 'RJ' => ['valor' => 52.18], 'MA' => ['valor' => 0]],
    ]);
    Route::middleware('api')->group(base_path('routes/api_publica.php'));
    app('router')->getRoutes()->refreshNameLookups();
}

/** @return array{0: \App\Models\Account, 1: User, 2: string} */
function pnApiConta(float $saldo = 500.0): array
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

function pnApiH(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake();
    $caixa = Mockery::mock(CaixaOnr::class);
    $caixa->shouldReceive('motivoSemCaixa')->andReturn(null)->byDefault();
    app()->instance(CaixaOnr::class, $caixa);
    pnApiAbrir();
});

it('abre na API junto com a tela, com rotas próprias, e fecha com ela', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('pesquisa-previa-nacional');
    expect($spec)->toBeInstanceOf(EspecificacaoRotaPropria::class)
        ->and($spec->integravel())->toBeTrue()
        ->and($spec->estado())->toBe(EspecificacaoApi::BETA);

    config(['consultas.registradores.previa_nacional.somente_admin' => true]);
    expect($spec->integravel())->toBeFalse();
});

it('o orçamento traz a taxa uma vez, o valor de cada estado e o total do canal API, sem cobrar', function () {
    [, $owner, $t] = pnApiConta();
    $precos = app(N::class)->precos($owner, MargemOnrResolver::CANAL_API);

    $r = $this->postJson('/v1/orcamento/pesquisa-previa-nacional', ['ufs' => ['SP', 'RJ']], pnApiH($t))
        ->assertOk()->assertJsonPath('header.billable', false)->assertJsonPath('header.price', 0.0);
    expect($r->json('data.0.taxa'))->toEqual($precos['taxa'])
        ->and(array_column($r->json('data.0.estados'), 'uf'))->toBe(['RJ', 'SP'])
        ->and($r->json('data.0.estados.1.valor'))->toEqual($precos['ufs']['SP'])
        ->and($r->json('data.0.total'))->toEqual(N::total($precos, ['RJ', 'SP']))
        ->and($r->json('data.0.versao'))->toBe($precos['versao']);

    // Sem `ufs`: todos os estados com valor conhecido.
    $todos = $this->postJson('/v1/orcamento/pesquisa-previa-nacional', [], pnApiH($t))->assertOk();
    expect(array_column($todos->json('data.0.estados'), 'uf'))->toBe(['RJ', 'SP']);

    $this->postJson('/v1/orcamento/pesquisa-previa-nacional', ['ufs' => ['MA']], pnApiH($t))->assertStatus(422);
    expect(round((float) $owner->fresh()->credits, 2))->toBe(500.0);
});

it('o pedido debita o total, abre um lote por estado e diz onde acompanhar', function () {
    [, $owner, $t] = pnApiConta();
    $precos = app(N::class)->precos($owner, MargemOnrResolver::CANAL_API);
    $total = N::total($precos, ['RJ', 'SP']);

    $r = $this->postJson('/v1/consultas/pesquisa-previa-nacional', ['cpf_cnpj' => '19.131.243/0001-97', 'ufs' => ['SP', 'RJ'],
        'versao' => $precos['versao']], pnApiH($t))
        ->assertStatus(202)->assertJsonPath('header.billable', true)->assertJsonPath('header.price', $total);

    $p = CertidaoPedido::where('tipo', N::TIPO)->firstOrFail();
    expect($p->correlacao['canal'] ?? null)->toBe(MargemOnrResolver::CANAL_API)
        ->and($r->json('data.0.pedido'))->toBe($p->id)
        ->and($r->json('data.0.consultar_em'))->toBe("/v1/consultas/pesquisa-previa-nacional/{$p->id}")
        ->and(round((float) $owner->fresh()->credits, 2))->toBe(round(500 - $total, 2));
    $estados = collect($r->json('data.0.estados'))->keyBy('uf');
    foreach (['RJ', 'SP'] as $uf) {
        $lote = ConsultaLote::findOrFail((int) $estados[$uf]['protocolo']);
        expect($lote->origem)->toBe(ConsultaLote::ORIGEM_PREVIA_NACIONAL)
            ->and($estados[$uf]['consultar_em'])->toBe("/v1/consultas/{$lote->id}");
    }
});

it('CPF sem nome, estado sem valor ou versão velha são recusados sem cobrar', function () {
    [, $owner, $t] = pnApiConta();
    $versao = app(N::class)->precos($owner, MargemOnrResolver::CANAL_API)['versao'];

    $this->postJson('/v1/consultas/pesquisa-previa-nacional', ['cpf_cnpj' => '529.982.247-25', 'ufs' => ['SP'], 'versao' => $versao], pnApiH($t))
        ->assertStatus(422);
    $this->postJson('/v1/consultas/pesquisa-previa-nacional', ['cpf_cnpj' => '19131243000197', 'ufs' => ['MA'], 'versao' => $versao], pnApiH($t))
        ->assertStatus(409);
    $this->postJson('/v1/consultas/pesquisa-previa-nacional', ['cpf_cnpj' => '19131243000197', 'ufs' => ['SP'], 'versao' => str_repeat('a', 40)], pnApiH($t))
        ->assertStatus(409);

    expect(CertidaoPedido::count())->toBe(0)->and(round((float) $owner->fresh()->credits, 2))->toBe(500.0);
});

it('saldo curto responde 402 e nada muda', function () {
    [, $owner, $t] = pnApiConta(1.0);
    $versao = app(N::class)->precos($owner, MargemOnrResolver::CANAL_API)['versao'];

    $this->postJson('/v1/consultas/pesquisa-previa-nacional', ['cpf_cnpj' => '19131243000197', 'ufs' => ['RJ'], 'versao' => $versao], pnApiH($t))
        ->assertStatus(402);
    expect(CertidaoPedido::count())->toBe(0)->and(ConsultaLote::count())->toBe(0);
});

it('o acompanhamento mostra cada estado, e pedido de outra conta não existe', function () {
    [, $owner, $t] = pnApiConta();
    $versao = app(N::class)->precos($owner, MargemOnrResolver::CANAL_API)['versao'];
    $id = (int) $this->postJson('/v1/consultas/pesquisa-previa-nacional', ['cpf_cnpj' => '19131243000197', 'ufs' => ['SP', 'RJ'],
        'versao' => $versao], pnApiH($t))->json('data.0.pedido');

    $r = $this->getJson("/v1/consultas/pesquisa-previa-nacional/{$id}", pnApiH($t))->assertStatus(202)
        ->assertJsonPath('header.billable', false)->assertJsonPath('data.0.status', 'processando');
    expect(array_column($r->json('data.0.estados'), 'situacao'))->toBe(['em_andamento', 'em_andamento']);

    app('auth')->forgetGuards();
    [, , $outro] = pnApiConta();
    $this->getJson("/v1/consultas/pesquisa-previa-nacional/{$id}", pnApiH($outro))->assertNotFound();
});

it('a documentação ensina orçamento, pedido e acompanhamento, sem travessão e sem Idempotency-Key', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('pesquisa-previa-nacional');
    $doc = json_encode([$spec->descricao(), $spec->notas(), $spec->parametros(), $spec->exemploRequisicao(), $spec->exemploResposta(),
        $spec->camposResposta()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    expect($doc)->toContain('POST /v1/orcamento/pesquisa-previa-nacional')->toContain('GET /v1/consultas/pesquisa-previa-nacional/{pedido}')
        ->toContain('versao')->not->toContain('—')->not->toContain('Idempotency');
    expect(array_column($spec->parametros(), 'nome'))->toBe(['cpf_cnpj', 'nome', 'ufs', 'versao']);
});

it('o preço é o do canal API: plano de investigação paga pela API o mesmo que o Gratuito', function () {
    [, $owner, $t] = pnApiConta();
    $gratuito = app(N::class)->precos($owner, MargemOnrResolver::CANAL_API)['taxa'];
    assinarPlanoTeste($owner, (string) array_key_first((array) config('planos.investigativos')));
    $api = app(N::class)->precos($owner, MargemOnrResolver::CANAL_API);
    // Investigativo paga o ONR pela tabela do Gratuito, na tela e na API (Felipe, 17/12/2026).
    expect($api['taxa'])->toEqual($gratuito);

    $this->postJson('/v1/orcamento/pesquisa-previa-nacional', ['ufs' => ['SP']], pnApiH($t))->assertOk()
        ->assertJsonPath('data.0.versao', $api['versao']);
    $this->postJson('/v1/consultas/pesquisa-previa-nacional', ['cpf_cnpj' => '19131243000197', 'ufs' => ['SP'], 'versao' => $api['versao']], pnApiH($t))
        ->assertStatus(202)->assertJsonPath('header.price', N::total($api, ['SP']));

    // Prova de que o plano é lido: um plano com degrau de cartório paga menos que o Gratuito.
    assinarPlanoTeste($owner, 'essencial');
    expect(app(N::class)->precos($owner, MargemOnrResolver::CANAL_API)['taxa'])->toBeLessThan($gratuito);
});

it('pedido feito pela tela não aparece na API', function () {
    [, $owner, $t] = pnApiConta();
    $tela = app(N::class)->confirmar($owner, ['documento' => '19131243000197', 'ufs' => ['SP'], 'versao' => app(N::class)->precos($owner)['versao'],
        'chave' => (string) Illuminate\Support\Str::uuid()]);

    $this->getJson("/v1/consultas/pesquisa-previa-nacional/{$tela->id}", pnApiH($t))->assertNotFound();
});
