<?php

use App\Models\CertidaoPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido as T;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config([
        'consultas.registradores.certidoes_tipo.habilitado' => true,
        'consultas.registradores.certidoes_tipo.somente_admin' => false,
        'consultas.registradores.certidoes_tipo.limite_pedidos' => -1,
    ]);
});

function citDono(bool $admin = false): User
{
    $u = User::factory()->create(['credits' => 500, 'cnpj' => '19131243000197', 'cpf' => null, 'is_admin' => $admin]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);

    return $u;
}

function citCorpo(array $mais = []): array
{
    return $mais + ['produto' => 'registradores_certidao_onus', 'uf' => 'SP', 'municipio' => 'SÃO PAULO', 'cartorio' => 1,
        'pedido_por' => '4', 'campos' => ['matricula' => '19097'], 'finalidade' => '2'];
}

function citCotada(User $u): CertidaoPedido
{
    $p = app(T::class)->pedirCotacao($u, citCorpo());
    app(T::class)->registrarCotacao($p, ['estado' => 'SUCESSO', 'modo' => 'tabelado', 'emolumento' => 57.57, 'prazo' => '5 Dia(s) útel(eis)']);

    return $p->fresh();
}

it('portão fechado: a tela e as rotas somem', function () {
    config(['consultas.registradores.certidoes_tipo.habilitado' => false]);
    $u = citDono();
    $this->actingAs($u)->get(route('app.consulta.certidoes-imovel'))->assertNotFound();
    $this->actingAs($u)->getJson(route('app.consulta.certidoes-imovel.cartorios', 'SP'))->assertNotFound();
    $this->actingAs($u)->postJson(route('app.consulta.certidoes-imovel.cotar'), citCorpo())->assertNotFound();
    expect(CertidaoPedido::whereIn('tipo', T::tipos())->count())->toBe(0);
});

it('só admin enquanto somente_admin', function () {
    config(['consultas.registradores.certidoes_tipo.somente_admin' => true]);
    $this->actingAs(citDono())->get(route('app.consulta.certidoes-imovel'))->assertNotFound();
    $this->actingAs(citDono(admin: true))->get(route('app.consulta.certidoes-imovel'))->assertOk()->assertSee('Certidões do imóvel');
});

it('a tela traz o catálogo para o formulário, o script e nenhum travessão', function () {
    $html = $this->actingAs(citDono())->get(route('app.consulta.certidoes-imovel'))->assertOk()->getContent();
    expect($html)->toContain('data-spa-init="initCertidoesImovel"')->and($html)->toContain('Ver preço')
        ->and($html)->toContain('Certidão de ônus e alienações')->and($html)->toContain('data-catalogo=');
    $inicio = strpos($html, 'id="certidoes-imovel"');
    expect(substr($html, $inicio, strpos($html, '</script>', $inicio) - $inicio))->not->toContain('—');
});

it('a rota de cartórios traz a cidade com os ordinais', function () {
    $r = $this->actingAs(citDono())->getJson(route('app.consulta.certidoes-imovel.cartorios', 'sp'))->assertOk()->json();
    $sp = collect($r['municipios'])->firstWhere('municipio', 'SÃO PAULO');
    expect($sp['cartorios'][0])->toBe(['numero' => 1, 'rotulo' => '01º RI - SÃO PAULO - SP'])->and($sp['cartorios'])->toHaveCount(18);
});

it('pedir o preço cria a cotação sem cobrar; pedido inválido volta 422', function () {
    $u = citDono();
    $r = $this->actingAs($u)->postJson(route('app.consulta.certidoes-imovel.cotar'), citCorpo())->assertOk()->json();
    $p = CertidaoPedido::whereIn('tipo', T::tipos())->firstOrFail();
    expect($r['estado_url'])->toBe(route('app.consulta.certidoes-imovel.estado', $p))->and($p->estado)->toBe(T::COTANDO)
        ->and(SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->count())->toBe(0);
    $this->actingAs($u)->getJson($r['estado_url'])->assertOk()->assertJson(['estado' => T::COTANDO]);
    $this->actingAs($u)->postJson(route('app.consulta.certidoes-imovel.cotar'), citCorpo(['campos' => ['matricula' => 'abc']]))
        ->assertStatus(422)->assertJsonFragment(['Confira os dados: algum campo obrigatório falta ou não é válido.']);
});

it('a cotação pronta mostra emolumento, taxa, total e prazo; outra conta não vê', function () {
    $u = citDono();
    $p = citCotada($u);
    $this->actingAs($u)->getJson(route('app.consulta.certidoes-imovel.estado', $p))->assertOk()
        ->assertJson(['estado' => T::COTADA, 'versao' => $p->correlacao['versao'], 'vencida' => false, 'prazo' => 'em até 5 dias úteis',
            'preco' => ['emolumento' => 57.57, 'taxa_servico' => 39.9, 'total' => 97.47]]);
    $this->actingAs(citDono())->getJson(route('app.consulta.certidoes-imovel.estado', $p))->assertNotFound();
});

it('confirmar exige o aceite e debita uma vez; cancelar encerra sem cobrança', function () {
    $u = citDono();
    $p = citCotada($u);
    $url = route('app.consulta.certidoes-imovel.confirmar', $p);
    $this->actingAs($u)->postJson($url, ['versao' => $p->correlacao['versao']])->assertStatus(422);
    $this->actingAs($u)->postJson($url, ['versao' => $p->correlacao['versao'], 'aceite' => '1'])->assertOk()
        ->assertJson(['redirect_url' => route('app.consulta.certidoes-imovel')]);
    $this->actingAs($u)->postJson($url, ['versao' => $p->correlacao['versao'], 'aceite' => '1'])->assertOk();
    expect((float) SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->sum('amount'))->toBe(-97.47);

    $q = app(T::class)->pedirCotacao($u, citCorpo(['cartorio' => 2]));
    $this->actingAs($u)->postJson(route('app.consulta.certidoes-imovel.cancelar', $q))->assertOk();
    expect($q->fresh()->estado)->toBe(T::CANCELADA);
});

it('membro só leitura vê a tela e não pede', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    [$owner, $colaborador, $membro] = contaComColaborador(['painel' => true, 'consultas' => true]);
    $membro->update(['papel' => \App\Models\AccountMember::PAPEL_LEITURA]);
    SaldoTransacao::create(['user_id' => $owner->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);
    $this->actingAs($colaborador)->get(route('app.consulta.certidoes-imovel'))->assertOk()->assertDontSee('Ver preço');
    $this->actingAs($colaborador)->postJson(route('app.consulta.certidoes-imovel.cotar'), citCorpo())->assertForbidden();
});

it('a lista diz em que pé está cada pedido', function () {
    $u = citDono();
    $p = citCotada($u);
    app(T::class)->confirmar($p, $u, $p->correlacao['versao']);
    app(T::class)->registrarProtocolo($p->fresh(), 'P26120100001D');
    $this->actingAs($u)->get(route('app.consulta.certidoes-imovel'))->assertOk()
        ->assertSee('Em emissão no cartório')->assertSee('P26120100001D')->assertSee('Certidão de ônus e alienações')->assertSee('Matrícula 19097');
});

it('as telas que recebem ou baixam arquivo têm a folha animada e o campo de arquivo do layout', function () {
    $u = citDono();
    $html = $this->actingAs($u)->get(route('app.consulta.certidoes-imovel'))->assertOk()->getContent();
    expect($html)->toContain('css/arquivo-andamento.css')->toContain('js/campo-arquivo.js')
        ->toMatch('#<template data-arquivo-andamento-modelo>\s*<span class="arquivo-andamento" data-modo="baixar"#')
        ->toMatch('#<template data-campo-arquivo-modelo>\s*<div class="campo-arquivo" data-campo-pdf#')
        // O modelo fica fora do #app, que o SPA troca a cada tela.
        ->and(strpos($html, 'data-campo-arquivo-modelo'))->toBeGreaterThan(strrpos($html, '</main>'));
    // Meus Arquivos: enquanto o navegador envia, a janela de espera com a folha subindo.
    expect($this->actingAs($u)->get('/app/arquivos')->assertOk()->getContent())->toContain('data-envio-arquivos')->toContain("modo: 'enviar'");
});
