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

it('mostra a trilha Home > Grupo > Tela na topbar', function () {
    $user = User::factory()->trialAtivo()->create();

    $topbar = topbarHtml(actingAs($user)->get('/app/clientes')->assertOk()->getContent());

    expect($topbar)->toContain('Home')
        ->toContain('Cadastros')
        ->toContain('Clientes');
});

it('resolve a trilha pelo destino mais específico e ignora id na URL', function () {
    // O rótulo do catálogo vem qualificado ("Clearance — Verificar Notas") porque no Ctrl+K ele
    // aparece solto; na trilha o grupo já é o crumb anterior e o prefixo cairia em duplicidade.
    expect(collect(Breadcrumb::trilha('/app/clearance/notas'))->pluck('rotulo')->all())
        ->toBe(['Home', 'Inteligência', 'Clearance — Verificar Notas']);

    // `/app/processos` casa por prefixo; o id não vira rótulo.
    expect(collect(Breadcrumb::trilha('/app/processos/123'))->pluck('rotulo')->all())
        ->toBe(['Home', 'Consultas', 'Processos']);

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

    expect(collect($trilha)->pluck('rotulo')->all())
        ->toBe(['Home', 'Consulta', 'Histórico', 'Lote 9']);
    expect($trilha[1]['href'])->toBe('/app/consultas');
    expect($trilha[2]['href'])->toBe('/app/consulta/historico');
    expect($trilha[3]['href'])->toBeNull();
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
    $trilha = Breadcrumb::trilha('/app/clearance/notas/historico');

    expect(collect($trilha)->pluck('rotulo')->all())
        ->toBe(['Home', 'Inteligência', 'Clearance — Verificar Notas', 'Histórico']);
    expect($trilha[0]['href'])->not->toBeNull();
    expect($trilha[1]['href'])->not->toBeNull();
    expect($trilha[2]['href'])->toBe('/app/clearance/notas');
    expect($trilha[3]['href'])->toBeNull();

    // E o negrito é só da tela atual — dois negritos não dizem onde a pessoa parou.
    $topbar = topbarHtml(actingAs($user)->get('/app/clientes')->assertOk()->getContent());

    expect(substr_count($topbar, 'topbar__trilha-atual'))->toBe(1);
    expect($topbar)->toContain('class="topbar__trilha-link">Cadastros</a>');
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
        ->toContain('>2</span>');
});

it('não repete o sino de alertas na sidebar', function () {
    $user = User::factory()->trialAtivo()->create();

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();
    $aside = substr($html, strpos($html, '<aside'), strpos($html, '</aside>') - strpos($html, '<aside'));

    expect($aside)->not->toContain('/app/alertas');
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

    // A raiz do console continua sendo a Visão Geral.
    expect(collect(\App\Support\Breadcrumb::trilha('/app/admin'))->pluck('rotulo')->all())
        ->toBe(['Home', 'Admin', 'Visão Geral']);
});

it('o JS da trilha recebe as telas do console, do mais longo ao mais curto', function () {
    $telas = \App\Support\AdminNav::telasParaTrilha();
    $tamanhos = array_map('strlen', array_keys($telas));

    expect($telas['/app/admin/usuarios'])->toBe('Contas')
        ->and($telas['/app/admin'])->toBe('Visão Geral')
        ->and($tamanhos)->toBe(collect($tamanhos)->sortDesc()->values()->all());
});

it('a tela que é a rota inicial não repete o grupo no rótulo', function () {
    $marketing = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_MARKETING]);

    // Pela REQUISIÇÃO, e não chamando Breadcrumb::trilha() direto: o atalho da rota inicial só
    // existe quando há AccountContext montado, que é o que diz qual É a rota inicial desta
    // pessoa. Sem contexto o cálculo cai no caminho comum e devolve três crumbs — verdadeiro
    // também, mas não é o que a tela renderiza.
    $html = actingAs($marketing)->get('/app/marketing')->assertOk()->getContent();

    // Só DENTRO da trilha: "Marketing — Clientes novos" é o nome legítimo no catálogo do Ctrl+K,
    // que a mesma página estampa em `window.topbarRegistro`.
    preg_match('/<nav class="topbar__trilha".*?<\/nav>/s', $html, $m);
    $trilha = preg_replace('/\s+/', ' ', strip_tags($m[0] ?? ''));

    expect($trilha)->toContain('Clientes novos')
        ->and($trilha)->not->toContain('Marketing — Clientes novos');
});
