<?php

use App\Models\Alerta;
use App\Models\EprocDistribuicao;
use App\Models\RadarDistribuicao;
use App\Models\User;
use App\Notifications\RadarDistribuicaoNotification;
use App\Services\Monitoramento\RadarDistribuicaoService;
use App\Support\NomeParte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/**
 * Radar de distribuição (2026-10-19): processo NOVO do eproc do TJSP por tema (classe/assunto) e
 * região (localidade/órgão), lido do índice da Lista de Distribuição. Só admin na fase de teste.
 * Doc: docs/produtos/radar-distribuicao/README.md
 */
function radarDist(array $campos = []): EprocDistribuicao
{
    $d = EprocDistribuicao::create(array_merge([
        'tribunal' => '8.26', 'grau' => 1, 'numero_cnj' => (string) random_int(10_000_000, 99_999_999).'320268260100',
        'classe' => 'Recuperação Judicial', 'assunto' => 'Concurso de Credores',
        'localidade' => 'São Paulo - Central Cível', 'orgao' => '1ª Vara de Falências e Recuperações Judiciais - Foro Central Cível',
        'distribuido_em' => now()->addHour(), 'dia_lista' => now('America/Sao_Paulo')->toDateString(),
    ], $campos));
    $d->partes()->create(['polo' => 'ativo', 'papel' => 'AUTOR', 'nome' => 'ACME INDUSTRIA LTDA', 'nome_normalizado' => NomeParte::normalizar('ACME INDUSTRIA LTDA')]);

    return $d;
}

function radarCriar(User $user, array $campos = []): RadarDistribuicao
{
    return RadarDistribuicao::create(array_merge([
        'user_id' => $user->id, 'nome' => 'RJ em SP', 'tribunal' => '8.26',
        'classes' => ['Recuperação Judicial'], 'graus' => [1], 'ativo' => true, 'desde' => now(),
    ], $campos));
}

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('acha processo novo do tema e da região e ignora o resto', function () {
    $radar = radarCriar($this->admin, ['localidades' => ['São Paulo - Central Cível']]);
    $certo = radarDist();
    radarDist(['classe' => 'Falência de Empresários, Sociedades Empresáriais, Microempresas e Empresas de Pequeno Porte']);
    radarDist(['localidade' => 'Campinas']);
    radarDist(['distribuido_em' => now()->subDay()]); // antes de o radar existir

    $novos = app(RadarDistribuicaoService::class)->varrer();

    expect($novos)->toBe(1)
        ->and($radar->achados()->pluck('eproc_distribuicao_id')->all())->toBe([$certo->id]);
});

it('não duplica o achado nem reavisa na varredura seguinte', function () {
    $radar = radarCriar($this->admin);
    radarDist();

    $servico = app(RadarDistribuicaoService::class);
    expect($servico->varrer())->toBe(1)->and($servico->varrer())->toBe(0)
        ->and($radar->achados()->count())->toBe(1);

    Notification::assertSentToTimes($this->admin, RadarDistribuicaoNotification::class, 1);
});

it('avisa uma vez por varredura com todos os processos novos e registra o alerta', function () {
    $radar = radarCriar($this->admin);
    radarDist();
    radarDist();

    app(RadarDistribuicaoService::class)->varrer();

    Notification::assertSentTo($this->admin, RadarDistribuicaoNotification::class,
        fn (RadarDistribuicaoNotification $n) => count($n->itens) === 2 && $n->radarId === $radar->id);

    $alerta = Alerta::where('user_id', $this->admin->id)->where('tipo', 'radar_distribuicao')->sole();
    expect($alerta->titulo)->toContain('2 processos novos')
        ->and($alerta->severidade)->toBe('baixa')
        ->and($radar->achados()->whereNull('notificado_em')->count())->toBe(0);
});

it('aplica assunto, órgão e grau quando informados', function () {
    radarCriar($this->admin, ['assuntos' => ['Concurso de Credores'], 'orgao_contem' => 'falências', 'graus' => [2]]);
    $certo = radarDist(['grau' => 2]);
    radarDist(['grau' => 1]);
    radarDist(['grau' => 2, 'assunto' => 'Administração judicial']);
    radarDist(['grau' => 2, 'orgao' => 'Vara Reg. Comp. Empresarial']);

    app(RadarDistribuicaoService::class)->varrer();

    expect(RadarDistribuicao::sole()->achados()->pluck('eproc_distribuicao_id')->all())->toBe([$certo->id]);
});

it('não varre radar de quem não é admin enquanto o teste for só de admin', function () {
    $cliente = User::factory()->create(['is_admin' => false]);
    radarCriar($cliente);
    radarDist();

    expect(app(RadarDistribuicaoService::class)->varrer())->toBe(0);
    Notification::assertNothingSent();
});

it('radar pausado não varre', function () {
    radarCriar($this->admin, ['ativo' => false]);
    radarDist();

    expect(app(RadarDistribuicaoService::class)->varrer())->toBe(0);
});

it('a prévia conta os últimos 30 dias mesmo antes da criação do radar', function () {
    radarDist(['distribuido_em' => now()->subDays(5), 'dia_lista' => now()->subDays(5)->toDateString()]);
    radarDist(['distribuido_em' => now()->subDays(40), 'dia_lista' => now()->subDays(40)->toDateString()]);
    radarDist(['classe' => 'Despejo']);
    radarDist();

    $previa = app(RadarDistribuicaoService::class)->previa(['classes' => ['Recuperação Judicial'], 'graus' => [1]]);

    expect($previa['total'])->toBe(2)->and($previa['itens'])->toHaveCount(2);
});

it('a tela é só de admin', function () {
    $cliente = User::factory()->create(['is_admin' => false]);

    $this->actingAs($cliente)->get('/app/processos/radar')->assertNotFound();
    $this->actingAs($cliente)->post('/app/processos/radar', ['nome' => 'x', 'classes' => ['Recuperação Judicial']])->assertNotFound();
});

it('admin cria o radar com tema obrigatório e região opcional', function () {
    radarDist();

    // Sem KPIs nem cabeçalho introdutório: a tela abre direto na lista e no formulário.
    $this->actingAs($this->admin)->get('/app/processos/radar')->assertOk()
        ->assertSee('Meus radares')->assertSee('Novo radar')->assertDontSee('<h1>Radar de distribuição', false);
    $this->actingAs($this->admin)->get('/app/processos/radar/novo')->assertOk()
        ->assertSee('SP · TJSP · eproc: cobertura parcial')->assertSee('Selecionar cobertura');

    $this->actingAs($this->admin)->post('/app/processos/radar', ['nome' => 'Sem tema', 'uf' => 'SP'])
        ->assertSessionHasErrors('classes');

    $this->actingAs($this->admin)->post('/app/processos/radar', [
        'nome' => 'RJ na capital', 'uf' => 'SP', 'classes' => ['Recuperação Judicial'],
        'localidades' => ['São Paulo - Central Cível'], 'graus' => [1],
    ])->assertRedirect();

    $radar = RadarDistribuicao::sole();
    expect($radar->user_id)->toBe($this->admin->id)
        ->and($radar->classes)->toBe(['Recuperação Judicial'])
        ->and($radar->localidades)->toBe(['São Paulo - Central Cível'])
        ->and($radar->tribunal)->toBe('8.26')
        ->and($radar->desde)->not->toBeNull();
});

it('recusa radar sem cobertura ou com UF indisponível, mesmo em requisição manual', function () {
    radarDist();
    $base = ['nome' => 'RJ', 'classes' => ['Recuperação Judicial']];

    $this->actingAs($this->admin)->post('/app/processos/radar', $base)->assertSessionHasErrors('uf');
    $this->actingAs($this->admin)->post('/app/processos/radar', $base + ['uf' => 'RJ'])->assertSessionHasErrors('uf');
    $this->actingAs($this->admin)->post('/app/processos/radar', $base + ['uf' => 'sp'])->assertSessionHasNoErrors();

    expect(RadarDistribuicao::count())->toBe(1);
});

it('edita os filtros para as próximas varreduras sem apagar achados nem reavisar', function () {
    $radar = radarCriar($this->admin, ['desde' => now()->subDay(), 'created_at' => now()->subDay()]);
    $antigo = radarDist();
    $servico = app(RadarDistribuicaoService::class);
    $servico->varrer();
    Notification::assertSentToTimes($this->admin, RadarDistribuicaoNotification::class, 1);

    // Distribuído antes da edição, com a classe nova: não pode virar achado retroativo.
    radarDist(['classe' => 'Falência de Empresários, Sociedades Empresáriais, Microempresas e Empresas de Pequeno Porte', 'distribuido_em' => now()->subMinutes(30)]);

    $this->actingAs($this->admin)->put("/app/processos/radar/{$radar->id}", [
        'nome' => 'Insolvência', 'uf' => 'SP',
        'classes' => ['Recuperação Judicial', 'Falência de Empresários, Sociedades Empresáriais, Microempresas e Empresas de Pequeno Porte'],
        'graus' => [1, 2],
    ])->assertRedirect("/app/processos/radar/{$radar->id}");

    $radar->refresh();
    expect($radar->nome)->toBe('Insolvência')->and($radar->graus)->toBe([1, 2])
        ->and($radar->desde->greaterThan(now()->subMinute()))->toBeTrue()
        ->and($radar->achados()->pluck('eproc_distribuicao_id')->all())->toBe([$antigo->id]);

    $depois = radarDist(['classe' => 'Falência de Empresários, Sociedades Empresáriais, Microempresas e Empresas de Pequeno Porte', 'grau' => 2]);
    expect($servico->varrer())->toBe(1)
        ->and($radar->achados()->pluck('eproc_distribuicao_id')->sort()->values()->all())->toBe(collect([$antigo->id, $depois->id])->sort()->values()->all());

    // O segundo aviso leva só o processo novo: o achado antigo já tinha sido avisado.
    Notification::assertSentToTimes($this->admin, RadarDistribuicaoNotification::class, 2);
    Notification::assertSentTo($this->admin, RadarDistribuicaoNotification::class,
        fn (RadarDistribuicaoNotification $n) => count($n->itens) === 1 && $n->itens[0]['id'] === $depois->id);
});

it('trocar só o nome não muda a vigência dos filtros', function () {
    radarDist();
    $desde = now()->subDays(2)->startOfSecond();
    $radar = radarCriar($this->admin, ['desde' => $desde]);

    $this->actingAs($this->admin)->put("/app/processos/radar/{$radar->id}", [
        'nome' => 'Outro nome', 'uf' => 'SP', 'classes' => ['Recuperação Judicial'], 'graus' => [1],
    ])->assertRedirect();

    expect($radar->fresh()->nome)->toBe('Outro nome')
        ->and($radar->fresh()->desde->equalTo($desde))->toBeTrue();
});

it('editar e aplicar cobertura são só do dono e só de quem tem acesso', function () {
    radarDist();
    $radar = radarCriar($this->admin);
    $outroAdmin = User::factory()->create(['is_admin' => true]);
    $cliente = User::factory()->create(['is_admin' => false]);
    $dados = ['nome' => 'X', 'uf' => 'SP', 'classes' => ['Recuperação Judicial']];

    $this->actingAs($outroAdmin)->get("/app/processos/radar/{$radar->id}/editar")->assertNotFound();
    $this->actingAs($outroAdmin)->put("/app/processos/radar/{$radar->id}", $dados)->assertNotFound();
    $this->actingAs($outroAdmin)->patch("/app/processos/radar/{$radar->id}/cobertura", ['uf' => 'SP'])->assertNotFound();
    $this->actingAs($cliente)->get('/app/processos/radar/novo')->assertNotFound();
    $this->actingAs($cliente)->put("/app/processos/radar/{$radar->id}", $dados)->assertNotFound();

    expect($radar->fresh()->nome)->toBe('RJ em SP');

    $this->actingAs($this->admin)->get("/app/processos/radar/{$radar->id}/editar")->assertOk()->assertSee('Salvar alterações');
});

it('aplica cobertura SP e recusa UF indisponível', function () {
    $radar = radarCriar($this->admin);

    $this->actingAs($this->admin)->patch("/app/processos/radar/{$radar->id}/cobertura", ['uf' => 'MG'])->assertSessionHasErrors('uf');
    $this->actingAs($this->admin)->patch("/app/processos/radar/{$radar->id}/cobertura", ['uf' => 'SP'])
        ->assertRedirect("/app/processos/radar/{$radar->id}")->assertSessionHas('ok');

    expect($radar->fresh()->tribunal)->toBe('8.26');
});

it('a busca da ficha percorre todos os achados, não só a página carregada', function () {
    $radar = radarCriar($this->admin);
    $alvo = radarDist(['distribuido_em' => now()->addMinutes(5)]);
    $alvo->partes()->create(['polo' => 'passivo', 'papel' => 'RÉU', 'nome' => 'ZEBRA AGRÍCOLA LTDA', 'nome_normalizado' => NomeParte::normalizar('ZEBRA AGRÍCOLA LTDA')]);
    // 55 mais recentes empurram o alvo para a página 2.
    foreach (range(1, 55) as $i) {
        radarDist(['distribuido_em' => now()->addMinutes(10 + $i)]);
    }
    app(RadarDistribuicaoService::class)->varrer();

    $this->actingAs($this->admin)->get("/app/processos/radar/{$radar->id}")
        ->assertOk()->assertDontSee($alvo->numeroFormatado())->assertSee('1–50 de 56');

    $this->actingAs($this->admin)->get("/app/processos/radar/{$radar->id}?q=zebra agricola")
        ->assertOk()->assertSee($alvo->numeroFormatado())->assertSee('1 resultado para “zebra agricola” em todos os novos processos', false);

    $this->actingAs($this->admin)->get("/app/processos/radar/{$radar->id}?q=".substr($alvo->numero_cnj, 0, 8))
        ->assertOk()->assertSee($alvo->numeroFormatado());
});

it('a prévia separa o que virou achado do que é anterior ao radar e não avisa', function () {
    $radar = radarCriar($this->admin);
    $antes = radarDist(['distribuido_em' => now()->subDays(3), 'dia_lista' => now()->subDays(3)->toDateString()]);
    $novo = radarDist();
    app(RadarDistribuicaoService::class)->varrer();

    $html = $this->actingAs($this->admin)->get("/app/processos/radar/{$radar->id}?aba=previa")->assertOk()
        ->assertSee($antes->numeroFormatado())->assertSee($novo->numeroFormatado())
        ->assertSee('A prévia não dispara avisos.')->getContent();

    expect(substr_count($html, 'rd-selo-radar'))->toBe(1)->and(substr_count($html, 'rd-selo-previa'))->toBe(1);
    Notification::assertSentToTimes($this->admin, RadarDistribuicaoNotification::class, 1);
});

it('exporta a prévia de 30 dias em CSV respeitando a busca', function () {
    $radar = radarCriar($this->admin);
    $a = radarDist(['localidade' => 'Campinas', 'distribuido_em' => now()->subDay(), 'dia_lista' => now()->subDay()->toDateString()]);
    $b = radarDist(['localidade' => 'Santos', 'distribuido_em' => now()->subDay(), 'dia_lista' => now()->subDay()->toDateString()]);

    $csv = $this->actingAs($this->admin)->get("/app/processos/radar/{$radar->id}/csv?aba=previa&q=campinas")->assertOk()->streamedContent();

    expect($csv)->toContain($a->numeroFormatado())->not->toContain($b->numeroFormatado());
});

it('navegação local devolve só o fragmento com a lista e o painel', function () {
    $r1 = radarCriar($this->admin, ['nome' => 'Primeiro']);
    $r2 = radarCriar($this->admin, ['nome' => 'Segundo', 'ativo' => false]);

    $this->actingAs($this->admin)->get("/app/processos/radar/{$r1->id}", ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertDontSee('<html', false)
        ->assertSee('data-etapa="detalhe"', false)->assertSee('data-selecionado="'.$r1->id.'"', false)
        ->assertSee('Segundo')->assertSee('Pausado');

    // Índice: no celular é a etapa da lista; no desktop o painel mostra o radar mais recente.
    $this->actingAs($this->admin)->get('/app/processos/radar', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('data-etapa="lista"', false)->assertSee('data-selecionado="'.$r2->id.'"', false);
});

it('a ficha do radar mostra achados e prévia, e só para o dono', function () {
    $radar = radarCriar($this->admin);
    $d = radarDist();
    app(RadarDistribuicaoService::class)->varrer();

    $this->actingAs($this->admin)->get("/app/processos/radar/{$radar->id}")
        ->assertOk()->assertSee($d->numeroFormatado())->assertSee('ACME INDUSTRIA LTDA');

    $outroAdmin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($outroAdmin)->get("/app/processos/radar/{$radar->id}")->assertNotFound();
});

it('exporta os achados em CSV', function () {
    $radar = radarCriar($this->admin);
    $d = radarDist();
    app(RadarDistribuicaoService::class)->varrer();

    $csv = $this->actingAs($this->admin)->get("/app/processos/radar/{$radar->id}/csv")->assertOk()->streamedContent();

    expect($csv)->toContain($d->numeroFormatado())->toContain('Recuperação Judicial')->toContain('ACME INDUSTRIA LTDA');
});

it('pausa e exclui o radar', function () {
    $radar = radarCriar($this->admin);

    $this->actingAs($this->admin)->post("/app/processos/radar/{$radar->id}/alternar")->assertRedirect();
    expect($radar->fresh()->ativo)->toBeFalse();

    $this->actingAs($this->admin)->delete("/app/processos/radar/{$radar->id}")->assertRedirect();
    expect(RadarDistribuicao::count())->toBe(0);
});

it('o e-mail renderiza com a lista, as partes e o link do radar', function () {
    $radar = radarCriar($this->admin);
    $d = radarDist();
    $d->load('partes');

    $html = (string) (new RadarDistribuicaoNotification($radar->id, 'RJ em SP', 3, [RadarDistribuicaoService::linha($d)]))
        ->toMail($this->admin)->render();

    expect($html)->toContain($d->numeroFormatado())
        ->toContain('ACME INDUSTRIA LTDA')
        ->toContain(route('app.processos.radar.show', $radar->id))
        ->toContain('mostra os 1 primeiros');
});

it('a sidebar e o Ctrl+K levam ao radar só para quem tem acesso, no fim do grupo Processos', function () {
    // Desde 26/11/2026 o Radar mora só dentro do grupo Processos da sidebar (sem item solto).
    $destinos = function (User $user) {
        $html = $this->actingAs($user)->get('/app/dashboard')->assertOk()->getContent();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);

        return array_map(fn ($a) => $a->getAttribute('href'),
            iterator_to_array((new DOMXPath($dom))->query('//nav//*[@data-grupo-produto="processos" and not(ancestor::*[@hidden])]//a[@data-sidebar-group-item]')));
    };

    $admin = User::factory()->trialAtivo()->create(['is_admin' => true, 'dashboard_prefs' => ['visao' => 'advogado']]);
    expect($destinos($admin))->toBe(['/app/processos', '/app/processos/acervo', '/app/vigilancia', '/app/prazos', '/app/processos/radar'])
        ->and(collect(\App\Support\PaletteRegistry::build($admin))->pluck('href'))->toContain('/app/processos/radar');

    $cliente = User::factory()->trialAtivo()->create(['is_admin' => false, 'dashboard_prefs' => ['visao' => 'advogado']]);
    expect($destinos($cliente))->toBe(['/app/processos', '/app/processos/acervo', '/app/vigilancia', '/app/prazos'])
        ->and(collect(\App\Support\PaletteRegistry::build($cliente))->pluck('href'))->not->toContain('/app/processos/radar');
});

it('conta por filtro com os OUTROS filtros aplicados, no recorte da prévia', function () {
    radarDist(['localidade' => 'Campinas']);
    radarDist(['localidade' => 'Campinas', 'grau' => 2]);
    radarDist(['localidade' => 'Santos']);
    radarDist(['classe' => 'Despejo', 'localidade' => 'Campinas']);
    radarDist(['classe' => 'Despejo', 'localidade' => 'Campinas', 'distribuido_em' => now()->subDays(40), 'dia_lista' => now()->subDays(40)->toDateString()]);

    $r = $this->actingAs($this->admin)->postJson('/app/processos/radar/contagens', [
        'uf' => 'SP', 'classes' => ['Recuperação Judicial'], 'localidades' => ['Campinas'],
    ])->assertOk()->json();

    expect($r['uf_total'])->toBe(4)                                   // fora da janela não conta
        ->and($r['total'])->toBe(2)                                   // RJ em Campinas, 1º e 2º grau
        ->and($r['facetas']['classes'])->toBe(['Despejo' => 1, 'Recuperação Judicial' => 2]) // ignora a própria faceta
        ->and($r['facetas']['localidades'])->toBe(['Campinas' => 2, 'Santos' => 1])
        ->and($r['facetas']['graus'])->toEqual([1 => 1, 2 => 1])
        ->and($r['dias'])->toBe(30);
});

it('contagem é só de quem tem acesso e só para UF com cobertura', function () {
    $cliente = User::factory()->create(['is_admin' => false]);

    $this->actingAs($cliente)->postJson('/app/processos/radar/contagens', ['uf' => 'SP'])->assertNotFound();
    $this->actingAs($this->admin)->postJson('/app/processos/radar/contagens', ['uf' => 'RJ'])->assertStatus(422)->assertJsonValidationErrors('uf');
    $this->actingAs($this->admin)->get('/app/processos/radar/novo')->assertOk()
        ->assertSee('data-rd-contagens="'.route('app.processos.radar.contagens').'"', false)
        ->assertSee('data-rd-n', false)->assertSee('data-rd-mais', false)->assertSee('data-rd-total-rodape', false)->assertDontSee('rd-quantidades', false);
});

it('o mapa do modal chega sob demanda, só para quem tem acesso', function () {
    $cliente = User::factory()->create(['is_admin' => false]);
    $this->actingAs($cliente)->get('/app/processos/radar/mapa-cobertura')->assertNotFound();

    // A página traz só a vaga do mapa (~70 KB a menos); o SVG vem da rota própria.
    $this->actingAs($this->admin)->get('/app/processos/radar/novo')->assertOk()
        ->assertSee('data-url="'.route('app.processos.radar.mapa').'"', false)
        ->assertDontSee('data-rd-mapa-uf="SP"', false);

    $resposta = $this->actingAs($this->admin)->get('/app/processos/radar/mapa-cobertura')->assertOk();
    expect($resposta->getContent())->toContain('data-rd-mapa-uf="SP" role="checkbox"')
        ->toContain('data-rd-mapa-uf="RJ" aria-hidden="true"')
        ->not->toContain('<html')
        ->and($resposta->headers->get('Cache-Control'))->toContain('max-age=86400');
});
