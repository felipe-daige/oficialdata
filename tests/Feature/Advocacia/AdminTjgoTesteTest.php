<?php

use App\Models\User;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\ProjudiTjgoProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('restringe a tela e consulta a administradores', function () {
    $this->get('/app/admin/tjgo')->assertRedirect();
    $this->actingAs(User::factory()->create(['is_admin' => false]))->get('/app/admin/tjgo')->assertForbidden();
    $this->postJson('/app/admin/tjgo/consultar', [])->assertForbidden();
});

it('abrir a tela não consulta origem', function () {
    $p = Mockery::mock(ProjudiTjgoProvider::class);
    $p->shouldNotReceive('consultar');
    app()->instance(ProjudiTjgoProvider::class, $p);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/app/admin/tjgo', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('Consultar página')->assertSee('Não importa processos')->assertHeader('Cache-Control', 'max-age=0, no-cache, no-store, private');
});

it('entrega página JSON sem internos restritos importação ou débito', function () {
    $u = User::factory()->create(['is_admin' => true]);
    $saldo = $u->fresh()->credits;
    $p = Mockery::mock(ProjudiTjgoProvider::class);
    $p->shouldReceive('consultar')->once()->with('projudi_tjgo/tjgo', ['oab' => 'GO12345N', 'carteira_oab' => true, 'pagina' => 2, 'status_processo' => 'arquivado'])
        ->andReturn(new RespostaProvider('sucesso', 200, ['data' => [['processos' => [
            ['processo' => '0000001-00.2026.8.09.0001', 'situacao' => 'Arquivado', 'hash' => 'segredo'],
            ['processo' => '0000002-00.2026.8.09.0001', 'ficha_restrita' => true],
        ], 'pagina_atual' => 2, 'paginas' => 14, 'resultados_restritos' => 1, 'fichas_truncadas' => 0]]], billable: false, price: 0.03));
    app()->instance(ProjudiTjgoProvider::class, $p);
    $this->actingAs($u)->postJson('/app/admin/tjgo/consultar', ['tipo' => 'oab', 'alvo' => 'go12345n', 'pagina' => 2, 'recorte' => 'arquivado'])
        ->assertOk()->assertJsonCount(1, 'processos')->assertJsonPath('processos.0.situacao', 'Arquivado')
        ->assertJsonPath('custo_solver_estimado', 0.03)->assertDontSee('segredo')->assertHeader('Cache-Control', 'max-age=0, no-cache, no-store, private');
    expect($u->fresh()->credits)->toBe($saldo)->and(\App\Models\Processo::comArquivados()->count())->toBe(0);
});

it('valida antes de consultar', function ($dados) {
    $p = Mockery::mock(ProjudiTjgoProvider::class);
    $p->shouldNotReceive('consultar');
    app()->instance(ProjudiTjgoProvider::class, $p);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->postJson('/app/admin/tjgo/consultar', $dados)->assertUnprocessable();
})->with([
    [['tipo' => 'oab', 'alvo' => 'GO12345', 'pagina' => 1, 'recorte' => 'arquivado']],
    [['tipo' => 'documento', 'alvo' => '11111111111', 'pagina' => 1, 'recorte' => 'arquivado']],
    [['tipo' => 'oab', 'alvo' => 'GO12345N', 'pagina' => 41, 'recorte' => 'arquivado']],
]);

it('preserva busca padrão por documento e falha inconclusiva', function () {
    $p = Mockery::mock(ProjudiTjgoProvider::class);
    $p->shouldReceive('consultar')->once()->with('projudi_tjgo/tjgo', ['documento' => '00000000000191', 'pagina' => 1])->andThrow(new RuntimeException('interno'));
    app()->instance(ProjudiTjgoProvider::class, $p);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->postJson('/app/admin/tjgo/consultar', ['tipo' => 'documento', 'alvo' => '00.000.000/0001-91', 'pagina' => 1, 'recorte' => 'padrao'])
        ->assertStatus(503)->assertJsonPath('status', 'indisponivel')->assertDontSee('interno');
});
