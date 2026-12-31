<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Investigacao\DispararBuscaNacionalWeb;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Illuminate\Support\Facades\Http::preventStrayRequests();
});

it('endpoint avulso: dispara para conta comum, 403 quando a busca está restrita', function () {
    $admin = User::factory()->create(['is_admin' => false]);

    $lote = ConsultaLote::create(['user_id' => $admin->id, 'status' => 'processando', 'total_participantes' => 1]);
    $fake = Mockery::mock(DispararBuscaNacionalWeb::class);
    $fake->shouldReceive('disparar')->once()
        ->with(Mockery::type(User::class), Mockery::any(), '11144477735', 'PF', null, Mockery::any(), 'consultas')
        ->andReturn($lote);
    app()->instance(DispararBuscaNacionalWeb::class, $fake);

    $this->actingAs($admin)->postJson('/app/consulta/busca-nacional', ['cpf_cnpj' => '111.444.777-35'])
        ->assertOk()
        ->assertJsonPath('lote_id', $lote->id);

    config(['advocacia.fontes_liberacao_por_conta' => ['busca_processual_nacional']]);
    $this->postJson('/app/consulta/busca-nacional', ['cpf_cnpj' => '111.444.777-35'])->assertStatus(403);
});

it('card comum: executar só com a busca nacional dispara por alvo e redireciona ao lote', function () {
    User::factory()->create(); // ocupa id 1
    $admin = User::factory()->create(['is_admin' => true]);
    $cliente = App\Models\Cliente::create([
        'user_id' => $admin->id, 'tipo_pessoa' => 'PF', 'documento' => '11144477735', 'nome' => 'Fulano',
    ]);
    $lote = ConsultaLote::create(['user_id' => $admin->id, 'status' => 'processando', 'total_participantes' => 1]);
    $fake = Mockery::mock(DispararBuscaNacionalWeb::class);
    $fake->shouldReceive('disparar')->once()
        ->with(Mockery::type(User::class), Mockery::any(), '11144477735', 'PF', $cliente->id, 'Defesa em processo judicial', 'consultas')
        ->andReturn($lote);
    app()->instance(DispararBuscaNacionalWeb::class, $fake);

    $this->actingAs($admin)->postJson('/app/consulta/nova/fontes/executar', [
        'fontes' => ['busca_processual_nacional'], 'cliente_ids' => [$cliente->id], 'tab_id' => 'aba-1',
        'fluxo' => 'alvos', 'frequencia' => 'uma_vez', 'finalidade_sensivel' => 'Defesa em processo judicial',
    ])->assertOk()
        ->assertJsonPath('consulta_lote_id', $lote->id)
        ->assertJsonPath('redirect_url', route('app.consulta.lote.show', ['id' => $lote->id]));
});

it('card comum: executar exige finalidade e barra a busca restrita', function () {
    $comum = User::factory()->create(['is_admin' => false]);
    $payload = ['fontes' => ['busca_processual_nacional'], 'cliente_ids' => [], 'tab_id' => 'aba-1'];

    $this->actingAs($comum)->postJson('/app/consulta/nova/fontes/executar', $payload)
        ->assertStatus(422)->assertJsonPath('requer_finalidade_sensivel', true);
    config(['advocacia.fontes_liberacao_por_conta' => ['busca_processual_nacional']]);
    $this->postJson('/app/consulta/nova/fontes/executar', $payload)->assertStatus(403);
});

it('card comum: só empresas dispensam o motivo; um CPF no pedido volta a exigir', function () {
    User::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);
    $criar = fn (string $tipo, string $doc) => App\Models\Cliente::create(['user_id' => $admin->id, 'tipo_pessoa' => $tipo, 'documento' => $doc, 'nome' => 'Alvo'])->id;
    $empresa = $criar('PJ', '11222333000181');
    $pessoa = $criar('PF', '11144477735');
    $lote = ConsultaLote::create(['user_id' => $admin->id, 'status' => 'processando', 'total_participantes' => 1]);
    $fake = Mockery::mock(DispararBuscaNacionalWeb::class);
    $fake->shouldReceive('disparar')->once()->andReturn($lote);
    app()->instance(DispararBuscaNacionalWeb::class, $fake);
    $pedir = fn (array $ids, array $fontes = ['busca_processual_nacional']) => $this->actingAs($admin)->postJson('/app/consulta/nova/fontes/executar', [
        'fontes' => $fontes, 'cliente_ids' => $ids, 'tab_id' => 'aba-1', 'fluxo' => 'alvos', 'frequencia' => 'uma_vez',
    ]);

    $pedir([$empresa, $pessoa])->assertStatus(422)->assertJsonPath('requer_finalidade_sensivel', true);
    // Fonte sensível junto: o lote comum recusa antes de a busca sair.
    $pedir([$empresa], ['busca_processual_nacional', 'credito_score_pj'])->assertStatus(422);
    $pedir([$empresa])->assertOk()->assertJsonPath('consulta_lote_id', $lote->id);
});

it('card comum: cotação soma o preço único por alvo', function () {
    User::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);
    // O total sai da mesma regra do débito (`PrecoBuscaNacional::totalPara`), não do item do card.
    config(['api.busca_nacional.preco_avulso' => 4.5, 'api.busca_nacional.cortesia' => '']);

    $this->actingAs($admin)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['busca_processual_nacional'], 'quantidade' => 2,
    ])->assertOk()
        ->assertJsonPath('custo_total_reais', 9)
        ->assertJsonPath('preco_por_alvo_reais', 4.5);
});

it('card comum: catálogo desenha a busca nacional como primeiro card selecionável', function () {
    User::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $this->seed(Database\Seeders\SubscriptionPlanSeeder::class);
    $cli = App\Models\Cliente::forceCreate(['user_id' => $admin->id, 'nome' => 'Horizonte', 'documento' => '11222333000181']);
    $resposta = $this->actingAs($admin)->get("/app/consultas?fluxo=alvos&alvo=cliente:{$cli->id}");
    $html = $resposta->assertOk()->getContent();

    expect($html)->not->toContain('data-busca-nacional-disparar')
        ->and($html)->toContain('name="fontes[]" value="busca_processual_nacional"');
    preg_match_all('/name="fontes\[\]" value="([^"]+)"/', $html, $m);
    expect($m[1][0] ?? null)->toBe('busca_processual_nacional');

    // `data-tipos-planejados='[]'` faz o JS esconder o card (atualizarCompatibilidade).
    $i = strpos($html, 'value="busca_processual_nacional"');
    $label = substr($html, strrpos(substr($html, 0, $i), '<label'), 2000);
    expect($label)->toContain('data-tipos-planejados=\'["PF","PJ"]\'');

    // Mesmo rodapé dos demais cards: origem declarada (os tribunais saem por caminho próprio).
    $card = substr($html, strrpos(substr($html, 0, $i), '<label'), 40000);
    $card = substr($card, 0, strpos($card, '</label>'));
    expect($card)->toContain('Integração direta');
});

it('card comum: busca nacional abre o mapa de cobertura carregado sob demanda', function () {
    User::factory()->create();
    $admin = User::factory()->create(['is_admin' => true]);

    $this->seed(Database\Seeders\SubscriptionPlanSeeder::class);
    $cli = App\Models\Cliente::forceCreate(['user_id' => $admin->id, 'nome' => 'Horizonte', 'documento' => '11222333000181']);
    $html = $this->actingAs($admin)->get("/app/consultas?fluxo=alvos&alvo=cliente:{$cli->id}")->assertOk()->getContent();

    $i = strpos($html, 'value="busca_processual_nacional"');
    $card = substr($html, strrpos(substr($html, 0, $i), '<label'), 40000);
    $card = substr($card, 0, strpos($card, '</label>'));
    expect($card)->toContain('window.abrirCoberturaNacional')
        ->and($card)->toContain('Cobertura: ver o mapa');

    $painel = $this->actingAs($admin)->get('/app/consultas/cobertura/nacional')->assertOk()->getContent();
    expect($painel)->toContain('id="cobertura-nacional-modal"')
        ->and($painel)->toContain('data-cobnac-uf="SE"')
        ->and($painel)->toContain('data-cobnac-painel="SP"')
        ->and($painel)->toContain('window.abrirCoberturaNacional')
        // Modal A ("estado primeiro") não carrega mais a seção da documentação.
        ->and($painel)->not->toContain('id="cobertura"')
        ->and($painel)->not->toContain('data-cobertura-tipo');
});

it('modal de cobertura nacional: painel por estado com as três justiças, falta e CPF diferente', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $linha = fn (string $uf, string $tribunal, string $esfera, ?string $pj, ?string $pf, bool $fora = false) => [
        'uf' => $uf, 'estado' => App\Support\Uf::nome($uf), 'tribunal' => $tribunal, 'esfera' => $esfera,
        'PJ' => $pj, 'PF' => $pf, 'fora' => $fora,
    ];
    $cob = Mockery::mock(App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class);
    $cob->shouldReceive('montar')->andReturn([
        'tipos' => ['PJ' => ['pesquisas' => 5, 'estados' => 2, 'ufs' => []], 'PF' => ['pesquisas' => 4, 'estados' => 2, 'ufs' => []]],
        'linhas' => [
            $linha('SP', 'TJSP', 'estadual', '1º e 2º grau', '1º e 2º grau'),
            $linha('SP', 'TRF3', 'federal', '1º e 2º grau', '1º grau'),
            $linha('SP', 'TRT2', 'trabalhista', 'CEAT Digital', 'CEAT Digital'),
            $linha('SP', 'TRT15', 'trabalhista', 'CEAT Digital', 'CEAT Digital'),
            $linha('PR', 'TJPR', 'estadual', null, null, true),
            $linha('PR', 'TRF4', 'federal', '1º e 2º grau', '1º e 2º grau'),
        ],
    ]);
    app()->instance(App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class, $cob);

    $html = $this->actingAs($admin)->get('/app/consultas/cobertura/nacional')->assertOk()->getContent();
    $painel = function (string $uf) use ($html) {
        $i = strpos($html, 'data-cobnac-painel="'.$uf.'"');

        return substr($html, $i, strpos($html, 'data-cobnac-painel=', $i + 25) - $i);
    };

    // 20/11/2026: cada painel traz uma versão por documento; o seletor CNPJ | CPF escolhe qual aparece.
    $porTipo = function (string $trecho, string $tipo) {
        $i = strpos($trecho, 'data-cobnac-tipo="'.$tipo.'"');
        $fim = $tipo === 'PJ' ? strpos($trecho, 'data-cobnac-tipo="PF"', $i) : strlen($trecho);

        return substr($trecho, $i, $fim - $i);
    };

    expect($painel('SP'))->toContain('3 de 3 justiças')
        ->toContain('TRT2, TRT15')
        ->and($porTipo($painel('SP'), 'PJ'))->toContain('TRF3')->toContain('1º e 2º grau')
        ->and($porTipo($painel('SP'), 'PF'))->toMatch('/TRF3<\/span>\s*<span class="cobnac-linha__detalhe">1º grau</')
        ->and($painel('PR'))->toContain('1 de 3 justiças')
        ->toContain('TJPR: temporariamente fora, sem cobrança')
        ->toContain('Ainda não pesquisado')
        // Sem TJ ativo em toda UF, o resumo não promete "3 justiças em cada estado".
        ->and($html)->toContain('2 de 27</strong> estados')
        ->and($html)->not->toContain('em cada estado');
});

// 20/11/2026 (pedido do Felipe): o mapa diferencia CNPJ de CPF. Em PA o TJ pesquisa só CNPJ — com CPF
// escolhido, o ponto do TJ apaga, o selo cai para "2 de 3" e o painel diz qual tribunal fica de fora.
it('modal de cobertura nacional: seletor CNPJ | CPF troca pontos, resumo e painel', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $linha = fn (string $uf, string $tribunal, string $esfera, ?string $pj, ?string $pf) => [
        'uf' => $uf, 'estado' => App\Support\Uf::nome($uf), 'tribunal' => $tribunal, 'esfera' => $esfera,
        'PJ' => $pj, 'PF' => $pf, 'fora' => false,
    ];
    $cob = Mockery::mock(App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class);
    $cob->shouldReceive('montar')->andReturn([
        'tipos' => ['PJ' => ['pesquisas' => 84, 'estados' => 2, 'ufs' => []], 'PF' => ['pesquisas' => 70, 'estados' => 2, 'ufs' => []]],
        'linhas' => [
            $linha('PA', 'TJPA', 'estadual', '1º grau', null),
            $linha('PA', 'TRF1', 'federal', '1º e 2º grau', '1º e 2º grau'),
            $linha('PA', 'TRT8', 'trabalhista', 'CEAT Digital', 'CEAT Digital'),
            $linha('ES', 'TRF2', 'federal', '1º e 2º grau', null),
        ],
    ]);
    app()->instance(App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class, $cob);

    $html = $this->actingAs($admin)->get('/app/consultas/cobertura/nacional')->assertOk()->getContent();
    $trecho = function (string $marca, string $proxima) use ($html) {
        $i = strpos($html, $marca);

        return substr($html, $i, strpos($html, $proxima, $i + strlen($marca)) - $i);
    };
    $porTipo = function (string $trecho, string $tipo) {
        $i = strpos($trecho, 'data-cobnac-tipo="'.$tipo.'"');
        $fim = $tipo === 'PJ' ? strpos($trecho, 'data-cobnac-tipo="PF"', $i) : strlen($trecho);

        return substr($trecho, $i, $fim - $i);
    };

    // Seletor, com CNPJ escolhido de saída (sem JS, a tela já mostra o CNPJ inteiro).
    expect($html)->toContain('data-cobnac-ver="PJ"')
        ->toMatch('/data-cobnac-tipo-botao="PJ"[^>]*aria-pressed="true"/')
        ->toMatch('/data-cobnac-tipo-botao="PF"[^>]*aria-pressed="false"/');

    // Resumo por documento.
    $resumo = $trecho('class="cobnac-resumo"', '</div>');
    expect($porTipo($resumo, 'PJ'))->toContain('<strong>84</strong> pesquisas')
        ->and($porTipo($resumo, 'PF'))->toContain('<strong>70</strong> pesquisas')
        ->and($porTipo($resumo, 'PF'))->toContain('1 de 27</strong> estados');

    // Pontos do quadrado: TJ aceso no CNPJ, apagado no CPF.
    $quadrado = $trecho('data-cobnac-uf="PA"', '</button>');
    expect($porTipo($quadrado, 'PJ'))->toMatch('/data-esfera="estadual"\s+data-tem/')
        ->and($porTipo($quadrado, 'PF'))->not->toMatch('/data-esfera="estadual"\s+data-tem/')
        ->and($porTipo($quadrado, 'PF'))->toMatch('/data-esfera="federal"\s+data-tem/')
        ->and($porTipo($quadrado, 'PF'))->toContain('Pará: 2 de 3 justiças por CPF');

    // Painel do estado.
    $painel = $trecho('data-cobnac-painel="PA"', 'data-cobnac-painel=');
    expect($porTipo($painel, 'PJ'))->toContain('3 de 3 justiças')->toContain('TJPA')
        ->and($porTipo($painel, 'PF'))->toContain('2 de 3 justiças')
        ->toContain('Ainda não pesquisado por CPF')
        ->toContain('TJPA: só por CNPJ');

    // ES só tem TRF2 por CNPJ: no CPF o estado fica sem justiça nenhuma.
    $es = $trecho('data-cobnac-painel="ES"', 'data-cobnac-painel=');
    expect($porTipo($es, 'PF'))->toContain('0 de 3 justiças')->toContain('TRF2: só por CNPJ');
});

it('plano salvo aceita a busca nacional e a conserva ao listar; restrita, recusa', function () {
    $comum = User::factory()->create(['is_admin' => false]);
    $item = Mockery::mock(App\Services\Investigacao\FontesInvestigacaoCompleta::class);
    $item->shouldReceive('itemBuscaNacional')->andReturn(['preco' => 4.5, 'incluso_no_plano' => false]);
    app()->instance(App\Services\Investigacao\FontesInvestigacaoCompleta::class, $item);

    $this->actingAs($comum)->postJson('/app/consulta/meus-planos', [
        'nome' => 'Varredura', 'fontes' => ['busca_processual_nacional'],
    ])->assertOk()
        ->assertJsonPath('preset.fontes', ['busca_processual_nacional'])
        ->assertJsonPath('preset.preco_total', 4.5);

    $presets = app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->presets($comum->id);
    expect($presets)->toHaveCount(1)
        ->and($presets[0]['fontes'])->toBe(['busca_processual_nacional'])
        ->and($presets[0]['preco_total'])->toBe(4.5);

    config(['advocacia.fontes_liberacao_por_conta' => ['busca_processual_nacional']]);
    $this->postJson('/app/consulta/meus-planos', [
        'nome' => 'Restrita', 'fontes' => ['busca_processual_nacional'],
    ])->assertStatus(422);
});
