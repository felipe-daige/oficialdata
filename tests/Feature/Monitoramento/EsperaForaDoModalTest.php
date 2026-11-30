<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\ConsultaLote;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\MonitorarProcessoService;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

// O cartão de progresso leva `data-lote="<id>"` quando acompanha uma busca, e é esse número que
// liga o poll. O modal de vincular parte usa o mesmo atributo para outra coisa (o texto no plural),
// então procurar só `data-lote=` reprovava a tela por um modal que não acompanha nada.
\Illuminate\Testing\TestResponse::macro('assertSemEsperaDeLote', function () {
    expect($this->getContent())->not->toMatch('/data-lote="\\d/');

    return $this;
});

uses(RefreshDatabase::class);

/**
 * A espera sai do modal: varredura imediata + status grátis + banner na tela de destino.
 *
 * Spec: docs/produtos/monitoramento-processos/espera-fora-do-modal.md
 */
beforeEach(function () {
    // Sem a fonte do TJSP pronta, `ativar()` recusa por cobertura e nenhuma varredura seria
    // despachada — o teste passaria por engano, medindo a recusa em vez do dispatch.
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);

    $this->user = User::factory()->create();
    // A pasta virou obrigatória: processo não nasce sem cliente/participante
    // (`ParteDoProcesso`). O helper dá um dono válido sem inflar a carteira — quem TESTA o
    // vínculo passa o id explícito.
    donoTeste($this->user->id);
    $this->service = app(MonitorarProcessoService::class);
    app(SaldoService::class)->add($this->user, 500, 'manual_add');
});

function processoComMovimentacao(User $user, string $numero): Processo
{
    $processo = Processo::create([
        'user_id' => $user->id,
        'numero_cnj' => Processo::normalizarNumero($numero),
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => Processo::tribunalDoNumero($numero),
        'monitorado' => false,
    ]);

    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => now()->subDay(),
        'texto' => 'Conclusos para despacho',
        'hash' => sha1($processo->id.'|conclusos'),
        'tier' => ProcessoMovimentacao::TIER_RUIDO,
    ]);

    return $processo;
}

/** Lote de busca por documento, no estado pedido. */
function loteDeBusca(User $user, string $status): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => $user->id,
        'status' => $status,
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'tab_id' => 'proc-doLote123',
        'fontes_selecionadas' => ['tjsp_primeiro_grau', 'tjsp_segundo_grau'],
    ]);
}

// ─────────────────────────────────────────────────────────────────────────────────────────────
// F1 — a varredura imediata
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('processo colado por CNJ dispara a varredura imediata', function () {
    // Sem ela a timeline fica vazia até o próximo tick do scheduler, que é HORÁRIO — o usuário
    // paga e olha para uma tela em branco, indistinguível de defeito.
    Bus::fake();

    $r = $this->service->ativar($this->user, '0041913-62.2006.8.26.0224');

    expect($r['ok'])->toBeTrue();
    Bus::assertDispatched(VarrerProcessosJob::class, fn ($job) => $job->processoIds === [$r['processo']->id]);
});

test('processo que ja veio da busca inicia o ciclo sem consultar o tribunal de novo', function () {
    // A consulta paga da busca acabou de trazer as movimentações via ProcessarConsultaJob.
    // Varrer de novo seria pagar duas vezes pelo mesmo dado, com segundos de diferença.
    Bus::fake();

    processoComMovimentacao($this->user, '0041913-62.2006.8.26.0224');

    $r = $this->service->ativar($this->user, '0041913-62.2006.8.26.0224');

    Bus::assertDispatched(VarrerProcessosJob::class, fn ($job) => $job->processoIds === [$r['processo']->id]);
});

test('lote de N processos despacha UM job, nao N', function () {
    // `VarreduraProcessos::agrupar()` cobre até 25 processos da mesma parte numa chamada. Um job
    // por processo transformaria o lote de 25 em 25 chamadas PAGAS.
    Bus::fake();

    $r = $this->service->ativarVarios($this->user, [
        '0041913-62.2006.8.26.0224',
        '1003643-47.2024.8.26.0344',
        '1005214-53.2024.8.26.0344',
    ]);

    expect($r['ativados'])->toBe(3);
    Bus::assertDispatchedTimes(VarrerProcessosJob::class, 1);
    Bus::assertDispatched(VarrerProcessosJob::class, fn ($job) => count($job->processoIds) === 3);
});

test('lote leva todos ao job para cobrar, e a varredura filtra quem ja tem linha de base', function () {
    Bus::fake();

    processoComMovimentacao($this->user, '0041913-62.2006.8.26.0224');

    $this->service->ativarVarios($this->user, [
        '0041913-62.2006.8.26.0224',
        '1003643-47.2024.8.26.0344',
    ]);

    Bus::assertDispatched(VarrerProcessosJob::class, fn ($job) => count($job->processoIds) === 2);
});

test('lote inteiro com linha de base ainda despacha um job para iniciar os ciclos', function () {
    Bus::fake();

    processoComMovimentacao($this->user, '0041913-62.2006.8.26.0224');
    processoComMovimentacao($this->user, '1003643-47.2024.8.26.0344');

    $this->service->ativarVarios($this->user, [
        '0041913-62.2006.8.26.0224',
        '1003643-47.2024.8.26.0344',
    ]);

    Bus::assertDispatchedTimes(VarrerProcessosJob::class, 1);
    Bus::assertDispatched(VarrerProcessosJob::class, fn ($job) => count($job->processoIds) === 2);
});

test('job ignora processo que deixou de ser monitorado antes de rodar', function () {
    // A fila é assíncrona: entre o dispatch e o handle o usuário pode ter desmonitorado. Varrer
    // assim mesmo seria uma chamada paga por algo que ninguém está assinando.
    $processo = processoComMovimentacao($this->user, '0041913-62.2006.8.26.0224');
    $processo->update(['monitorado' => false]);

    $varredura = Mockery::mock(VarreduraProcessos::class);
    $varredura->shouldNotReceive('executar');

    (new VarrerProcessosJob([$processo->id]))->handle($varredura, app(CobrancaMonitoramento::class));
});

test('job cobra antes de varrer o processo sem linha de base', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => Processo::normalizarNumero('0041913-62.2006.8.26.0224'),
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'grau' => 1,
        'monitorado' => true,
        'frequencia_dias' => 1,
        'proxima_varredura_em' => now(),
    ]);

    $varredura = Mockery::mock(VarreduraProcessos::class);
    $varredura->shouldReceive('executar')
        ->once()
        // A verificação foi COBRADA antes de a varredura sair: o débito existe e a reserva de
        // `proxima_varredura_em` está no futuro, afastando o scheduler durante a consulta.
        ->withArgs(fn ($colecao) => $colecao->pluck('id')->all() === [$processo->id]
            && \App\Models\SaldoTransacao::where('type', 'monitoramento_processo')->count() === 1
            && $processo->fresh()->proxima_varredura_em?->isFuture())
        ->andReturn(['chamadas' => 1, 'processos' => 1, 'movimentacoes_novas' => 0, 'notificadas' => 0]);

    (new VarrerProcessosJob([$processo->id]))->handle($varredura, app(CobrancaMonitoramento::class));
});

test('job NAO cobra o processo vindo da busca: o historico ja veio e nada sera consultado', function () {
    $processo = processoComMovimentacao($this->user, '0041913-62.2006.8.26.0224');
    $processo->update([
        'monitorado' => true,
        'grau' => 1,
        'frequencia_dias' => 1,
        'proxima_varredura_em' => now(),
    ]);

    $varredura = Mockery::mock(VarreduraProcessos::class);
    $varredura->shouldNotReceive('executar');

    (new VarrerProcessosJob([$processo->id]))->handle($varredura, app(CobrancaMonitoramento::class));

    // ⚠️ Inverteu em 2026-08-18. No modelo mensal o job cobrava aqui (abria o ciclo que o processo
    // ia consumir) e só pulava a CONSULTA. Com o preço por verificação, cobrar sem consultar seria
    // debitar por serviço não prestado — a cobrança acontece na primeira varredura de verdade.
    expect(\App\Models\SaldoTransacao::where('type', 'monitoramento_processo')->count())->toBe(0)
        ->and($processo->fresh()->proxima_varredura_em?->isFuture())->toBeTrue();
});

test('job nao consulta se o primeiro ciclo nao puder ser cobrado', function () {
    $this->user->forceFill(['credits' => 0])->saveQuietly();
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => Processo::normalizarNumero('0041913-62.2006.8.26.0224'),
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'grau' => 1,
        'monitorado' => true,
        'frequencia_dias' => 1,
        'proxima_varredura_em' => now(),
    ]);

    $varredura = Mockery::mock(VarreduraProcessos::class);
    $varredura->shouldNotReceive('executar');

    (new VarrerProcessosJob([$processo->id]))->handle($varredura, app(CobrancaMonitoramento::class));

    expect($processo->fresh()->cobrado_ate)->toBeNull()
        ->and($processo->fresh()->monitoramento_pausado_motivo)->toBe('saldo');
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// F2 — o status grátis
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('status responde coletado=false enquanto a linha de base nao chegou', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => 'TJSP',
        'monitorado' => true,
    ]);

    $this->actingAs($this->user)
        ->getJson("/app/processos/{$processo->id}/status")
        ->assertOk()
        ->assertJsonPath('processos.0.coletado', false)
        ->assertJsonPath('processos.0.movimentacoes', 0);
});

test('status responde coletado=true quando ha movimentacao', function () {
    $processo = processoComMovimentacao($this->user, '0041913-62.2006.8.26.0224');

    $this->actingAs($this->user)
        ->getJson("/app/processos/{$processo->id}/status")
        ->assertOk()
        ->assertJsonPath('processos.0.coletado', true)
        ->assertJsonPath('processos.0.movimentacoes', 1);
});

test('status nao faz chamada externa', function () {
    // "Já chegou?" é pergunta de leitura. A mesma razão de `statusBusca` ler `tem_mais_paginas`
    // do resultado persistido: perguntar não pode custar dinheiro.
    Http::fake();

    $processo = processoComMovimentacao($this->user, '0041913-62.2006.8.26.0224');

    $this->actingAs($this->user)->getJson("/app/processos/{$processo->id}/status")->assertOk();

    Http::assertNothingSent();
});

test('status de processo de outra conta devolve 404', function () {
    $outro = User::factory()->create();
    $processo = processoComMovimentacao($outro, '0041913-62.2006.8.26.0224');

    $this->actingAs($this->user)
        ->getJson("/app/processos/{$processo->id}/status")
        ->assertNotFound();
});

test('status em lote devolve so os processos do dono', function () {
    // Aqui o id alheio é OMITIDO em vez de virar 404: é poll de listagem, e falhar a requisição
    // inteira por causa de um id estranho apagaria o progresso dos legítimos.
    $outro = User::factory()->create();
    $meu = processoComMovimentacao($this->user, '0041913-62.2006.8.26.0224');
    $alheio = processoComMovimentacao($outro, '1003643-47.2024.8.26.0344');

    $this->actingAs($this->user)
        ->getJson("/app/processos/status?ids={$meu->id},{$alheio->id}")
        ->assertOk()
        ->assertJsonCount(1, 'processos')
        ->assertJsonPath('processos.0.id', $meu->id);
});

test('status sem ids devolve lista vazia sem erro', function () {
    $this->actingAs($this->user)
        ->getJson('/app/processos/status')
        ->assertOk()
        ->assertJsonPath('processos', []);
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// F3 — o banner na tela de destino
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('a tela da busca mostra o progresso enquanto o lote roda', function () {
    // A busca ganhou tela reservada em 2026-09-06: o processamento roda em cima do próprio
    // resultado, como em toda outra consulta paga. Antes ela aterrissava no acervo, onde a espera
    // era uma faixa entre a oferta de monitoramento e uma lista de centenas de linhas.
    $lote = loteDeBusca($this->user, ConsultaLote::STATUS_PROCESSANDO);

    $this->actingAs($this->user)
        ->get('/app/processos/busca/'.$lote->id)
        ->assertOk()
        ->assertSee('data-lote="'.$lote->id.'"', false)
        ->assertSee('Buscando seus processos')
        // O lugar vazio da relação: sem ele a tela em curso é um card solto no topo de uma página
        // em branco, e o usuário fecha a aba achando que perdeu o que pagou.
        ->assertSee('Ainda consultando as fontes');
});

test('a tela da busca nao mostra progresso depois que o lote fecha', function () {
    $lote = loteDeBusca($this->user, ConsultaLote::STATUS_CONCLUIDO);

    $this->actingAs($this->user)
        ->get('/app/processos/busca/'.$lote->id)
        ->assertOk()
        // Sem `data-lote` o poll não liga: banner escondido perguntando "já chegou?" a cada 1,5s
        // é requisição por nada.
        ->assertSemEsperaDeLote()
        ->assertSee('Processos encontrados');
});

test('a tela da busca so responde ao dono do lote', function () {
    $lote = loteDeBusca($this->user, ConsultaLote::STATUS_CONCLUIDO);

    $this->actingAs(User::factory()->create())
        ->get('/app/processos/busca/'.$lote->id)
        ->assertNotFound();
});

test('acervo com ?lote= antigo redireciona para a tela da busca', function () {
    // Favorito, link de e-mail e aba aberta durante o deploy continuam apontando para cá.
    $lote = loteDeBusca($this->user, ConsultaLote::STATUS_PROCESSANDO);

    $this->actingAs($this->user)
        ->get('/app/processos/acervo?lote='.$lote->id.'&tab=proc-abc123')
        ->assertRedirect('/app/processos/busca/'.$lote->id.'?tab=proc-abc123');
});

test('acervo sem ?lote= nao renderiza banner ativo', function () {
    $this->actingAs($this->user)
        ->get('/app/processos/acervo')
        ->assertOk()
        ->assertSemEsperaDeLote();
});

test('lote nao numerico na URL e ignorado', function () {
    $this->actingAs($this->user)
        ->get('/app/processos/acervo?lote=abc')
        ->assertOk()
        ->assertSemEsperaDeLote();
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// Progresso por tribunal — o spinner cego virou strip
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('statusBusca lista um badge por chamada COBRADA do lote', function () {
    // Vem de `fontes_selecionadas`, não do que a tela marcou: listar a intenção do frontend faria
    // a strip prometer uma consulta que não foi paga.
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $this->user->id,
        'status' => 'processando',
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'fontes_selecionadas' => ['tjsp_primeiro_grau', 'tjsp_segundo_grau'],
    ]);

    $this->actingAs($this->user)
        ->getJson("/app/processos/busca/{$lote->id}/status")
        ->assertOk()
        ->assertJsonCount(2, 'fontes')
        ->assertJsonPath('fontes.0.chave', 'tjsp_primeiro_grau');
});

test('statusBusca devolve o progresso vivo do MESMO cache da tela de consulta', function () {
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $this->user->id,
        'status' => 'processando',
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'fontes_selecionadas' => ['tjsp_primeiro_grau'],
    ]);

    // Contrato do ProcessarConsultaJob — a busca lê, não reinventa.
    cache()->put("progresso:{$this->user->id}:proc-abc123", [
        'fonte_nome' => 'TJSP 1º Grau',
        'fonte_indice' => 1,
        'fonte_total' => 2,
        'progresso' => 40,
        'mensagem' => 'Consultando TJSP 1º Grau (1 de 2)',
    ], 600);

    $this->actingAs($this->user)
        ->getJson("/app/processos/busca/{$lote->id}/status?tab=proc-abc123")
        ->assertOk()
        ->assertJsonPath('progresso.fonte_indice', 1)
        ->assertJsonPath('progresso.pct', 40)
        ->assertJsonPath('progresso.mensagem', 'Consultando TJSP 1º Grau (1 de 2)');
});

test('statusBusca diz QUAL fonte está em curso, não só a posição dela', function () {
    // 🔴 A posição do job não endereça a strip: ela lista `fontes_selecionadas` e o job conta a
    // lista dele — com o `cadastro` grátis injetado na frente em PJ, reordenada por etapa e sem o
    // que está fora do ar. Enquanto a posição mandava, o job em "2 de 3" (o 1º tribunal, chamada
    // ainda no ar) pintava esse tribunal de ✓ consultado e acendia o seguinte.
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $this->user->id,
        'status' => 'processando',
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'fontes_selecionadas' => ['tjsp_primeiro_grau', 'tjsp_segundo_grau'],
    ]);

    cache()->put("progresso:{$this->user->id}:proc-chave", [
        'fonte_nome' => 'TJSP 1º Grau',
        'fonte_chave' => 'tjsp_primeiro_grau',
        'fonte_indice' => 2,
        'fonte_total' => 3,
        'progresso' => 40,
    ], 600);

    $this->actingAs($this->user)
        ->getJson("/app/processos/busca/{$lote->id}/status?tab=proc-chave")
        ->assertOk()
        ->assertJsonPath('progresso.fonte_chave', 'tjsp_primeiro_grau');
});

test('progresso de OUTRO usuario nao vaza pelo tab', function () {
    // A chave do cache é por user; o tab vem da URL e não pode ser usado para ler alheio.
    $outro = User::factory()->create();
    cache()->put("progresso:{$outro->id}:proc-abc123", ['mensagem' => 'segredo'], 600);

    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $this->user->id,
        'status' => 'processando',
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'fontes_selecionadas' => ['tjsp_primeiro_grau'],
    ]);

    $this->actingAs($this->user)
        ->getJson("/app/processos/busca/{$lote->id}/status?tab=proc-abc123")
        ->assertOk()
        ->assertJsonPath('progresso', null);
});

test('tab fora do formato e ignorado em vez de virar chave de cache', function () {
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $this->user->id,
        'status' => 'processando',
        'total_participantes' => 1,
        'creditos_cobrados' => 1,
        'fontes_selecionadas' => ['tjsp_primeiro_grau'],
    ]);

    $this->actingAs($this->user)
        ->getJson("/app/processos/busca/{$lote->id}/status?tab=".urlencode('../../etc'))
        ->assertOk()
        ->assertJsonPath('progresso', null);
});

test('a tela da busca carrega o tab da URL para a strip acompanhar', function () {
    $lote = loteDeBusca($this->user, ConsultaLote::STATUS_PROCESSANDO);

    $this->actingAs($this->user)
        ->get('/app/processos/busca/'.$lote->id.'?tab=proc-abc123')
        ->assertOk()
        ->assertSee('data-tab="proc-abc123"', false);
});

test('sem tab na URL a tela da busca cai no tab do proprio lote', function () {
    // O endereço mínimo é `/app/processos/busca/{lote}` — link copiado sem a query precisa saber
    // em que tribunal a consulta está, senão a espera volta a ser um spinner cego.
    $lote = loteDeBusca($this->user, ConsultaLote::STATUS_PROCESSANDO);

    $this->actingAs($this->user)
        ->get('/app/processos/busca/'.$lote->id)
        ->assertOk()
        ->assertSee('data-tab="'.$lote->tab_id.'"', false);
});

test('painel NAO acompanha a busca — ela tem tela propria', function () {
    // Anunciar "buscando processos" numa tela que não lista processo prometeria um desfecho que
    // ela nunca mostra, e o poll recarregaria o painel para sempre exibir a mesma coisa.
    $this->actingAs($this->user)
        ->get('/app/processos?lote=987')
        ->assertOk()
        ->assertSemEsperaDeLote()
        ->assertDontSee('Buscando processos no tribunal');
});

test('acervo nao mostra mais a espera da busca', function () {
    // A espera saiu daqui: o acervo é "toda a carteira", e a busca é "o que este documento tem".
    $this->actingAs($this->user)
        ->get('/app/processos/acervo')
        ->assertOk()
        ->assertDontSee('Buscando processos no tribunal');
});

test('detalhe de processo monitorado sem movimentacao mostra o banner da linha de base', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => 'TJSP',
        'monitorado' => true,
    ]);

    $this->actingAs($this->user)
        ->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertSee('Buscando as movimentações no tribunal');
});

test('detalhe verificado com movimentacao nao mostra o banner', function () {
    $processo = processoComMovimentacao($this->user, '0041913-62.2006.8.26.0224');
    $processo->update(['monitorado' => true, 'ultima_verificacao_em' => now()]);

    // O partial continua no DOM, mas escondido e SEM os data-attributes — é a ausência deles que
    // garante que nenhum poll dispara para um processo que já tem timeline.
    $this->actingAs($this->user)
        ->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertDontSee('data-ids=', false);
});

test('processo ligado ja no acervo abre sem consultar nem cobrar novamente', function () {
    Bus::fake();
    Http::preventStrayRequests();
    $processo = processoComMovimentacao($this->user, '0004942-81.2024.8.26.0019');
    $processo->update(['ultima_verificacao_em' => now()]);
    $saldo = app(SaldoService::class)->getBalance($this->user->fresh());

    $this->actingAs($this->user)
        ->get('/app/processos/'.$processo->id)
        ->assertOk()
        ->assertDontSee('data-ids=', false);

    Bus::assertNothingDispatched();
    Http::assertNothingSent();
    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldo);
});

test('ficha ja gravada continua mostrando progresso enquanto a consulta esta em andamento', function () {
    $processo = processoComMovimentacao($this->user, '0004942-81.2024.8.26.0019');
    $processo->update(['monitorado' => true, 'ultima_verificacao_em' => now()]);
    app(\App\Services\Monitoramento\ProgressoVarredura::class)->registrando([$processo]);

    $this->actingAs($this->user)
        ->get('/app/processos/'.$processo->id)
        ->assertOk()
        ->assertSee('data-ids="'.$processo->id.'"', false);
});

test('consulta concluida sem movimentacoes abre a ficha sem reiniciar a espera', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00049428120248260019',
        'numero_formatado' => '0004942-81.2024.8.26.0019',
        'tribunal' => 'TJSP',
        'monitorado' => true,
        'ultima_verificacao_em' => now(),
    ]);
    app(\App\Services\Monitoramento\ProgressoVarredura::class)->concluir([$processo]);

    $this->actingAs($this->user)
        ->get('/app/processos/'.$processo->id)
        ->assertOk()
        ->assertDontSee('data-ids=', false);
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// F6 — a espera deixa de ser um spinner cego (e sabe terminar sozinha)
//
// Duas falhas do mesmo defeito, reportadas depois do go-live: depois de PAGAR o monitoramento o
// usuário ficava olhando uma animação sem nenhuma etapa, e quando a varredura acabava sem
// movimentação nova o spinner continuava girando até ele dar F5.
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('ativar emite a etapa 1 ANTES do worker pegar o job', function () {
    // Strip que só nasce quando o worker começa deixaria o primeiro segundo depois do pagamento
    // sem estado nenhum — que é exatamente o spinner cego.
    Bus::fake();

    $r = $this->service->ativar($this->user, '0041913-62.2006.8.26.0224');

    $p = \App\Services\Monitoramento\ProgressoVarredura::ler($this->user->id, $r['processo']->id);

    expect($p['etapa'])->toBe(1)
        ->and($p['concluido'])->toBeFalse()
        ->and($p['etapa_label'])->toBe('Assinatura confirmada');
});

test('status devolve as etapas e o progresso da vez', function () {
    Bus::fake();

    $r = $this->service->ativar($this->user, '0041913-62.2006.8.26.0224');

    $this->actingAs($this->user)
        ->getJson("/app/processos/{$r['processo']->id}/status")
        ->assertOk()
        ->assertJsonPath('etapas', \App\Services\Monitoramento\ProgressoVarredura::ETAPAS)
        ->assertJsonPath('processos.0.progresso.etapa', 1)
        ->assertJsonPath('processos.0.progresso.concluido', false);
});

test('varredura sem movimentacao nova ainda assim CONCLUI a espera', function () {
    // O bug: a tela deduzia "acabou" de `movimentacoes > 0`, então processo sem publicação nova
    // — desfecho legítimo — girava até o teto do poll e só parava com F5.
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => Processo::normalizarNumero('0041913-62.2006.8.26.0224'),
        'numero_formatado' => Processo::formatarNumero('0041913-62.2006.8.26.0224'),
        'tribunal' => Processo::tribunalDoNumero('0041913-62.2006.8.26.0224'),
        'grau' => 1,
        'monitorado' => true,
    ]);

    // Resposta paga válida que não contém este processo: nada a gravar, tudo a concluir.
    $fake = new class implements \App\Services\Consultas\Contracts\ConsultaProvider
    {
        public function nome(): string
        {
            return 'fake';
        }

        public function consultar(string $slug, array $params): \App\Services\Consultas\Dto\RespostaProvider
        {
            return new \App\Services\Consultas\Dto\RespostaProvider('sucesso', 200, ['data' => []], null);
        }
    };
    app()->instance(\App\Services\Consultas\Contracts\ConsultaProvider::class, $fake);

    app(\App\Services\Monitoramento\VarreduraProcessos::class)->executar(collect([$processo]));

    $p = \App\Services\Monitoramento\ProgressoVarredura::ler($this->user->id, $processo->id);

    expect($p['concluido'])->toBeTrue()
        ->and($p['estado'])->toBe('concluido')
        ->and($processo->fresh()->movimentacoes()->count())->toBe(0);
});

test('tribunal fora do ar encerra a espera em vez de girar ate amanha', function () {
    // A próxima tentativa é só no dia seguinte: manter o banner girando seria mentir por 24h.
    config()->set('advocacia.fontes_publicas_liberadas', []);

    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => Processo::normalizarNumero('0041913-62.2006.8.26.0224'),
        'numero_formatado' => Processo::formatarNumero('0041913-62.2006.8.26.0224'),
        'tribunal' => Processo::tribunalDoNumero('0041913-62.2006.8.26.0224'),
        'grau' => 1,
        'monitorado' => true,
    ]);

    app(\App\Services\Monitoramento\VarreduraProcessos::class)->executar(collect([$processo]));

    $p = \App\Services\Monitoramento\ProgressoVarredura::ler($this->user->id, $processo->id);

    expect($p['concluido'])->toBeTrue()
        ->and($p['estado'])->toBe('indisponivel')
        ->and($processo->fresh()->monitoramento_pausado_motivo)->toBe('cobertura');
});

test('job morto encerra a espera com estado de erro', function () {
    $processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'monitorado' => true,
    ]);

    (new VarrerProcessosJob([$processo->id]))->failed(new RuntimeException('worker morreu'));

    $p = \App\Services\Monitoramento\ProgressoVarredura::ler($this->user->id, $processo->id);

    expect($p['estado'])->toBe('erro')->and($p['concluido'])->toBeTrue();
});

test('progresso e escopado por usuario', function () {
    Bus::fake();

    $r = $this->service->ativar($this->user, '0041913-62.2006.8.26.0224');
    $outro = User::factory()->create();

    expect(\App\Services\Monitoramento\ProgressoVarredura::ler($outro->id, $r['processo']->id))->toBeNull();
});
