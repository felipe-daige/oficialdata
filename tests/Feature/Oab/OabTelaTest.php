<?php

use App\Jobs\BackfillOabDjenJob;
use App\Jobs\BuscarCarteiraOabJob;
use App\Models\OabMonitorada;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

it('cadastra a OAB em qualquer grafia, marca a UF e dispara backfill e carteira', function () {
    Bus::fake();
    $u = assinarPlanoTeste(User::factory()->create(['is_admin' => true]), 'profissional');

    $this->actingAs($u)->postJson('/app/oab', ['oab' => 'OAB/SP 117.177'])->assertOk()->assertJson(['ok' => true]);

    $o = OabMonitorada::first();
    expect($o->numero)->toBe('117177')->and($o->uf)->toBe('SP')->and($o->estados)->toBe(['SP']);
    Bus::assertDispatched(BackfillOabDjenJob::class);
    Bus::assertDispatched(BuscarCarteiraOabJob::class);
});

it('OAB inválida é 422 e não grava', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))->postJson('/app/oab', ['oab' => '117177'])->assertStatus(422);
    expect(OabMonitorada::count())->toBe(0);
});

it('a mesma OAB duas vezes não duplica', function () {
    Bus::fake();
    $u = assinarPlanoTeste(User::factory()->create(['is_admin' => true]), 'profissional');
    $this->actingAs($u)->postJson('/app/oab', ['oab' => 'SP117177']);
    $this->actingAs($u)->postJson('/app/oab', ['oab' => '117177/SP'])->assertOk();
    expect(OabMonitorada::count())->toBe(1);
});

it('troca estados e rebusca a carteira', function () {
    Bus::fake();
    // Plano pago: no Gratuito a OAB é só de alertas e não busca carteira (2026-10-08).
    $u = tap(usuarioNoPlano('essencial'), fn ($u) => $u->forceFill(['is_admin' => true])->save());
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP', 'estados' => ['SP']]);

    $this->actingAs($u)->patchJson("/app/oab/{$o->id}/estados", ['estados' => ['SP', 'MG', 'XX']])->assertOk();

    expect($o->fresh()->estados)->toBe(['SP', 'MG']);
    Bus::assertDispatched(BuscarCarteiraOabJob::class);
});

it('OAB de outra conta é 404 para editar e apagar', function () {
    $o = OabMonitorada::create(['user_id' => User::factory()->create(['is_admin' => true])->id, 'numero' => '1', 'uf' => 'SP']);
    $intruso = User::factory()->create(['is_admin' => true]);

    $this->actingAs($intruso)->patchJson("/app/oab/{$o->id}/estados", ['estados' => ['SP']])->assertNotFound();
    $this->actingAs($intruso)->deleteJson("/app/oab/{$o->id}")->assertNotFound();
    expect(OabMonitorada::count())->toBe(1);
});

it('a tela abre com a OAB, o titular e a cobertura', function () {
    $u = User::factory()->create(['is_admin' => true]);
    OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP', 'titular_nome' => 'FULANO DE TAL', 'estados' => ['SP', 'BA']]);

    $this->actingAs($u)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('OAB SP 117.177')->assertSee('FULANO DE TAL')->assertSee('só intimações');
});

it('a página inteira (com layout e sidebar) abre e o menu aponta para ela', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/app/oab')->assertOk()->assertSee('href="/app/oab"', false);
});

it('cada OAB abre o modal de estados com os 27 TJs, logos, cobertura e processos por estado', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test']);
    $u = tap(usuarioNoPlano('essencial'), fn ($u) => $u->forceFill(['is_admin' => true])->save()); // plano pago: o Gratuito não escolhe tribunais
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP', 'estados' => ['SP'], 'estados_sugeridos' => ['SP', 'MG']]);
    $p = \App\Models\Processo::create(['user_id' => $u->id, 'numero_cnj' => '10000000020258130024', 'numero_formatado' => '1000000-00.2025.8.13.0024', 'tribunal' => '8.13', 'monitorado' => false]);
    $o->vincular($p->id, 'djen');

    $html = $this->actingAs($u)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();

    expect($html)->toContain('id="modal-estados-oab"')
        ->toContain('data-estados-oab="'.$o->id.'"')
        ->toContain('Estados e tribunais')
        // Logo oficial local, pelo componente `x-logo-tribunal` (TJSP tem a sua).
        ->toContain('data-logo-tribunal="TJSP"')
        // O DF é TJDFT, não "TJDF".
        ->toContain('TJDFT')
        ->toContain('carteira pelo tribunal')
        ->toContain('só intimações');

    expect(substr_count($html, 'data-uf-card='))->toBe(27);

    // Processos da OAB por estado viajam no botão, para o modal dizer "1 processo" no card de MG.
    expect($html)->toMatch('/data-processos-por-uf="[^"]*MG[^"]*1/')
        // As 27 caixas soltas da versão anterior saíram da lista de OABs.
        ->not->toContain('class="oab-estado-');
});

it('processo excluido do acervo sai da carteira da OAB, do total e da contagem por estado', function () {
    // O cabeçalho da OAB (`withCount`) já respeitava o scope de arquivado; a lista da carteira
    // (`withoutGlobalScopes`) e a contagem por estado (join cru) não — a mesma tela dava três números.
    $u = tap(usuarioNoPlano('essencial'), fn ($u) => $u->forceFill(['is_admin' => true])->save());
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP', 'estados' => ['SP']]);
    $fica = \App\Models\Processo::create(['user_id' => $u->id, 'numero_cnj' => '10000000020258130024', 'numero_formatado' => 'MARCA-FICA',
        'tribunal' => '8.13', 'monitorado' => false]);
    $sai = \App\Models\Processo::create(['user_id' => $u->id, 'numero_cnj' => '10000010020258260100', 'numero_formatado' => 'MARCA-SAI',
        'tribunal' => '8.26', 'monitorado' => false]);
    $o->vincular($fica->id, 'djen');
    $o->vincular($sai->id, 'djen');

    $this->actingAs($u)->postJson('/app/processos/excluir', ['ids' => [$sai->id]])->assertOk();

    $html = $this->actingAs($u)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();

    expect($html)->toContain('MARCA-FICA')
        ->not->toContain('MARCA-SAI')
        ->toContain('data-total-carteira="1"')
        ->toContain('data-processos="1"')
        ->toMatch('/data-processos-por-uf="[^"]*MG[^"]*1/')
        ->not->toMatch('/data-processos-por-uf="[^"]*SP/');
});

it('o campo de adicionar carrega a máscara e o script da tela', function () {
    $html = $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])->getContent();

    expect($html)->toContain('id="oab-nova"')->toContain('/js/oab.js')->toContain('data-spa-init="iniciarTelaOab"');
});

it('o botão diz se o histórico ainda carrega, e o modal tem o aviso', function () {
    $u = tap(usuarioNoPlano('essencial'), fn ($u) => $u->forceFill(['is_admin' => true])->save()); // plano pago: o Gratuito não escolhe tribunais
    OabMonitorada::create(['user_id' => $u->id, 'numero' => '9223', 'uf' => 'MS']);

    $html = $this->actingAs($u)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])->getContent();

    expect($html)->toContain('data-historico="carregando"')->toContain('id="aviso-historico-oab"');
});

it('remover abre um modal que diz o que para e o que continua, com os números da OAB', function () {
    $u = User::factory()->create(['is_admin' => true]);
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '9223', 'uf' => 'MS', 'titular_nome' => 'LUCIA ELIZABETE DEVECCHI']);
    $p = \App\Models\Processo::create(['user_id' => $u->id, 'numero_cnj' => '08000000020258120001', 'numero_formatado' => '0800000-00.2025.8.12.0001', 'tribunal' => '8.12', 'monitorado' => true]);
    $o->vincular($p->id, 'djen');
    \App\Models\DjenComunicacao::create(['oab_monitorada_id' => $o->id, 'processo_id' => $p->id, 'djen_id' => 1, 'data_disponibilizacao' => '2026-09-01', 'status' => 'P']);

    $html = $this->actingAs($u)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])->getContent();

    expect($html)->toContain('id="modal-remover-oab"')
        ->toContain('data-remover-oab="'.$o->id.'"')
        ->toContain('data-publicacoes="1"')
        ->toContain('data-processos="1"')
        ->toContain('data-acompanhados="1"')
        ->not->toContain('confirm(');
});

it('parar de acompanhar a OAB apaga as publicações dela, mas os processos ficam no acervo', function () {
    $u = User::factory()->create(['is_admin' => true]);
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '9223', 'uf' => 'MS']);
    $p = \App\Models\Processo::create(['user_id' => $u->id, 'numero_cnj' => '08000000020258120001', 'numero_formatado' => '0800000-00.2025.8.12.0001', 'tribunal' => '8.12', 'monitorado' => false]);
    $o->vincular($p->id, 'djen');
    \App\Models\DjenComunicacao::create(['oab_monitorada_id' => $o->id, 'processo_id' => $p->id, 'djen_id' => 1, 'data_disponibilizacao' => '2026-09-01', 'status' => 'P']);

    $this->actingAs($u)->deleteJson("/app/oab/{$o->id}")->assertOk();

    expect(OabMonitorada::count())->toBe(0)
        ->and(\App\Models\DjenComunicacao::count())->toBe(0)
        ->and(\App\Models\Processo::withoutGlobalScopes()->whereKey($p->id)->exists())->toBeTrue();
});

it('nenhuma cor fixa de selo na tela — no tema escuro elas ficam ilegíveis', function () {
    // Os pastéis claros (#fee2e2, #dcfce7…) não mudam no tema escuro: selo claro sobre fundo escuro.
    // Tudo sai de `--ui-tint-*` / `--ui-border*` / `--ui-text-muted`, que o dark-theme.css repinta.
    $fonte = file_get_contents(resource_path('views/autenticado/processos/oab.blade.php'));

    foreach (['#fee2e2', '#dcfce7', '#fef3c7', '#e5e7eb', '#e0f2fe', '#b45309', '#d97706', '#b91c1c', '#cbd5e1', '#94a3b8', '#f1f5f9', '#475569', '#64748b'] as $hex) {
        expect(stripos($fonte, $hex))->toBeFalse("cor fixa {$hex} na tela da OAB");
    }
});

it('exibe publicação legada sem CSS e permite ler o teor completo com escape', function () {
    $u = User::factory()->create(['is_admin' => true]);
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP']);
    \App\Models\DjenComunicacao::create([
        'oab_monitorada_id' => $o->id, 'djen_id' => 987,
        'data_disponibilizacao' => '2026-09-30', 'status' => 'P', 'sigla_tribunal' => 'TJMS',
        'texto' => 'body{ padding: 10px; font-family: Times New Roman }; #divHeader{ line-height:25px }CUMPRIMENTO DE SENTENÇA'.str_repeat(' Texto da decisão.', 40).'<script>alert(123)</script>',
    ]);

    $this->actingAs($u)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('CUMPRIMENTO DE SENTENÇA')->assertSee('Ler publicação completa')
        ->assertDontSee('font-family: Times New Roman')->assertDontSee('alert(123)')
        ->assertSee('data-logo-tribunal="TJMS"', false);
});

it('ao remover OAB só para processos associados da própria conta se solicitado', function (bool $parar) {
    $u = User::factory()->create(['is_admin' => true]);
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '9223', 'uf' => 'MS']);
    $outra = OabMonitorada::create(['user_id' => $u->id, 'numero' => '8754', 'uf' => 'MS']);
    $criar = fn ($userId, $n) => \App\Models\Processo::create([
        'user_id' => $userId, 'numero_cnj' => $n, 'monitorado' => true,
        'proxima_varredura_em' => now()->addDay(),
    ]);
    $associado = $criar($u->id, '08000000020258120001');
    $fora = $criar($u->id, '08000000120258120001');
    $terceiro = $criar(User::factory()->create()->id, '08000000220258120001');
    $o->vincular($associado->id, 'djen');
    $outra->vincular($associado->id, 'djen');
    $o->vincular($terceiro->id, 'djen');

    $this->actingAs($u)->deleteJson('/app/oab/'.$o->id, $parar ? ['parar_processos' => true] : [])->assertOk();

    expect($associado->fresh()->monitorado)->toBe(! $parar)
        ->and($fora->fresh()->monitorado)->toBeTrue()
        ->and($terceiro->fresh()->monitorado)->toBeTrue()
        ->and($outra->fresh())->not->toBeNull()
        ->and($o->fresh())->toBeNull();
    if ($parar) {
        expect($associado->fresh()->proxima_varredura_em)->toBeNull()
            ->and($associado->fresh()->monitoramento_pausado_motivo)->toBe('manual')
            ->and($associado->fresh()->monitorado_ate)->not->toBeNull();
    }
})->with([false, true]);

it('não apaga OAB nem altera processos se a desativação falhar', function () {
    $u = User::factory()->create(['is_admin' => true]);
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '9223', 'uf' => 'MS']);
    $p = \App\Models\Processo::create(['user_id' => $u->id, 'numero_cnj' => '08000000020258120001', 'monitorado' => true]);
    $o->vincular($p->id, 'djen');
    $this->mock(\App\Services\Monitoramento\MonitorarProcessoService::class)
        ->shouldReceive('desativar')->once()->andReturnUsing(function ($processo) {
            $processo->update(['monitorado' => false]);
            throw new \RuntimeException('Falha simulada');
        });
    $this->actingAs($u)->deleteJson('/app/oab/'.$o->id, ['parar_processos' => true])->assertStatus(500);
    expect($o->fresh())->not->toBeNull()->and($p->fresh()->monitorado)->toBeTrue();
});

it('o oab.js é versionado pela data do arquivo — versão fixa deixava o navegador com o código antigo', function () {
    $html = $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])->getContent();

    expect($html)->toContain('/js/oab.js?v='.filemtime(public_path('js/oab.js')));
});

it('intimações vêm paginadas de 15 em 15, mais recentes primeiro, e a página 2 traz o resto', function () {
    $u = User::factory()->create(['is_admin' => true]);
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP']);
    foreach (range(1, 20) as $i) {
        \App\Models\DjenComunicacao::create(['oab_monitorada_id' => $o->id, 'djen_id' => 5000 + $i, 'status' => 'P',
            'data_disponibilizacao' => now()->subDays(30 - $i)->toDateString(), 'sigla_tribunal' => 'TJSP',
            'texto' => sprintf('MARCA-PUB-%02d despacho.', $i)]);
    }

    $p1 = $this->actingAs($u)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    $p1->assertSee('MARCA-PUB-20')->assertSee('MARCA-PUB-06')->assertDontSee('MARCA-PUB-05')
        ->assertSee('Página 1 de 2')->assertSee('href="/app/oab?pi=2" data-oab-pagina', false)
        ->assertSee('onclick="return window.paginarOab ? window.paginarOab(this, event) : true"', false)
        ->assertSee('window.paginarOab = function', false)
        ->assertSee('data-posicao="topo"', false)->assertSee('data-posicao="base"', false)
        ->assertSee('id="oab-intimacoes" data-oab-lista', false)->assertSee('id="oab-carteira" data-oab-lista', false);

    $this->actingAs($u)->get('/app/oab?pi=2', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
        ->assertSee('MARCA-PUB-05')->assertSee('MARCA-PUB-01')->assertDontSee('MARCA-PUB-06')
        ->assertSee('Página 2 de 2');
});

it('processos encontrados vêm paginados de 20 em 20 e o total mostra a carteira inteira', function () {
    $u = User::factory()->create(['is_admin' => true]);
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP']);
    foreach (range(1, 25) as $i) {
        $num = sprintf('%07d', 1000000 + $i).'2026826'.'0001';
        $p = \App\Models\Processo::create(['user_id' => $u->id, 'numero_cnj' => $num, 'numero_formatado' => 'MARCA-PROC-'.sprintf('%02d', $i),
            'tribunal' => '8.26', 'grau' => 1, 'monitorado' => false, 'ultima_vez_visto_em' => now()->subMinutes(100 - $i)]);
        $o->processos()->attach($p->id, ['origem' => 'djen', 'primeira_vez_em' => now()]);
    }

    $this->actingAs($u)->get('/app/oab?pi=1', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
        ->assertSee('MARCA-PROC-25')->assertSee('MARCA-PROC-06')->assertDontSee('MARCA-PROC-05')
        ->assertSee('data-total-carteira="25"', false)->assertSee('href="/app/oab?pi=1&amp;pc=2"', false);

    $this->actingAs($u)->get('/app/oab?pc=2', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
        ->assertSee('MARCA-PROC-05')->assertDontSee('MARCA-PROC-06');
});

it('página pedida além do fim cai na última, não numa lista vazia', function () {
    $u = User::factory()->create(['is_admin' => true]);
    $o = OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP']);
    \App\Models\DjenComunicacao::create(['oab_monitorada_id' => $o->id, 'djen_id' => 1, 'status' => 'P',
        'data_disponibilizacao' => '2026-09-30', 'sigla_tribunal' => 'TJSP', 'texto' => 'MARCA-UNICA despacho.']);

    $this->actingAs($u)->get('/app/oab?pi=9&pc=7', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('MARCA-UNICA');
});
