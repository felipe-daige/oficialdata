<?php

use App\Models\User;
use App\Services\Admin\TrilhaExecucoesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * 20/10/2026: chegaram e-mails do ONR e a trilha não mostrava nada — os pedidos tinham saído da
 * suíte de testes, sem lote. O bloco "Todas as execuções" parte do ledger `provedor_custos`: toda
 * chamada aparece, e a que não tem lote nem conta sai como SEM CLIENTE.
 */
function teCusto(array $campos): int
{
    return DB::table('provedor_custos')->insertGetId(array_merge([
        'provedor' => 'ridigital', 'slug' => 'emolumento/registradores_certidao/x', 'fonte_chave' => 'registradores_certidao',
        'custo_reais' => 1.0, 'billable' => true, 'code' => 200, 'status' => 'sucesso',
        'created_at' => now(),
    ], $campos));
}

it('mostra quem pediu pelo lote, pela conta e marca o que não tem dono', function () {
    [$loteId, , $clienteId] = montarLoteParticipante();
    DB::table('consulta_lotes')->where('id', $loteId)->update(['origem' => 'api']);
    $dono = User::factory()->create(['name' => 'Dono da Conta']);
    $contaId = DB::table('accounts')->insertGetId(['owner_user_id' => $dono->id, 'nome' => 'Conta', 'created_at' => now(), 'updated_at' => now()]);

    teCusto(['consulta_lote_id' => $loteId, 'origem' => 'consulta', 'custo_reais' => 34.37]);
    teCusto(['account_id' => $contaId, 'origem' => 'investigacao', 'provedor' => 'google_maps', 'slug' => 'geocoding', 'fonte_chave' => null, 'custo_reais' => 0]);
    teCusto(['origem' => 'teste', 'custo_reais' => 76.98]);
    teCusto(['origem' => null, 'provedor' => 'eproc', 'slug' => 'x', 'fonte_chave' => 'tjba_eproc_primeiro_grau', 'custo_reais' => 0.04]);
    teCusto(['origem' => 'canario', 'provedor' => 'esaj', 'slug' => 'x', 'fonte_chave' => 'tjms_esaj_primeiro_grau', 'custo_reais' => 0.01]);
    teCusto(['origem' => 'monitoramento', 'provedor' => 'eproc', 'slug' => 'x', 'fonte_chave' => 'tjmg_eproc_primeiro_grau', 'custo_reais' => 0.01]);

    $service = app(TrilhaExecucoesService::class);
    $linhas = collect($service->execucoes([])->items())->keyBy(fn ($r) => $r->origem ?? 'nulo');

    expect($linhas['consulta']->quem_id)->toBe($clienteId)
        ->and($linhas['consulta']->canal)->toBe('API')
        ->and($linhas['consulta']->categoria)->toBe(TrilhaExecucoesService::CLIENTE)
        ->and($linhas['investigacao']->quem_nome)->toBe('Dono da Conta')
        // Suíte de testes e linha de comando têm titular: a própria OficialData.
        ->and($linhas['teste']->categoria)->toBe(TrilhaExecucoesService::INTERNO)
        ->and($linhas['nulo']->categoria)->toBe(TrilhaExecucoesService::SEM_CLIENTE)
        ->and($linhas['canario']->categoria)->toBe(TrilhaExecucoesService::INTERNO)
        ->and($linhas['monitoramento']->categoria)->toBe(TrilhaExecucoesService::SEM_CONTA);

    $resumo = $service->resumo([]);
    expect((int) $resumo->chamadas)->toBe(6)
        ->and((int) $resumo->sem_cliente)->toBe(1)
        ->and(round((float) $resumo->custo_sem_cliente, 2))->toBe(0.04);

    $soSemCliente = collect($service->execucoes(['execucao' => 'sem_cliente'])->items());
    expect($soSemCliente->pluck('categoria')->unique()->all())->toBe([TrilhaExecucoesService::SEM_CLIENTE])
        ->and($soSemCliente)->toHaveCount(1);

    // Recorte por pessoa: só o que é do caixa dela; o que não tem dono sai.
    expect(collect($service->execucoes(['user' => $clienteId])->items())->pluck('consulta_lote_id')->all())->toBe([$loteId]);
});

it('a tela da trilha mostra o bloco com o pedido sem cliente em destaque', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    teCusto(['origem' => null, 'custo_reais' => 76.98, 'slug' => 'emolumento/registradores_certidao/2d0a6852']);
    teCusto(['origem' => 'cli:tinker', 'provedor' => 'eproc', 'slug' => 'x', 'fonte_chave' => 'tjba_eproc_primeiro_grau', 'custo_reais' => 0.04]);
    $dono = User::factory()->create(['name' => 'Dono da Conta']);
    $contaId = DB::table('accounts')->insertGetId(['owner_user_id' => $dono->id, 'nome' => 'Conta', 'created_at' => now(), 'updated_at' => now()]);
    teCusto(['account_id' => $contaId, 'origem' => 'investigacao', 'provedor' => 'google_maps', 'slug' => 'geocoding', 'fonte_chave' => null, 'custo_reais' => 0]);

    $this->actingAs($admin)->get(route('app.admin.consultas', ['aba' => 'fora']))
        ->assertOk()
        // O nome leva à trilha detalhada da pessoa, não à lista compacta da tela nova.
        ->assertSee('href="'.e(route('app.admin.consultas', ['gaveta' => 'trilha', 'user' => $dono->id])).'"', false)
        ->assertSee('Fora de pedido: chamadas a fornecedor sem pedido nem monitoramento')
        ->assertSee('SEM CLIENTE')
        ->assertSee('Linha de comando: tinker')
        ->assertSee('emolumento/registradores_certidao/2d0a6852');
});

it('🔴 comTitular grava a conta e a origem no ledger e devolve o contexto ao sair', function () {
    $dono = User::factory()->create();
    $contaId = DB::table('accounts')->insertGetId(['owner_user_id' => $dono->id, 'nome' => 'Conta', 'created_at' => now(), 'updated_at' => now()]);
    $registro = app(App\Services\Provedores\RegistroCustoProvedor::class);
    $resposta = new App\Services\Consultas\Dto\RespostaProvider('sucesso', 200, [], null, billable: true, price: 0.04);

    // Em 19/10/2026 o Marcello pôs 24 processos em monitoramento e as 26 chamadas entraram sem conta.
    $registro->comTitular('monitoramento', App\Services\Provedores\RegistroCustoProvedor::contaDoUsuario($dono->id),
        fn () => $registro->registrar('eproc', 'x', 'tjba_eproc_primeiro_grau', $resposta));
    $registro->registrar('eproc', 'y', 'tjba_eproc_primeiro_grau', $resposta);

    $linhas = DB::table('provedor_custos')->orderBy('id')->get();
    expect((int) $linhas[0]->account_id)->toBe($contaId)
        ->and($linhas[0]->origem)->toBe('monitoramento')
        ->and($linhas[1]->account_id)->toBeNull()
        ->and($linhas[1]->origem)->toBeNull();
});
