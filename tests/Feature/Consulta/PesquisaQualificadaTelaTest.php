<?php

use App\Models\CertidaoPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\Cartorio\PesquisaQualificada as Q;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config([
        'consultas.registradores.qualificada.habilitado' => true,
        'consultas.registradores.qualificada.somente_admin' => false,
        'consultas.registradores.qualificada.limite_pedidos' => -1,
    ]);
});

function pqtDono(bool $admin = false): User
{
    $u = User::factory()->create(['credits' => 500, 'cnpj' => '19131243000197', 'cpf' => null, 'is_admin' => $admin]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);

    return $u;
}

function pqtCorpo(array $mais = []): array
{
    return $mais + ['documento' => '529.982.247-25', 'uf' => 'SP', 'municipio' => 'SÃO PAULO', 'cartorios' => ['1']];
}

function pqtCotada(User $u): CertidaoPedido
{
    $p = app(Q::class)->pedirCotacao($u, pqtCorpo());
    app(Q::class)->registrarCotacao($p, ['estado' => 'SUCESSO', 'total' => 7.62, 'saldo' => 100.0,
        'cartorios' => [['numero' => 1, 'nome' => '01º Cartório', 'total' => 7.62]]]);

    return $p->fresh();
}

it('portão fechado: a tela e as rotas somem', function () {
    config(['consultas.registradores.qualificada.habilitado' => false]);
    $u = pqtDono();
    $this->actingAs($u)->get(route('app.consulta.pesquisa-qualificada'))->assertNotFound();
    $this->actingAs($u)->getJson(route('app.consulta.pesquisa-qualificada.cartorios', 'SP'))->assertNotFound();
    $this->actingAs($u)->postJson(route('app.consulta.pesquisa-qualificada.cotar'), pqtCorpo())->assertNotFound();
    expect(CertidaoPedido::where('tipo', Q::TIPO)->count())->toBe(0);
});

it('só admin enquanto somente_admin', function () {
    config(['consultas.registradores.qualificada.somente_admin' => true]);
    $this->actingAs(pqtDono())->get(route('app.consulta.pesquisa-qualificada'))->assertNotFound();
    $this->actingAs(pqtDono(admin: true))->get(route('app.consulta.pesquisa-qualificada'))->assertOk()
        ->assertSee('Pesquisa qualificada de imóveis');
});

it('a tela abre com o formulário, o script e sem travessão', function () {
    $html = $this->actingAs(pqtDono())->get(route('app.consulta.pesquisa-qualificada'))->assertOk()->getContent();
    expect($html)->toContain('data-spa-init="initPesquisaQualificada"')->and($html)->toContain('Ver preço')
        ->and($html)->toContain('data-url-cartorios=')->and($html)->toContain('<option value="SP"');
    $inicio = strpos($html, 'class="tjgo-atendimento"');
    expect(substr($html, $inicio, strpos($html, '</script>', $inicio) - $inicio))->not->toContain('—');
});

it('a rota de cartórios traz a cidade com os ordinais', function () {
    $r = $this->actingAs(pqtDono())->getJson(route('app.consulta.pesquisa-qualificada.cartorios', 'sp'))->assertOk()->json();
    $sp = collect($r['municipios'])->firstWhere('municipio', 'SÃO PAULO');
    expect($r['uf'])->toBe('SP')->and($sp['cartorios'][0])->toBe(['numero' => 1, 'rotulo' => '01º RI - SÃO PAULO - SP'])
        ->and($sp['cartorios'])->toHaveCount(18);
    $this->actingAs(pqtDono())->getJson(route('app.consulta.pesquisa-qualificada.cartorios', 'XX'))->assertStatus(422);
});

it('pedir o preço cria a cotação sem cobrar e devolve onde acompanhar', function () {
    $u = pqtDono();
    $r = $this->actingAs($u)->postJson(route('app.consulta.pesquisa-qualificada.cotar'), pqtCorpo())->assertOk()->json();
    $p = CertidaoPedido::where('tipo', Q::TIPO)->firstOrFail();

    expect($r['pedido_id'])->toBe($p->id)->and($r['estado_url'])->toBe(route('app.consulta.pesquisa-qualificada.estado', $p))
        ->and($p->estado)->toBe(Q::COTANDO)
        ->and(SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->count())->toBe(0);
    $this->actingAs($u)->getJson($r['estado_url'])->assertOk()->assertJson(['estado' => Q::COTANDO, 'rotulo' => 'Cotando no ONR']);
});

it('pedido inválido volta 422 com o motivo', function () {
    $this->actingAs(pqtDono())->postJson(route('app.consulta.pesquisa-qualificada.cotar'), pqtCorpo(['cartorios' => ['99']]))
        ->assertStatus(422)->assertJsonFragment(['Escolha os cartórios da lista desta cidade.']);
});

it('a cotação pronta mostra preço e versão', function () {
    $u = pqtDono();
    $p = pqtCotada($u);
    $this->actingAs($u)->getJson(route('app.consulta.pesquisa-qualificada.estado', $p))->assertOk()
        ->assertJson(['estado' => Q::COTADA, 'versao' => $p->correlacao['versao'], 'vencida' => false,
            'preco' => ['total' => 37.52, 'emolumento' => 7.62, 'taxa_servico' => 29.9]])
        ->assertJsonPath('cartorios.0.numero', 1);
});

it('pedido de outra conta responde 404', function () {
    $p = pqtCotada(pqtDono());
    $outro = pqtDono();
    $this->actingAs($outro)->getJson(route('app.consulta.pesquisa-qualificada.estado', $p))->assertNotFound();
    $this->actingAs($outro)->postJson(route('app.consulta.pesquisa-qualificada.confirmar', $p), ['versao' => $p->correlacao['versao'], 'aceite' => '1'])
        ->assertNotFound();
    expect(SaldoTransacao::whereIn('user_id', [$p->user_id, $outro->id])->where('type', 'consulta_lote')->count())->toBe(0);
});

it('confirmar exige o aceite e debita uma vez', function () {
    $u = pqtDono();
    $p = pqtCotada($u);
    $url = route('app.consulta.pesquisa-qualificada.confirmar', $p);

    $this->actingAs($u)->postJson($url, ['versao' => $p->correlacao['versao']])->assertStatus(422);
    expect(SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->count())->toBe(0);

    $this->actingAs($u)->postJson($url, ['versao' => $p->correlacao['versao'], 'aceite' => '1'])->assertOk()
        ->assertJson(['redirect_url' => route('app.consulta.pesquisa-qualificada')]);
    $this->actingAs($u)->postJson($url, ['versao' => $p->correlacao['versao'], 'aceite' => '1'])->assertOk();
    expect((float) SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->sum('amount'))->toBe(-37.52)
        ->and($p->fresh()->estado)->toBe(Q::ENVIANDO);
});

it('cancelar encerra a cotação sem cobrança', function () {
    $u = pqtDono();
    $p = pqtCotada($u);
    $this->actingAs($u)->postJson(route('app.consulta.pesquisa-qualificada.cancelar', $p))->assertOk();
    expect($p->fresh()->estado)->toBe(Q::CANCELADA);
});

it('membro só leitura vê a tela e não pede', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    [$owner, $colaborador, $membro] = contaComColaborador(['painel' => true, 'consultas' => true]);
    $membro->update(['papel' => \App\Models\AccountMember::PAPEL_LEITURA]);
    SaldoTransacao::create(['user_id' => $owner->id, 'type' => 'purchase', 'amount' => 500, 'balance_after' => 500]);

    $this->actingAs($colaborador)->get(route('app.consulta.pesquisa-qualificada'))->assertOk()->assertDontSee('Ver preço');
    $this->actingAs($colaborador)->postJson(route('app.consulta.pesquisa-qualificada.cotar'), pqtCorpo())->assertForbidden();
    expect(CertidaoPedido::where('tipo', Q::TIPO)->count())->toBe(0);
});

it('a lista diz em que pé está cada pedido', function () {
    $u = pqtDono();
    $p = pqtCotada($u);
    app(Q::class)->confirmar($p, $u, $p->correlacao['versao']);
    app(Q::class)->registrarProtocolo($p->fresh(), '123456');

    $this->actingAs($u)->get(route('app.consulta.pesquisa-qualificada'))->assertOk()
        ->assertSee('Aguardando os cartórios')->assertSee('123456')->assertSee('529.982.247-25');
});

it('aberta a todos, o card do catálogo leva à tela; fechada ou só de admin, segue em breve', function () {
    $u = pqtDono();
    $card = fn () => collect(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos(null, $u->id))
        ->flatMap(fn ($g) => $g['fontes'])->keyBy('chave')['registradores_pesquisa_qualificada'] ?? null;

    $aberto = $card();
    expect($aberto)->not->toBeNull()->and($aberto['estado'])->toBe('orcamento')
        ->and($aberto['orcamento_url'])->toBe(route('app.consulta.pesquisa-qualificada'))->and($aberto['selecionavel'])->toBeFalse();

    config(['consultas.registradores.qualificada.somente_admin' => true]);
    expect($card()['estado'])->toBe('em_breve')->and($card()['orcamento_url'])->toBeNull();
    config(['consultas.registradores.qualificada.somente_admin' => false, 'consultas.registradores.qualificada.habilitado' => false]);
    expect($card()['estado'])->toBe('em_breve');
});
