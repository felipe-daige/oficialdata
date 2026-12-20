<?php

use App\Models\RelatorioPedido;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function pedidoHistoricoRelatorio(User $user, array $dados = []): RelatorioPedido
{
    $pedido = (new RelatorioPedido)->forceFill(array_merge([
        'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ',
        'tipo' => 'essencial', 'ufs' => ['DF'], 'finalidade' => 'Análise de risco do fornecedor.',
        'status' => 'fila', 'preco_cobrado' => 39, 'nome_informado' => 'Empresa da conta',
    ], $dados));
    $pedido->save();

    return $pedido;
}

it('pagina o histórico da conta e oferece acesso ao pedido por rota própria', function () {
    $user = User::factory()->create(['is_admin' => true]);
    foreach (range(1, 31) as $i) {
        $pedido = pedidoHistoricoRelatorio($user, ['nome_informado' => 'Empresa '.$i]);
    }
    pedidoHistoricoRelatorio(User::factory()->create(), ['nome_informado' => 'Outra conta']);

    $this->actingAs($user)->get('/app/relatorios/historico')
        ->assertOk()->assertSee('Histórico de Relatórios')
        ->assertSee(route('app.relatorios.index', ['pedido' => $pedido->id]), false)
        ->assertDontSee('Outra conta')->assertViewHas('paginacao', fn ($p) => $p->total() === 31 && $p->count() === 20);
    $this->get('/app/relatorios/historico?page=2')->assertOk()
        ->assertViewHas('paginacao', fn ($p) => $p->count() === 11);
});

it('filtra nome, tipo, situação e datas usando o dia de São Paulo', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $pedido = pedidoHistoricoRelatorio($user, [
        'dados_identificacao' => ['nome' => 'Empresa buscada'], 'tipo' => 'completo', 'status' => 'pronto',
        'created_at' => '2026-10-11 01:30:00',
    ]);
    pedidoHistoricoRelatorio($user, ['nome_informado' => 'Empresa buscada', 'created_at' => '2026-10-11 10:00:00']);

    $this->actingAs($user)->get('/app/relatorios/historico?busca=buscada&tipo=completo&status=pronto&data_inicio=2026-10-10&data_fim=2026-10-10')
        ->assertOk()->assertViewHas('historico', fn ($h) => array_column($h, 'id') === [$pedido->id]);
    $this->get('/app/relatorios/historico?busca=00.000.000%2F0001-91&data_fim=2026-10-10')
        ->assertOk()->assertViewHas('historico', fn ($h) => array_column($h, 'id') === [$pedido->id]);
    $this->get('/app/relatorios/historico?busca=inexistente')->assertOk()->assertSee('Nenhum relatório encontrado');
});

it('retorna a view parcial no SPA', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get('/app/relatorios/historico', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('Histórico de Relatórios')->assertDontSee('<!DOCTYPE html>', false);
});

it('preserva o gate de produto no histórico', function () {
    config(['relatorios.liberado_para' => 'admin']);
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/app/relatorios/historico')->assertForbidden();
    $this->get('/app/relatorios')->assertOk()->assertDontSee('data-abas-produto="relatorios"', false);
});

it('retoma pedido antigo fora dos 30 recentes e impede acesso a outra conta', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $antigo = pedidoHistoricoRelatorio($user);
    foreach (range(1, 31) as $i) {
        pedidoHistoricoRelatorio($user);
    }
    $alheio = pedidoHistoricoRelatorio(User::factory()->create());

    $this->actingAs($user)->get('/app/relatorios?pedido='.$antigo->id)->assertOk()
        ->assertViewHas('pedidoSelecionado', fn ($p) => $p['id'] === $antigo->id);
    $this->get('/app/relatorios?pedido='.$alheio->id)->assertNotFound();
});

it('recusa filtros inválidos antes de consultar o histórico', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->getJson('/app/relatorios/historico?tipo=invalido&status=invalido&data_inicio=2026-10-11&data_fim=2026-10-10')
        ->assertUnprocessable()->assertJsonValidationErrors(['tipo', 'status', 'data_fim']);
});

it('abre o histórico no Estúdio apenas para o titular administrador e preserva os filtros', function () {
    config(['relatorios.liberado_para' => 'todos']);
    $url = '/app/relatorios/historico?estudio=1';
    $outro = User::factory()->create();
    pedidoHistoricoRelatorio($outro, ['nome_informado' => 'Empresa de outra conta']);
    $this->actingAs($outro)->get($url)->assertForbidden();

    $admin = User::factory()->create(['is_admin' => true]);
    foreach (range(1, 21) as $i) {
        $pedido = pedidoHistoricoRelatorio($admin, ['nome_informado' => 'Empresa de Serviços e Participações '.$i]);
    }
    $pagina = $this->actingAs($admin)->get($url)->assertOk();
    $pagina->assertSeeInOrder(['id="studioHeader"', '<h1>Relatórios</h1>', 'href="#pedidos"', '</header>', 'Escolher Essencial', 'id="pedidos"', 'class="reportFilters"'], false)
        ->assertSee(route('app.relatorios.index', ['tipo' => 'essencial']), false)
        ->assertSee(route('app.relatorios.judicial'), false)
        ->assertSee('Escolher Judicial');
    $this->get($url.'&status=fila')->assertOk()
        ->assertViewIs('autenticado.investigacao.relatorios')
        ->assertSee('id="rail"', false)->assertSee('od-paginacao')
        ->assertSee('estudio=1&status=fila&page=2#pedidos')
        ->assertSee(route('app.relatorios.index', ['pedido' => $pedido->id]), false)
        ->assertDontSee('Empresa de outra conta')->assertDontSee('Baixar PDF');
    $this->get($url.'&status=pronto')->assertOk()->assertSee('Nenhum relatório encontrado');
});
