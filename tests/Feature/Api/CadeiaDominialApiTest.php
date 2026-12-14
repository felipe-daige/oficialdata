<?php

use App\Jobs\QuitarCadeiaDominialJob;
use App\Models\CertidaoPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config(['consultas.registradores.cadeia_dominial.habilitado' => true]);
    // As rotas da cadeia nascem com o portão: recarrega o arquivo com ele aberto.
    Route::middleware('api')->group(base_path('routes/api_publica.php'));
    app('router')->getRoutes()->refreshNameLookups();
});

function contaCadeia(float $saldo = 500.0, array $escopos = ['consultas:certidao-cadeia-dominial']): array
{
    $owner = User::factory()->create(['empresa' => 'Conta API', 'cnpj' => '11222333000181', 'cpf' => null]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'ERP', $escopos)['texto'];
    if ($saldo > 0) {
        app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');
    }

    return [$conta, $owner, $texto];
}

function hCadeia(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function corpoCadeia(): array
{
    return ['imovel_uf' => 'SP', 'imovel_municipio' => 'Taquaritinga', 'imovel_cartorio' => 1, 'imovel_matricula' => '1000'];
}

it('a spec é BETA, fica no catálogo e a doc não cita Idempotency-Key', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('certidao-cadeia-dominial');
    expect($spec->estado())->toBe(EspecificacaoApi::BETA)->and($spec->integravel())->toBeTrue();
    expect(json_encode([$spec->descricao(), $spec->notas(), $spec->parametros(), $spec->exemploRequisicao(), $spec->exemploResposta()],
        JSON_UNESCAPED_UNICODE))->not->toContain('Idempotency')->not->toContain('—');
});

// Vitrine da API: taxa própria da cadeia (26/11/2026), + emolumento. Antes devolvia `null`
// (a chave caía em `FaixaPrecoApi`, que recusa o provider do RI Digital).
it('vitrine mostra a escada de volume da cadeia', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('certidao-cadeia-dominial');
    $par = \App\Support\Api\PrecoVitrineApi::de($spec);
    expect($par['escada'])->toBe(['padrao' => 59.90, 'volume' => 29.90, 'atacado' => 11.90])
        ->and($par['contador'])->toBe('cartorio')->and($par['emolumento'])->toBeTrue();
});

it('conta comum habilitada pede com 202 e price 0; sem escopo 403', function () {
    [, $owner, $t] = contaCadeia();
    $r = $this->postJson('/v1/consultas/certidao-cadeia-dominial', corpoCadeia(), hCadeia($t));
    $r->assertStatus(202)->assertJsonPath('header.price', 0.0)->assertJsonPath('header.billable', false)
        ->assertJsonPath('data.0.status_consulta', 'AGUARDANDO_ORCAMENTO')->assertJsonPath('data.0.orcamento', null);
    expect(round((float) $owner->fresh()->credits, 2))->toBe(500.0);

    // Emissão pela tela sempre dá `consultas:todas`; token de escopo estreito só existe criado à mão.
    [$c2] = contaCadeia();
    $sem = $c2->createToken('outra coisa', ['consultas:pesquisa-previa-bens'])->plainTextToken;
    Illuminate\Support\Facades\Auth::forgetGuards();
    $this->postJson('/v1/consultas/certidao-cadeia-dominial', corpoCadeia(), hCadeia($sem))->assertStatus(403);
});

it('orçamento sem custo devolve preco_sob_orcamento e total nulo', function () {
    [, , $t] = contaCadeia();
    $this->postJson('/v1/orcamento/certidao-cadeia-dominial', corpoCadeia(), hCadeia($t))->assertOk()
        ->assertJsonPath('data.0.preco_sob_orcamento', true)->assertJsonPath('data.0.total', null)
        // Taxa própria da cadeia (26/11/2026): 59,90 do Gratuito + R$ 0,48 de execução.
        ->assertJsonPath('data.0.taxa', 60.38);
});

it('GET mostra o orçamento; aprovar 200 debita uma vez; repetir não debita', function () {
    [, $owner, $t] = contaCadeia();
    $proto = $this->postJson('/v1/consultas/certidao-cadeia-dominial', corpoCadeia(), hCadeia($t))->json('data.0.protocolo');
    $this->getJson("/v1/consultas/{$proto}", hCadeia($t))->assertStatus(202)->assertJsonPath('data.0.status_consulta', 'AGUARDANDO_ORCAMENTO');

    $p = CertidaoPedido::where('consulta_lote_id', $proto)->first();
    $s = app(OrcamentoCadeiaDominial::class);
    $s->registrarProtocolo($p, 'P26110644881D');
    $s->registrarOrcamento($p, 153.96, now());
    $g = $this->getJson("/v1/consultas/{$proto}", hCadeia($t))->assertStatus(202)
        ->assertJsonPath('data.0.status_consulta', 'AGUARDANDO_APROVACAO')
        ->assertJsonPath('data.0.orcamento.emolumento', 153.96);
    $versao = $g->json('data.0.orcamento.versao');
    expect($g->json('data.0.orcamento.vence_em'))->not->toBeNull()->and($g->json('data.0.orcamento.taxa'))->toBeGreaterThan(0);

    $this->postJson("/v1/consultas/{$proto}/aprovar", ['versao' => $versao], hCadeia($t))->assertOk()->assertJsonPath('header.billable', true);
    $this->postJson("/v1/consultas/{$proto}/aprovar", ['versao' => $versao], hCadeia($t))->assertOk();
    expect(SaldoTransacao::where('user_id', $owner->id)->where('type', 'consulta_lote')->count())->toBe(1);
    Queue::assertPushed(QuitarCadeiaDominialJob::class, 1);
});

it('sem saldo 402 sem mudar nada; protocolo de outra conta 404', function () {
    [, $owner, $t] = contaCadeia(10.0);
    $proto = $this->postJson('/v1/consultas/certidao-cadeia-dominial', corpoCadeia(), hCadeia($t))->json('data.0.protocolo');
    $p = CertidaoPedido::where('consulta_lote_id', $proto)->first();
    app(OrcamentoCadeiaDominial::class)->registrarProtocolo($p, 'P26110644881D');
    app(OrcamentoCadeiaDominial::class)->registrarOrcamento($p, 153.96, now());
    $versao = $p->fresh()->correlacao['orcamento']['versao'];
    $this->postJson("/v1/consultas/{$proto}/aprovar", ['versao' => $versao], hCadeia($t))->assertStatus(402);
    expect($p->fresh()->estado)->toBe('aguarda_aprovacao');

    [, , $outra] = contaCadeia();
    Illuminate\Support\Facades\Auth::forgetGuards();
    $this->postJson("/v1/consultas/{$proto}/aprovar", ['versao' => $versao], hCadeia($outra))->assertStatus(404);
    $this->getJson("/v1/consultas/{$proto}", hCadeia($outra))->assertStatus(404);
    Illuminate\Support\Facades\Auth::forgetGuards();
    $this->postJson("/v1/consultas/{$proto}/cancelar", [], hCadeia($t))->assertOk()->assertJsonPath('data.0.status_consulta', 'CANCELADO');
    expect(SaldoTransacao::where('type', 'consulta_lote')->count())->toBe(0);
});
