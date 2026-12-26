<?php

use App\Models\Novidade;
use App\Models\User;
use App\Support\Breadcrumb;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * Topbar autenticada: trilha, saldo, tour, novidades, alertas e atalho do perfil.
 * O algoritmo da trilha tem gêmeo em `public/js/topbar.js` (o SPA troca só o `#app`) — quando
 * uma regra mudar aqui, ela muda lá.
 */
function topbarHtml(string $html): string
{
    $ini = strpos($html, '<header class="topbar"');
    expect($ini)->not->toBeFalse();

    $fim = strpos($html, '</header>', $ini);
    expect($fim)->not->toBeFalse();

    return substr($html, $ini, $fim - $ini);
}

it('exibe o plano sem trilha de navegação no header', function () {
    $user = User::factory()->trialAtivo()->create();

    $topbar = topbarHtml(actingAs($user)->get('/app/clientes')->assertOk()->getContent());

    expect($topbar)->toContain('data-topbar-plano-resumo')
        ->not->toContain('data-topbar-trilha')
        ->not->toContain('Home');
});

it('resolve a trilha pelo destino mais específico e ignora id na URL', function () {
    // `/app/processos` casa por prefixo; o id não vira rótulo.
    expect(collect(Breadcrumb::trilha('/app/processos/123'))->pluck('rotulo')->all())
        ->toBe(['Home', 'Processos', 'Monitorados']);

    // Caminho sem destino registrado ainda diz onde a pessoa está.
    expect(collect(Breadcrumb::trilha('/app/consulta/planos'))->pluck('rotulo')->all())
        ->toBe(['Home', 'Consulta', 'Planos']);
});

it('a trilha do resultado de consulta volta pelo histórico e nomeia o lote', function () {
    $user = User::factory()->trialAtivo()->create();
    actingAs($user);

    // `/app/consulta/lote/{id}` não casa destino nenhum do catálogo, e a humanização por
    // segmentos entregava "Consulta › Lote": muda sobre QUAL lote e sem volta para a lista —
    // que era o link "Histórico de consultas" no cabeçalho da view, removido em 2026-09-07.
    $trilha = Breadcrumb::trilha('/app/consulta/lote/9');
    expect(collect($trilha)->pluck('rotulo')->all())->toBe(['Home', 'Histórico', 'Lote 9']);
    expect($trilha[1]['href'])->toBe('/app/consulta/historico');
    expect($trilha[2]['href'])->toBeNull();
});

it('não repete o grupo no rótulo da tela', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    actingAs($admin);

    // Catálogo tem "Admin — Novidades"; a trilha não pode virar "Admin › Admin — Novidades".
    expect(collect(Breadcrumb::trilha('/app/admin/novidades'))->pluck('rotulo')->all())
        ->toBe(['Home', 'Admin', 'Novidades']);
});

it('a trilha nunca deixa o último item clicável', function () {
    foreach (['/app/dashboard', '/app/clientes', '/app/consulta/lote/9'] as $caminho) {
        $trilha = Breadcrumb::trilha($caminho);
        expect(end($trilha)['href'])->toBeNull();
    }
});

it('todo crumb do caminho de volta é clicável, só a tela atual não', function () {
    $user = User::factory()->trialAtivo()->create();
    actingAs($user);

    // Tela de detalhe: o crumb da LISTA volta para a lista, e o grupo volta para a primeira
    // tela dele. Trilha que só informa obriga a pessoa a caçar o caminho de volta na sidebar.
    $trilha = Breadcrumb::trilha('/app/processos/acervo/historico');

    expect(collect($trilha)->pluck('rotulo')->all())
        ->toBe(['Home', 'Processos', 'Acervo', 'Histórico']);
    expect($trilha[0]['href'])->not->toBeNull();
    expect($trilha[1]['href'])->not->toBeNull();
    expect($trilha[2]['href'])->toBe('/app/processos/acervo');
    expect($trilha[3]['href'])->toBeNull();

    // E o negrito é só da tela atual — dois negritos não dizem onde a pessoa parou.
    $topbar = topbarHtml(actingAs($user)->get('/app/clientes')->assertOk()->getContent());

    expect($topbar)->not->toContain('topbar__trilha-atual')
        ->not->toContain('topbar__trilha-link');
});

it('traz saldo, tour, novidades, alertas e atalho do perfil', function () {
    $user = User::factory()->trialAtivo()->create();
    Cache::put("topbar:alertas_ativos:{$user->id}", 2, 60);

    $topbar = topbarHtml(actingAs($user)->get('/app/dashboard')->assertOk()->getContent());

    expect($topbar)->toContain('data-topbar-saldo')
        ->toContain('href="/app/saldo"')
        ->toContain('data-topbar-tour')
        ->toContain('data-topbar-novidades-btn')
        ->toContain('data-topbar-alertas')
        ->toContain('href="/app/perfil"')
        ->toContain('data-topbar-plano-resumo')
        ->toContain('>2</span>');
});

it('não repete o sino de alertas na sidebar', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();
    $aside = substr($html, strpos($html, '<aside'), strpos($html, '</aside>') - strpos($html, '<aside'));

    expect($aside)->not->toContain('/app/alertas');
});

it('busca as cotas atuais do plano sem cache compartilhado', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    $user = User::factory()->trialAtivo()->create(['trial_source' => 'trial_empresarial_admin']);

    actingAs($user)->get('/app/conta/resumo-plano', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertSee('Plano Trial')
        // Trial do Escritório (09/12/2026) na cota diária: 75 por dia, sem "ordinárias".
        // Selo de consumo (24/12/2026): as usadas sobre o total, com o nome do eixo.
        ->assertSee('0/75')
        ->assertSee('0 de 75 Usadas Hoje')
        ->assertSee('data-palavra="Consultas"', false)
        ->assertDontSee('ordinárias')
        ->assertHeader('Cache-Control', 'max-age=0, no-cache, no-store, private');
});

it('permite ao leitor ver o plano do dono sem oferecer acesso à cobrança', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    $owner = User::factory()->trialAtivo()->create(['trial_source' => 'trial_empresarial_admin']);
    $membership = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($owner);
    $reader = User::factory()->create();
    \App\Models\AccountMember::create([
        'account_id' => $membership->account_id,
        'user_id' => $reader->id,
        'papel' => \App\Models\AccountMember::PAPEL_LEITURA,
        'permissoes' => [],
        'entrou_em' => now(),
    ]);

    actingAs($reader)->get('/app/conta/resumo-plano', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertSee('Plano Trial')
        // Trial do Escritório (09/12/2026) na cota diária: 75 por dia, sem "ordinárias".
        ->assertSee('0/75')
        ->assertSee('0 de 75 Usadas Hoje')
        ->assertDontSee('ordinárias')
        ->assertDontSee('href="'.route('app.saldo').'"', false);
});

it('🔴 acordo vigente vence o trial no nome e só a cota de consultas vira ordinárias', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    $this->seed(\Database\Seeders\PlanoPersonalizadoSeeder::class);
    // Trial antigo ainda ativo por baixo: planFor() entrega o acordo, e o header dizia "Trial".
    $user = User::factory()->trialAtivo()->create(['trial_source' => 'landing_signup']);
    \App\Models\AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => \App\Models\SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
        'iniciada_em' => now()->subDay(),
        'acordo_personalizado' => \App\Support\Consultas\AcordoComercial::condicoesDaOferta('empresarial')
            + ['termina_em' => now()->addMonth()->toIso8601String(), 'cobranca' => 'administrativa'],
    ]);

    actingAs($user)->get('/app/conta/resumo-plano', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertSee('Plano Empresarial')
        ->assertDontSee('Plano Trial')
        // Selo de consumo (24/12/2026): o nome do eixo e as usadas; o período do acordo vai na dica.
        ->assertSee('0/480')
        ->assertSee('0 de 480 Usadas no Mês')
        ->assertDontSee('consultas e certidões livres');
});

it('exige login para consultar as cotas no header', function () {
    $this->getJson('/app/conta/resumo-plano')->assertUnauthorized();
});

it('badge do foguete conta só o que a pessoa não leu', function () {
    $user = User::factory()->trialAtivo()->create();

    Novidade::create(['titulo' => 'Fonte nova', 'resumo' => 'CND estadual do RS', 'tipo' => 'novidade', 'publicado_em' => now()]);
    Novidade::create(['titulo' => 'Rascunho', 'resumo' => 'ainda não', 'tipo' => 'novidade', 'publicado_em' => null]);

    expect(Novidade::badgePara($user))->toBe(1);

    actingAs($user)->postJson('/app/novidades/lidas')->assertOk()->assertJson(['nao_lidas' => 0]);

    expect(Novidade::badgePara($user->fresh()))->toBe(0);
});

it('novidade publicada antes do cadastro não vira badge de quem acabou de chegar', function () {
    $user = User::factory()->trialAtivo()->create(['created_at' => now()]);

    Novidade::create([
        'titulo' => 'História antiga',
        'resumo' => 'publicada semana passada',
        'tipo' => 'melhoria',
        'publicado_em' => now()->subWeek(),
    ]);

    expect(Novidade::badgePara($user))->toBe(0);
});

it('painel de novidades devolve só o publicado, do mais novo pro mais velho', function () {
    $user = User::factory()->trialAtivo()->create();

    Novidade::create(['titulo' => 'Antiga', 'resumo' => 'a', 'tipo' => 'novidade', 'publicado_em' => now()->subDay()]);
    Novidade::create(['titulo' => 'Recente', 'resumo' => 'b', 'tipo' => 'correcao', 'publicado_em' => now()]);
    Novidade::create(['titulo' => 'Rascunho', 'resumo' => 'c', 'tipo' => 'novidade', 'publicado_em' => null]);

    $itens = actingAs($user)->getJson('/app/novidades')->assertOk()->json('itens');

    expect($itens)->toHaveCount(2)
        ->and($itens[0]['titulo'])->toBe('Recente')
        ->and($itens[1]['titulo'])->toBe('Antiga')
        ->and($itens[0]['nao_lida'])->toBeTrue();
});

it('no console a trilha nomeia a TELA, não a Visão Geral', function () {
    actingAs(User::factory()->create(['is_admin' => true]));

    // O prefixo mais longo que casa /app/admin/pendencias é /app/admin, cujo rótulo no catálogo é
    // "Admin — Visão Geral". Sem o caso do console, a trilha dizia que Pendências fica DENTRO da
    // Visão Geral.
    expect(collect(\App\Support\Breadcrumb::trilha('/app/admin/pendencias'))->pluck('rotulo')->all())
        ->toBe(['Home', 'Admin', 'Pendências']);

    expect(collect(\App\Support\Breadcrumb::trilha('/app/admin/certidoes-quarentena'))->pluck('rotulo')->all())
        ->toBe(['Home', 'Admin', 'Certidões por e-mail']);

    // Tela de detalhe: o id não é rótulo, e o grupo resolve para a folha certa.
    expect(collect(\App\Support\Breadcrumb::trilha('/app/admin/usuarios/571'))->pluck('rotulo')->all())
        ->toBe(['Home', 'Admin', 'Contas']);

    // A raiz do console é a Central.
    expect(collect(\App\Support\Breadcrumb::trilha('/app/admin'))->pluck('rotulo')->all())
        ->toBe(['Home', 'Admin', 'Central']);
    expect(collect(\App\Support\Breadcrumb::trilha('/app/admin/central'))->pluck('rotulo')->all())
        ->toBe(['Home', 'Admin', 'Central']);
});

it('o JS da trilha recebe as telas do console, do mais longo ao mais curto', function () {
    $telas = \App\Support\AdminNav::telasParaTrilha();
    $tamanhos = array_map('strlen', array_keys($telas));

    // A Central antiga mora em /app/admin/central; /app/admin é o Hoje do admin novo, fora do console.
    expect($telas['/app/admin/usuarios'])->toBe('Contas')
        ->and($telas['/app/admin/central'])->toBe('Central')
        ->and($telas)->not->toHaveKey('/app/admin')
        ->and($tamanhos)->toBe(collect($tamanhos)->sortDesc()->values()->all());
});

it('também remove a trilha do header do console de marketing', function () {
    $marketing = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_MARKETING]);
    $html = topbarHtml(actingAs($marketing)->get('/app/marketing')->assertOk()->getContent());
    expect($html)->not->toContain('data-topbar-trilha')->not->toContain('data-topbar-plano-resumo')
        ->toContain('Relacionamento com clientes');
});

it('a trilha dos cálculos respeita o fluxo e volta para cálculos', function (string $url, string $rotulo) {
    actingAs(User::factory()->trialAtivo()->create());
    $trilha = Breadcrumb::trilha($url);
    expect(array_column($trilha, 'rotulo'))->toBe(['Home', 'Cálculos', $rotulo])
        ->and($trilha[1]['href'])->toBe('/app/calculos')
        ->and($trilha[2]['href'])->toBeNull();
})->with([
    ['/app/atualizacao-judicial/novo?fluxo=sentenca', 'Cumprimento de sentença'],
    ['/app/atualizacao-judicial/novo?fluxo=atualizacao&processo=12', 'Atualizar um valor'],
    ['/app/atualizacao-judicial/novo', 'Atualização judicial'],
    ['/app/atualizacao-judicial/novo?fluxo=invalido', 'Atualização judicial'],
    ['/app/atualizacao-judicial/123', 'Atualização judicial'],
    ['/app/custo-processo/novo', 'Novo cálculo de custo de processo'],
]);

it('o header dos cálculos mostra o plano sem repetir o título da tela', function () {
    $html = topbarHtml(actingAs(User::factory()->trialAtivo()->create())
        ->get('/app/atualizacao-judicial/novo?fluxo=atualizacao')->assertOk()->getContent());
    expect($html)->toContain('data-topbar-plano-resumo')->not->toContain('data-topbar-trilha');
});

it('a lista de cálculos tem somente Home e Cálculos na trilha', function () {
    actingAs(User::factory()->trialAtivo()->create());
    $trilha = Breadcrumb::trilha('/app/calculos?tipo=atualizacao');

    expect(array_column($trilha, 'rotulo'))->toBe(['Home', 'Cálculos'])
        ->and($trilha[1]['href'])->toBeNull();
});

/** A faixa móvel do topo, até o header do desktop que vem logo depois dela. */
function topbarMovelHtml(string $html): string
{
    $ini = strpos($html, '<div class="mobile-auth-topbar">');
    expect($ini)->not->toBeFalse();

    return substr($html, $ini, strpos($html, '<header class="topbar"', $ini) - $ini);
}

it('no celular o plano sai da faixa do topo e mora no topo do menu lateral', function () {
    // Faixa móvel em UMA linha (2026-10-26): ela é sticky em toda tela e ocupava ~121 px de 844.
    $html = actingAs(User::factory()->trialAtivo()->create())->get('/app/clientes')->assertOk()->getContent();

    $menu = substr($html, strpos($html, 'sidebar__plano-movel'), 1500);

    expect(topbarMovelHtml($html))->not->toContain('data-topbar-plano-resumo')
        ->and($menu)->toContain('data-topbar-plano-resumo')->toContain('topbar__plano-nome')
        // O header do desktop continua com o próprio resumo.
        ->and(topbarHtml($html))->toContain('data-topbar-plano-resumo');
});

it('o console administrativo nao ganha plano no menu do celular', function () {
    $html = actingAs(User::factory()->create(['is_admin' => true]))->get('/app/admin/analytics')->assertOk()->getContent();

    expect($html)->not->toContain('sidebar__plano-movel');
});

it('a faixa movel recolhe ao rolar para baixo e volta ao subir', function () {
    $js = file_get_contents(public_path('js/topbar.js'));
    $css = file_get_contents(public_path('css/layout-canonico.css'));

    expect($js)->toContain("'mobile-auth-topbar--recolhida'")
        ->and($js)->toContain("addEventListener('scroll'")
        ->and($css)->toContain('.mobile-auth-topbar--recolhida');
});
