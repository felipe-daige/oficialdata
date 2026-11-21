<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

/**
 * Parar de monitorar — a prévia do modal e o desligamento propriamente dito.
 *
 * O que estes testes protegem é a promessa que o modal faz na tela: o acervo fica, a verificação
 * para, a cobrança para, e voltar a monitorar dentro do ciclo já pago não cobra de novo.
 *
 * Spec: docs/produtos/monitoramento-processos/README.md
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    // Motor de cobrança POR VERIFICAÇÃO: o Gratuito virou mensal em 2026-10-08 (ver o helper).
    gratuitoPorVerificacao();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);

    $this->user = User::factory()->create();
    // A pasta virou obrigatória: processo não nasce sem cliente/participante
    // (`ParteDoProcesso`). O helper dá um dono válido sem inflar a carteira — quem TESTA o
    // vínculo passa o id explícito.
    donoTeste($this->user->id);
});

/** Processo monitorado, com ciclo pago e uma movimentação no histórico. */
function processoParaParar(User $user, array $extra = []): Processo
{
    $processo = Processo::create(array_merge([
        'user_id' => $user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'classe' => 'Execução Fiscal',
        'monitorado' => true,
        'monitorado_desde' => now()->subDays(10),
        'frequencia_dias' => 1,
        'proxima_varredura_em' => now()->subHour(),
        'ultima_verificacao_em' => now()->subDay(),
        'cobrado_ate' => now()->addDays(20),
    ], $extra));

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => now()->subDays(2)->toDateString(),
        'texto' => 'Certidão de Publicação Expedida',
        'hash' => ProcessoMovimentacao::hashDe(now()->subDays(2)->toDateString(), 'Certidão de Publicação Expedida'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO,
        'prazo_inicio_em' => now()->addDays(5)->toDateString(),
    ]);

    return $processo;
}

// ─────────────────────────────────────────────────────────────────────────────────────────────
// A prévia — o conteúdo do modal
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('a previa identifica o processo e separa o que fica do que para', function () {
    $processo = processoParaParar($this->user);

    $this->actingAs($this->user)
        ->getJson("/app/processos/{$processo->id}/desmonitorar/previa")
        ->assertOk()
        // Identidade vem do SERVIDOR: o modal não pode confiar no texto da linha clicada.
        ->assertJsonPath('numero', '0041913-62.2006.8.26.0224')
        ->assertJsonPath('classe', 'Execução Fiscal')
        ->assertJsonPath('movimentacoes', 1)
        // Prazo já detectado continua na agenda — dizer isso é o que impede o usuário de achar
        // que parar apaga o compromisso que ele já anotou.
        ->assertJsonPath('prazos_futuros', 1)
        // O que este processo custa por verificação, e o que ele vinha custando no ritmo dele.
        // `cobrado_ate` saiu da resposta em 2026-08-18: não há ciclo pago a preservar.
        // `1` e não `1.0`: json_encode de um float redondo vira inteiro, e assertJsonPath compara
        // com ===.
        ->assertJsonPath('preco_varredura', 1)
        ->assertJsonPath('frequencia_dias', 1)
        ->assertJsonPath('mensal_estimado', 30);
});

test('a previa nao cobra nada', function () {
    $processo = processoParaParar($this->user);
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
    $antes = app(SaldoService::class)->getBalance($this->user->fresh());

    $this->actingAs($this->user)
        ->getJson("/app/processos/{$processo->id}/desmonitorar/previa")
        ->assertOk();

    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($antes);
});

test('a previa nao promete escada de volume: o preco nao muda com a carteira', function () {
    // ⚠️ Este teste era o inverso até 2026-08-18. Com 10 monitorados a carteira estava na faixa de
    // R$ 14 e tirar um a devolvia para R$ 15 — a prévia avisava que os que FICAM encareceriam.
    // Não há mais faixa: o unitário é o mesmo com 1 ou com 1.000, e a resposta não carrega mais
    // `perde_faixa`/`preco_apos`.
    $ids = [];
    foreach (range(1, 10) as $i) {
        $ids[] = Processo::create([
            'user_id' => $this->user->id,
            'numero_cnj' => str_pad((string) $i, 20, '0', STR_PAD_LEFT),
            'numero_formatado' => 'P'.$i,
            'tribunal' => '8.26',
            'monitorado' => true,
            'frequencia_dias' => 1,
        ])->id;
    }

    $this->actingAs($this->user)
        ->getJson("/app/processos/{$ids[0]}/desmonitorar/previa")
        ->assertOk()
        ->assertJsonPath('carteira', 10)
        ->assertJsonPath('preco_varredura', 1)
        ->assertJsonMissingPath('perde_faixa')
        ->assertJsonMissingPath('preco_apos')
        ->assertJsonMissingPath('cobrado_ate');
});

test('a previa reflete a cadencia real do processo, nao o ritmo diario', function () {
    // Processo em cadência afrouxada custa menos, e o modal precisa dizer o número dele — não uma
    // média da carteira nem o teto diário.
    $processo = processoParaParar($this->user, ['frequencia_dias' => 3]);

    $this->actingAs($this->user)
        ->getJson("/app/processos/{$processo->id}/desmonitorar/previa")
        ->assertOk()
        ->assertJsonPath('frequencia_dias', 3)
        // 30/3 = 10 verificações × R$ 1,00 (piso Free da escada fixa)
        ->assertJsonPath('mensal_estimado', 10);
});

test('a previa de processo de outra conta devolve 404', function () {
    $outro = User::factory()->create();
    $processo = processoParaParar($outro);

    $this->actingAs($this->user)
        ->getJson("/app/processos/{$processo->id}/desmonitorar/previa")
        ->assertNotFound();
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// O desligamento — tudo volta ao estado anterior de bloqueio
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('parar devolve o processo ao estado nao monitorado, sem agenda de varredura', function () {
    $processo = processoParaParar($this->user);

    $this->actingAs($this->user)
        ->deleteJson("/app/processos/{$processo->id}/monitorar")
        ->assertOk()
        ->assertJsonPath('ok', true);

    $processo->refresh();

    expect($processo->monitorado)->toBeFalse()
        // Sem próxima varredura agendada não há como o scheduler tropeçar nele.
        ->and($processo->proxima_varredura_em)->toBeNull()
        ->and($processo->monitoramento_pausado_motivo)->toBe('manual')
        // O acervo é do usuário: ele pagou por ele.
        ->and($processo->movimentacoes()->count())->toBe(1);
});

test('processo parado nao e varrido nem cobrado pelo ciclo do scheduler', function () {
    $processo = processoParaParar($this->user);
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $this->actingAs($this->user)->deleteJson("/app/processos/{$processo->id}/monitorar")->assertOk();

    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());
    $verificadoAntes = $processo->fresh()->ultima_verificacao_em;

    // A varredura de verdade jamais deve ser alcançada: se for, o mock explode o teste.
    $this->mock(VarreduraProcessos::class, function ($mock) {
        $mock->shouldNotReceive('executar');
    });

    $this->artisan('monitoramento:varrer-processos')
        ->expectsOutputToContain('Nenhum processo vencido')
        ->assertExitCode(0);

    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes)
        ->and($processo->fresh()->ultima_verificacao_em?->toIso8601String())
        ->toBe($verificadoAntes?->toIso8601String())
        ->and($processo->fresh()->cobrado_ate?->toIso8601String())
        ->toBe($processo->cobrado_ate?->toIso8601String());
});

test('job de varredura ignora processo parado — nao cobra e nao consulta', function () {
    $processo = processoParaParar($this->user);
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $this->actingAs($this->user)->deleteJson("/app/processos/{$processo->id}/monitorar")->assertOk();

    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());

    $varredura = $this->mock(VarreduraProcessos::class, function ($mock) {
        $mock->shouldNotReceive('executar');
    });

    (new VarrerProcessosJob([$processo->id]))->handle($varredura, app(CobrancaMonitoramento::class));

    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes);
});

test('a cobranca recusa processo parado mesmo se chamada direto', function () {
    $processo = processoParaParar($this->user, ['cobrado_ate' => now()->subDay()]);
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $this->actingAs($this->user)->deleteJson("/app/processos/{$processo->id}/monitorar")->assertOk();

    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());

    expect(app(CobrancaMonitoramento::class)->cobrarProcesso($processo->fresh()))
        ->toBe(CobrancaMonitoramento::INATIVO)
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes);
});

test('as tres telas com o botao de parar tambem trazem o modal', function () {
    $processo = processoParaParar($this->user);

    // Botão sem modal na página cai no `confirm()` nativo — o defeito que esta feature removeu.
    // O detalhe é o caso que mais escapa: ele NÃO inclui `_modais` (aquele partial exige variáveis
    // do acervo), então o modal precisa entrar por partial próprio.
    foreach (['/app/processos', '/app/processos/acervo?modo=lista', "/app/processos/{$processo->id}"] as $url) {
        $this->actingAs($this->user)->get($url)
            ->assertOk()
            ->assertSee('modal-parar-monitoramento', false);
    }
});

test('a tela volta a oferecer Monitorar, sem badge de monitorado', function () {
    $processo = processoParaParar($this->user);

    $this->actingAs($this->user)->deleteJson("/app/processos/{$processo->id}/monitorar")->assertOk();

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        // Volta o botão de compra, com o preço vigente. O componente escreve
        // "Monitorar · R$ x,xx/unidade" (`components/processos/botao-monitorar`); "Monitorar por"
        // era a redação de uma versão anterior e não existe no blade — asserção órfã e vermelha.
        // Aqui o setup força o caminho por verificação (`gratuitoPorVerificacao`).
        ->assertSee('Monitorar · R$ 1,00/verificação')
        // E some a ação de parar: `data-desmonitorar` é o gatilho do modal.
        ->assertDontSee('data-desmonitorar', false);
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// Religar — a promessa do modal sobre o ciclo já pago
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('voltar a monitorar restaura o estado sem cobrar pelo religar em si', function () {
    Bus::fake([VarrerProcessosJob::class]);

    $processo = processoParaParar($this->user);
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $this->actingAs($this->user)->deleteJson("/app/processos/{$processo->id}/monitorar")->assertOk();

    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());

    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', ['numero' => '0041913-62.2006.8.26.0224'])
        ->assertOk()
        ->assertJsonPath('ok', true);

    $processo->refresh();

    expect($processo->monitorado)->toBeTrue()
        // O selo de pausa manual tem de sair, senão o scheduler nunca mais pega o processo.
        ->and($processo->monitoramento_pausado_motivo)->toBeNull()
        ->and($processo->proxima_varredura_em)->not->toBeNull()
        // ⚠️ A promessa do modal MUDOU em 2026-08-18. Antes era "o ciclo já pago vale até tal dia,
        // religar não cobra de novo". Agora não há ciclo: religar não cobra nada por si, e a
        // primeira cobrança acontece na próxima verificação de verdade.
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes);
});

test('religar cobra a proxima verificacao uma vez so', function () {
    Bus::fake([VarrerProcessosJob::class]);

    $processo = processoParaParar($this->user);
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $this->actingAs($this->user)->deleteJson("/app/processos/{$processo->id}/monitorar")->assertOk();

    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());

    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', ['numero' => '0041913-62.2006.8.26.0224'])
        ->assertOk();

    $processo->refresh();

    expect(app(CobrancaMonitoramento::class)->cobrarProcesso($processo))
        ->toBe(CobrancaMonitoramento::COBRADO)
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))
        ->toBe(round($saldoAntes - 1.00, 2))
        // Idempotência: a segunda passada (scheduler coincidindo com o job) encontra a reserva e
        // não debita de novo.
        ->and(app(CobrancaMonitoramento::class)->cobrarProcesso($processo->fresh()))
        ->toBe(CobrancaMonitoramento::AGENDADA)
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))
        ->toBe(round($saldoAntes - 1.00, 2));
});
