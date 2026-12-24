<?php

use App\Models\Processo;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\MonitorarProcessoService;
use App\Services\Monitoramento\PrecoMonitoramento;
use App\Services\SaldoService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Monitoramento de processo cobrado por PROCESSO/MÊS em TODO plano (Felipe, 2026-10-31), no lugar
 * do preço por verificação.
 *
 * A unidade antiga era nossa, não do mercado: Judit, Legalcloud, Astrea, Escavador e Processei todos
 * cobram por processo/mês (R$ 0,22 a R$ 3,30). Traduzido para aquela unidade, o preço por
 * verificação punha o Essencial em R$ 21/mês por um processo acompanhado todo dia — 6 a 25 vezes o
 * mercado. O erro era a unidade, não o número.
 *
 * O motor da mensalidade JÁ EXISTIA (era só do Gratuito, 2026-10-08): o que muda aqui é que todo
 * plano tem `preco_mensal_processo`, que a cota de processos inclusos passa a zerar a mensalidade, e
 * que a cadência ganhou orçamento de leitura.
 *
 * 🔴 **Custo medido, não estimado.** O ledger `provedor_custos` grava ESTIMATIVA para robô próprio
 * (R$ 0,01–0,015/leitura); a fatura de captcha, medida em 2026-10-06, diz **R$ 0,06**
 * (`advocacia.custo_medido_captcha`) — 4× mais. Com o número do ledger a conta fechava em diário
 * (R$ 0,42/mês); com o real, diário custa R$ 1,26 e estoura o preço inteiro. Por isso a cadência
 * tem freio próprio, e por isso ele lê a tabela da FATURA.
 */
beforeEach(function () {
    (new SubscriptionPlanSeeder)->run();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);
    $this->precos = app(PrecoMonitoramento::class);
});

function processoDe(User $u, string $cnj = '00000011120268260099'): Processo
{
    return Processo::create([
        'user_id' => $u->id, 'numero_cnj' => $cnj, 'tribunal' => '8.26',
        'monitorado' => true, 'monitorado_desde' => now(), 'frequencia_dias' => 1,
        'proxima_varredura_em' => now()->subMinute(),
    ]);
}

test('todo plano cobra o monitoramento por processo/mês, na escada aprovada', function () {
    $esperado = [
        'free' => 1.10, 'essencial' => 1.05, 'profissional' => 0.95,
        'escritorio' => 0.80, 'corporativo' => 0.65,
    ];

    foreach ($esperado as $codigo => $preco) {
        expect(SubscriptionPlan::where('codigo', $codigo)->first()->capabilities['preco_mensal_processo'])
            ->toBe($preco, "plano {$codigo}");
    }
});

test('a cota de processos inclusos zera a mensalidade, e o excedente paga', function () {
    $user = usuarioNoPlano('essencial');
    donoTeste($user->id);
    $inclusos = app(\App\Services\Entitlements\EntitlementService::class)->processosMonitoradosInclusos($user);

    expect($inclusos)->toBe(5);

    // Os `inclusos` mais antigos saem R$ 0; o seguinte paga a mensalidade do plano.
    $criados = [];
    for ($i = 0; $i < $inclusos + 1; $i++) {
        $criados[] = processoDe($user, '0000001112026826'.str_pad((string) (100 + $i), 4, '0', STR_PAD_LEFT));
    }

    foreach (array_slice($criados, 0, $inclusos) as $i => $processo) {
        expect($this->precos->precoMonitoramentoDe($user, 'tjsp_esaj_primeiro_grau', $processo))
            ->toBe(0.0, "o processo {$i} está na cota");
    }

    expect($this->precos->precoMonitoramentoDe($user, 'tjsp_esaj_primeiro_grau', $criados[$inclusos]))
        ->toBe(1.05);
});

test('a mensalidade do excedente é debitada uma vez a cada 30 dias', function () {
    $user = usuarioNoPlano('corporativo');
    donoTeste($user->id);
    app(SaldoService::class)->add($user, 20, 'manual_add');
    $cobranca = app(CobrancaMonitoramento::class);

    // Comercial inclui 100: o processo 101 é quem paga. Em vez de criar 101 linhas, a cota é
    // reduzida na capability do plano — a regra que se prova é a do excedente, não a contagem.
    SubscriptionPlan::where('codigo', 'corporativo')->first()
        ->update(['capabilities' => array_merge(
            SubscriptionPlan::where('codigo', 'corporativo')->first()->capabilities,
            ['processos_monitorados_inclusos' => 1],
        )]);

    processoDe($user, '00000011120268260001');            // o incluso
    $pagante = processoDe($user, '00000011120268260002');  // o excedente

    expect($cobranca->cobrarProcesso($pagante))->toBe(CobrancaMonitoramento::COBRADO)
        ->and(app(SaldoService::class)->getBalance($user->fresh()))->toBe(19.35)
        ->and($pagante->fresh()->cobrado_ate->isAfter(now()->addDays(29)))->toBeTrue();

    // Segunda verificação dentro do mês pago: não debita.
    $pagante->fresh()->update(['proxima_varredura_em' => now()->subMinute()]);
    expect($cobranca->cobrarProcesso($pagante->fresh()))->toBe(CobrancaMonitoramento::COBRADO)
        ->and(app(SaldoService::class)->getBalance($user->fresh()))->toBe(19.35);
});

test('a unidade na tela é o mês em todo plano, não mais a verificação', function () {
    foreach (['free', 'essencial', 'profissional', 'escritorio', 'corporativo'] as $codigo) {
        $user = $codigo === 'free' ? User::factory()->create() : usuarioNoPlano($codigo);

        expect($this->precos->unidadeDe($user))->toBe('mês', "plano {$codigo}");
    }
});

test('🔴 fonte barata deixa o motor acelerar até diário; fonte cara é espaçada pelo orçamento', function () {
    $user = usuarioNoPlano('essencial');
    donoTeste($user->id);

    // R$ 0,06 é o custo medido na fatura do captcha das fontes do monitoramento. Na cadência de
    // teto isso dá R$ 0,32/mês, dentro do orçamento — então nada impede o diário quando o processo
    // se movimenta, que é o valor que o cliente compra.
    config()->set('advocacia.custo_medido_captcha.tjsp_primeiro_grau', 0.06);
    expect($this->precos->frequenciaMinimaDias($user, 'tjsp_primeiro_grau'))->toBe(1);

    // R$ 0,20 (InfoSimples) estouraria: 21 leituras custariam R$ 4,20 contra R$ 1,05 cobrados.
    // O piso sobe até o mês caber no orçamento de R$ 0,42.
    config()->set('advocacia.custo_medido_captcha.tjsp_primeiro_grau', 0.20);
    expect($this->precos->frequenciaMinimaDias($user, 'tjsp_primeiro_grau'))->toBe(10);

    // E o piso VENCE a movimentação: sem isso o orçamento não seria freio nenhum.
    $processo = processoDe($user);
    app(MonitorarProcessoService::class)->agendarProxima($processo, true);
    expect($processo->fresh()->frequencia_dias)->toBe(10);
});

test('o orçamento de leitura cobre o mês inteiro em qualquer fonte conhecida', function () {
    $user = usuarioNoPlano('corporativo');

    foreach ([0.01, 0.04, 0.06, 0.08, 0.12, 0.20, 0.40] as $custo) {
        config()->set('advocacia.custo_medido_captcha.tjsp_primeiro_grau', $custo);
        $piso = $this->precos->frequenciaMinimaDias($user, 'tjsp_primeiro_grau');
        $leituras = max(1, intdiv(PrecoMonitoramento::DIAS_UTEIS_MES, $piso));

        // Na cadência de teto (que é onde processo parado vive) o custo tem de caber no orçamento.
        expect($custo * min($leituras, PrecoMonitoramento::DIAS_UTEIS_MES / Processo::FREQUENCIA_MAX_DIAS))
            ->toBeLessThanOrEqual(PrecoMonitoramento::ORCAMENTO_LEITURA_MES + 0.001, "custo {$custo}");
    }
});

test('o painel de custos troca "estimativa no ritmo atual" por um valor fechado', function () {
    $user = usuarioNoPlano('essencial');
    donoTeste($user->id);
    // 6 processos com 5 inclusos: 1 excedente × R$ 1,05.
    foreach (range(0, 5) as $i) {
        processoDe($user, '0000001112026826'.str_pad((string) (200 + $i), 4, '0', STR_PAD_LEFT));
    }

    $this->actingAs($user)->get('/app/processos')
        ->assertOk()
        // No preço por mês a cadência não decide mais a fatura, então "no ritmo atual" virou
        // rótulo errado — o valor é fechado: excedente × mensalidade.
        ->assertSee('Acompanhamento dos processos')
        ->assertDontSee('Estimativa no ritmo atual')
        ->assertSee(\App\Support\Dinheiro::brl(1.05));
});

test('o botão de monitorar diz quantas vagas da cota sobraram', function () {
    $user = usuarioNoPlano('escritorio');
    donoTeste($user->id);
    $processo = processoDe($user, '00000011120268260300');
    $processo->update(['monitorado' => false]);
    // Mais 3 monitorados: 40 inclusos − 3 usados = 37 vagas.
    foreach (range(0, 2) as $i) {
        processoDe($user, '0000001112026826'.str_pad((string) (310 + $i), 4, '0', STR_PAD_LEFT));
    }

    // Escritório inclui 40: o processo cabe na cota, e o botão diz quantas já foram usadas —
    // "grátis" sozinho esconde o momento em que o próximo passa a pagar (Felipe, 2026-10-31 e 24/12/2026).
    $this->actingAs($user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertSee('Monitorar Grátis, 3 de 40 Usadas');
});

test('cota cheia troca o contador pelo preço, e o Gratuito não ganha contador', function () {
    $user = usuarioNoPlano('essencial');
    donoTeste($user->id);
    // Essencial inclui 5: com 5 monitorados a cota está cheia.
    foreach (range(0, 4) as $i) {
        processoDe($user, '0000001112026826'.str_pad((string) (400 + $i), 4, '0', STR_PAD_LEFT));
    }
    $alvo = processoDe($user, '00000011120268260410');
    $alvo->update(['monitorado' => false]);

    $this->actingAs($user)->get("/app/processos/{$alvo->id}")
        ->assertOk()
        ->assertSee('R$ 1,05/mês · cota cheia')
        ->assertDontSee('Monitorar Grátis');

    // Gratuito não declara cota: ausência de capability não pode virar "restam 0 de 0".
    $gratis = User::factory()->create();
    donoTeste($gratis->id);
    $dele = processoDe($gratis, '00000011120268260420');
    $dele->update(['monitorado' => false]);

    $this->actingAs($gratis)->get("/app/processos/{$dele->id}")
        ->assertOk()
        ->assertSee('R$ 1,10/mês')
        // Específico: a palavra "restam" aparece em outro texto da ficha, e a asserção solta
        // acusava a página inteira em vez do botão.
        ->assertDontSee('restam 0 de')
        ->assertDontSee('cota cheia');
});
