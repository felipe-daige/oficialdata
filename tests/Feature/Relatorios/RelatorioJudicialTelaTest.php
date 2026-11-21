<?php

use App\Http\Middleware\ResolveAccountContext;
use App\Models\Account;
use App\Models\AccountMember;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;
use App\Support\AccountContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake();
    config(['advocacia.fontes_publicas_liberadas' => ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'],
        'advocacia.fontes_em_manutencao' => [], 'consultas.fontes_pausadas' => []]);
    config()->set('varredura_judicial.fontes', array_intersect_key(config('varredura_judicial.fontes'),
        array_flip(['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'])));
});

test('cliente ve Judicial em breve sem acesso de lancamento e preserva outros relatorios', function () {
    $user = User::factory()->create(['is_admin' => false]);
    $html = $this->actingAs($user)->get('/app/relatorios')->assertOk()->getContent();
    expect($html)->toContain('id="rel-judicial-titulo"', 'Essencial', 'Completo');
    preg_match('/<section[^>]*data-relatorio-judicial-card[\s\S]*?<\/section>/', $html, $card);
    expect($card[0])->toContain('Em breve', 'disabled')->not->toContain('/app/relatorios/judicial');
    Http::assertNothingSent();
});

test('cliente nao abre a pagina judicial por URL direta ou AJAX', function (bool $ajax) {
    $user = User::factory()->create(['is_admin' => false]);
    $this->actingAs($user)->withHeaders($ajax ? ['X-Requested-With' => 'XMLHttpRequest'] : [])
        ->get('/app/relatorios/judicial')->assertForbidden();
    expect(ConsultaLote::count())->toBe(0);
    Bus::assertNothingDispatched();
    Http::assertNothingSent();
})->with([false, true]);

test('admin acessa a entrada judicial com limites e fluxo existente sem executar', function (bool $ajax) {
    $user = User::factory()->create(['is_admin' => true, 'credits' => 100]);
    $resposta = $this->actingAs($user)->withHeaders($ajax ? ['X-Requested-With' => 'XMLHttpRequest'] : [])
        ->get('/app/relatorios/judicial')->assertOk()
        ->assertSee('Relatório Judicial')->assertSee('Revisar cobertura e preço')
        ->assertSee('Dossiê aprofundado')->assertSee('Estados do Brasil')
        ->assertSee('Certidões são complementos independentes')
        ->assertSee('id="judicial-form"', false)
        ->assertSee('data-mapa-uf="SP"', false)
        // Abas de natureza: o mapa não espera o documento para dizer o que atende PF e PJ.
        ->assertSee('data-judicial-aba="ambos"', false)
        ->assertSee('data-judicial-aba="PF"', false)
        ->assertSee('data-judicial-aba="PJ"', false)
        ->assertSee('Com fonte para CPF ou CNPJ');
    expect($resposta->headers->get('Cache-Control'))->toContain('no-store', 'private');
    if ($ajax) {
        $resposta->assertDontSee('<!DOCTYPE', false);
    }
    expect((float) $user->fresh()->credits)->toBe(100.0)
        ->and(ConsultaLote::count())->toBe(0);
    Bus::assertNothingDispatched();
    Http::assertNothingSent();
})->with([false, true]);

test('card do admin oferece Judicial sem anunciar preco fixo', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $this->actingAs($user)->get('/app/relatorios')->assertOk()
        ->assertSee('href="'.route('app.relatorios.judicial').'"', false)
        ->assertSee('Escolher Judicial')->assertSee('A partir de R$ 9,90');
    Http::assertNothingSent();
});

test('conta de dono admin nao concede acesso ao ator comum', function () {
    $actor = User::factory()->create(['is_admin' => false]);
    $owner = User::factory()->create(['is_admin' => true]);
    $conta = Account::firstOrCreate(['owner_user_id' => $owner->id], ['nome' => 'Conta sintética']);
    app()->instance(AccountContext::class, new AccountContext($actor, $owner, $conta,
        new AccountMember(['user_id' => $actor->id, 'papel' => 'admin'])));
    $this->withoutMiddleware(ResolveAccountContext::class)->actingAs($actor)
        ->get('/app/relatorios/judicial')->assertForbidden();
    Http::assertNothingSent();
});

test('cobertura vazia de processos nao acrescenta fontes sem provas ao catalogo', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $composicao = Mockery::mock(ComposicaoVarreduraJudicial::class);
    $composicao->shouldReceive('paraPessoa')->with('PF', $user->id)->once()->andReturn(['cobertura' => []]);
    $composicao->shouldReceive('paraPessoa')->with('PJ', $user->id)->once()->andReturn(['cobertura' => []]);
    app()->instance(ComposicaoVarreduraJudicial::class, $composicao);
    $this->actingAs($user)->get('/app/relatorios/judicial')->assertOk()
        ->assertSee('Sem fonte regional')
        ->assertDontSee('TJSP — Processos', false);
    Http::assertNothingSent();
});

test('preço único: o seletor de classe não anuncia taxa de montagem', function () {
    config()->set('advocacia.busca_processual.preco_unico', true);
    $user = User::factory()->create(['is_admin' => true, 'credits' => 100]);

    $this->actingAs($user)->get('/app/relatorios/judicial')->assertOk()
        ->assertSee('Preço do catálogo, com a cota do plano')
        ->assertDontSee('R$ 19,90');
});

test('sem o preço único, o seletor de classe mostra a taxa de montagem', function () {
    config()->set('advocacia.busca_processual.preco_unico', false);
    $user = User::factory()->create(['is_admin' => true, 'credits' => 100]);

    $this->actingAs($user)->get('/app/relatorios/judicial')->assertOk()->assertSee('R$ 19,90');
});
