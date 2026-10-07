<?php

use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A tela `/app/relatorios`: o gate de produto (admin pede, os outros veem "Em breve"), o orçamento
 * antes de pagar, a retomada com a data de nascimento e o download escopado à conta.
 */
function relTelaUser(bool $admin): User
{
    $user = User::factory()->create(['is_admin' => $admin, 'cnpj' => '11222333000181', 'empresa' => 'Escritório Teste']);
    app(SaldoService::class)->add($user, 100);

    return $user;
}

function relTelaFicha(): void
{
    $ficha = Mockery::mock(FichaCadastralPublica::class);
    $ficha->shouldReceive('consultar')->andReturn([
        'status' => 'sucesso',
        'dados' => ['razao_social' => 'BANCO DO BRASIL SA', 'situacao_cadastral' => 'ATIVA', 'endereco' => ['uf' => 'DF', 'municipio' => 'BRASILIA']],
    ]);
    app()->instance(FichaCadastralPublica::class, $ficha);
}

it('quem não é admin vê os dois cards Em breve e nenhum formulário', function () {
    $resposta = $this->actingAs(relTelaUser(false))->get('/app/relatorios');

    $resposta->assertOk()
        ->assertSee('Essencial')->assertSee('Completo')
        ->assertSee('Em breve')
        ->assertDontSee('id="rel-form"', false);
    expect(substr_count($resposta->getContent(), '>Em breve</span>'))->toBeGreaterThanOrEqual(2);
});

it('quem não é admin recebe 403 ao pedir', function () {
    Queue::fake();
    $this->actingAs(relTelaUser(false))
        ->postJson('/app/relatorios', ['documento' => '00000000000191', 'ufs' => ['SP'], 'finalidade' => 'Análise de risco do fornecedor.'])
        ->assertForbidden();

    expect(RelatorioPedido::count())->toBe(0);
});

it('admin vê o formulário, e o Completo continua Em breve', function () {
    $this->actingAs(relTelaUser(true))->get('/app/relatorios')
        ->assertOk()
        ->assertSee('id="rel-form"', false)
        ->assertSee('Em breve');
});

it('orçamento identifica o CNPJ, sugere a UF da sede e devolve o preço', function () {
    relTelaFicha();

    $this->actingAs(relTelaUser(true))
        ->postJson('/app/relatorios/orcamento', ['documento' => '00.000.000/0001-91'])
        ->assertOk()
        ->assertJsonPath('identificacao.nome', 'BANCO DO BRASIL SA')
        ->assertJsonPath('ufs', ['DF'])
        ->assertJsonPath('preco_label', 'R$ 39,00');
});

it('recusa documento com dígito verificador errado antes de cobrar', function () {
    $this->actingAs(relTelaUser(true))
        ->postJson('/app/relatorios', ['documento' => '00000000000192', 'ufs' => ['SP'], 'finalidade' => 'Análise de risco do fornecedor.'])
        ->assertStatus(422)
        ->assertJsonPath('error', 'CNPJ inválido. Confira os dígitos.');
});

it('admin pede, é cobrado uma vez e recebe o pedido', function () {
    Queue::fake();
    relTelaFicha();
    $user = relTelaUser(true);

    $this->actingAs($user)
        ->postJson('/app/relatorios', ['documento' => '00000000000191', 'ufs' => ['SP'], 'finalidade' => 'Análise de risco do fornecedor.'])
        ->assertOk()
        ->assertJsonPath('pedido.status', 'fila');

    $pedido = RelatorioPedido::first();
    expect($pedido->ufs)->toBe(['SP'])
        ->and($pedido->dados_identificacao['uf'])->toBe('DF')
        ->and(round(app(SaldoService::class)->getBalance($user->fresh()), 2))->toBe(61.0);
});

it('a data informada retoma o pedido sem nova cobrança', function () {
    Queue::fake();
    $user = relTelaUser(true);
    $pedido = RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => '52998224725', 'tipo_pessoa' => 'PF', 'ufs' => ['SP'],
        'finalidade' => 'Análise de risco do inquilino.', 'status' => RelatorioPedido::STATUS_AGUARDANDO_DADOS,
        'dados_identificacao' => ['confirmacoes' => 1], 'preco_cobrado' => 39,
    ]);

    $this->actingAs($user)->postJson("/app/relatorios/{$pedido->id}/dados", ['nascimento' => '1980-08-07'])
        ->assertOk()->assertJsonPath('pedido.status', 'processando');

    $pedido->refresh();
    expect($pedido->dados_identificacao['nascimento_iso'])->toBe('1980-08-07')
        ->and($pedido->dados_identificacao['confirmacoes_permitidas'])->toBe(2)
        ->and(round(app(SaldoService::class)->getBalance($user->fresh()), 2))->toBe(100.0);
    Queue::assertPushed(\App\Jobs\Relatorios\GerarRelatorioJob::class);
});

it('download é da conta: outra conta recebe 404', function () {
    Storage::fake('local');
    $dono = relTelaUser(true);
    Storage::disk('local')->put("arquivos/{$dono->id}/r.pdf", '%PDF-1.4 teste');
    $pedido = RelatorioPedido::create([
        'user_id' => $dono->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'ufs' => ['SP'],
        'finalidade' => 'Análise de risco.', 'status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => "arquivos/{$dono->id}/r.pdf",
    ]);

    $this->actingAs(relTelaUser(true))->get("/app/relatorios/{$pedido->id}/baixar")->assertNotFound();
    $this->actingAs($dono)->get("/app/relatorios/{$pedido->id}/baixar")->assertOk();
});
