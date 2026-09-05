<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);

    // Só ESTE job é falsificado: a fila de teste é `sync`, então a varredura imediata que `ativar()`
    // despacha rodaria inline e faria a chamada paga dentro de um teste de ativação. O resto do
    // barramento (o `Bus::batch` da consulta) continua real.
    Bus::fake([VarrerProcessosJob::class]);

    $this->user = User::factory()->create();
});

test('a listagem exige login', function () {
    $this->get('/app/processos')->assertRedirect('/login');
});

test('a listagem renderiza com acervo vazio sem quebrar', function () {
    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('Nenhum processo ainda');
});

test('a listagem mostra o processo, a ultima movimentacao e o custo mensal', function () {
    $p = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'classe' => 'Execução Fiscal',
        'monitorado' => true,
    ]);
    // 🔴 Datas RELATIVAS, nunca literais. `_linha-processo` só desenha o selo de prazo dentro da
    // janela `AgendaPrazos::DIAS_ATRAS` (14 dias) — prazo mais velho que isso sumiu de propósito,
    // porque qualquer rito comum já fechou. Com `2026-08-03` cravado no teste, ele passou por 15
    // dias e virou vermelho sozinho em 2026-08-18, sem ninguém ter tocado no código: falha de
    // calendário lida como regressão custa mais que o teste vale.
    $inicioPrazo = now()->subDays(3)->startOfDay();
    $dataMovimentacao = now()->subDays(5)->toDateString();

    ProcessoMovimentacao::create([
        'processo_id' => $p->id, 'data' => $dataMovimentacao,
        'texto' => 'Certidão de Publicação Expedida',
        'hash' => ProcessoMovimentacao::hashDe($dataMovimentacao, 'Certidão de Publicação Expedida'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO,
        'prazo_inicio_em' => $inicioPrazo->toDateString(),
    ]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('0041913-62.2006.8.26.0224')
        ->assertSee('Execução Fiscal')
        ->assertSee('Certidão de Publicação Expedida')
        // Prazo em destaque: o valor está em avisar ANTES de ele começar a correr.
        //
        // Subiu para o CABEÇALHO da linha em 2026-08-06 (era um badge no rodapé cinza, a zona de
        // menor atenção) e em 2026-08-11 o texto passou a ser a DISTÂNCIA (`App\Support\
        // PrazoRelativo`), com a data ao lado: "PRAZO DESDE 03/08/2026" repetia igual em toda linha
        // com prazo — rótulo só se paga quando o valor varia — e divergia do painel, que já dizia
        // "há N dias" para o mesmo prazo.
        ->assertSee('Prazo há 3 dias')
        ->assertSee($inicioPrazo->format('d/m/Y'))
        // O preço vem do modal de monitorar (`_modais`), que formata com espaço comum — e não
        // pelo `Dinheiro::brl`, cujo NBSP faria a comparação falhar por um caractere invisível.
        ->assertSee('R$ 1,00</strong>', false)
        ->assertSee('por verificação');
});

test('badge de PAUSADO aparece — pausa silenciosa em produto de prazo e risco juridico', function () {
    Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'monitorado' => true,
        'monitoramento_pausado_motivo' => 'saldo',
    ]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('PAUSADO');
});

test('lacuna e declarada na tela, com as datas do buraco', function () {
    $p = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'monitorado' => true,
        'possivel_lacuna' => true,
        'lacuna_de' => '2026-07-12',
        'lacuna_ate' => '2026-07-29',
    ]);

    $this->actingAs($this->user)->get("/app/processos/{$p->id}")
        ->assertOk()
        ->assertSee('12/07/2026')
        ->assertSee('29/07/2026')
        ->assertSee('apenas as 5 últimas');
});

test('o detalhe mostra as peticoes — historico profundo que veio de graca na chamada paga', function () {
    $p = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'extras' => ['peticoes_diversas' => [
            ['data' => '14/12/2015', 'tipo' => 'Pedido de Suspensão do Processo'],
            ['data' => '11/03/2015', 'tipo' => 'Pedido de Substituição de CDA'],
        ]],
    ]);

    $this->actingAs($this->user)->get("/app/processos/{$p->id}")
        ->assertOk()
        ->assertSee('Pedido de Substituição de CDA');
});

test('busca TEXTUAL filtra de verdade — nao devolve o acervo inteiro', function () {
    // Achado do code review: `normalizarNumero('trabalhista')` = '' e `LIKE '%%'` casa TODA linha
    // não-nula, então o OR virava trivialmente verdadeiro e a tela devolvia tudo fingindo ter
    // filtrado. Numa fila de trabalho isso leva o advogado a abrir o processo errado.
    foreach ([
        ['00419136220068260224', 'Execução Fiscal', 'Multas e demais Sanções'],
        ['15058994220208260344', 'Reclamação Trabalhista', 'Verbas Rescisórias'],
    ] as [$numero, $classe, $assunto]) {
        Processo::create([
            'user_id' => $this->user->id,
            'numero_cnj' => $numero,
            'numero_formatado' => Processo::formatarNumero($numero),
            'tribunal' => '8.26',
            'classe' => $classe,
            'assunto' => $assunto,
        ]);
    }

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&busca=Trabalhista')
        ->assertOk()
        ->assertSee('1505899-42.2020.8.26.0344')
        ->assertDontSee('0041913-62.2006.8.26.0224');

    // Busca por número continua funcionando pelo ramo de dígitos.
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&busca=0041913')
        ->assertOk()
        ->assertSee('0041913-62.2006.8.26.0224')
        ->assertDontSee('1505899-42.2020.8.26.0344');
});

test('processo de outro usuario da 404 — acervo e por conta', function () {
    $outro = User::factory()->create();
    $p = Processo::create([
        'user_id' => $outro->id,
        'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26',
    ]);

    $this->actingAs($this->user)->get("/app/processos/{$p->id}")->assertNotFound();
});

test('verificar-cobertura responde antes de cobrar', function () {
    $this->actingAs($this->user)
        ->postJson('/app/processos/verificar-cobertura', ['numero' => '0041913-62.2006.8.26.0224'])
        ->assertOk()
        ->assertJson(['coberto' => true, 'tribunal' => '8.26']);

    // Tribunal sem fonte: responde com motivo legível, não com um "não" seco.
    $this->actingAs($this->user)
        ->postJson('/app/processos/verificar-cobertura', ['numero' => '0000001-11.2024.8.06.0001'])
        ->assertOk()
        ->assertJson(['coberto' => false]);
});

test('monitorar recusa tribunal descoberto com 422', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', ['numero' => '0000001-11.2024.8.06.0001'])
        ->assertStatus(422)
        ->assertJsonPath('ok', false);

    expect(Processo::count())->toBe(0);
});

test('monitorar ativa e desmonitorar desliga sem apagar o historico', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $r = $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', ['numero' => '0041913-62.2006.8.26.0224'])
        ->assertOk()
        ->json();

    expect(Processo::find($r['processo_id'])->monitorado)->toBeTrue();

    $this->actingAs($this->user)
        ->deleteJson("/app/processos/{$r['processo_id']}/monitorar")
        ->assertOk();

    // Acervo e timeline ficam: o usuário pagou por eles.
    expect(Processo::find($r['processo_id']))->not->toBeNull()
        ->and(Processo::find($r['processo_id'])->monitorado)->toBeFalse();
});

test('cliente_id de outra conta nao vira vinculo', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
    $outro = User::factory()->create();
    $clienteAlheio = \App\Models\Cliente::create([
        'user_id' => $outro->id, 'tipo_pessoa' => 'PJ',
        'documento' => '02558157000162', 'nome' => 'Alheio',
    ]);

    $r = $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', [
            'numero' => '0041913-62.2006.8.26.0224',
            'cliente_id' => $clienteAlheio->id,
        ])
        ->assertOk()
        ->json();

    expect(Processo::find($r['processo_id'])->cliente_id)->toBeNull();
});

test('o modal de cobertura lista os tribunais atendidos e nao promete o que nao cobre', function () {
    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('TJSP')
        // O texto do limite mudou quando a página `/app/processos/cobertura` virou o modal
        // `x-modal-cobertura` (2026-09-01) — a asserção ficou apontando para a frase da página
        // apagada. O que o teste guarda é a PROMESSA: a tela diz o que não cobre.
        ->assertSee('Cobertura em expansão');
});
