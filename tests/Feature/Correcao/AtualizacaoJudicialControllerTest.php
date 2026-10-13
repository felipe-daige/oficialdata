<?php

use App\Models\CalculoAtualizacao;
use App\Models\Cliente;
use App\Models\IndiceEconomicoCache;
use App\Models\LancamentoAtualizacao;
use App\Models\User;
use App\Services\Correcao\BcbClient;
use App\Services\Correcao\IpeadataClient;
use App\Services\Correcao\PresetSentenca;
use App\Services\Correcao\Regime\RegimeFactory;
use App\Services\Correcao\SidraClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * F2/F3/F4 da atualização de débito judicial. Ver docs/produtos/calculos/atualizacao-judicial.md.
 *
 * A suíte roda sem RefreshDatabase (tests/Pest.php), então cada teste limpa o
 * que cria e o cache de séries é descartado no beforeEach.
 */
beforeEach(function () {
    $this->mock(IpeadataClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    $this->mock(SidraClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    $this->mock(BcbClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));

    Cache::flush();
    IndiceEconomicoCache::truncate();
    IndiceEconomicoCache::insert([
        ['indice' => 'ipca', 'mes_referencia' => '2023-12-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-12-01', 'valor' => 110, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2023-12-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2024-12-01', 'valor' => 110, 'created_at' => now(), 'updated_at' => now()],
    ]);
});

afterEach(function () {
    LancamentoAtualizacao::query()->delete();
    CalculoAtualizacao::query()->delete();
    IndiceEconomicoCache::truncate();
});

function usuarioCalc(): User
{
    return User::factory()->create();
}

function payloadCalc(array $extra = []): array
{
    return array_merge([
        'titulo' => 'Execução de sentença',
        'regime' => 'selic_pura',
        'data_correcao' => '2024-12-01',
        'valor_causa_base_cents' => 0,
        'lancamentos' => [
            ['tipo' => 'debito', 'descricao' => 'Principal', 'valor_cents' => 100000, 'data' => '2024-01-01'],
        ],
    ], $extra);
}

// ─── Prévia ───────────────────────────────────────────────────────────────────

it('a prévia devolve a memória sem persistir nada', function () {
    $user = usuarioCalc();

    $resp = $this->actingAs($user)
        ->postJson(route('app.atualizacao-judicial.previa'), payloadCalc());

    $resp->assertOk();
    // SELIC 110/100 = 1,10 sobre 100000 → 110000.
    expect($resp->json('memoria.principal_atualizado_cents'))->toBe(110000);
    expect(CalculoAtualizacao::count())->toBe(0);
});

it('a prévia dispensa o título — o cálculo roda antes de o usuário nomear', function () {
    $user = usuarioCalc();

    $this->actingAs($user)
        ->postJson(route('app.atualizacao-judicial.previa'), payloadCalc(['titulo' => null]))
        ->assertOk();
});

it('salvar exige título', function () {
    $user = usuarioCalc();

    $this->actingAs($user)
        ->postJson(route('app.atualizacao-judicial.store'), payloadCalc(['titulo' => null]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('titulo');
});

// ─── Persistência ─────────────────────────────────────────────────────────────

it('salva o cálculo com os lançamentos e devolve o destino em JSON', function () {
    $user = usuarioCalc();

    $resp = $this->actingAs($user)
        ->postJson(route('app.atualizacao-judicial.store'), payloadCalc([
            'lancamentos' => [
                ['tipo' => 'debito', 'descricao' => 'Principal', 'valor_cents' => 100000, 'data' => '2024-01-01'],
                ['tipo' => 'custas', 'descricao' => 'Custas', 'valor_cents' => 5000, 'data' => '2024-01-01'],
            ],
        ]));

    $resp->assertOk()->assertJson(['success' => true]);

    $calculo = CalculoAtualizacao::firstOrFail();
    expect($calculo->user_id)->toBe($user->id)
        ->and($calculo->titulo)->toBe('Execução de sentença')
        ->and($calculo->lancamentos)->toHaveCount(2)
        // A ordem da planilha é significativa e tem que sobreviver ao round-trip.
        ->and($calculo->lancamentos->pluck('ordem')->all())->toBe([0, 1])
        ->and($calculo->lancamentos->first()->valor_cents)->toBe(100000);
});

it('salvar devolve a listagem de cálculos como destino, com o aviso de salvo', function () {
    $user = usuarioCalc();

    $this->actingAs($user)
        ->postJson(route('app.atualizacao-judicial.store'), payloadCalc())
        ->assertOk()
        ->assertJsonPath('redirect', route('app.calculos.index'))
        ->assertSessionHas('success', 'Cálculo salvo.');

    $id = CalculoAtualizacao::firstOrFail()->id;

    $this->actingAs($user)
        ->putJson(route('app.atualizacao-judicial.update', $id), payloadCalc())
        ->assertOk()
        ->assertJsonPath('redirect', route('app.calculos.index'));
});

it('user_id vem do autenticado, nunca do payload', function () {
    $dono = usuarioCalc();
    $intruso = usuarioCalc();

    $this->actingAs($dono)
        ->postJson(route('app.atualizacao-judicial.store'), payloadCalc(['user_id' => $intruso->id]))
        ->assertOk();

    expect(CalculoAtualizacao::firstOrFail()->user_id)->toBe($dono->id);
});

it('atualizar substitui os lançamentos inteiros, sem deixar órfão', function () {
    $user = usuarioCalc();

    $this->actingAs($user)->postJson(route('app.atualizacao-judicial.store'), payloadCalc());
    $calculo = CalculoAtualizacao::firstOrFail();

    $this->actingAs($user)
        ->putJson(route('app.atualizacao-judicial.update', $calculo->id), payloadCalc([
            'titulo' => 'Título novo',
            'lancamentos' => [
                ['tipo' => 'debito', 'descricao' => 'Outro', 'valor_cents' => 50000, 'data' => '2024-01-01'],
            ],
        ]))
        ->assertOk();

    expect($calculo->fresh()->titulo)->toBe('Título novo')
        ->and(LancamentoAtualizacao::count())->toBe(1)
        ->and(LancamentoAtualizacao::first()->valor_cents)->toBe(50000);
});

// ─── Escopo por usuário ───────────────────────────────────────────────────────

it('não serve o cálculo de outra conta', function () {
    $dono = usuarioCalc();
    $intruso = usuarioCalc();

    $this->actingAs($dono)->postJson(route('app.atualizacao-judicial.store'), payloadCalc());
    $calculo = CalculoAtualizacao::firstOrFail();

    // Sem global scope de tenant, é o escopo explícito do controller que segura isto.
    $this->actingAs($intruso)
        ->get(route('app.atualizacao-judicial.show', $calculo->id))
        ->assertNotFound();
});

it('não deixa outra conta atualizar nem excluir', function () {
    $dono = usuarioCalc();
    $intruso = usuarioCalc();

    $this->actingAs($dono)->postJson(route('app.atualizacao-judicial.store'), payloadCalc());
    $calculo = CalculoAtualizacao::firstOrFail();

    $this->actingAs($intruso)
        ->putJson(route('app.atualizacao-judicial.update', $calculo->id), payloadCalc())
        ->assertNotFound();

    $this->actingAs($intruso)
        ->delete(route('app.atualizacao-judicial.destroy', $calculo->id))
        ->assertNotFound();

    expect(CalculoAtualizacao::count())->toBe(1);
});

// A listagem é compartilhada em /app/calculos desde 2026-07-31; o escopo por
// conta e a apresentação da linha são cobertos em tests/Feature/Calculos.

it('o prefixo desta calculadora redireciona para a listagem única já filtrada', function () {
    $this->actingAs(usuarioCalc())
        ->get('/app/atualizacao-judicial')
        ->assertRedirect('/app/calculos?tipo=atualizacao');
});

it('o "Como funciona" descreve o cálculo a partir das próprias classes de regime', function () {
    // O bloco não é texto solto: rótulo e base legal saem de RegimeCalculo::rotulo()
    // e ::baseLegal(), e os marcos vêm das constantes de PresetSentenca. Se alguém
    // mudar o motor, este teste cai junto — que é o ponto.
    $this->actingAs(usuarioCalc())
        ->get(route('app.atualizacao-judicial.create'))
        ->assertOk()
        ->assertSee('Como funciona a Atualização de Débito Judicial')
        ->assertSee(app(RegimeFactory::class)->criar('taxa_legal')->rotulo())
        ->assertSee(app(RegimeFactory::class)->criar('tema810')->baseLegal())
        ->assertSee(Carbon::parse(PresetSentenca::EC_113)->format('d/m/Y'))
        ->assertSee(Carbon::parse(PresetSentenca::TEMA_810)->format('d/m/Y'))
        // A regra que mais dói se sumir do texto: honorário fica FORA do total geral.
        ->assertSee('Honorários não entram no total geral');
});

it('o "Como funciona" também abre num cálculo já salvo', function () {
    // O editor serve duas rotas (create e show); a ajuda tem que estar nas duas.
    $usuario = usuarioCalc();

    $id = $this->actingAs($usuario)
        ->postJson(route('app.atualizacao-judicial.store'), payloadCalc())
        ->json('id');

    $this->actingAs($usuario)
        ->get(route('app.atualizacao-judicial.show', $id))
        ->assertOk()
        ->assertSee('Como funciona a Atualização de Débito Judicial');
});

it('rejeita cliente_id de outra conta (IDOR)', function () {
    $dono = usuarioCalc();
    $outro = usuarioCalc();
    $clienteAlheio = Cliente::create([
        'user_id' => $outro->id, 'nome' => 'Cliente alheio',
        'tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'ativo' => true,
    ]);

    $this->actingAs($dono)
        ->postJson(route('app.atualizacao-judicial.store'), payloadCalc(['cliente_id' => $clienteAlheio->id]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('cliente_id');

    $clienteAlheio->delete();
});

// ─── Validação das fases ──────────────────────────────────────────────────────

it('recusa fases com datas fora de ordem', function () {
    $user = usuarioCalc();

    $this->actingAs($user)
        ->postJson(route('app.atualizacao-judicial.previa'), payloadCalc([
            'regime' => 'personalizado',
            'fases' => [
                ['data_inicio' => null, 'indice' => 'ipca', 'juros_taxa_mensal' => 1],
                ['data_inicio' => '2024-06-01', 'indice' => 'selic', 'juros_taxa_mensal' => 0],
                ['data_inicio' => '2024-03-01', 'indice' => 'ipca', 'juros_taxa_mensal' => 0],
            ],
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('fases');
});

it('exige data de início a partir da 2ª fase', function () {
    $user = usuarioCalc();

    $this->actingAs($user)
        ->postJson(route('app.atualizacao-judicial.previa'), payloadCalc([
            'regime' => 'personalizado',
            'fases' => [
                ['data_inicio' => null, 'indice' => 'ipca', 'juros_taxa_mensal' => 1],
                ['data_inicio' => null, 'indice' => 'selic', 'juros_taxa_mensal' => 0],
            ],
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('fases.1.data_inicio');
});

// ─── Telas ────────────────────────────────────────────────────────────────────

it('abre a tela de novo cálculo', function () {
    $this->actingAs(usuarioCalc())
        ->get(route('app.atualizacao-judicial.create'))
        ->assertOk()
        ->assertSee('Nova atualização de débito judicial');
});

it('/novo não é confundido com um ID', function () {
    // A rota literal precisa vir antes de /{calculo}; se a ordem inverter, o
    // whereNumber devolve 404 aqui.
    $this->actingAs(usuarioCalc())
        ->get('/app/atualizacao-judicial/novo')
        ->assertOk();
});

it('o prefixo antigo /app/calculo-judicial redireciona em vez de dar 404', function () {
    // O rename de 2026-07-31 matou a URL antiga. Bookmark e histórico do
    // navegador continuam existindo, então ela redireciona.
    $usuario = usuarioCalc();

    // Aponta direto para a listagem única: /app/atualizacao-judicial também
    // virou redirect, e encadear dois saltos é gratuito de evitar.
    $this->actingAs($usuario)
        ->get('/app/calculo-judicial')
        ->assertRedirect('/app/calculos?tipo=atualizacao');

    $this->actingAs($usuario)
        ->get('/app/calculo-judicial/novo')
        ->assertRedirect('/app/atualizacao-judicial/novo');
});

it('o redirect antigo preserva o ID do cálculo', function () {
    // O rename foi de TABELA, não de linha: o ID 7 antigo é o mesmo cálculo de
    // hoje. Sem a substituição do parâmetro o link salvo abriria a listagem em
    // vez do cálculo que a pessoa marcou.
    $usuario = usuarioCalc();

    $id = $this->actingAs($usuario)
        ->postJson(route('app.atualizacao-judicial.store'), payloadCalc())
        ->json('id');

    $this->actingAs($usuario)
        ->get('/app/calculo-judicial/'.$id)
        ->assertRedirect('/app/atualizacao-judicial/'.$id);
});

// ─── Exports ──────────────────────────────────────────────────────────────────

it('exporta PDF', function () {
    $resp = $this->actingAs(usuarioCalc())
        ->post(route('app.atualizacao-judicial.exportar.pdf'), payloadCalc());

    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('application/pdf');
});

it('exporta Excel', function () {
    $resp = $this->actingAs(usuarioCalc())
        ->post(route('app.atualizacao-judicial.exportar.excel'), payloadCalc());

    $resp->assertOk();
    expect($resp->headers->get('content-type'))
        ->toContain('spreadsheetml');
});

it('recusa exportar sem nenhum lançamento com valor', function () {
    $user = usuarioCalc();

    // Um PDF/planilha em branco tem cara de peça oficial — não pode sair.
    foreach (['pdf', 'excel'] as $formato) {
        $this->actingAs($user)
            ->postJson(route('app.atualizacao-judicial.exportar.'.$formato), payloadCalc([
                'lancamentos' => [],
            ]))
            ->assertStatus(422);
    }
});

it('recusa exportar quando os lançamentos existem mas estão zerados', function () {
    $user = usuarioCalc();

    foreach (['pdf', 'excel'] as $formato) {
        $this->actingAs($user)
            ->postJson(route('app.atualizacao-judicial.exportar.'.$formato), payloadCalc([
                'lancamentos' => [
                    ['tipo' => 'debito', 'descricao' => 'Em branco', 'valor_cents' => 0, 'data' => '2024-01-01'],
                ],
            ]))
            ->assertStatus(422);
    }
});

it('exporta pelo valor único quando não há lançamentos na planilha', function () {
    // Caminho de compatibilidade: montarMemoria converte valor_causa_base_cents
    // num débito único. Isso É conteúdo — não pode cair no guard.
    $this->actingAs(usuarioCalc())
        ->post(route('app.atualizacao-judicial.exportar.pdf'), payloadCalc([
            'lancamentos' => [],
            'valor_causa_base_cents' => 100000,
            'data_base' => '2024-01-01',
        ]))
        ->assertOk();
});

it('PDF: seção Honorários some quando os dois estão zerados, e volta quando há valor', function () {
    $render = fn (array $m) => view('autenticado.atualizacao-judicial.pdf.memoria', [
        'memoria' => $m + ['linhas' => []], 'form' => [], 'geradoEm' => now(),
    ])->render();

    // Âncora no rótulo da linha, não no título: "Honorários" sozinho casaria com outro texto.
    expect($render(['sucumbenciais_cents' => 0, 'contratados_cents' => 0]))->not->toContain('Sucumbenciais')
        ->and($render(['sucumbenciais_cents' => 150000, 'contratados_cents' => 0]))->toContain('Sucumbenciais');
});

// ─── Assistente: schema ────────────────────────────────────────────────────────

it('calculos_atualizacao tem pct_cumprimento e respostas_assistente', function () {
    expect(\Illuminate\Support\Facades\Schema::hasColumns('calculos_atualizacao', [
        'pct_cumprimento', 'respostas_assistente',
    ]))->toBeTrue();
});

it('pct_cumprimento é aceito na prévia, persistido e relido', function () {
    $user = usuarioCalc();

    $previa = $this->actingAs($user)
        ->postJson(route('app.atualizacao-judicial.previa'), payloadCalc(['pct_cumprimento' => 10]))
        ->assertOk()->json('memoria');
    expect($previa['cumprimento_cents'])->toBeGreaterThan(0)
        ->and($previa['total_devido_cents'])->toBe($previa['total_geral_cents'] + $previa['cumprimento_cents']);

    $this->actingAs($user)
        ->postJson(route('app.atualizacao-judicial.store'), payloadCalc(['pct_cumprimento' => 10]))
        ->assertOk();

    expect(CalculoAtualizacao::where('user_id', $user->id)->value('pct_cumprimento'))->toEqual(10.0);
});

it('cálculo antigo com pct_cumprimento null vale 0', function () {
    $user = usuarioCalc();
    $this->actingAs($user)->postJson(route('app.atualizacao-judicial.store'), payloadCalc())->assertOk();
    $calc = CalculoAtualizacao::where('user_id', $user->id)->firstOrFail();

    $memoria = app(\App\Services\Correcao\MemoriaAtualizacao::class)->deModelo($calc->fresh('lancamentos'));

    expect($calc->pct_cumprimento)->toBeNull()
        ->and($memoria['cumprimento_cents'])->toBe(0);
});

it('o "Como funciona" descreve os presets pela leitura das próprias fases', function () {
    $html = $this->actingAs(usuarioCalc())->get(route('app.atualizacao-judicial.create'))->getContent();

    expect($html)->toContain(e(PresetSentenca::descricao('particular')))
        ->and($html)->toContain(e(PresetSentenca::descricao('fazenda')));
});

it('exporta os dois modelos de PDF e identifica o arquivo', function (string $modelo) {
    $resp = $this->actingAs(usuarioCalc())->post(route('app.atualizacao-judicial.exportar.pdf'), payloadCalc(['modelo_pdf' => $modelo]));
    $resp->assertOk();
    expect($resp->headers->get('content-disposition'))->toContain('atualizacao-judicial-'.$modelo.'.pdf');
})->with(['simples', 'completo']);

it('rejeita modelo de PDF desconhecido', function () {
    $this->actingAs(usuarioCalc())->postJson(route('app.atualizacao-judicial.exportar.pdf'), payloadCalc(['modelo_pdf' => 'invalido']))
        ->assertUnprocessable()->assertJsonValidationErrors('modelo_pdf');
});

it('PDF simples preserva totais e ressalvas e completo inclui a memória', function () {
    $dados = [
        'memoria' => ['linhas' => [], 'total_geral_cents' => 123456, 'avisos' => ['Ressalva indispensável']],
        'form' => ['titulo' => 'Conferência dos modelos'], 'geradoEm' => now(),
    ];
    $simples = view('autenticado.atualizacao-judicial.pdf.memoria', $dados + ['modeloPdf' => 'simples'])->render();
    $completo = view('autenticado.atualizacao-judicial.pdf.memoria', $dados + ['modeloPdf' => 'completo'])->render();
    foreach ([$simples, $completo] as $html) {
        expect($html)->toContain('R$ 1.234,56', 'Ressalva indispensável', 'Conferência dos modelos', 'Apuração');
    }
    expect($simples)->not->toContain('Nenhum lançamento informado.');
    expect($completo)->toContain('Nenhum lançamento informado.');
});
