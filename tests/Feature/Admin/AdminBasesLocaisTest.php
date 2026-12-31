<?php

use App\Models\User;
use App\Services\BasesLocais\PedidosCarga;
use App\Support\AgendaCargas;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Painel das bases locais (`/app/admin/bases-locais`): dívida ativa da PGFN, sócios e contatos da
 * Receita. Nasceu porque as cargas da Receita de 2026-09-15 FALHARAM ("Download de `Socios0.zip`
 * falhou em 6 faixa(s)") e a produção seguiu servindo 2026-08 sem ninguém saber.
 *
 * 🔴 A conexão `rfb` do app-test aponta para o banco `rfb` de PRODUÇÃO — cada teste redireciona para
 * um schema descartável em `oficialdata_test` (mesma trava de tests/Feature/Pgfn).
 */
beforeEach(function () {
    $banco = (string) config('database.connections.pgsql.database');

    // `_test` como palavra do nome: `oficialdata_test`, o da worktree (`oficialdata_test_wt_x`) e o de
    // cada processo do `--parallel` (`oficialdata_test_test_2`). Recusa `oficialdata` e `rfb`.
    if (! preg_match('/(^|_)test(_|$)/', $banco)) {
        throw new RuntimeException("Recusado: o banco de teste é `{$banco}`, sem `_test` no nome.");
    }

    // Sem transação (a conexão `rfb` é outra sessão e não veria o schema criado dentro dela), então
    // o que este arquivo cria em `users` fica commitado: 9 admins sobravam e multiplicavam os avisos
    // de todo teste seguinte da suíte. Marca d'água, e o `afterEach` apaga (contas e membros em cascata).
    $this->ultimoUsuario = (int) DB::table('users')->max('id');
    $this->schema = 'bases_t'.bin2hex(random_bytes(4));
    DB::connection('pgsql')->statement("create schema {$this->schema}");
    config([
        'database.connections.rfb.database' => $banco,
        'database.connections.rfb.search_path' => $this->schema,
    ]);
    DB::purge('rfb');
    (require base_path('database/migrations-rfb/2026_08_18_190000_criar_base_rfb.php'))->up();

    // A origem é rede: o painel lê o cache, e o teste o preenche.
    Cache::put('bases-locais:origem:pgfn', '2026_trimestre_03', 3600);
    Cache::put('bases-locais:origem:rfb_socios', '2026-09', 3600);
    Cache::put('bases-locais:origem:rfb_contatos', '2026-09', 3600);
    foreach (['pgfn', 'rfb_socios', 'rfb_contatos'] as $b) {
        Cache::forget("bases-locais:pedido:{$b}");
    }

    $this->admin = User::factory()->create(['is_admin' => true]);
});

afterEach(function () {
    DB::table('users')->where('id', '>', $this->ultimoUsuario)->delete();
    DB::purge('rfb');
    DB::connection('pgsql')->statement("drop schema if exists {$this->schema} cascade");
});

/** Uma base publicada: tabela + view + linha no ledger, como a carga real deixa. */
function basePublicada(string $ledger, string $tabela, string $view, string $versaoCol, string $versao, int $linhas): void
{
    $db = DB::connection('rfb');
    $db->statement("create table {$tabela} (x int)");
    $db->statement("create view {$view} as select * from {$tabela}");
    $db->table($ledger)->insert([
        $versaoCol => $versao, 'tabela' => $tabela, 'iniciada_em' => now()->subMinutes(20),
        'terminada_em' => now()->subMinutes(2), 'arquivos' => 3, 'linhas' => $linhas,
    ]);
}

it('só admin abre o painel', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/app/admin/bases-locais')->assertForbidden();
});

it('mostra versão carregada, versão nova na origem, a falha em vermelho e a próxima execução', function () {
    basePublicada('pgfn_carga', 'pgfn_inscricoes_c1', 'pgfn_inscricoes', 'trimestre', '2026_trimestre_02', 49702198);
    basePublicada('rfb_carga', 'socios_c8', 'socios', 'competencia', '2026-08', 28000000);
    DB::connection('rfb')->table('rfb_carga')->insert([
        'competencia' => '2026-09', 'tabela' => 'socios_c9', 'iniciada_em' => now()->subDays(10),
        'terminada_em' => now()->subDays(10), 'arquivos' => 10, 'linhas' => 0,
        'erro' => 'Download de `Socios0.zip` falhou em 6 faixa(s) após 3 tentativas.',
    ]);

    $this->actingAs($this->admin)->get('/app/admin/bases-locais')
        ->assertRedirect(route('app.admin.sistema'));
    $this->get(route('app.admin.sistema', ['verificar-base' => 'pgfn']))
        ->assertOk()
        ->assertSee('Dívida Ativa (PGFN)')
        ->assertSee('06/2026')                       // posição carregada
        ->assertSee('09/2026')                       // posição nova na origem
        ->assertSee('49.702.198')
        ->assertSee('Sócios (Receita)')
        ->assertSee('falhou em 6 faixa(s)')
        ->assertSee('Contatos do CNPJ (Receita)')
        ->assertSee('Nunca carregada')
        ->assertSee('Próxima Execução');
});

it('a próxima execução vem da MESMA agenda que o scheduler usa', function () {
    $agora = CarbonImmutable::parse('2026-09-25 12:00', config('app.timezone'));

    expect(AgendaCargas::proxima('pgfn', $agora)->format('Y-m-d H:i'))->toBe('2026-09-28 05:00')
        ->and(AgendaCargas::proxima('rfb_socios', $agora)->format('Y-m-d H:i'))->toBe('2026-10-15 03:00')
        ->and(AgendaCargas::cron('rfb_contatos'))->toBe('0 4 15 * *');
});

it('o botão grava um pedido para o scheduler e não aceita outro por cima', function () {
    $this->actingAs($this->admin)->post('/app/admin/bases-locais/pgfn/atualizar', ['forcar' => '1'])
        ->assertRedirect()->assertSessionHas('sucesso');

    $pedido = app(PedidosCarga::class)->pendente('pgfn');
    expect($pedido['forcar'])->toBeTrue()->and($pedido['user_id'])->toBe($this->admin->id);

    $this->actingAs($this->admin)->post('/app/admin/bases-locais/pgfn/atualizar')
        ->assertRedirect()->assertSessionHas('erro');
});

it('recusa pedido enquanto uma carga da mesma base está em andamento', function () {
    DB::connection('rfb')->table('pgfn_carga')->insert([
        'trimestre' => '2026_trimestre_03', 'tabela' => 'pgfn_inscricoes_c2', 'iniciada_em' => now()->subMinutes(5), 'arquivos' => 3,
    ]);

    $this->actingAs($this->admin)->post('/app/admin/bases-locais/pgfn/atualizar')
        ->assertRedirect()->assertSessionHas('erro');

    expect(app(PedidosCarga::class)->pendente('pgfn'))->toBeNull();
});

it('base desconhecida é 404, não pedido fantasma', function () {
    $this->actingAs($this->admin)->post('/app/admin/bases-locais/qualquer/atualizar')->assertNotFound();
});

it('cada base oferecida pelo painel possui rota de agendamento', function () {
    foreach (array_keys(\App\Services\BasesLocais\PainelBasesLocais::BASES) as $base) {
        $request = \Illuminate\Http\Request::create('/app/admin/bases-locais/'.$base.'/atualizar', 'POST');
        expect(app('router')->getRoutes()->match($request)->getName())->toBe('app.admin.bases-locais.atualizar');
    }
});

it('o scheduler atende o pedido UMA vez, com o comando e a opção certos, e guarda a saída', function () {
    $pedidos = app(PedidosCarga::class);
    $pedidos->pedir('rfb_socios', true, $this->admin->id);

    $chamadas = [];
    $executar = function (string $comando, array $opcoes) use (&$chamadas) {
        $chamadas[] = [$comando, $opcoes];

        return [0, 'Competência 2026-09 publicada: 28 linhas.'];
    };

    $pedidos->atender($executar);
    $pedidos->atender($executar);

    expect($chamadas)->toBe([['rfb:socios-sync', ['--forcar' => true]]])
        ->and($pedidos->pendente('rfb_socios'))->toBeNull()
        ->and($pedidos->ultimaSaida('rfb_socios')['saida'])->toContain('2026-09 publicada')
        ->and($pedidos->ultimaSaida('rfb_socios')['codigo'])->toBe(0);
});

it('lista pública: o pedido chama o comando compartilhado com o nome da lista', function () {
    $pedidos = app(PedidosCarga::class);
    Cache::forget('bases-locais:pedido:lista_ofac');
    $pedidos->pedir('lista_ofac', true, $this->admin->id);

    $chamadas = [];
    $pedidos->atender(function (string $comando, array $opcoes) use (&$chamadas) {
        $chamadas[] = [$comando, $opcoes];

        return [0, 'ofac: 18.950 linhas.'];
    });

    expect($chamadas)->toBe([['listas:sync', ['lista' => ['ofac'], '--forcar' => true]]]);
});

it('lista pública publicada aparece com a data da versão e o tamanho em MB', function () {
    $db = DB::connection('rfb');
    $db->statement('create table lista_onu_c7 (x int)');
    $db->statement('create view lista_onu as select * from lista_onu_c7');
    $db->table('lista_publica_carga')->insert([
        'lista' => 'onu', 'tabela' => 'lista_onu_c7', 'versao' => '2026-12-05', 'hash' => str_repeat('a', 64),
        'iniciada_em' => now()->subMinutes(3), 'terminada_em' => now()->subMinutes(2), 'bytes' => 2000000, 'linhas' => 1234,
    ]);

    $this->actingAs($this->admin)->get(route('app.admin.sistema'))
        ->assertOk()
        ->assertSee('Sanções ONU')
        ->assertSee('05/12/2026')
        ->assertSee('1.234')
        ->assertSee('MB')
        ->assertSee('Lista suja do trabalho escravo (MTE)');
});

it('PEP, União Europeia e Reino Unido têm horário na mesma agenda do scheduler', function (string $lista, string $cron) {
    expect(AgendaCargas::cron('lista_'.$lista))->toBe($cron);

    $eventos = array_values(array_filter(
        app(\Illuminate\Console\Scheduling\Schedule::class)->events(),
        fn ($e) => preg_match('/listas:sync \'?'.$lista.'\'?( |$)/', $e->command ?? '') === 1,
    ));

    expect($eventos)->toHaveCount(1)
        ->and($eventos[0]->expression)->toBe($cron);
})->with([
    'UE' => ['ue', '50 6 * * *'],
    'Reino Unido' => ['uk', '0 7 * * *'],
    'PEP, às segundas' => ['pep', '10 7 * * 1'],
]);

it('PEP, União Europeia e Reino Unido aparecem no painel com nome e origem, e aceitam pedido', function () {
    $db = DB::connection('rfb');
    $db->statement('create table lista_pep_c9 (x int)');
    $db->statement('create view lista_pep as select * from lista_pep_c9');
    $db->table('lista_publica_carga')->insert([
        'lista' => 'pep', 'tabela' => 'lista_pep_c9', 'versao' => '2026-10', 'hash' => str_repeat('b', 64),
        'iniciada_em' => now()->subMinutes(3), 'terminada_em' => now()->subMinutes(2), 'bytes' => 2500000, 'linhas' => 133773,
    ]);

    $this->actingAs($this->admin)->get(route('app.admin.sistema'))
        ->assertOk()
        ->assertSee('Pessoas expostas politicamente (CGU)')
        ->assertSee('Portal da Transparência')
        ->assertSee('10/2026')
        ->assertSee('133.773')
        ->assertSee('Sanções União Europeia')
        ->assertSee('Comissão Europeia')
        ->assertSee('Sanções Reino Unido')
        ->assertSee('governo britânico');

    foreach (['pep', 'ue', 'uk'] as $lista) {
        Cache::forget("bases-locais:pedido:lista_{$lista}");
        $this->actingAs($this->admin)->post("/app/admin/bases-locais/lista_{$lista}/atualizar")
            ->assertRedirect()->assertSessionHas('sucesso');
    }

    $chamadas = [];
    app(PedidosCarga::class)->atender(function (string $comando, array $opcoes) use (&$chamadas) {
        $chamadas[] = [$comando, $opcoes['lista']];

        return [0, 'ok'];
    });

    expect($chamadas)->toContain(['listas:sync', ['pep']], ['listas:sync', ['ue']], ['listas:sync', ['uk']]);
});
