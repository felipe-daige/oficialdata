<?php

use App\Models\Account;
use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
    config([
        'consulta_alvo.publico' => true,
        'advocacia.fontes_liberacao_por_conta' => ['titular_telefone', 'confirmacao_veicular'],
    ]);
});

function contaDoTourDe(User $dono, array $liberadas = []): Account
{
    $conta = Account::create(['owner_user_id' => $dono->id, 'nome' => 'Conta '.$dono->id]);
    $mapa = [];
    foreach ($liberadas as $chave) {
        $mapa[$chave] = ['em' => now()->toIso8601String(), 'por' => 1];
    }
    $conta->forceFill(['fontes_sensiveis_liberadas' => $mapa ?: null])->save();

    return $conta;
}

// ───────────────────────────────────────────── chips de entrada

it('conta sem liberacao ve telefone e placa com cadeado, imovel aberto', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $html = $this->actingAs($dono)->get('/app/consultas')->assertOk()->getContent();

    expect($html)->toMatch('/data-entrada="telefone"[^>]*data-bloqueada="1"/')
        ->toMatch('/data-entrada="placa"[^>]*data-bloqueada="1"/')
        ->not->toMatch('/data-entrada="imovel"[^>]*data-bloqueada/')
        ->toContain('id="ca-entrada-bloqueio"');
});

it('conta liberada so na placa mantem telefone trancado', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono, ['confirmacao_veicular']);

    $html = $this->actingAs($dono->fresh())->get('/app/consultas')->assertOk()->getContent();

    expect($html)->toMatch('/data-entrada="telefone"[^>]*data-bloqueada="1"/')
        ->not->toMatch('/data-entrada="placa"[^>]*data-bloqueada/');
});

it('admin ve todos os chips abertos', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $html = $this->actingAs($admin)->get('/app/consultas')->assertOk()->getContent();

    expect($html)->not->toContain('data-bloqueada="1"');
});

// ───────────────────────────────────────────── tour guiado

it('layout entrega ao tour os tours ja vistos pelo ator', function () {
    $dono = User::factory()->create(['is_admin' => false, 'dashboard_prefs' => ['tours' => ['consulta-alvos' => '2026-09-30T10:00:00-03:00']]]);
    contaDoTourDe($dono);

    $this->actingAs($dono)->get('/app/consultas')->assertOk()
        ->assertSee('window.toursVistos = ["consulta-alvos"]', false)
        ->assertSee('js/tour-guiado.js', false);
});

it('marcar tour como visto grava no ator e preserva a visao', function () {
    $dono = User::factory()->create(['is_admin' => false, 'dashboard_prefs' => ['visao' => 'advogado']]);
    contaDoTourDe($dono);

    $this->actingAs($dono)->postJson('/app/tour/consulta-alvos/visto')->assertOk()->assertJson(['success' => true]);

    $prefs = $dono->fresh()->dashboard_prefs;
    expect($prefs['visao'])->toBe('advogado')
        ->and($prefs['tours'])->toHaveKey('consulta-alvos');
});

it('marcar tour desconhecido responde 404 sem gravar', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $this->actingAs($dono)->postJson('/app/tour/qualquer-coisa/visto')->assertNotFound();

    expect($dono->fresh()->dashboard_prefs['tours'] ?? null)->toBeNull();
});

it('a etapa de fontes tem visto proprio, independente da etapa de alvos', function () {
    $dono = User::factory()->create(['is_admin' => false, 'dashboard_prefs' => ['tours' => ['consulta-alvos' => '2026-09-30T10:00:00-03:00']]]);
    contaDoTourDe($dono);

    $this->actingAs($dono)->postJson('/app/tour/consulta-alvos%3Afontes/visto')->assertOk();

    expect(\App\Support\ToursGuiados::vistosPor($dono->fresh()))->toBe(['consulta-alvos', 'consulta-alvos:fontes']);
});

// ───────────────────────────────────────────── virada: entradas seguem a flag

it('com a flag ligada, sidebar e ctrl+k levam ao fluxo por alvo', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $html = $this->actingAs($dono)->get('/app/consulta/historico')->assertOk()->getContent();
    $itens = collect(\App\Support\PaletteRegistry::build($dono));

    expect($html)->toMatch('#href="/app/consultas"\s+data-link\s+data-sidebar-group-item#')
        ->and($itens->firstWhere('label', 'Nova consulta')['href'])->toBe('/app/consultas')
        ->and($itens->firstWhere('label', 'Catálogo de consultas')['href'])->toBe('/app/consultas')
        ->and($itens->pluck('label'))->not->toContain('Nova consulta pelo alvo (piloto)');
});

it('com a flag desligada, quem nao e admin segue no fluxo antigo', function () {
    config(['consulta_alvo.publico' => false]);
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $html = $this->actingAs($dono)->get('/app/consulta/historico')->assertOk()->getContent();
    $itens = collect(\App\Support\PaletteRegistry::build($dono));

    expect($html)->toMatch('#href="/app/consultas"\s+data-link\s+data-sidebar-group-item#')
        ->not->toContain('href="/consultas"')
        ->and($itens->firstWhere('label', 'Nova consulta')['href'])->toBe('/app/consultas');
});

// ───────────────────────────────────────────── tela antiga: entrada sem parâmetro sai de cena

it('com a flag ligada, /app/consultas sem parametro desenha a etapa de alvos', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $this->actingAs($dono)->get('/app/consultas')->assertOk()
        ->assertSee('Quem você vai consultar?', false)
        ->assertSee('id="consulta-alvos"', false);
});

it('sem alvos retorna à entrada e com a flag desligada mantém o catálogo', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $this->actingAs($dono)->get('/app/consultas?fluxo=alvos')->assertRedirect('/app/consultas');

    config(['consulta_alvo.publico' => false]);
    $this->actingAs($dono)->get('/app/consultas')->assertOk();
});

it('a tela legada nova.blade e o ConsultaController::index nao existem mais', function () {
    expect(view()->exists('autenticado.consulta.nova'))->toBeFalse()
        ->and(method_exists(\App\Http\Controllers\Dashboard\ConsultaController::class, 'index'))->toBeFalse();
});

// ───────────────────────────────────────────── fase A: toda entrada antiga cai no fluxo por alvo

function carteiraDaVirada(User $u): array
{
    $cli = \App\Models\Cliente::forceCreate(['user_id' => $u->id, 'nome' => 'Horizonte', 'documento' => '11222333000181']);
    $par = \App\Models\Participante::forceCreate([
        'user_id' => $u->id, 'cliente_id' => donoTeste($u->id), 'documento' => '44555666000181',
        'razao_social' => 'Fornecedor Norte', 'tipo_documento' => 'PJ', 'origem_tipo' => 'MANUAL',
    ]);

    return [$cli, $par];
}

function destinoDe($resposta): array
{
    $url = parse_url($resposta->headers->get('Location'));
    parse_str($url['query'] ?? '', $q);

    return [$url['path'], $q];
}

it('?clientes= e ?participantes= viram alvos do fluxo novo, preservando a fonte', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);
    [$cli, $par] = carteiraDaVirada($dono);

    [$path, $q] = destinoDe($this->actingAs($dono)->get("/app/consultas?clientes={$cli->id}&participantes={$par->id}&fonte=cndt")->assertRedirect());

    expect($path)->toBe('/app/consultas')
        ->and($q['fluxo'])->toBe('alvos')
        ->and(explode(',', $q['alvo']))->toBe(["cliente:{$cli->id}", "participante:{$par->id}"])
        ->and($q['fonte'])->toBe('cndt')
        ->and($q)->not->toHaveKeys(['clientes', 'participantes']);
});

it('?alvo= sem fluxo ganha fluxo=alvos e mantem os campos do imovel', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);
    [$cli] = carteiraDaVirada($dono);

    [, $q] = destinoDe($this->actingAs($dono)->get("/app/consultas?alvo=cliente:{$cli->id}&imovel_matricula=123&imovel_uf=SP")->assertRedirect());

    expect($q)->toMatchArray(['fluxo' => 'alvos', 'alvo' => "cliente:{$cli->id}", 'imovel_matricula' => '123', 'imovel_uf' => 'SP']);
});

it('?documento= da carteira vira o alvo correspondente', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);
    [, $par] = carteiraDaVirada($dono);

    [$path, $q] = destinoDe($this->actingAs($dono)->get('/app/consultas?documento=44.555.666/0001-81&fonte=cnd_federal')->assertRedirect());

    expect($path)->toBe('/app/consultas')
        ->and($q)->toMatchArray(['fluxo' => 'alvos', 'alvo' => "participante:{$par->id}", 'fonte' => 'cnd_federal'])
        ->and($q)->not->toHaveKey('documento');
});

it('?documento= fora da carteira abre a etapa de alvos com o documento e a fonte', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    // Desde 26/11/2026 a tradução já é a própria URL: a etapa de alvos é desenhada sem redirecionar.
    $html = $this->actingAs($dono)->get('/app/consultas?documento=99888777000166&fonte=cndt')->assertOk()->getContent();

    expect($html)->toContain('data-documento-inicial="99888777000166"')
        ->toContain('data-repasse="fonte=cndt"');
});

it('so ?fonte= sem alvo abre a etapa de alvos levando a fonte', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $html = $this->actingAs($dono)->get('/app/consultas?fonte=cndt&kit=diligencia')->assertOk()->getContent();

    expect($html)->toContain('id="consulta-alvos"')
        ->toContain('data-repasse="fonte=cndt&amp;kit=diligencia"');
});

it('alvo de outra conta nao atravessa a traducao', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);
    $outro = User::factory()->create();
    [$alheio] = carteiraDaVirada($outro);

    [$path, $q] = destinoDe($this->actingAs($dono)->get("/app/consultas?clientes={$alheio->id}")->assertRedirect());

    expect($path)->toBe('/app/consultas')->and($q)->toBe([]);
});

it('a etapa de alvos repassa documento e fontes para a tela e para o Escolher fontes', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $html = $this->actingAs($dono)->get('/app/consultas?documento=99888777000166&fonte=cndt&kit=diligencia')->assertOk()->getContent();

    expect($html)->toContain('data-documento-inicial="99888777000166"')
        ->toContain('data-repasse="fonte=cndt&amp;kit=diligencia"');
});

// ───────────────────────────────────────────── fase B1: contratar monitoramento pelo alvo

it('contratar monitoramento sem parametro abre a etapa de alvos em modo monitoramento', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    [$path, $q] = destinoDe($this->actingAs($dono)->get('/app/monitoramento/contratar')->assertRedirect());

    expect($path)->toBe('/app/consultas')->and($q)->toBe(['modo' => 'monitoramento']);
});

it('monitorar esta selecao cai direto na etapa de fontes com a frequencia', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);
    [$cli] = carteiraDaVirada($dono);

    [$path, $q] = destinoDe($this->actingAs($dono)->get("/app/monitoramento/contratar?alvo=cliente:{$cli->id}&fonte=cndt&frequencia=mensal")->assertRedirect());

    expect($path)->toBe('/app/consultas')
        ->and($q)->toMatchArray(['fluxo' => 'alvos', 'alvo' => "cliente:{$cli->id}", 'fonte' => 'cndt', 'frequencia' => 'mensal', 'modo' => 'monitoramento']);
});

it('a etapa de fontes em modo monitoramento traz a frequencia; a consulta avulsa nao', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);
    [$cli] = carteiraDaVirada($dono);

    $mon = $this->actingAs($dono)->get("/app/consultas?fluxo=alvos&modo=monitoramento&alvo=cliente:{$cli->id}")->assertOk()->getContent();
    $avulsa = $this->actingAs($dono)->get("/app/consultas?fluxo=alvos&alvo=cliente:{$cli->id}")->assertOk()->getContent();

    expect($mon)->toContain('data-fluxo-alvos="1"')->toContain('data-modo-monitoramento="1"')->toContain('name="consulta-frequencia"')
        ->and($avulsa)->toContain('data-modo-monitoramento="0"')->not->toContain('name="consulta-frequencia"');
});

it('com a flag desligada o contratar segue no layout de sempre', function () {
    config(['consulta_alvo.publico' => false]);
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $this->actingAs($dono)->get('/app/monitoramento/contratar')->assertOk()->assertSee('data-modo-monitoramento="1"', false);
});

it('a etapa alvos mostra o que ja foi consultado e repete pelo atalho', function () {
    $js = file_get_contents(public_path('js/consulta-alvos.js'));
    $blade = file_get_contents(resource_path('views/autenticado/consulta/alvos.blade.php'));

    expect($blade)->toContain('<div id="ca-ja" aria-live="polite"></div>');
    expect(strpos($blade, 'id="ca-ja"'))->toBeLessThan(strpos($blade, 'id="ca-previa"'));
    expect($js)
        ->toContain("'Você já consultou'")
        ->toContain('if (seq !== seqJa) return;')
        ->toContain("sessionStorage.setItem(chaveRascunho + ':entrada'")
        ->toContain("sessionStorage.setItem(chaveRascunho + ':dados'")
        ->toContain("'/app/consultas?fluxo=alvos&alvo=' + encodeURIComponent(ref)");
});

// Revisão final (2026-10-06): "Consultar de novo" só grava `:dados` de IMÓVEL e por merge — telefone,
// e-mail e placa não saem da memória da página (decisão LGPD de `CAMPOS_RASCUNHO`), e regravar a
// chave inteira apagava o imóvel salvo de outro alvo. Limpar o campo também limpa o bloco.
it('consultar de novo grava so o imovel, com merge, e limpar o campo limpa o bloco', function () {
    $js = file_get_contents(public_path('js/consulta-alvos.js'));
    preg_match('/function repetirJa\(g\) \{(.*?)\n        \}\n/s', $js, $m);
    $corpo = $m[1] ?? '';

    expect($corpo)->toContain("if (g.tipo === 'matricula') {")
        ->toContain("JSON.parse(sessionStorage.getItem(chaveRascunho + ':dados') || 'null')")
        ->not->toContain('var porAlvo = {}; porAlvo[ref] = g.dados || {};');

    preg_match('/function limparCampo\(\) \{(.*?)\n        \}\n/s', $js, $l);
    expect($l[1] ?? '')->toContain('limparJa();');
});
