<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Tests\Support\FiadorTeste;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * R4 com fiador, Task 5: a tela /app/relatorios (docs/produtos/relatorios/r4-inquilino.md).
 * Sem chamada paga: catálogo e fonte de matrícula falsos; o job não roda.
 */

beforeEach(function () {
    Bus::fake([GerarRelatorioJob::class]);
    config()->set('relatorios.inquilino.fiador.liberado_para', 'admin');
    config()->set('advocacia.fontes_exigem_deposito', []);
    FiadorTeste::catalogo();
    FiadorTeste::matricula();
});

if (! function_exists('fiadorTela')) {
    function fiadorTela(array $troca = [], ?array $fiador = null): array
    {
        return array_merge(['tipo' => 'inquilino', 'documento' => '529.982.247-25', 'ufs' => ['MS'], 'aluguel' => 2500, 'aceite' => true,
            'finalidade' => 'Análise cadastral e de crédito para locação de imóvel', 'fiador' => $fiador ?? FiadorTeste::fiador()], $troca);
    }
}

it('orçamento com fiador mostra o cartório e o total', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $r = $this->actingAs($admin)->postJson('/app/relatorios/orcamento', fiadorTela())->assertOk()->json();

    expect($r['preco']['total'])->toBe(90.95)
        ->and($r['preco']['emolumentos'])->toBe(22.95)
        ->and($r['preco']['fiador_bruto'])->toBe(39)
        ->and($r['emolumento_label'])->toBe('R$ 22,95')
        ->and($r['preco_label'])->toBe('R$ 90,95');
});

it('orçamento com fiador inválido explica o motivo', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->postJson('/app/relatorios/orcamento', fiadorTela([], FiadorTeste::fiador(['documento' => FiadorTeste::INQUILINO])))
        ->assertStatus(422)->assertJson(['success' => false, 'error' => 'O fiador não pode ser o próprio inquilino.']);
});

it('valida os campos do fiador', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $incompleto = ['documento' => FiadorTeste::FIADOR, 'nome' => '', 'imovel' => ['matricula' => '', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => '']];

    $this->actingAs($admin)->postJson('/app/relatorios', fiadorTela([], $incompleto))
        ->assertUnprocessable()->assertJsonValidationErrors(['fiador.nome', 'fiador.imovel.matricula', 'fiador.imovel.uf']);
    expect(RelatorioPedido::count())->toBe(0);
});

it('portão fechado esconde o bloco e recusa o fiador', function () {
    config()->set('relatorios.liberado_para', 'todos');
    config()->set('relatorios.inquilino.liberado_para', 'todos');
    $cliente = User::factory()->create(['credits' => 500]);
    $admin = User::factory()->create(['is_admin' => true]);
    // A página usa o catálogo e o registro reais; os falsos voltam para o pedido.
    app()->forgetInstance(App\Services\Advocacia\CatalogoFontesAvulsas::class);
    app()->forgetInstance(App\Services\Consultas\FonteRegistry::class);

    expect($this->actingAs($cliente)->get('/app/relatorios')->assertOk()->getContent())->not->toContain('id="rel-fiador"')
        ->and($this->actingAs($admin)->get('/app/relatorios')->assertOk()->getContent())->toContain('id="rel-fiador"');
    FiadorTeste::catalogo();
    FiadorTeste::matricula();
    $this->actingAs($cliente)->postJson('/app/relatorios', fiadorTela())
        ->assertStatus(422)->assertJson(['error' => 'O relatório com fiador ainda não está à venda.']);
    expect(RelatorioPedido::count())->toBe(0)->and((float) $cliente->fresh()->credits)->toBe(500.0);
});

it('pedido pela tela debita uma vez com fiador', function () {
    $admin = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    $r1 = $this->actingAs($admin)->postJson('/app/relatorios', fiadorTela())->assertOk()->json('pedido');
    $r2 = $this->actingAs($admin)->postJson('/app/relatorios', fiadorTela())->assertOk()->json('pedido');
    $pedido = RelatorioPedido::findOrFail($r1['id']);

    expect($r2['id'])->toBe($r1['id'])
        ->and(data_get($pedido->composicao, 'opcoes.fiador.nome'))->toBe('JOAO FIADOR DA SILVA')
        ->and((float) $admin->fresh()->credits)->toBe(409.05);
});

it('sem fiador a tela pede o R4 como antes', function () {
    $admin = User::factory()->create(['is_admin' => true, 'credits' => 500]);

    $orc = $this->actingAs($admin)->postJson('/app/relatorios/orcamento', fiadorTela(['fiador' => null]))->assertOk()->json();
    $this->actingAs($admin)->postJson('/app/relatorios', fiadorTela(['fiador' => ['documento' => '', 'nome' => '', 'imovel' => ['matricula' => '', 'cartorio' => '', 'municipio' => '', 'uf' => '']]]))->assertOk();

    expect($orc['preco']['total'])->toBe(29)->and($orc['emolumento_label'])->toBeNull()
        ->and((float) $admin->fresh()->credits)->toBe(471.0)
        ->and(data_get(RelatorioPedido::first()->composicao, 'opcoes.fiador'))->toBeNull();
});
