<?php

use App\Models\AccountMember;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Admin\TrilhaMonitoramentoService;
use App\Support\AccountContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Felipe, 21/10/2026: "diz a conta mas não quem fez aquilo, pode ter sido um assento". A requisição
 * do membro roda como DONO (`ResolveAccountContext`), então o `user_id` das linhas é o dono — quem
 * clicou só existe no `AccountContext` e no log de atividade da conta.
 */
beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->dono = User::factory()->create(['name' => 'Mariana Titular']);
    $this->conta = app(AccountService::class)->ensureForOwner($this->dono)->account;
    $this->membro = User::factory()->create(['name' => 'Cecília Assento']);
    $this->vinculo = AccountMember::create(['account_id' => $this->conta->id, 'user_id' => $this->membro->id, 'papel' => 'operador']);
});

function tqComoMembro(callable $fn): mixed
{
    app()->instance(AccountContext::class, new AccountContext(test()->membro, test()->dono, test()->conta, test()->vinculo));
    try {
        return $fn();
    } finally {
        app()->forgetInstance(AccountContext::class);
    }
}

test('ativar processo, OAB e vigilância grava quem ativou, com o alvo', function () {
    [$processo, $oab, $vigilancia] = tqComoMembro(function () {
        $p = Processo::create(['user_id' => $this->dono->id, 'numero_cnj' => '00000010020258260100', 'tribunal' => '8.26', 'monitorado' => false]);
        $p->update(['monitorado' => true, 'monitorado_desde' => now()]);
        $o = OabMonitorada::create(['user_id' => $this->dono->id, 'numero' => '117177', 'uf' => 'SP']);
        $v = \App\Models\VigilanciaParte::create(['user_id' => $this->dono->id, 'tribunal' => '8.26', 'grau' => 1, 'frequencia_dias' => 7]);

        return [$p, $o, $v];
    });

    foreach ([[Processo::class, $processo->id], [OabMonitorada::class, $oab->id], [\App\Models\VigilanciaParte::class, $vigilancia->id]] as [$tipo, $id]) {
        $this->assertDatabaseHas('account_activity_logs', [
            'account_id' => $this->conta->id, 'actor_user_id' => $this->membro->id,
            'acao' => 'monitoramento_ativado', 'subject_type' => $tipo, 'subject_id' => $id,
        ]);
    }
    // Sem contexto (worker, scheduler, varredura): nada a registrar.
    Processo::create(['user_id' => $this->dono->id, 'numero_cnj' => '00000020020258260100', 'tribunal' => '8.26', 'monitorado' => true, 'monitorado_desde' => now()]);
    expect(DB::table('account_activity_logs')->where('acao', 'monitoramento_ativado')->count())->toBe(3);
});

test('a lista de monitorados diz quem ativou, e a conta de quem', function () {
    $doMembro = tqComoMembro(fn () => Processo::create(['user_id' => $this->dono->id, 'numero_cnj' => '00000010020258260100',
        'tribunal' => '8.26', 'monitorado' => true, 'monitorado_desde' => now()]));
    // Histórico sem a ação explícita: o POST do membro no log, no mesmo segundo da ativação.
    $antigo = Processo::create(['user_id' => $this->dono->id, 'numero_cnj' => '00000020020258260100', 'tribunal' => '8.26',
        'monitorado' => true, 'monitorado_desde' => '2026-10-10 12:00:00']);
    DB::table('account_activity_logs')->insert(['account_id' => $this->conta->id, 'actor_user_id' => $this->membro->id,
        'acao' => 'acao_executada', 'detalhes' => json_encode(['metodo' => 'POST']), 'created_at' => '2026-10-10 12:00:02']);
    $semRegistro = Processo::create(['user_id' => $this->dono->id, 'numero_cnj' => '00000030020258260100', 'tribunal' => '8.26',
        'monitorado' => true, 'monitorado_desde' => '2026-10-01 09:00:00']);

    $lista = collect(app(TrilhaMonitoramentoService::class)->monitoramentos([])->items())->keyBy('alvo_id');
    expect((int) $lista[$doMembro->id]->ator_id)->toBe($this->membro->id)
        ->and((int) $lista[$antigo->id]->ator_id)->toBe($this->membro->id)
        ->and($lista[$semRegistro->id]->ator_id)->toBeNull();

    $html = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&aba=processos')->assertOk()->getContent();
    preg_match('/data-monitoramento-alvo="processo:'.$doMembro->id.'".*?data-col="quem"[^>]*>(.*?)<\/td>/s', $html, $m);
    expect(preg_replace('/\s+/', ' ', strip_tags($m[1] ?? '')))->toContain('Cecília Assento')->toContain('membro · conta de Mariana Titular');
    preg_match('/data-monitoramento-alvo="processo:'.$semRegistro->id.'".*?data-col="quem"[^>]*>(.*?)<\/td>/s', $html, $m);
    expect(preg_replace('/\s+/', ' ', strip_tags($m[1] ?? '')))->toContain('Mariana Titular')->toContain('quem ativou não registrado');
});

test('fora de pedido diz quem pediu pela atividade da conta no momento da chamada', function () {
    DB::table('provedor_custos')->insert([
        'provedor' => 'infosimples', 'slug' => 'x/inv', 'fonte_chave' => 'cadastro', 'custo_reais' => 0.2, 'billable' => true,
        'code' => 200, 'status' => 'sucesso', 'account_id' => $this->conta->id, 'origem' => 'investigacao', 'created_at' => '2026-10-20 15:00:00',
    ]);
    DB::table('account_activity_logs')->insert(['account_id' => $this->conta->id, 'actor_user_id' => $this->membro->id,
        'acao' => 'pagina_vista', 'detalhes' => json_encode(['metodo' => 'GET']), 'created_at' => '2026-10-20 15:00:20']);

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&aba=fora&de=2026-10-20&ate=2026-10-20')->assertOk()
        ->assertSeeText('Cecília Assento')->assertSeeText('membro · conta de Mariana Titular');
});

test('na linha do pedido, quem pediu e a tela vêm antes do alvo', function () {
    [$loteId, $participanteId] = montarLoteParticipante();
    (new \App\Services\Consultas\Persistencia\PersistenciaCnpj)->gravar($loteId, 'participante', $participanteId,
        new \App\Services\Consultas\Dto\ResultadoFonte(chave: 'cnd_federal', dados: ['cnd_federal' => ['status' => 'REGULAR'], 'consultas_realizadas' => ['cnd_federal']],
            status: 'sucesso', custoCreditos: 0.40, billable: true, codigo: 200));

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()
        ->assertSeeInOrder(['data-col="quando"', 'data-col="quem"', 'via ', 'data-col="pedido"'], false);
});
