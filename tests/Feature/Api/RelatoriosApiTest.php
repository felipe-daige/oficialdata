<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\Account;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoTipoFonte;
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
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['pesquisa_previa_bens', 'cnd_federal', 'cndt', 'protestos']);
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
    Bus::assertDispatched(GerarRelatorioJob::class, fn ($job) => $job->pedidoId === $p->id && $job->queue === 'parceiro');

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

    $this->postJson('/v1/orcamento/relatorio-imovel', corpoImovel(['referencia' => 'ficha-2']), hRelatorios($t))->assertJsonPath('data.0.liberado', true);
    $id = $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['referencia' => 'ficha-2']), hRelatorios($t))->assertStatus(202)->json('data.0.protocolo');
    $this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertJsonPath('data.0.espera', 'cartorio');
    Bus::assertDispatchedTimes(GerarRelatorioJob::class, 1);
    $this->artisan('parceiro:liberar-teto 200')->assertSuccessful();
    Bus::assertDispatchedTimes(GerarRelatorioJob::class, 2);
    Bus::assertDispatched(GerarRelatorioJob::class, fn ($job) => $job->pedidoId === (int) $id && $job->queue === 'parceiro');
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

/* R4 "Posso alugar?" pela API: inquilino com fiador opcional (docs/plataforma/api/relatorios.md). */

function corpoInquilino(array $s = []): array
{
    return array_replace(['referencia' => 'ficha-loc-1', 'documento' => Tests\Support\FiadorTeste::INQUILINO, 'nome' => 'MARIA INQUILINA', 'uf' => 'MS',
        'aluguel' => 2500, 'aceite' => true, 'fiador' => Tests\Support\FiadorTeste::fiador()], $s);
}

function r4Api(string $portaoFiador = 'admin'): void
{
    config(['relatorios.inquilino.liberado_para' => 'todos', 'relatorios.inquilino.fiador.liberado_para' => $portaoFiador, 'advocacia.fontes_exigem_deposito' => []]);
    Tests\Support\FiadorTeste::catalogo();
    // O `beforeEach` troca o registro por um mock vazio; o R4 precisa do real para o custo das fontes.
    app()->forgetInstance(FonteRegistry::class);
    Tests\Support\FiadorTeste::matricula();
}

it('orça o inquilino com fiador: nosso, emolumento e total', function () {
    r4Api('todos');
    [, $owner, $t] = contaRelatorios(isenta: false, saldo: 500);

    $r = $this->postJson('/v1/orcamento/relatorio-inquilino', corpoInquilino(), hRelatorios($t))->assertOk()->json('data.0');
    $sem = $this->postJson('/v1/orcamento/relatorio-inquilino', corpoInquilino(['fiador' => null]), hRelatorios($t))->assertOk()->json('data.0');

    expect($r['nosso'])->toEqual(68.0)->and($r['emolumento'])->toEqual(22.95)->and($r['total'])->toEqual(90.95)
        ->and($r['desconto_sobre'])->toEqual(68.0)->and($r['piso'])->toBeGreaterThanOrEqual(0)->toBeLessThan(68)->and($r['liberado'])->toBeTrue()
        ->and($sem['nosso'])->toEqual(29.0)->and($sem['emolumento'])->toEqual(0.0)
        ->and(RelatorioPedido::count())->toBe(0)->and(app(SaldoService::class)->getBalance($owner->fresh()))->toEqual(500.0);
});

it('conta isenta abre o R4 com fiador sem débito e repete pela referência', function () {
    r4Api();
    [, $owner, $t] = contaRelatorios();

    $a = $this->postJson('/v1/relatorios/relatorio-inquilino', corpoInquilino(['marca' => 'ficha']), hRelatorios($t))->assertStatus(202)
        ->assertJsonPath('header.price', 0.0)->assertJsonPath('header.billable', false)->json('data.0.protocolo');
    $b = $this->postJson('/v1/relatorios/relatorio-inquilino', corpoInquilino(['marca' => 'ficha']), hRelatorios($t))->assertStatus(202)->json('data.0.protocolo');
    $p = RelatorioPedido::find((int) $a);

    expect($b)->toBe($a)->and(RelatorioPedido::count())->toBe(1)->and($p->tipo)->toBe('inquilino')->and($p->isento())->toBeTrue()
        ->and($p->ufs)->toBe(['MS'])->and((float) data_get($p->composicao, 'opcoes.aluguel'))->toEqual(2500.0)
        ->and(data_get($p->composicao, 'opcoes.fiador.nome'))->toBe('JOAO FIADOR DA SILVA')
        ->and((float) data_get($p->composicao, 'preco.emolumentos'))->toEqual(22.95)
        ->and(data_get($p->composicao, 'marca'))->toBe('ficha')
        ->and(app(SaldoService::class)->getBalance($owner->fresh()))->toEqual(0.0);
});

it('fiador com portão fechado responde 422', function () {
    r4Api();
    [, , $t] = contaRelatorios(isenta: false, saldo: 500);

    $this->postJson('/v1/orcamento/relatorio-inquilino', corpoInquilino(), hRelatorios($t))->assertStatus(422)
        ->assertJsonPath('errors.0', 'O relatório com fiador ainda não está à venda.');
    $this->postJson('/v1/relatorios/relatorio-inquilino', corpoInquilino(), hRelatorios($t))->assertStatus(422);
    $this->postJson('/v1/orcamento/relatorio-inquilino', corpoInquilino(['fiador' => null]), hRelatorios($t))->assertOk();
    expect(RelatorioPedido::count())->toBe(0);
});

it('resultado do inquilino traz parecer, fiador e garantia', function () {
    r4Api();
    [, , $t] = contaRelatorios();
    $id = (int) $this->postJson('/v1/relatorios/relatorio-inquilino', corpoInquilino(), hRelatorios($t))->json('data.0.protocolo');
    $p = RelatorioPedido::find($id);
    $p->update(['status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => 'relatorios/1/r4.pdf', 'semaforo' => 'verde', 'paginas' => 12, 'achados' => [
        'parecer' => ['cor' => 'verde', 'rotulo' => 'Aprovar', 'hex' => '#047857', 'gatilhos' => []],
        'aluguel' => 2500,
        'fiador' => ['cor' => 'amarelo', 'rotulo' => 'Fiador com ressalvas', 'gatilhos' => [['cor' => 'amarelo', 'texto' => 'Hipoteca em vigor (R.6): o imóvel já garante outra dívida.', 'extra' => 'x']]],
        'garantia' => 'Fiança com ressalvas: resolva os pontos do fiador ou peça seguro-fiança ou caução.',
    ]]);

    expect($this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk()->json('data.0.resultado'))->toBe([
        'semaforo' => 'verde', 'rotulo' => 'Aprovar', 'gatilhos' => [],
        'fiador' => ['cor' => 'amarelo', 'rotulo' => 'Fiador com ressalvas', 'gatilhos' => [['cor' => 'amarelo', 'texto' => 'Hipoteca em vigor (R.6): o imóvel já garante outra dívida.']]],
        'garantia' => 'Fiança com ressalvas: resolva os pontos do fiador ou peça seguro-fiança ou caução.',
        'paginas' => 12,
    ]);
});

it('resultado do inquilino traz fiador.pessoas e fiador.processos_onus quando o fiador os planejou', function () {
    r4Api();
    [, , $t] = contaRelatorios();
    $id = (int) $this->postJson('/v1/relatorios/relatorio-inquilino', corpoInquilino(), hRelatorios($t))->json('data.0.protocolo');
    $pessoas = [['documento' => '12345678909', 'nome' => 'PEDRO IRMAO', 'tipo_pessoa' => 'PF', 'papel' => 'co_dono', 'origem' => 'matricula', 'vinculo' => '50% do imóvel',
        'consultada' => true, 'motivo' => null, 'fontes' => [['chave' => 'protestos', 'rotulo' => 'Protestos', 'grupo' => 'protesto', 'situacao' => 'negativa', 'status_texto' => null]], 'processos' => []]];
    $processos = [['numero' => '00012345620198120001', 'tribunal' => '8.12', 'consultado' => true, 'motivo' => null, 'classe' => 'Execução', 'situacao' => 'arquivado',
        'valor' => null, 'partes' => [], 'ultima_movimentacao' => null, 'ato' => 'Av.5', 'tipo_onus' => 'penhora', 'credor' => 'BANCO X']];
    RelatorioPedido::find($id)->update(['status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => 'relatorios/1/r4.pdf', 'semaforo' => 'verde', 'paginas' => 12, 'achados' => [
        'parecer' => ['cor' => 'verde', 'rotulo' => 'Aprovar', 'gatilhos' => []], 'aluguel' => 2500,
        'fiador' => ['cor' => 'amarelo', 'rotulo' => 'Fiador com ressalvas', 'gatilhos' => [], 'pessoas' => $pessoas, 'processos_onus' => $processos],
        'garantia' => 'x',
        // Página Pessoas da Ficha (15/12/2026): o inquilino e o fiador, no formato do Posso comprar?.
        'pessoas' => [['documento' => '11144477735', 'nome' => 'MARIA INQUILINA', 'tipo_pessoa' => 'PF', 'papel' => 'inquilino', 'origem' => 'informado', 'vinculo' => null,
            'consultada' => true, 'motivo' => null, 'fontes' => [['chave' => 'pgfn_devedores', 'rotulo' => 'PGFN', 'grupo' => 'divida', 'situacao' => 'negativa', 'status_texto' => null]],
            'processos' => [], 'protestos' => []]],
    ]]);

    $resultado = $this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk()->json('data.0.resultado');
    expect($resultado['pessoas'][0])->toMatchArray(['papel' => 'inquilino', 'documento' => '11144477735'])
        ->and($resultado['pessoas'][0]['fontes'][0]['tema'])->toBe('dividas');
    $fiador = $resultado['fiador'];

    // Página Pessoas da Ficha (15/12/2026): cada fonte sai com o tema, também em relatório gravado antes.
    $pessoas[0]['fontes'][0]['tema'] = 'protestos';
    expect($fiador['pessoas'])->toEqual($pessoas)->and($fiador['processos_onus'])->toEqual($processos);
});

it('status do inquilino avisa a matrícula do fiador em conferência e, depois, a que chegou tarde', function () {
    r4Api();
    [, , $t] = contaRelatorios();
    $id = (int) $this->postJson('/v1/relatorios/relatorio-inquilino', corpoInquilino(), hRelatorios($t))->json('data.0.protocolo');
    $p = RelatorioPedido::find($id);
    $p->update(['status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => 'relatorios/1/r4.pdf',
        'composicao' => array_merge((array) $p->composicao, ['fiador' => ['estado' => 'conferencia']])]);

    expect($this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk()->json('data.0'))
        ->toMatchArray(['fiador_em_conferencia' => true, 'fiador_documento_tardio' => false]);

    $p->update(['composicao' => array_merge((array) $p->composicao, ['fiador' => ['estado' => 'conferencia',
        'reconciliacao' => 'documento_entregue', 'reconciliado_em' => now()->toIso8601String()]])]);
    expect($this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk()->json('data.0'))
        ->toMatchArray(['fiador_em_conferencia' => false, 'fiador_documento_tardio' => true]);
});

it('o status separa a parte do cartório do que voltou', function () {
    r4Api();
    [, , $t] = contaRelatorios();
    $id = (int) $this->postJson('/v1/relatorios/relatorio-inquilino', corpoInquilino(), hRelatorios($t))->json('data.0.protocolo');
    $p = RelatorioPedido::find($id);
    $emol = (float) data_get($p->composicao, 'opcoes.fiador.emolumento');
    expect($emol)->toBeGreaterThan(0);

    // Matrícula do fiador não entregue: volta o emolumento dela e a leitura; só o emolumento é cartório.
    $p->update(['composicao' => array_merge((array) $p->composicao, ['estornos_ufs' => ['fiador_matricula' => round($emol + 25, 2)]])]);
    expect($this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk()->json('data.0'))
        ->toMatchArray(['devolvido' => round($emol + 25, 2), 'devolvido_cartorio' => $emol]);

    // Só a leitura: nada de cartório.
    $p->update(['composicao' => array_merge((array) $p->composicao, ['estornos_ufs' => ['fiador_leitura' => 25]])]);
    expect($this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->json('data.0.devolvido_cartorio'))->toEqual(0);

    // R2: o reembolso do cartório comprovado é cartório; a leitura e a cobertura não.
    $r2 = (int) $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['referencia' => 'ficha-9']), hRelatorios($t))->json('data.0.protocolo');
    $q = RelatorioPedido::find($r2);
    $q->update(['composicao' => array_merge((array) $q->composicao, ['estornos_ufs' => ['cartorio_reembolso_ab12' => 7.62, 'leitura' => 25], 'estornos_parciais' => ['cobertura' => 3]])]);
    expect($this->getJson("/v1/relatorios/{$r2}", hRelatorios($t))->json('data.0'))->toMatchArray(['devolvido' => 35.62, 'devolvido_cartorio' => 7.62]);

    // Estorno total: volta o emolumento inteiro do pedido.
    $q->update(['estornado_em' => now()]);
    expect($this->getJson("/v1/relatorios/{$r2}", hRelatorios($t))->json('data.0.devolvido_cartorio'))
        ->toEqual(round((float) data_get($q->composicao, 'preco.emolumento'), 2));
});

it('conta fora da lista recebe 403 no inquilino', function () {
    r4Api('todos');
    [, , $t] = contaRelatorios(isenta: false, saldo: 500, listada: false);

    $this->postJson('/v1/orcamento/relatorio-inquilino', corpoInquilino(), hRelatorios($t))->assertForbidden();
    $this->postJson('/v1/relatorios/relatorio-inquilino', corpoInquilino(), hRelatorios($t))->assertForbidden();
    expect(RelatorioPedido::count())->toBe(0);
});

it('inquilino sem aceite, sem aluguel ou com fiador incompleto responde 422 sem abrir', function () {
    r4Api();
    [, , $t] = contaRelatorios();

    $this->postJson('/v1/relatorios/relatorio-inquilino', corpoInquilino(['aceite' => false]), hRelatorios($t))->assertStatus(422);
    $this->postJson('/v1/relatorios/relatorio-inquilino', corpoInquilino(['aluguel' => null]), hRelatorios($t))->assertStatus(422);
    $this->postJson('/v1/relatorios/relatorio-inquilino', corpoInquilino(['fiador' => ['documento' => Tests\Support\FiadorTeste::FIADOR, 'nome' => 'JOAO']]), hRelatorios($t))->assertStatus(422);
    $this->postJson('/v1/relatorios/relatorio-inquilino', corpoInquilino(['documento' => '12345678900']), hRelatorios($t))->assertStatus(422);
    expect(RelatorioPedido::count())->toBe(0);
});

/* Kit da escritura pela API (modo=escritura do relatório do imóvel). Cartório e catálogo falsos. */

/** Núcleo do kit disponível em SP e a certidão de inteiro teor cotada em `$inteiro`. */
function kitApi(float $inteiro = 76.98, ?string $bloqueio = null, array $adicionais = []): void
{
    // SP aceso de laboratório: em produção a cível do TJSP exige gênero e RG, que o kit não pede.
    config(['advocacia.requisitos_pf.certidao_tjsp_civel' => ['nome'], 'advocacia.requisitos_pf_alternativos.certidao_tjsp_civel' => []]);
    $cat = Mockery::mock(CatalogoFontesAvulsas::class)->makePartial();
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['registradores_certidao', 'certidao_tjsp_civel', 'certidao_trf', 'cndt', 'protestos', ...$adicionais]);
    $cat->shouldReceive('aceitaTipo')->andReturn(true);
    $cat->shouldReceive('fonteDe')->andReturn(null);
    $cat->shouldReceive('precificar')->andReturnUsing(fn () => ['precos' => [], 'total' => 0.0, 'bruto' => 0.0, 'desconto_reais' => 0.0, 'kit' => null]);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
    $certidao = Mockery::mock(RegistradoresCertidaoFonte::class);
    $certidao->shouldReceive('contextoPedido')->andReturn(['preco' => ['emolumento' => $inteiro]]);
    $certidao->shouldReceive('motivoVendaBloqueada')->andReturn($bloqueio);
    $onus = Mockery::mock(RegistradoresCertidaoTipoFonte::class);
    $onus->shouldReceive('contextoPedido')->andReturn([]);
    $registry = Mockery::mock(FonteRegistry::class)->makePartial();
    $registry->shouldReceive('get')->with('registradores_certidao')->andReturn($certidao);
    $registry->shouldReceive('get')->with('registradores_certidao_onus')->andReturn($onus);
    app()->instance(FonteRegistry::class, $registry);
}

function corpoKit(array $s = []): array
{
    return corpoImovel(array_replace(['modo' => 'escritura', 'referencia' => 'ficha-kit-1',
        'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'São Paulo', 'uf' => 'SP']], $s));
}

it('orçamento do kit responde 99 mais cartório', function () {
    kitApi();
    [, , $t] = contaRelatorios();

    $this->postJson('/v1/orcamento/relatorio-imovel', corpoKit(), hRelatorios($t))->assertOk()
        ->assertJsonPath('data.0.nosso', 99.0)->assertJsonPath('data.0.emolumento', 76.98)
        ->assertJsonPath('data.0.total', 175.98)->assertJsonPath('data.0.liberado', true);
    // O vendedor pode dizer onde mora: a API aceita a UF do domicílio dele.
    $this->postJson('/v1/orcamento/relatorio-imovel', corpoKit(['vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'uf' => 'RJ']]]), hRelatorios($t))
        ->assertOk();
    $this->postJson('/v1/orcamento/relatorio-imovel', corpoKit(['vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'uf' => 'XX']]]), hRelatorios($t))
        ->assertStatus(422);
});

it('kit em estado apagado responde 422 com a frase', function () {
    kitApi();
    [, , $t] = contaRelatorios();

    $this->postJson('/v1/orcamento/relatorio-imovel', corpoKit(['imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']]), hRelatorios($t))
        ->assertStatus(422)->assertJsonPath('errors.0', 'Ainda não emitimos o kit da escritura neste estado.');
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoKit(['imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']]), hRelatorios($t))
        ->assertStatus(422);
    expect(RelatorioPedido::count())->toBe(0);
});

it('bloqueio do kit vem da certidão de inteiro teor, não da matrícula', function () {
    kitApi(bloqueio: 'Este cartório já tem um pedido em andamento.');
    [, , $t] = contaRelatorios();

    $this->postJson('/v1/orcamento/relatorio-imovel', corpoKit(), hRelatorios($t))->assertOk()
        ->assertJsonPath('data.0.liberado', false)->assertJsonPath('data.0.motivo', 'Este cartório já tem um pedido em andamento.');
});

it('opções trazem o mapa do kit', function () {
    kitApi();
    [, , $t] = contaRelatorios();
    $r = $this->getJson('/v1/relatorios/opcoes', hRelatorios($t))->assertOk();

    expect($r->json('data.0.escritura_ufs.SP.acesa'))->toBeTrue()
        ->and($r->json('data.0.escritura_ufs.MS.acesa'))->toBeFalse()
        ->and($r->json('data.0.escritura_ufs.SP.vem'))->toContain('Certidão de inteiro teor da matrícula');
});

it('Kit no PA valida a UF de nascimento e recusa nacionalidade estrangeira antes do pedido', function () {
    kitApi(adicionais: ['certidao_tjpa_civel']);
    [, , $t] = contaRelatorios();
    $corpo = corpoKit(['imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Belém', 'uf' => 'PA']]);
    $corpo['vendedores'][0] += ['nome_mae' => 'ANA LIMA', 'estado_civil' => 'Casado', 'nacionalidade' => 'Brasileira'];
    $rota = '/v1/relatorios/relatorio-imovel';

    $this->postJson($rota, $corpo, hRelatorios($t))->assertStatus(422)
        ->assertJsonPath('errors.0', 'Para o kit em PA, informe também de cada vendedor pessoa física: UF de nascimento.');
    $corpo['vendedores'][0]['uf_nascimento'] = 'XX';
    $this->postJson($rota, $corpo, hRelatorios($t))->assertStatus(422);
    $corpo['vendedores'][0]['uf_nascimento'] = 'mg';
    $corpo['vendedores'][0]['nacionalidade'] = 'Argentino';
    $this->postJson($rota, $corpo, hRelatorios($t))->assertStatus(422)
        ->assertJsonPath('errors.0', 'Para o kit em PA, informe também de cada vendedor pessoa física: nacionalidade brasileira (única aceita pelo TJPA).');
    expect(RelatorioPedido::count())->toBe(0);

    $corpo['vendedores'][0]['nacionalidade'] = 'Brasileira';
    $id = $this->postJson($rota, $corpo, hRelatorios($t))->assertStatus(202)->json('data.0.protocolo');
    expect(data_get(RelatorioPedido::findOrFail($id)->composicao, 'opcoes.vendedores.0'))->toMatchArray([
        'uf_nascimento' => 'MG', 'nacionalidade' => 'Brasileira',
    ]);
});

it('o log de requisições não guarda RG, filiação nem UF de nascimento', function () {
    $m = new App\Http\Middleware\LogHttpRequests;
    $limpo = (new ReflectionMethod($m, 'sanitizeData'))->invoke($m, ['vendedores' => [['rg' => '1234567', 'nome_mae' => 'ANA', 'genero' => 'F', 'uf_nascimento' => 'SP']], 'cargo' => 'corretor']);

    expect($limpo)->toBe(['vendedores' => [['rg' => '[REDACTED]', 'nome_mae' => '[REDACTED]', 'genero' => '[REDACTED]', 'uf_nascimento' => '[REDACTED]']], 'cargo' => 'corretor']);
});

it('kit em estado que pede mais dados recusa sem eles e abre com eles', function () {
    kitApi();
    config()->set('advocacia.requisitos_pf.certidao_tjsp_civel', ['nome', 'genero']);
    config()->set('advocacia.requisitos_pf_alternativos.certidao_tjsp_civel', [['rg'], ['cin_expedicao']]);
    [, , $t] = contaRelatorios();
    $corpo = corpoKit();

    $this->postJson('/v1/relatorios/relatorio-imovel', $corpo, hRelatorios($t))
        ->assertStatus(422)->assertJsonPath('errors.0', 'Para o kit em SP, informe também de cada vendedor pessoa física: gênero, RG ou data de expedição da CIN.');
    expect(RelatorioPedido::count())->toBe(0)
        ->and($this->getJson('/v1/relatorios/opcoes', hRelatorios($t))->json('data.0.escritura_ufs.SP'))->toMatchArray([
            'acesa' => false, 'acesa_com_dados' => true, 'pede' => ['obrigatorios' => ['genero'], 'alternativos' => [['rg'], ['cin_expedicao']]]]);

    foreach ($corpo['vendedores'] as $i => $v) {
        $corpo['vendedores'][$i] += ['genero' => 'F', 'rg' => '12.345.678-9'];
    }
    $id = (int) $this->postJson('/v1/relatorios/relatorio-imovel', $corpo, hRelatorios($t))->assertStatus(202)->json('data.0.protocolo');
    expect(data_get(RelatorioPedido::find($id)->composicao, 'opcoes.vendedores.0'))->toMatchArray(['genero' => 'F', 'rg' => '123456789']);

    $corpo['vendedores'][0]['genero'] = 'X';
    $this->postJson('/v1/orcamento/relatorio-imovel', $corpo, hRelatorios($t))->assertStatus(422);
});

it('kit pronto traz a lista de documentos sem caminho de arquivo', function () {
    kitApi();
    [, , $t] = contaRelatorios();
    $id = (int) $this->postJson('/v1/relatorios/relatorio-imovel', corpoKit(), hRelatorios($t))->assertStatus(202)->json('data.0.protocolo');
    $p = RelatorioPedido::find($id);
    expect(data_get($p->composicao, 'opcoes.modo'))->toBe('escritura');
    $p->update(['status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => 'arquivos/1/kit-escritura-1.pdf', 'semaforo' => null, 'paginas' => 9, 'achados' => [
        'documentos' => [
            ['chave' => 'registradores_certidao', 'documento' => 'Certidão de inteiro teor da matrícula', 'orgao' => '4º Registro de Imóveis de São Paulo/SP',
                'pessoa' => null, 'emissao' => '07/12/2026', 'resultado' => 'Com fé pública', 'emitida' => true, 'orientacao' => null, 'path' => 'comprovantes/1/x.pdf'],
            ['chave' => 'protestos', 'documento' => 'Consulta nacional de protestos', 'orgao' => 'CENPROT', 'pessoa' => 'MARIA DA SILVA',
                'emissao' => '07/12/2026', 'resultado' => 'Nada consta', 'emitida' => true, 'orientacao' => null],
        ],
        'conferencia' => null,
    ]]);

    $resultado = $this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk()->json('data.0.resultado');
    expect($resultado['documentos'])->toHaveCount(2)
        ->and($resultado['documentos'][0]['documento'])->toBe('Certidão de inteiro teor da matrícula')
        ->and($resultado['documentos'][0])->not->toHaveKey('path')
        ->and($resultado)->not->toHaveKey('semaforo')
        ->and($resultado['paginas'])->toBe(9);
});

it('GET /v1/relatorios/{protocolo} do Posso comprar? e do kit traz resultado.pessoas e resultado.processos_onus; do vigia, não', function () {
    [, , $t] = contaRelatorios();
    $id = (int) $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(), hRelatorios($t))->assertStatus(202)->json('data.0.protocolo');
    $p = RelatorioPedido::find($id);
    $pessoas = [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'tipo_pessoa' => 'PF', 'papel' => 'vendedor', 'origem' => 'informado', 'vinculo' => null,
        'consultada' => true, 'motivo' => null, 'fontes' => [['chave' => 'cndt', 'rotulo' => 'CNDT', 'grupo' => 'trabalhista', 'situacao' => 'negativa', 'status_texto' => 'Nada consta']],
        'processos' => []],
        ['documento' => '52998224725', 'nome' => 'PEDRO LIMA', 'tipo_pessoa' => 'PF', 'papel' => 'co_dono', 'origem' => 'matricula', 'vinculo' => '50% do imóvel',
            'consultada' => true, 'motivo' => null, 'fontes' => [], 'processos' => []]];
    $processos = [['numero' => '00012345620198120001', 'tribunal' => '8.12', 'consultado' => true, 'motivo' => null, 'classe' => 'Execução', 'situacao' => 'arquivado',
        'valor' => 1000.0, 'partes' => ['BANCO X'], 'ultima_movimentacao' => ['data' => '2026-11-02', 'texto' => 'Arquivado'], 'ato' => 'Av.5', 'tipo_onus' => 'penhora', 'credor' => 'BANCO X']];
    $p->update(['status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => 'arquivos/1/relatorio-imovel-1.pdf', 'semaforo' => 'vermelho', 'paginas' => 7,
        'achados' => ['semaforo' => ['cor' => 'vermelho', 'gatilhos' => []], 'pessoas' => $pessoas, 'processos_onus' => $processos]]);

    $resultado = $this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk()->json('data.0.resultado');
    // Página Pessoas da Ficha (15/12/2026): cada fonte sai com o tema, também em relatório gravado antes.
    $pessoas[0]['fontes'][0]['tema'] = 'certidoes';
    expect($resultado['pessoas'])->toEqual($pessoas)->and($resultado['processos_onus'])->toEqual($processos);

    $p->update(['composicao' => array_replace_recursive((array) $p->composicao, ['opcoes' => ['modo' => 'escritura']])]);
    $kit = $this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk()->json('data.0.resultado');
    expect($kit['pessoas'])->toEqual($pessoas)->and($kit['processos_onus'])->toEqual($processos);

    $p->update(['composicao' => array_replace_recursive((array) $p->composicao, ['opcoes' => ['modo' => 'anunciar']])]);
    $anunciar = $this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk()->json('data.0.resultado');
    expect($anunciar['pessoas'])->toEqual($pessoas)->and($anunciar['processos_onus'])->toEqual($processos);

    $p->update(['composicao' => array_replace_recursive((array) $p->composicao, ['opcoes' => ['modo' => 'vigia']])]);
    $vigia = $this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk()->json('data.0.resultado');
    expect($vigia)->not->toHaveKey('pessoas')->not->toHaveKey('processos_onus');
});

/* Vigia até a escritura pela API (modo=vigia do relatório do imóvel). Cartório e catálogo falsos. */

function vigiaApi(): void
{
    $cat = Mockery::mock(CatalogoFontesAvulsas::class)->makePartial();
    $cat->shouldReceive('chavesDisponiveis')->andReturn(['registradores_matricula', 'tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau',
        'trf6_eproc_processos', 'trf6_eproc_segundo_grau', 'protestos']);
    $cat->shouldReceive('aceitaTipo')->andReturn(true);
    $cat->shouldReceive('fonteDe')->andReturn(null);
    $cat->shouldReceive('precificar')->andReturnUsing(fn () => ['precos' => [], 'total' => 0.0, 'bruto' => 0.0, 'desconto_reais' => 0.0, 'kit' => null]);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
    // O registro do `beforeEach` é um mock vazio: o vigia precisa do real (custo das fontes de processos).
    app()->forgetInstance(FonteRegistry::class);
    $original = app(FonteRegistry::class);
    $matricula = Mockery::mock(RegistradoresMatriculaFonte::class);
    $matricula->shouldReceive('contextoPedido')->andReturn(['preco' => ['emolumento' => 44.10]]);
    $matricula->shouldReceive('motivoVendaBloqueada')->andReturn(null);
    $registry = Mockery::mock(FonteRegistry::class);
    $registry->shouldReceive('get')->andReturnUsing(fn ($c) => $c === 'registradores_matricula' ? $matricula : $original->get($c));
    app()->instance(FonteRegistry::class, $registry);
}

function corpoVigia(array $s = []): array
{
    return corpoImovel(array_replace(['modo' => 'vigia', 'referencia' => 'ficha-vigia-1', 'escritura_em' => '2026-12-28', 'aviso' => ['telefone' => '67999844366'],
        'imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Belo Horizonte', 'uf' => 'MG']], $s));
}

it('orçamento do vigia responde 49 mais as duas matrículas', function () {
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-12-08 13:00'));
    vigiaApi();
    [, , $t] = contaRelatorios();

    $this->postJson('/v1/orcamento/relatorio-imovel', corpoVigia(), hRelatorios($t))->assertOk()
        ->assertJsonPath('data.0.nosso', 49.0)->assertJsonPath('data.0.emolumento', 88.2)
        ->assertJsonPath('data.0.total', 137.2)->assertJsonPath('data.0.liberado', true);
});

it('pedido do vigia sem data da escritura responde 422 sem abrir', function () {
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-12-08 13:00'));
    vigiaApi();
    [, , $t] = contaRelatorios();

    $corpo = corpoVigia();
    unset($corpo['escritura_em']);
    $this->postJson('/v1/relatorios/relatorio-imovel', $corpo, hRelatorios($t))->assertStatus(422);
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoVigia(['escritura_em' => '28/12/2026']), hRelatorios($t))->assertStatus(422);
    expect(RelatorioPedido::count())->toBe(0);
});

it('acompanhar o vigia devolve vigiando, a agenda e os avisos, sem CPF', function () {
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-12-08 13:00'));
    vigiaApi();
    [, , $t] = contaRelatorios();
    $id = (int) $this->postJson('/v1/relatorios/relatorio-imovel', corpoVigia(), hRelatorios($t))->assertStatus(202)->json('data.0.protocolo');
    $p = RelatorioPedido::find($id);
    expect(data_get($p->composicao, 'opcoes'))->toMatchArray(['modo' => 'vigia', 'escritura_em' => '2026-12-28', 'aviso' => ['telefone' => '67999844366']]);

    $comp = (array) $p->composicao;
    $comp['vigia'] = ['escritura_em' => '2026-12-28', 'vespera_em' => '2026-12-24T10:00:00+00:00', 'proxima_rodada' => '2026-12-15T13:00:00+00:00',
        'base' => ['vendedores' => [['nome' => 'MARIA DA SILVA', 'processos' => ['1' => ['numero' => '1']], 'protestos' => []]]],
        'vistos' => ['vendedores' => [['nome' => 'MARIA DA SILVA', 'processos' => [], 'protestos' => []]]],
        'rodadas' => [['n' => 0, 'data' => '2026-12-08T13:05:00+00:00', 'situacao' => 'base', 'nao_conferidas' => ['protestos']]],
        'alertas' => [['id' => 'a1', 'tipo' => 'processo', 'vendedor' => 'MARIA DA SILVA', 'texto' => 'MARIA DA SILVA: processo que não aparecia na primeira consulta.', 'data' => '2026-12-15T13:05:00+00:00']]];
    $p->update(['status' => RelatorioPedido::STATUS_VIGIANDO, 'etapa' => RelatorioPedido::ETAPA_VIGIA, 'composicao' => $comp]);

    $r = $this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk();
    expect($r->json('data.0.status'))->toBe('vigiando')
        ->and($r->json('data.0.vigia'))->toMatchArray(['escritura_em' => '2026-12-28', 'vespera_em' => '2026-12-24T10:00:00+00:00',
            'proxima_rodada' => '2026-12-15T13:00:00+00:00', 'matricula_vespera' => true])
        ->and($r->json('data.0.vigia.rodadas.0'))->toBe(['data' => '2026-12-08T13:05:00+00:00', 'situacao' => 'base', 'nao_conferidas' => ['protestos']])
        ->and($r->json('data.0.vigia.alertas.0'))->toBe(['id' => 'a1', 'tipo' => 'processo', 'vendedor' => 'MARIA DA SILVA',
            'texto' => 'MARIA DA SILVA: processo que não aparecia na primeira consulta.', 'data' => '2026-12-15T13:05:00+00:00'])
        ->and($r->json('data.0.vigia'))->not->toHaveKeys(['base', 'vistos'])
        ->and($r->getContent())->not->toContain('11144477735');
});

it('opções trazem o mapa do vigia', function () {
    vigiaApi();
    [, , $t] = contaRelatorios();
    $r = $this->getJson('/v1/relatorios/opcoes', hRelatorios($t))->assertOk();

    expect($r->json('data.0.vigia_ufs.MG.acesa'))->toBeTrue()->and($r->json('data.0.vigia_ufs.SP.acesa'))->toBeFalse();
});

/** Uma logo PNG de teste, em base64: retângulo de `$l` por `$a`. */
function logoBase64(int $l = 300, int $a = 100): string
{
    $im = imagecreatetruecolor($l, $a);
    imagefill($im, 0, 0, imagecolorallocate($im, 30, 64, 175));
    ob_start();
    imagepng($im);

    return base64_encode((string) ob_get_clean());
}

it('marca da imobiliária: o PDF do pedido guarda nome, contato e a logo, refeita em PNG e no tamanho do cabeçalho', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    [, , $t] = contaRelatorios();
    $corpo = corpoImovel(['marca' => 'ficha', 'marca_cliente' => ['nome' => 'Imobiliária Exemplo', 'contato' => 'CRECI 1234-J · (67) 99999-0000', 'logo' => logoBase64(1800, 300)]]);
    $this->postJson('/v1/relatorios/relatorio-imovel', $corpo, hRelatorios($t))->assertStatus(202);

    $m = data_get(RelatorioPedido::latest('id')->first()->composicao, 'marca_cliente');
    expect($m)->toMatchArray(['nome' => 'Imobiliária Exemplo', 'contato' => 'CRECI 1234-J · (67) 99999-0000'])
        ->and(Illuminate\Support\Facades\Storage::disk('local')->exists($m['logo']))->toBeTrue();
    [$largura, $altura, $tipo] = getimagesizefromstring(Illuminate\Support\Facades\Storage::disk('local')->get($m['logo']));
    expect($tipo)->toBe(IMAGETYPE_PNG)->and($largura)->toBeLessThanOrEqual(600)->and($altura)->toBeLessThanOrEqual(200)->and($largura / $altura)->toEqualWithDelta(6, 0.05);
});

it('marca da imobiliária: só junto da marca da Ficha, e só com imagem de verdade', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    [, , $t] = contaRelatorios();

    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['marca_cliente' => ['nome' => 'Imobiliária Exemplo']]), hRelatorios($t))->assertStatus(422);
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['marca' => 'ficha', 'marca_cliente' => ['nome' => 'Imobiliária Exemplo', 'logo' => base64_encode('<svg onload="x()"></svg>')]]), hRelatorios($t))
        ->assertStatus(422);
    // Sem logo, vale o nome.
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['marca' => 'ficha', 'referencia' => 'ficha-7', 'marca_cliente' => ['nome' => 'Imobiliária Exemplo']]), hRelatorios($t))->assertStatus(202);
    expect(data_get(RelatorioPedido::latest('id')->first()->composicao, 'marca_cliente'))->toEqual(['nome' => 'Imobiliária Exemplo', 'contato' => null, 'logo' => null]);
});

/* O relatório de novo, com a marca da imobiliária (16/12/2026): botão "Gerar com a minha marca" da Ficha. */

function relatorioProntoFicha(User $owner, array $composicao = ['marca' => 'ficha', 'ficha_pedido' => 4321]): RelatorioPedido
{
    $p = RelatorioPedido::create(['user_id' => $owner->id, 'tipo' => 'bens', 'documento' => '52998224725', 'tipo_pessoa' => 'PF', 'finalidade' => 'x', 'ufs' => ['SP'],
        'status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => "arquivos/{$owner->id}/relatorio-bens-1.pdf", 'concluido_em' => now(),
        'composicao' => $composicao + ['referencia_parceiro' => 'ficha-4321']]);
    Storage::disk('local')->put($p->arquivo_path, '%PDF-1.4 entregue');

    return $p;
}

it('remonta o relatório pronto com a marca da imobiliária, sem consulta, sem cobrança e sem mexer no pedido', function () {
    [$conta, $owner, $t] = contaRelatorios();
    config(['api.relatorios.marca_ficha' => [$conta->id]]);
    $p = relatorioProntoFicha($owner);
    // O texto da leitura é o do relatório entregue: com a chave do modelo ligada, nada é pedido a ele de novo.
    config(['services.gemini.key' => 'x', 'services.gemini.base_url' => 'https://gemini.teste']);
    $p->update(['leitura_ia' => 'Leitura que o cliente já recebeu.']);
    $antes = $p->fresh()->only(['arquivo_path', 'status', 'composicao', 'updated_at']);
    $corpo = ['marca_cliente' => ['nome' => 'Casa Alta Imóveis', 'contato' => 'CRECI 1-J']];

    $pdf = $this->post('/v1/relatorios/'.$p->id.'/marca', $corpo, hRelatorios($t))->assertOk()->streamedContent();
    $arquivo = tempnam(sys_get_temp_dir(), 'rel');
    file_put_contents($arquivo, $pdf);
    $texto = (string) shell_exec('pdftotext '.escapeshellarg($arquivo).' - 2>/dev/null');
    unlink($arquivo);
    expect($texto)->toContain('Casa Alta Imóveis')->toContain('Pedido #4321')
        ->and($p->fresh()->only(['arquivo_path', 'status', 'composicao', 'updated_at']))->toEqual($antes)
        ->and(Storage::disk('local')->get($p->arquivo_path))->toBe('%PDF-1.4 entregue')
        ->and((float) $owner->fresh()->credits)->toBe(0.0);
    Http::assertNothingSent();
});

it('relatório com marca: só para a conta da Ficha e só relatório da Ficha pronto', function () {
    [$conta, $owner, $t] = contaRelatorios();
    $corpo = ['marca_cliente' => ['nome' => 'Casa Alta Imóveis']];
    $p = relatorioProntoFicha($owner);

    config(['api.relatorios.marca_ficha' => []]);
    $this->postJson('/v1/relatorios/'.$p->id.'/marca', $corpo, hRelatorios($t))->assertStatus(422);
    config(['api.relatorios.marca_ficha' => [$conta->id]]);
    $this->postJson('/v1/relatorios/'.relatorioProntoFicha($owner, [])->id.'/marca', $corpo, hRelatorios($t))->assertStatus(409);
    $p->update(['status' => RelatorioPedido::STATUS_PROCESSANDO]);
    $this->postJson('/v1/relatorios/'.$p->id.'/marca', $corpo, hRelatorios($t))->assertStatus(409);
    $this->postJson('/v1/relatorios/999999/marca', $corpo, hRelatorios($t))->assertNotFound();
});

it('Meu imóvel está regular? pela API: R$ 59 mais o cartório com o CIB; sem CIB nem inscrição, recusa sem abrir', function () {
    [, , $t] = contaRelatorios(isenta: false, saldo: 500);

    $this->postJson('/v1/orcamento/relatorio-imovel', corpoImovel(['modo' => 'regular', 'cib' => 'VQ9GCFQ-1']), hRelatorios($t))->assertOk()
        ->assertJsonPath('data.0.nosso', 59.0)->assertJsonPath('data.0.emolumento', 44.1)->assertJsonPath('data.0.total', 103.1);
    $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['modo' => 'regular']), hRelatorios($t))->assertStatus(422)
        ->assertSee('Informe o CIB ou a inscrição do IPTU do imóvel.');
    expect(RelatorioPedido::count())->toBe(0);
});

it('andamentos compara os GETs e mantém o mesmo número de consultas para um e muitos protocolos', function () {
    [$conta, $owner, $t] = contaRelatorios();
    $h = hRelatorios($t);
    $relatorios = $documentos = [];
    foreach (range(1, 3) as $i) {
        $relatorios[] = (int) $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(['referencia' => 'ficha-'.$i]), $h)
            ->assertStatus(202)->json('data.0.protocolo');
    }
    $criar = fn ($user, $status) => App\Models\ConsultaLote::create(['user_id' => $user, 'origem' => App\Models\ConsultaLote::ORIGEM_PARCEIRO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'status' => $status, 'tab_id' => 'doc-'.uniqid(),
        'resultado_resumo' => ['documento_parceiro' => ['chave' => 'registradores_matricula', 'referencia' => 'ficha-doc']]])->id;
    $documentos[] = $criar($owner->id, 'processando');
    $documentos[] = $criar($owner->id, 'concluido');
    app('auth')->forgetGuards();
    [, $outro, $token] = contaRelatorios();
    $alheio = $criar($outro->id, 'processando');
    $externo = $this->postJson('/v1/relatorios/relatorio-imovel', corpoImovel(), hRelatorios($token))->assertStatus(202)->json('data.0.protocolo');
    app('auth')->forgetGuards();
    config(['api.relatorios.isentas' => [$conta->id]]);
    $ler = function ($rels, $docs) use ($h) {
        \DB::flushQueryLog();
        \DB::enableQueryLog();
        $r = $this->postJson('/v1/andamentos', ['relatorios' => $rels, 'documentos' => $docs], $h);
        $n = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        return [$n, $r->assertOk()->assertJsonPath('header.billable', false)->json('data.0')];
    };
    $ler([$relatorios[0]], [$documentos[0]]);
    [$um] = $ler([$relatorios[0]], [$documentos[1]]);
    [$muitos, $dados] = $ler([...$relatorios, (int) $externo, 9999999], [...$documentos, $alheio, 9999999]);
    expect($muitos)->toBe($um);
    $extras = array_map(fn () => $criar($owner->id, 'concluido'), range(1, 195));
    [$limite, $todos] = $ler($relatorios, [...$documentos, ...$extras]);
    expect($limite)->toBe($um)->and($todos['documentos'])->toHaveCount(197);
    foreach (compact('relatorios', 'documentos') as $tipo => $ids) {
        expect($dados[$tipo])->toHaveCount(count($ids));
        foreach ($ids as $id) {
            $get = $this->getJson("/v1/{$tipo}/{$id}", $h)->assertOk()->json('data.0');
            expect($dados[$tipo][$id]['status'])->toBe($get['status'])
                ->and($dados[$tipo][$id]['espera'])->toBeNull()
                ->and($dados[$tipo][$id]['atualizado_em'])->toBeString();
        }
    }
    Http::assertNothingSent();
});

it('andamentos valida o total combinado e exige acesso aos relatórios', function () {
    [, , $fora] = contaRelatorios(listada: false);
    $this->postJson('/v1/andamentos', [], hRelatorios($fora))->assertForbidden();
    app('auth')->forgetGuards();
    [, , $t] = contaRelatorios();
    $this->postJson('/v1/andamentos', ['relatorios' => range(1, 100), 'documentos' => range(1, 101)], hRelatorios($t))->assertStatus(422);
    $this->postJson('/v1/andamentos', ['documentos' => range(1, 200)], hRelatorios($t))->assertOk();
    $this->postJson('/v1/andamentos', ['relatorios' => ['abc']], hRelatorios($t))->assertStatus(422);
    $this->postJson('/v1/andamentos', [], hRelatorios($t))->assertOk()->assertSee('"relatorios":{}', false)->assertSee('"documentos":{}', false);
});

it('recusa orçamento e pedido de terra para conta fora da lista', function () {
    [, , $t] = contaRelatorios();
    config(['relatorios.terra.contas' => []]);
    foreach (['orcamento', 'relatorios'] as $rota) {
        $this->postJson("/v1/{$rota}/relatorio-imovel", corpoImovel([
            'modo' => 'terra', 'car' => 'MS-5002704-0123456789ABCDEF0123456789ABCDEF',
        ]), hRelatorios($t))->assertUnprocessable()->assertJsonPath('errors.0', 'modo indisponível');
    }
    expect(RelatorioPedido::count())->toBe(0);
    Http::assertNothingSent();
});

it('orça, abre e entrega o relatório de terra com referência idempotente e sem cobrar a conta isenta', function () {
    [$conta, $owner, $t] = contaRelatorios();
    config(['relatorios.terra.contas' => [$conta->id], 'relatorios.terra.adicional' => 20.0]);
    $car = 'MS-5002704-0123456789ABCDEF0123456789ABCDEF';
    $corpo = corpoImovel(['modo' => 'terra', 'car' => $car, 'nirf' => '01234567', 'emolumento_max' => 44.1]);
    $this->postJson('/v1/orcamento/relatorio-imovel', $corpo, hRelatorios($t))->assertOk()
        ->assertJsonPath('data.0.nosso', 149.0)->assertJsonPath('data.0.desconto_sobre', 129.0)
        ->assertJsonPath('data.0.emolumento', 44.1)->assertJsonPath('data.0.total', 193.1)
        ->assertJsonPath('data.0.liberado', true);
    $id = $this->postJson('/v1/relatorios/relatorio-imovel', $corpo, hRelatorios($t))
        ->assertAccepted()->assertJsonPath('header.billable', false)->json('data.0.protocolo');
    $this->postJson('/v1/relatorios/relatorio-imovel', $corpo, hRelatorios($t))
        ->assertAccepted()->assertJsonPath('data.0.protocolo', $id);
    $pedido = RelatorioPedido::findOrFail($id);
    expect($pedido->saldo_transacao_id)->toBeNull()
        ->and(app(SaldoService::class)->getBalance($owner))->toEqual(0.0)
        ->and(data_get($pedido->composicao, 'opcoes.car'))->toBe($car);

    $lote = \App\Models\ConsultaLote::create(['user_id' => $owner->id, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'terra-falsa', 'fontes_selecionadas' => ['mapa_propriedade', 'nirf_imovel']]);
    \App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['mapa_propriedade' => ['imovel' => ['car' => $car, 'municipio' => 'Campo Grande', 'situacao_car' => 'CA'], 'temas' => []],
            'nirf_imovel' => ['status' => 'Negativa']], 'consultado_em' => now()]);
    $pedido->update(['composicao' => $pedido->composicao + ['leitura_guardada' => '', 'terra_lotes' => ['mapa_propriedade' => $lote->id]]]);
    app(\App\Services\Relatorios\MontarRelatorioImovel::class)->gerar($pedido);

    $this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk()
        ->assertJsonPath('data.0.resultado.mapa.car', $car)
        ->assertJsonPath('data.0.resultado.papeis.cafir.situacao', 'localizado')
        ->assertJsonPath('data.0.resultado.papeis.cafir.texto', 'Negativa')
        ->assertJsonPath('data.0.resultado.papeis.cafir.informado', true)
        ->assertJsonPath('data.0.resultado.papeis.ccir.informado', false)
        ->assertJsonCount(7, 'data.0.resultado.perguntas')->assertJsonPath('data.0.resultado.perguntas.4.cor', 'amarelo')
        ->assertJsonPath('data.0.resultado.semaforo', 'amarelo')
        ->assertJsonFragment(['cor' => 'amarelo', 'texto' => 'Não deu para confirmar: A terra tem ônus ou bloqueio?'])
        ->assertJsonCount(7, 'data.0.resultado.antes_de_assinar')
        ->assertJsonPath('data.0.resultado.pessoas', [])
        ->assertJsonPath('data.0.resultado.processos_onus', []);
    Http::assertNothingSent();
});

it('mantém os modos novos fechados para uma conta com acesso à API de relatórios', function (string $modo) {
    Http::fake();
    [, , $t] = contaRelatorios();
    expect(config("relatorios.{$modo}.contas"))->toBe([]);
    $corpo = corpoImovel(['modo' => $modo, 'car' => 'MS-5002704-0123456789ABCDEF0123456789ABCDEF']);
    $corpo['proprietarios'] = $corpo['vendedores'];
    unset($corpo['vendedores']);
    foreach (['orcamento', 'relatorios'] as $rota) {
        $this->postJson("/v1/{$rota}/relatorio-imovel", $corpo, hRelatorios($t))
            ->assertUnprocessable()->assertJsonPath('errors.0', 'modo indisponível');
    }
    expect(RelatorioPedido::count())->toBe(0);
    Http::assertNothingSent();
})->with(['arrendar', 'garantia']);

it('orça, abre e entrega um relatório rural com as perguntas do modo na ordem', function (string $modo, array $perguntas, string $titulo) {
    Http::fake();
    [$conta, $owner, $t] = contaRelatorios();
    config(["relatorios.{$modo}.contas" => [$conta->id], "relatorios.{$modo}.adicional" => 17.50]);
    $car = 'MS-5002704-0123456789ABCDEF0123456789ABCDEF';
    $corpo = corpoImovel(['modo' => $modo, 'car' => $car, 'emolumento_max' => 44.1,
        'ccir' => ['codigo' => '123.456.789.012-3', 'uf' => 'MS', 'municipio' => 'Campo Grande']]);
    $corpo['proprietarios'] = $corpo['vendedores'];
    unset($corpo['vendedores']);
    $this->postJson('/v1/orcamento/relatorio-imovel', $corpo, hRelatorios($t))->assertOk()
        ->assertJsonPath('data.0.nosso', 146.5)->assertJsonPath('data.0.desconto_sobre', 129.0)
        ->assertJsonPath('data.0.emolumento', 44.1)->assertJsonPath('data.0.total', 190.6)
        ->assertJsonPath('data.0.liberado', true);
    $id = $this->postJson('/v1/relatorios/relatorio-imovel', $corpo, hRelatorios($t))
        ->assertAccepted()->assertJsonPath('header.billable', false)->json('data.0.protocolo');
    $this->postJson('/v1/relatorios/relatorio-imovel', $corpo, hRelatorios($t))
        ->assertAccepted()->assertJsonPath('data.0.protocolo', $id);
    $pedido = RelatorioPedido::findOrFail($id);
    expect(data_get($pedido->composicao, 'opcoes.ccir.codigo_imovel'))->toBe('1234567890123')
        ->and(data_get($pedido->composicao, 'opcoes.vendedores.0.documento'))->toBe('11144477735')
        ->and(RelatorioPedido::count())->toBe(1);

    $lote = \App\Models\ConsultaLote::create(['user_id' => $owner->id, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => $modo.'-falso', 'fontes_selecionadas' => ['mapa_propriedade', 'sncr_ccir']]);
    \App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['mapa_propriedade' => ['imovel' => ['car' => $car, 'situacao_car' => 'AT'], 'temas' => []],
            'sncr_ccir' => ['status_consulta' => 'SUCESSO', 'dados' => ['situacao_pagamento' => 'Quitado']]], 'consultado_em' => now()]);
    $pedido->update(['composicao' => $pedido->composicao + ['leitura_guardada' => '', 'terra_lotes' => ['mapa_propriedade' => $lote->id]]]);
    app(\App\Services\Relatorios\MontarRelatorioImovel::class)->gerar($pedido);

    $resposta = $this->getJson("/v1/relatorios/{$id}", hRelatorios($t))->assertOk()
        ->assertJsonPath('data.0.resultado.mapa.car', $car)
        ->assertJsonPath('data.0.resultado.papeis.ccir.texto', 'Quitado')
        ->assertJsonMissingPath('data.0.resultado.ccir_resultado')
        ->assertJsonStructure(['data' => [['resultado' => ['antes_de_assinar', 'perguntas', 'pessoas', 'processos_onus']]]]);
    expect(array_column($resposta->json('data.0.resultado.perguntas'), 'chave'))->toBe($perguntas);
    $arquivo = Storage::disk('local')->path($pedido->fresh()->arquivo_path);
    $texto = (string) shell_exec('pdftotext '.escapeshellarg($arquivo).' - 2>/dev/null');
    expect($texto)->toContain($titulo, 'Perguntas sobre o imóvel', 'Antes de assinar');
    Http::assertNothingSent();
})->with([
    ['arrendar', ['dono', 'bloqueio', 'car', 'onus', 'processos', 'divisa'], 'Posso arrendar?'],
    ['garantia', ['dono', 'onus', 'outra_cpr', 'impedimentos', 'indisponibilidade', 'ccir'], 'A garantia rural está limpa?'],
]);

it('exige CAR, proprietários e o trio completo do CCIR rural informado', function (string $modo) {
    Http::fake();
    [$conta, , $t] = contaRelatorios();
    config(["relatorios.{$modo}.contas" => [$conta->id]]);
    $corpo = corpoImovel(['modo' => $modo]);
    $this->postJson('/v1/orcamento/relatorio-imovel', $corpo, hRelatorios($t))
        ->assertUnprocessable()->assertJsonValidationErrors(['car', 'proprietarios']);
    $corpo['car'] = 'MS-5002704-0123456789ABCDEF0123456789ABCDEF';
    $corpo['proprietarios'] = $corpo['vendedores'];
    $corpo['ccir'] = ['codigo' => '123', 'uf' => 'MS'];
    $this->postJson('/v1/orcamento/relatorio-imovel', $corpo, hRelatorios($t))
        ->assertUnprocessable()->assertJsonValidationErrors(['ccir.municipio']);
    $corpo['ccir']['municipio'] = 'Campo Grande';
    $this->postJson('/v1/orcamento/relatorio-imovel', $corpo, hRelatorios($t))
        ->assertUnprocessable()->assertJsonPath('errors.0', 'Informe o código do imóvel no Incra com 13 dígitos.');
    unset($corpo['ccir']);
    $this->postJson('/v1/orcamento/relatorio-imovel', $corpo, hRelatorios($t))->assertOk()
        ->assertJsonPath('data.0.nosso', 129.0);
    Http::assertNothingSent();
})->with(['arrendar', 'garantia']);

it('recusa o adicional de crédito no orçamento e no pedido de compra e locação para outro parceiro', function (bool $compra) {
    [, , $token] = contaRelatorios();
    config(['api.relatorios.credito_completo_contas' => []]);
    $corpo = $compra ? corpoImovel() : [
        'documento' => '11144477735', 'nome' => 'Maria da Silva', 'uf' => 'MS',
        'aluguel' => 2000, 'aceite' => true, 'referencia' => 'ficha-loc-1',
    ];
    $slug = $compra ? 'relatorio-imovel' : 'relatorio-inquilino';

    $this->postJson('/v1/orcamento/'.$slug, $corpo + ['credito_completo' => true], hRelatorios($token))->assertForbidden();
    $this->postJson('/v1/relatorios/'.$slug, $corpo + ['credito_completo' => true], hRelatorios($token))->assertForbidden();
    expect(\App\Models\RelatorioPedido::count())->toBe(0);
})->with([true, false]);
