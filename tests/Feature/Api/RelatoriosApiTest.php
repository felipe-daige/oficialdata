<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\Account;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/* API de relatórios (docs/plataforma/api/relatorios.md). Nenhuma chamada paga: cartório e catálogo falsos. */

/** @return array{0: Account, 1: User, 2: string} */
function contaRelatorios(bool $isenta = true, float $saldo = 0, array $escopos = ['consultas:todas'], bool $listada = true): array
{
    $owner = User::factory()->create(['credits' => 0]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'Ficha', ['consultas:todas'])['texto'];
    // A emissão sempre dá `consultas:todas`; token estreito só existe criado à mão.
    $conta->tokens()->latest('id')->first()->forceFill(['abilities' => $escopos])->save();
    if ($saldo > 0) {
        app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');
    }
    if ($listada) {
        config(['api.relatorios.contas' => [...config('api.relatorios.contas'), $conta->id]]);
    }
    if ($isenta) {
        config(['api.relatorios.isentas' => [$conta->id], 'api.relatorios.marca_ficha' => [$conta->id]]);
    }

    return [$conta, $owner, $texto];
}

function hRelatorios(string $t): array
{
    return ['Authorization' => 'Bearer '.$t, 'Accept' => 'application/json'];
}

function corpoImovel(array $s = []): array
{
    return array_replace(['modo' => 'compra', 'referencia' => 'ficha-1', 'imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'],
        'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1970-01-01']]], $s);
}

function corpoBens(array $s = []): array
{
    return array_replace(['referencia' => 'ficha-9', 'documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'finalidade' => 'Inventário do pai dela', 'ufs' => ['SP']], $s);
}

function cartorioFalso(float $emolumento = 44.10, ?string $bloqueio = null): void
{
    $fonte = Mockery::mock(RegistradoresMatriculaFonte::class);
    $fonte->shouldReceive('contextoPedido')->andReturn(['preco' => ['emolumento' => $emolumento]]);
    $fonte->shouldReceive('motivoVendaBloqueada')->andReturn($bloqueio);
    $registry = Mockery::mock(FonteRegistry::class)->makePartial();
    $registry->shouldReceive('get')->with('registradores_matricula')->andReturn($fonte);
    app()->instance(FonteRegistry::class, $registry);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    Bus::fake([GerarRelatorioJob::class]);
    config(['relatorios.imovel.liberado_para' => 'todos', 'relatorios.bens.liberado_para' => 'todos', 'relatorios.liberado_para' => 'todos',
        'rpa.onr.cobertura_por_uf.SP.valor' => 7.62, 'api.relatorios.contas' => [], 'api.relatorios.isentas' => [], 'api.relatorios.marca_ficha' => []]);
    $cat = Mockery::mock(CatalogoFontesAvulsas::class)->makePartial();
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['pesquisa_previa_bens', 'cnd_federal', 'cndt', 'protestos_resumo']);
    $cat->shouldReceive('aceitaTipo')->andReturn(true);
    $cat->shouldReceive('fonteDe')->andReturn(null);
    $cat->shouldReceive('precificar')->andReturnUsing(fn () => ['precos' => [], 'total' => 0.0, 'bruto' => 0.0, 'desconto_reais' => 0.0, 'kit' => null]);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
    $onr = Mockery::mock(App\Services\Rpa\SaldoOnr::class);
    $onr->shouldReceive('comporta')->andReturn(true)->byDefault();
    app()->instance(App\Services\Rpa\SaldoOnr::class, $onr);
    cartorioFalso();
});

it('só conta da lista entra, e só com token de todas as APIs', function () {
    [, , $fora] = contaRelatorios(isenta: false, listada: false);
    $this->postJson('/v1/orcamento/relatorio-imovel', corpoImovel(), hRelatorios($fora))->assertForbidden();

    app('auth')->forgetGuards();
    [, , $estreito] = contaRelatorios(isenta: false, escopos: ['consultas:cndt']);
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(), hRelatorios($estreito))->assertForbidden();
    expect(RelatorioPedido::count())->toBe(0);
});

it('orçamento diz preço, cartório e se vende, sem abrir nem cobrar', function () {
    [, $owner, $t] = contaRelatorios(isenta: false, saldo: 500);
    $this->postJson('/v1/orcamento/relatorio-imovel', corpoImovel(), hRelatorios($t))->assertOk()
        ->assertJsonPath('data.0.nosso', 129.0)->assertJsonPath('data.0.emolumento', 44.1)->assertJsonPath('data.0.total', 173.1)->assertJsonPath('data.0.liberado', true);
    $this->postJson('/v1/orcamento/relatorio-bens', corpoBens(), hRelatorios($t))->assertOk()
        ->assertJsonPath('data.0.emolumento', 7.62)->assertJsonPath('data.0.total', 86.52)->assertJsonPath('data.0.liberado', true);
    expect(RelatorioPedido::count())->toBe(0)->and(app(SaldoService::class)->getBalance($owner->fresh()))->toEqual(500.0);
});

it('o orçamento diz sobre quanto o desconto do plano do parceiro vale e o piso de custo', function () {
    [, , $t] = contaRelatorios();
    $r = $this->postJson('/v1/orcamento/relatorio-imovel', corpoImovel(), hRelatorios($t))->assertJsonPath('data.0.desconto_sobre', 129.0)->json('data.0');
    expect($r['piso'])->toBeGreaterThanOrEqual(0)->toBeLessThan(129);
    // Bens: a taxa por estado (29,90) não leva desconto, só a base.
    $b = $this->postJson('/v1/orcamento/relatorio-bens', corpoBens(), hRelatorios($t))->assertJsonPath('data.0.desconto_sobre', 49.0)->json('data.0');
    expect($b['piso'])->toBeLessThanOrEqual(49);
});

it('cartório que subiu depois do Pix do cliente é recusado, sem abrir', function () {
    [, , $t] = contaRelatorios();
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['emolumento_max' => 40]), hRelatorios($t))->assertStatus(422);
    expect(RelatorioPedido::count())->toBe(0);
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['emolumento_max' => 44.10]), hRelatorios($t))->assertStatus(202);
});

it('cartório sem venda: o orçamento diz o motivo e o pedido é recusado antes de abrir', function () {
    cartorioFalso(bloqueio: 'Caixa do cartório baixo.');
    [, , $t] = contaRelatorios();
    $this->postJson('/v1/orcamento/relatorio-imovel', corpoImovel(), hRelatorios($t))->assertOk()
        ->assertJsonPath('data.0.liberado', false)->assertJsonPath('data.0.motivo', 'Caixa do cartório baixo.');
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(), hRelatorios($t))->assertStatus(422);
    expect(RelatorioPedido::count())->toBe(0);
});

it('conta isenta abre sem saldo, com a marca da Ficha; a mesma referência não abre outro', function () {
    [, $owner, $t] = contaRelatorios();
    $a = $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['marca' => 'ficha']), hRelatorios($t))->assertStatus(202)
        ->assertJsonPath('header.price', 0.0)->assertJsonPath('header.billable', false)->assertJsonPath('data.0.status', 'fila')->json('data.0.protocolo');
    $b = $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['marca' => 'ficha']), hRelatorios($t))->assertStatus(202)->json('data.0.protocolo');
    $c = $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['marca' => 'ficha', 'referencia' => 'ficha-2']), hRelatorios($t))->assertStatus(202)->json('data.0.protocolo');

    expect($b)->toBe($a)->and($c)->not->toBe($a)->and(RelatorioPedido::count())->toBe(2);
    $p = RelatorioPedido::find((int) $a);
    expect($p->isento())->toBeTrue()->and(data_get($p->composicao, 'marca'))->toBe('ficha')->and(data_get($p->composicao, 'ficha_pedido'))->toBe(1)
        ->and(app(SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0);
    Bus::assertDispatchedTimes(GerarRelatorioJob::class, 2);

    $this->postJson('/v1/relatorios/relatorio-bens', corpoBens(['marca' => 'ficha']), hRelatorios($t))->assertStatus(202);
});

it('conta listada que não é isenta paga, e sem saldo recebe 402 sem abrir', function () {
    [, $owner, $t] = contaRelatorios(isenta: false, saldo: 200);
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(), hRelatorios($t))->assertStatus(202)
        ->assertJsonPath('header.billable', true)->assertJsonPath('header.price', 173.1);
    expect(app(SaldoService::class)->getBalance($owner->fresh()))->toEqual(26.9);

    // Repetir devolve o mesmo pedido e não cobra de novo.
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(), hRelatorios($t))->assertStatus(202)->assertJsonPath('header.price', 0.0);
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['referencia' => 'x-2']), hRelatorios($t))->assertStatus(402);
    expect(RelatorioPedido::count())->toBe(1);
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['referencia' => 'x-3', 'marca' => 'ficha']), hRelatorios($t))->assertStatus(422);
});

it('a conta isenta tem teto diário de cartório, no orçamento e no pedido', function () {
    config(['api.relatorios.isentas_teto_dia' => 60]);
    [, , $t] = contaRelatorios();
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(), hRelatorios($t))->assertStatus(202);

    $this->postJson('/v1/orcamento/relatorio-imovel', corpoImovel(['referencia' => 'ficha-2']), hRelatorios($t))->assertJsonPath('data.0.liberado', false);
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['referencia' => 'ficha-2']), hRelatorios($t))->assertStatus(422);
    expect(RelatorioPedido::count())->toBe(1);
});

it('acompanha, mostra o que voltou e entrega o PDF só para a própria conta', function () {
    [, , $t] = contaRelatorios();
    $id = (int) $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(), hRelatorios($t))->json('data.0.protocolo');
    $this->getJson("/v1/relatorios/{$id}/documento", hRelatorios($t))->assertNotFound();

    Storage::disk('local')->put('relatorios/1/x.pdf', '%PDF-1.4 relatório');
    $p = RelatorioPedido::find($id);
    $p->update(['status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => 'relatorios/1/x.pdf', 'composicao' => ['estornos_parciais' => ['cobertura' => 12.5], 'retencao' => ['expira_em' => '2027-01-02T03:04:05+00:00']] + (array) $p->composicao]);

    $r = $this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk()->assertJsonPath('data.0.status', 'pronto')->assertJsonPath('data.0.referencia', 'ficha-1')
        ->assertJsonPath('data.0.devolvido', 12.5)->assertJsonPath('data.0.documento_expira_em', '2027-01-02T03:04:05+00:00')->assertJsonPath('data.0.em_conferencia', false)->assertJsonPath('data.0.documento_url', "/v1/relatorios/{$id}/documento");
    expect($r->getContent())->not->toContain('relatorios/1/x.pdf')->not->toContain('relatorios\/1\/x.pdf');

    // O resultado vem só com o relatório pronto: cor, motivos e páginas, sem o resto dos achados.
    $p->fresh()->update(['semaforo' => 'amarelo', 'paginas' => 38, 'achados' => ['semaforo' => ['cor' => 'amarelo', 'gatilhos' => [['cor' => 'amarelo', 'texto' => 'Hipoteca em vigor (R.6).', 'extra' => 'x']]], 'leitura_id' => 7, 'iptu_negativa' => false]]);
    expect($this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->json('data.0.resultado'))
        ->toBe(['semaforo' => 'amarelo', 'gatilhos' => [['cor' => 'amarelo', 'texto' => 'Hipoteca em vigor (R.6).']], 'iptu_negativa' => false, 'paginas' => 38]);
    $this->get("/v1/relatorios/{$id}/documento", hRelatorios($t))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    app('auth')->forgetGuards();
    [, , $outra] = contaRelatorios(isenta: false);
    $this->getJson("/v1/relatorios/{$id}", hRelatorios($outra))->assertNotFound();
    $this->getJson("/v1/relatorios/{$id}/documento", hRelatorios($outra))->assertNotFound();
});

it('as opções trazem as cidades de IPTU e o preço por estado', function () {
    [, , $t] = contaRelatorios();
    $r = $this->getJson('/v1/relatorios/opcoes', hRelatorios($t))->assertOk();
    expect($r->json('data.0.cidades_iptu'))->toBeArray()->and($r->json('data.0.precos_por_uf'))->toHaveKey('SP');
});
