<?php

use App\Jobs\AndarPesquisaQualificadaJob;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\PesquisaQualificada as Q;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/* Pesquisa qualificada pela API de documentos (parceiro isento). Robô falso: cotação e protocolo gravados à mão. */

/** @return array{0: Account, 1: string} */
function qualApiConta(bool $isenta = true): array
{
    $owner = User::factory()->create(['credits' => 0, 'cpf' => null, 'cnpj' => null]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $texto = app(TokenApiService::class)->emitir($conta->fresh(), $owner, 'Ficha', ['consultas:todas'])['texto'];
    config(['api.relatorios.contas' => [$conta->id], 'api.relatorios.isentas' => $isenta ? [$conta->id] : []]);

    return [$conta->fresh(), $texto];
}

function qualApiH(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function qualApiDados(array $mais = []): array
{
    return $mais + ['documento' => '52998224725', 'nome' => 'Ana Souza', 'uf' => 'SP', 'municipio' => 'São Paulo', 'cartorios' => [1, 2]];
}

function qualApiCotar(CertidaoPedido $p, array $ordinais = [1, 2], float $cada = 7.62): void
{
    app(Q::class)->registrarCotacao($p, ['estado' => 'SUCESSO', 'total' => round($cada * count($ordinais), 2), 'saldo' => 200.0,
        'cartorios' => array_map(fn ($n) => ['numero' => $n, 'nome' => sprintf('%02dº Cartório', $n), 'total' => $cada], $ordinais)]);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Storage::fake('local');
    config(['consultas.registradores.qualificada.habilitado' => true, 'consultas.registradores.qualificada.somente_admin' => false,
        'consultas.registradores.qualificada.limite_pedidos' => -1, 'api.relatorios.isentas_teto_dia' => 500]);
});

it('abre a cotação sem cobrar e responde cotando', function () {
    [, $t] = qualApiConta();
    $id = $this->postJson('/v1/orcamento/documento/pesquisa-qualificada', qualApiDados(), qualApiH($t))->assertStatus(202)
        ->assertJsonPath('data.0.status', 'cotando')->assertJsonPath('header.billable', false)->json('data.0.cotacao');

    expect(CertidaoPedido::findOrFail($id)->estado)->toBe(Q::COTANDO)->and(SaldoTransacao::count())->toBe(0)->and(ConsultaLote::count())->toBe(0);
});

it('recusa cartório fora do rol da cidade sem criar pedido', function () {
    [, $t] = qualApiConta();
    $this->postJson('/v1/orcamento/documento/pesquisa-qualificada', qualApiDados(['cartorios' => [999]]), qualApiH($t))->assertStatus(422)
        ->assertJsonPath('errors.0', 'Escolha os cartórios da lista desta cidade.');
    expect(CertidaoPedido::count())->toBe(0);
});

it('consulta a cotação: cotando, cotada com o preço do Gratuito e os cartórios, e vencida', function () {
    [, $t] = qualApiConta();
    $id = $this->postJson('/v1/orcamento/documento/pesquisa-qualificada', qualApiDados(), qualApiH($t))->json('data.0.cotacao');
    $this->getJson('/v1/orcamento/certidao/cotacoes/'.$id, qualApiH($t))->assertOk()->assertJsonPath('data.0.status', 'cotando');

    qualApiCotar(CertidaoPedido::findOrFail($id));
    $this->getJson('/v1/orcamento/certidao/cotacoes/'.$id, qualApiH($t))->assertOk()
        ->assertJsonPath('data.0.status', 'cotada')->assertJsonPath('data.0.taxa', 29.9)->assertJsonPath('data.0.execucao', 0.0)
        ->assertJsonPath('data.0.emolumento', 15.24)->assertJsonPath('data.0.nosso', 29.9)->assertJsonPath('data.0.total', 45.14)
        ->assertJsonPath('data.0.desconto_sobre', 29.9)->assertJsonPath('data.0.piso', 9.9)->assertJsonPath('data.0.liberado', true)
        ->assertJsonPath('data.0.prazo', 'em até 5 dias úteis')->assertJsonPath('data.0.cartorios.1', ['numero' => 2, 'nome' => '02º Cartório', 'total' => 7.62]);

    $this->travel(61)->minutes();
    $this->getJson('/v1/orcamento/certidao/cotacoes/'.$id, qualApiH($t))->assertOk()->assertJsonPath('data.0.status', 'vencida');
});

it('pede com a cotação mostrada: protocolo sem débito, a mesma referência devolve o mesmo, e acompanha', function () {
    [, $t] = qualApiConta();
    $id = $this->postJson('/v1/orcamento/documento/pesquisa-qualificada', qualApiDados(), qualApiH($t))->json('data.0.cotacao');
    qualApiCotar(CertidaoPedido::findOrFail($id));
    $corpo = qualApiDados(['referencia' => 'ficha-9', 'emolumento_max' => 15.24, 'cotacao' => $id]);

    $protocolo = $this->postJson('/v1/documentos/pesquisa-qualificada', $corpo, qualApiH($t))->assertStatus(202)
        ->assertJsonPath('data.0.status', 'processando')->assertJsonPath('data.0.referencia', 'ficha-9')->json('data.0.protocolo');
    $outra = $this->postJson('/v1/documentos/pesquisa-qualificada', $corpo, qualApiH($t))->assertStatus(202)->json('data.0.protocolo');

    expect($outra)->toBe($protocolo)->and(ConsultaLote::count())->toBe(1)->and(SaldoTransacao::count())->toBe(0)
        ->and(CertidaoPedido::findOrFail($id)->estado)->toBe(Q::ENVIANDO);
    $this->getJson('/v1/documentos/'.$protocolo, qualApiH($t))->assertOk()->assertJsonPath('data.0.status', 'processando')
        ->assertJsonPath('data.0.preco', 45.14)->assertJsonPath('data.0.prazo', 'Os cartórios respondem em até 5 dias úteis.');

    app(Q::class)->registrarProtocolo(CertidaoPedido::findOrFail($id), '123456');
    $this->getJson('/v1/documentos/'.$protocolo, qualApiH($t))->assertOk()->assertJsonPath('data.0.status', 'processando');
});

it('sem cotação pronta, o pedido cota com a referência e responde cotando, sem protocolo', function () {
    [, $t] = qualApiConta();
    $corpo = qualApiDados(['referencia' => 'ficha-3', 'emolumento_max' => 15.24]);

    $this->postJson('/v1/documentos/pesquisa-qualificada', $corpo, qualApiH($t))->assertStatus(202)
        ->assertJsonPath('data.0.status', 'cotando')->assertJsonPath('data.0.protocolo', null);
    $p = CertidaoPedido::sole();
    expect($p->correlacao['parceiro']['referencia'])->toBe('ficha-3');

    qualApiCotar($p);
    $this->postJson('/v1/documentos/pesquisa-qualificada', $corpo, qualApiH($t))->assertStatus(202)->assertJsonPath('data.0.status', 'processando');
    Queue::assertPushed(AndarPesquisaQualificadaJob::class, fn ($j) => true);
});

it('cartório acima do pago recusa e acima do teto espera no lote', function () {
    [, $t] = qualApiConta();
    $id = $this->postJson('/v1/orcamento/documento/pesquisa-qualificada', qualApiDados(), qualApiH($t))->json('data.0.cotacao');
    qualApiCotar(CertidaoPedido::findOrFail($id));

    $this->postJson('/v1/documentos/pesquisa-qualificada', qualApiDados(['referencia' => 'ficha-4', 'emolumento_max' => 10, 'cotacao' => $id]), qualApiH($t))
        ->assertStatus(422);
    config(['api.relatorios.isentas_teto_dia' => 10]);
    $this->postJson('/v1/documentos/pesquisa-qualificada', qualApiDados(['referencia' => 'ficha-4', 'emolumento_max' => 15.24, 'cotacao' => $id]), qualApiH($t))
        ->assertStatus(202)->assertJsonPath('data.0.espera', 'cartorio');
    expect(ConsultaLote::count())->toBe(1);
    $this->artisan('parceiro:liberar-teto 200')->assertSuccessful();
    expect(CertidaoPedido::findOrFail($id)->correlacao)->not->toHaveKey('espera_teto');
});

it('não enviada ao ONR: falhou com tudo de volta ao parceiro', function () {
    [$conta, $t] = qualApiConta();
    $id = $this->postJson('/v1/orcamento/documento/pesquisa-qualificada', qualApiDados(), qualApiH($t))->json('data.0.cotacao');
    qualApiCotar(CertidaoPedido::findOrFail($id));
    $protocolo = $this->postJson('/v1/documentos/pesquisa-qualificada', qualApiDados(['referencia' => 'ficha-5', 'emolumento_max' => 15.24, 'cotacao' => $id]), qualApiH($t))
        ->json('data.0.protocolo');
    app(Q::class)->estornarSemAto(CertidaoPedido::findOrFail($id), 'o robô recusou antes do clique');

    $this->getJson('/v1/documentos/'.$protocolo, qualApiH($t))->assertOk()->assertJsonPath('data.0.status', 'falhou')
        ->assertJsonPath('data.0.em_conferencia', false)->assertJsonPath('data.0.devolvido', 45.14);
});

it('conta não isenta recebe 403', function () {
    [, $t] = qualApiConta(isenta: false);
    $this->postJson('/v1/orcamento/documento/pesquisa-qualificada', qualApiDados(), qualApiH($t))->assertForbidden();
});
