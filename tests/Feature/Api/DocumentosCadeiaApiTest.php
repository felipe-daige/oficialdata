<?php

use App\Jobs\QuitarCadeiaDominialJob;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial as O;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/* Cadeia dominial pela API de documentos (parceiro isento). Robô falso: protocolo e orçamento gravados à mão. */

/** @return array{0: Account, 1: string} */
function cadApiConta(bool $isenta = true): array
{
    $owner = User::factory()->create(['credits' => 0, 'cpf' => null, 'cnpj' => null]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $texto = app(TokenApiService::class)->emitir($conta->fresh(), $owner, 'Ficha', ['consultas:todas'])['texto'];
    config(['api.relatorios.contas' => [$conta->id], 'api.relatorios.isentas' => $isenta ? [$conta->id] : []]);

    return [$conta->fresh(), $texto];
}

function cadApiH(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function cadApiCorpo(array $mais = []): array
{
    return $mais + ['imovel' => ['matricula' => '1000', 'cartorio' => '1', 'municipio' => 'Taquaritinga', 'uf' => 'SP'],
        'solicitante' => ['documento' => '52998224725', 'nome' => 'ANA SOUZA'], 'referencia' => 'ficha-1'];
}

function cadApiOrcar(string $protocolo, float $emolumento = 153.96): CertidaoPedido
{
    $p = CertidaoPedido::where('consulta_lote_id', (int) $protocolo)->sole();
    app(O::class)->registrarProtocolo($p, 'P26110644881D');
    app(O::class)->registrarOrcamento($p, $emolumento, now());

    return $p->fresh();
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Storage::fake('local');
    config(['consultas.registradores.cadeia_dominial.habilitado' => true, 'api.relatorios.isentas_teto_dia' => 500]);
});

it('pede o orçamento sem cobrar; a mesma referência devolve o mesmo protocolo', function () {
    [, $t] = cadApiConta();
    $a = $this->postJson('/v1/documentos/cadeia', cadApiCorpo(), cadApiH($t))->assertStatus(202)
        ->assertJsonPath('data.0.status', 'aguardando_orcamento')->assertJsonPath('data.0.referencia', 'ficha-1')->assertJsonPath('header.billable', false)
        ->json('data.0.protocolo');
    $b = $this->postJson('/v1/documentos/cadeia', cadApiCorpo(), cadApiH($t))->assertStatus(202)->json('data.0.protocolo');

    expect($b)->toBe($a)->and(ConsultaLote::count())->toBe(1)->and(SaldoTransacao::count())->toBe(0);
});

it('orçado: o acompanhamento traz o orçamento pelo preço do Gratuito', function () {
    [, $t] = cadApiConta();
    $protocolo = $this->postJson('/v1/documentos/cadeia', cadApiCorpo(), cadApiH($t))->json('data.0.protocolo');
    $p = cadApiOrcar($protocolo);

    $this->getJson('/v1/documentos/'.$protocolo, cadApiH($t))->assertOk()->assertJsonPath('data.0.status', 'orcado')
        ->assertJsonPath('data.0.orcamento.taxa', 59.9)->assertJsonPath('data.0.orcamento.execucao', 0.48)
        ->assertJsonPath('data.0.orcamento.emolumento', 153.96)->assertJsonPath('data.0.orcamento.total', 214.34)
        ->assertJsonPath('data.0.orcamento.desconto_sobre', 59.9)->assertJsonPath('data.0.orcamento.piso', 29.9)
        ->assertJsonPath('data.0.orcamento.versao', $p->correlacao['orcamento']['versao'])
        ->assertJsonPath('data.0.orcamento.vence_em', $p->correlacao['orcamento']['vence_em']);
});

it('aprovar segue para a quitação sem débito; o teto do dia vale', function () {
    [, $t] = cadApiConta();
    $protocolo = $this->postJson('/v1/documentos/cadeia', cadApiCorpo(), cadApiH($t))->json('data.0.protocolo');
    $p = cadApiOrcar($protocolo);
    $corpo = ['versao' => $p->correlacao['orcamento']['versao'], 'emolumento_max' => 153.96];

    \Illuminate\Support\Facades\Notification::fake();
    $admin = User::factory()->create(['is_admin' => true]);
    config(['api.relatorios.isentas_teto_dia' => 100]);
    $this->postJson("/v1/documentos/{$protocolo}/aprovar", $corpo, cadApiH($t))->assertStatus(202)
        ->assertJsonPath('data.0.espera', 'cartorio');
    Queue::assertNotPushed(QuitarCadeiaDominialJob::class);
    $this->artisan('parceiro:retomar-teto')->assertSuccessful();
    Queue::assertNotPushed(QuitarCadeiaDominialJob::class);
    $this->travel(1)->day();
    $this->artisan('parceiro:retomar-teto')->assertSuccessful();
    \Illuminate\Support\Facades\Notification::assertSentTo($admin, App\Notifications\TetoParceiroAdmin::class,
        fn ($aviso) => $aviso->tipo === 'excecao');

    $this->postJson("/v1/documentos/{$protocolo}/aprovar", $corpo, cadApiH($t))->assertStatus(202)->assertJsonPath('data.0.status', 'processando');
    expect($p->fresh()->estado)->toBe(O::QUITANDO)->and(SaldoTransacao::count())->toBe(0);
    Queue::assertPushed(QuitarCadeiaDominialJob::class, 1);
    Queue::assertPushedOn('parceiro', QuitarCadeiaDominialJob::class);
});

it('aprovar com o cartório acima do pago recusa', function () {
    [, $t] = cadApiConta();
    $protocolo = $this->postJson('/v1/documentos/cadeia', cadApiCorpo(), cadApiH($t))->json('data.0.protocolo');
    $p = cadApiOrcar($protocolo, 170.00);

    $this->postJson("/v1/documentos/{$protocolo}/aprovar", ['versao' => $p->correlacao['orcamento']['versao'], 'emolumento_max' => 153.96], cadApiH($t))
        ->assertStatus(422);
    Queue::assertNotPushed(QuitarCadeiaDominialJob::class);
});

it('orçamento vencido ou cartório que cancelou: cancelado sem cobrança, e aprovar recusa', function () {
    [, $t] = cadApiConta();
    $protocolo = $this->postJson('/v1/documentos/cadeia', cadApiCorpo(), cadApiH($t))->json('data.0.protocolo');
    $p = cadApiOrcar($protocolo);
    $this->travel(3)->days();

    $this->getJson('/v1/documentos/'.$protocolo, cadApiH($t))->assertOk()->assertJsonPath('data.0.status', 'cancelado')->assertJsonPath('data.0.devolvido', 0.0);
    $this->postJson("/v1/documentos/{$protocolo}/aprovar", ['versao' => $p->correlacao['orcamento']['versao'], 'emolumento_max' => 153.96], cadApiH($t))
        ->assertStatus(422);

    $outro = $this->postJson('/v1/documentos/cadeia', cadApiCorpo(['referencia' => 'ficha-2']), cadApiH($t))->json('data.0.protocolo');
    app(O::class)->expirar(CertidaoPedido::where('consulta_lote_id', (int) $outro)->sole(), 'O cartório cancelou o pedido.');
    $this->getJson('/v1/documentos/'.$outro, cadApiH($t))->assertOk()->assertJsonPath('data.0.status', 'cancelado');
});

it('aprovado e não pago ao cartório: falhou com tudo de volta ao parceiro', function () {
    [$conta, $t] = cadApiConta();
    $protocolo = $this->postJson('/v1/documentos/cadeia', cadApiCorpo(), cadApiH($t))->json('data.0.protocolo');
    $p = cadApiOrcar($protocolo);
    $p = app(O::class)->aprovarParceiro($p, $conta, $p->correlacao['orcamento']['versao'], 153.96);
    app(O::class)->estornarSemAto($p, 'o robô recusou antes do clique');

    $this->getJson('/v1/documentos/'.$protocolo, cadApiH($t))->assertOk()->assertJsonPath('data.0.status', 'falhou')
        ->assertJsonPath('data.0.em_conferencia', false)->assertJsonPath('data.0.devolvido', 214.34);
});

it('conta não isenta recebe 403', function () {
    [, $t] = cadApiConta(isenta: false);
    $this->postJson('/v1/documentos/cadeia', cadApiCorpo(), cadApiH($t))->assertForbidden();
});
