<?php

use App\Models\MovimentacaoRotulo;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Monitoramento\ClassificadorMovimentacao;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Fila de triagem de rótulos — docs/produtos/monitoramento-processos/filtro-movimentacoes.md §5.
 */
beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->comum = User::factory()->create(['is_admin' => false]);
});

function rotuloComMovimentacoes(User $dono, string $rotulo, string $tier, int $qtd = 3): Processo
{
    $p = Processo::create([
        'user_id' => $dono->id,
        'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26',
    ]);

    for ($i = 0; $i < $qtd; $i++) {
        ProcessoMovimentacao::create([
            'processo_id' => $p->id,
            'data' => now()->subDays($i)->toDateString(),
            'texto' => "Texto {$i}",
            'hash' => ProcessoMovimentacao::hashDe((string) $i, "Texto {$i}"),
            'rotulo' => $rotulo,
            'tier' => $tier,
        ]);
    }

    return $p;
}

test('a fila exige admin', function () {
    $this->actingAs($this->comum)->get('/app/admin/movimentacao-rotulos')->assertForbidden();
    $this->actingAs($this->admin)->get(route('app.admin.sistema', ['gaveta' => 'rotulos']))->assertOk();
});

test('a fila mostra os desconhecidos primeiro e o exemplo que permite decidir', function () {
    MovimentacaoRotulo::create([
        'rotulo' => 'triado antigo', 'tier' => ProcessoMovimentacao::TIER_RUIDO,
        'origem' => 'triagem', 'visto_count' => 500,
    ]);
    MovimentacaoRotulo::create([
        'rotulo' => 'homologada a autocomposicao', 'tier' => ProcessoMovimentacao::TIER_RELEVANTE,
        'origem' => 'desconhecido', 'visto_count' => 3,
        'exemplo_texto' => 'Homologada a Autocomposição entre as partes, extinto o feito',
    ]);

    $r = $this->actingAs($this->admin)->get(route('app.admin.sistema', ['gaveta' => 'rotulos']))->assertOk();

    // Pendente vem antes mesmo com contagem muito menor: é a ordem do que precisa de decisão.
    expect(strpos($r->getContent(), 'homologada a autocomposicao'))
        ->toBeLessThan(strpos($r->getContent(), 'triado antigo'));

    // O rótulo sozinho raramente diz se o ato gera prazo — o exemplo é o que permite decidir.
    $r->assertSee('Homologada a Autocomposição entre as partes', false)
        // A tela chama de "frase", não de "rótulo": o operador não precisa do jargão interno.
        ->assertSee('frase aguarda classificação')
        // E explica o mecanismo — sem isso a tela mostra frases soltas e três níveis sem contexto.
        ->assertSee('Como Funciona')
        ->assertSee('e-mail no mesmo dia', false);
});

test('classificar grava o override E reclassifica o historico', function () {
    rotuloComMovimentacoes($this->comum, 'homologada a autocomposicao', ProcessoMovimentacao::TIER_RELEVANTE, 3);

    $this->actingAs($this->admin)
        ->postJson('/app/admin/movimentacao-rotulos/classificar', [
            'rotulo' => 'homologada a autocomposicao',
            'tier' => ProcessoMovimentacao::TIER_CRITICO,
        ])
        ->assertOk()
        ->assertJson(['ok' => true, 'reclassificadas' => 3]);

    // Deixar o passado errado manteria a timeline poluída — e, no sentido inverso, movimentação
    // crítica presa em ruído nunca teria virado alerta.
    expect(ProcessoMovimentacao::where('tier', ProcessoMovimentacao::TIER_CRITICO)->count())->toBe(3)
        ->and(MovimentacaoRotulo::firstWhere('rotulo', 'homologada a autocomposicao')->origem)->toBe('triagem');
});

test('o override passa a valer NA HORA no classificador, sem esperar o cache', function () {
    $c = app(ClassificadorMovimentacao::class);
    $texto = 'Conclusos para Decisão';

    expect($c->classificar($texto)['tier'])->toBe(ProcessoMovimentacao::TIER_RELEVANTE);

    $this->actingAs($this->admin)->postJson('/app/admin/movimentacao-rotulos/classificar', [
        'rotulo' => $c->rotulo($texto),
        'tier' => ProcessoMovimentacao::TIER_CRITICO,
    ])->assertOk();

    // Sem a invalidação de cache no `saved`, o admin clicaria e concluiria que o botão não funciona.
    expect($c->classificar($texto)['tier'])->toBe(ProcessoMovimentacao::TIER_CRITICO);
});

test('resetar remove o override e devolve o rotulo ao seed', function () {
    $c = app(ClassificadorMovimentacao::class);
    $rotulo = $c->rotulo('Conclusos para Decisão');
    rotuloComMovimentacoes($this->comum, $rotulo, ProcessoMovimentacao::TIER_RELEVANTE, 2);

    $this->actingAs($this->admin)->postJson('/app/admin/movimentacao-rotulos/classificar', [
        'rotulo' => $rotulo, 'tier' => ProcessoMovimentacao::TIER_RUIDO,
    ])->assertOk();

    // Desfazer sem precisar adivinhar qual era a classificação original: o seed volta a mandar.
    $this->actingAs($this->admin)
        ->postJson('/app/admin/movimentacao-rotulos/resetar', ['rotulo' => $rotulo])
        ->assertOk()
        ->assertJson(['ok' => true, 'tier' => ProcessoMovimentacao::TIER_RELEVANTE]);

    expect(MovimentacaoRotulo::firstWhere('rotulo', $rotulo))->toBeNull()
        // O histórico acompanha a volta, senão ficaria com o tier da triagem removida.
        ->and(ProcessoMovimentacao::where('tier', ProcessoMovimentacao::TIER_RELEVANTE)->count())->toBe(2);
});

test('tier fora dos tres validos e recusado', function () {
    $this->actingAs($this->admin)
        ->postJson('/app/admin/movimentacao-rotulos/classificar', [
            'rotulo' => 'qualquer', 'tier' => 'URGENTISSIMO',
        ])
        ->assertStatus(422);
});

test('a triagem fica na trilha de auditoria', function () {
    rotuloComMovimentacoes($this->comum, 'algum rotulo', ProcessoMovimentacao::TIER_RELEVANTE, 1);

    $this->actingAs($this->admin)->postJson('/app/admin/movimentacao-rotulos/classificar', [
        'rotulo' => 'algum rotulo', 'tier' => ProcessoMovimentacao::TIER_RUIDO,
    ])->assertOk();

    $log = \App\Models\AdminActionLog::where('acao', 'movimentacao_rotulo_classificar')->firstOrFail();

    expect($log->detalhe['para'])->toBe(ProcessoMovimentacao::TIER_RUIDO)
        ->and($log->detalhe['movimentacoes_reclassificadas'])->toBe(1);
});
