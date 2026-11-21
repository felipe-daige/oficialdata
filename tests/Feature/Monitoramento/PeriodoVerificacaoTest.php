<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Processo;
use App\Models\User;
use App\Services\Monitoramento\MonitorarProcessoService;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * Período de verificação escolhido pelo cliente — docs/produtos/monitoramento-processos/README.md.
 */
beforeEach(function () {
    // Motor de cobrança POR VERIFICAÇÃO: o Gratuito virou mensal em 2026-10-08 (ver o helper).
    gratuitoPorVerificacao();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);

    // Só ESTE job é falsificado: a fila de teste é `sync`, então a varredura imediata que `ativar()`
    // despacha rodaria inline e faria a chamada paga dentro de um teste de ativação. O resto do
    // barramento (o `Bus::batch` da consulta) continua real.
    Bus::fake([VarrerProcessosJob::class]);

    $this->user = User::factory()->create();
    // A pasta virou obrigatória: processo não nasce sem cliente/participante
    // (`ParteDoProcesso`). O helper dá um dono válido sem inflar a carteira — quem TESTA o
    // vínculo passa o id explícito.
    donoTeste($this->user->id);
    $this->service = app(MonitorarProcessoService::class);
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
});

function processoMonitorado(User $user, array $attrs = []): Processo
{
    return Processo::create(array_merge([
        'user_id' => $user->id,
        'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26',
        'monitorado' => true,
        'frequencia_dias' => 1,
    ], $attrs));
}

test('ativar aceita o periodo escolhido pelo cliente', function () {
    $r = $this->service->ativar($this->user, '0041913-62.2006.8.26.0224', periodo: 7);

    expect($r['ok'])->toBeTrue()
        ->and($r['processo']->frequencia_escolhida)->toBe(7)
        ->and($r['processo']->frequencia_dias)->toBe(7)
        ->and($r['processo']->periodoFixadoPeloCliente())->toBeTrue();
});

test('sem periodo, nasce no modo automatico', function () {
    $r = $this->service->ativar($this->user, '0041913-62.2006.8.26.0224');

    expect($r['processo']->frequencia_escolhida)->toBeNull()
        ->and($r['processo']->frequencia_dias)->toBe(1)
        ->and($r['processo']->periodoFixadoPeloCliente())->toBeFalse();
});

test('periodo invalido cai no automatico em vez de recusar a ativacao', function () {
    // O usuário quer monitorar; o default é seguro (diário). Recusar por causa de um valor
    // estranho seria pior que ignorá-lo.
    $r = $this->service->ativar($this->user, '0041913-62.2006.8.26.0224', periodo: 999);

    expect($r['ok'])->toBeTrue()
        ->and($r['processo']->frequencia_escolhida)->toBeNull();
});

test('periodo escolhido DESLIGA o backoff automatico', function () {
    $p = processoMonitorado($this->user, ['frequencia_escolhida' => 7, 'frequencia_dias' => 7]);

    // Sem movimentação, o modo automático afrouxaria — mas o cliente mandou semanal.
    $this->service->agendarProxima($p, houveMovimentacao: false);
    expect($p->fresh()->frequencia_dias)->toBe(7);

    // Com movimentação, o automático voltaria a diário — a escolha continua valendo.
    $this->service->agendarProxima($p->fresh(), houveMovimentacao: true);
    expect($p->fresh()->frequencia_dias)->toBe(7);
});

test('modo automatico continua afrouxando quando nao ha escolha', function () {
    $p = processoMonitorado($this->user);

    $this->service->agendarProxima($p, houveMovimentacao: false);
    expect($p->fresh()->frequencia_dias)->toBe(2);
});

test('lacuna SOBREPOE a escolha do cliente — o risco ja se materializou', function () {
    $p = processoMonitorado($this->user, [
        'frequencia_escolhida' => 7,
        'frequencia_dias' => 7,
        'possivel_lacuna' => true,
    ]);

    // Já se perdeu movimentação neste processo. Não existe consulta profunda nesta fonte, então
    // encurtar o intervalo é a única defesa — e vale mesmo contra o pedido do usuário, que é
    // avisado na tela.
    $this->service->agendarProxima($p, houveMovimentacao: false);

    expect($p->fresh()->frequencia_dias)->toBe(1)
        // A escolha é PRESERVADA: volta a valer quando a lacuna for suprida.
        ->and($p->fresh()->frequencia_escolhida)->toBe(7);
});

test('periodo retirado do catalogo degrada para automatico, nao fica orfao', function () {
    // Quinzenal (25%) e mensal (38%) saíram em 2026-07-31: com preço único, escolher intervalo
    // longo trocava risco por nada. Quem já os tinha escolhido não pode ficar preso ao período de
    // MAIOR risco, que o produto não oferece mais.
    $p = processoMonitorado($this->user, ['frequencia_escolhida' => 30, 'frequencia_dias' => 30]);

    expect($p->periodoFixadoPeloCliente())->toBeFalse();

    // O motor volta a decidir sozinho, a partir do modo seguro.
    $this->service->agendarProxima($p, houveMovimentacao: true);
    expect($p->fresh()->frequencia_dias)->toBe(1);
});

test('definirPeriodo troca e agenda na hora, sem esperar o ciclo', function () {
    $p = processoMonitorado($this->user, ['frequencia_escolhida' => 7, 'frequencia_dias' => 7]);

    expect($this->service->definirPeriodo($p, 1))->toBeTrue();

    $p->refresh();
    expect($p->frequencia_dias)->toBe(1)
        // Mudar de mensal para diário e só valer no mês seguinte seria o oposto do pedido.
        ->and($p->proxima_varredura_em->lessThanOrEqualTo(now()->addDay()->endOfDay()))->toBeTrue();
});

test('definirPeriodo com null devolve ao automatico', function () {
    $p = processoMonitorado($this->user, ['frequencia_escolhida' => 7, 'frequencia_dias' => 7]);

    expect($this->service->definirPeriodo($p, null))->toBeTrue()
        ->and($p->fresh()->frequencia_escolhida)->toBeNull()
        ->and($p->fresh()->periodoFixadoPeloCliente())->toBeFalse();
});

test('definirPeriodo recusa valor fora da lista', function () {
    $p = processoMonitorado($this->user, ['frequencia_escolhida' => 7]);

    expect($this->service->definirPeriodo($p, 99))->toBeFalse()
        ->and($p->fresh()->frequencia_escolhida)->toBe(7);
});

test('a rota de periodo troca e devolve o estado, com escopo do dono', function () {
    $p = processoMonitorado($this->user);

    $this->actingAs($this->user)
        ->postJson("/app/processos/{$p->id}/periodo", ['periodo' => 7])
        ->assertOk()
        ->assertJson(['ok' => true, 'frequencia_dias' => 7, 'automatico' => false]);

    // String vazia = automático (é o que o <select> manda), não período inválido.
    $this->actingAs($this->user)
        ->postJson("/app/processos/{$p->id}/periodo", ['periodo' => ''])
        ->assertOk()
        ->assertJson(['automatico' => true]);

    $this->actingAs($this->user)
        ->postJson("/app/processos/{$p->id}/periodo", ['periodo' => 99])
        ->assertStatus(422);

    // Processo de outra conta não é alcançável.
    $outro = User::factory()->create();
    $this->actingAs($outro)
        ->postJson("/app/processos/{$p->id}/periodo", ['periodo' => 7])
        ->assertNotFound();
});

test('o catalogo de periodos tem teto de risco de 11% — sem quinzenal nem mensal', function () {
    $riscos = collect(Processo::PERIODOS)->pluck('risco');

    // Risco medido em 147 processos com a janela cheia. O TETO importa: com preço único, um
    // período de 25% ou 38% trocaria risco por nada — só escolheria quem não leu o aviso, e o
    // dano não é proporcional ao percentual (o cliente sente uma intimação perdida, não "38%").
    expect($riscos->max())->toBe(11)
        ->and($riscos->first())->toBe(1)
        ->and($riscos->toArray())->toBe($riscos->sort()->values()->toArray())
        ->and(Processo::PERIODOS[1]['recomendado'])->toBeTrue()
        ->and(Processo::PERIODOS)->not->toHaveKey(15)
        ->and(Processo::PERIODOS)->not->toHaveKey(30);

    // E o catálogo é a autoridade: período fora dele não entra por nenhuma via.
    expect(Processo::periodoValido(30))->toBeNull()
        ->and(Processo::periodoValido(7))->toBe(7);
});

test('a tela oferece os periodos com o risco medido', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('Semanal')
        ->assertSee('Diário (recomendado)')
        ->assertSee('data-risco="11"', false)
        ->assertDontSee('Quinzenal')
        ->assertDontSee('Mensal')
        // ⚠️ A conclusão INVERTEU em 2026-08-18. Com preço mensal, intervalo maior não economizava
        // e a tela precisava dizer isso; com R$ 0,60 por verificação, economiza — e esconder isso
        // seria vender caro por omissão. O que a tela não pode fazer é anunciar a economia sem o
        // risco no mesmo fôlego, senão vira cupom para perder prazo. Asserção nos dois pedaços em
        // vez de na frase inteira, que muda de redação sem mudar de sentido.
        // O rótulo é o do bloco retrátil que a tela realmente tem. "Intervalo maior custa menos"
        // foi a redação de uma versão anterior do modal e saiu do blade — a asserção ficou órfã e
        // vermelha, apontando para texto que não existe em lugar nenhum.
        ->assertSee('Como o intervalo afeta o custo e as movimentações', false)
        ->assertSee('por verificação')
        // Fragmentos que cabem numa linha só do blade: asserção que atravessa quebra de linha
        // depende da indentação do HTML e vira vermelha na primeira reformatação.
        ->assertSee('então verificar a cada 3 dias custa um terço de verificar todo dia.', false);
});
