<?php

use App\Actions\Monitoramento\DispararConsultaMonitoramento;
use App\Models\ConsultaLote;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Motor de cobrança POR VERIFICAÇÃO: o Gratuito virou mensal em 2026-10-08 (ver o helper).
    gratuitoPorVerificacao();
    // A fonte paga do fixture é InfoSimples: sem o gate ligado ela não é vendável no test env e o
    // store barra a assinatura por indisponibilidade. Era `analise_fiscal` até 2026-09-03, quando
    // o raio-X tributário voltou para o cadastro grátis e a chave saiu da vitrine.
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    // Preço da `cndt` fixado no catálogo: o assunto é "o ciclo lê o catálogo", não a tabela do dia.
    \App\Models\FontePreco::updateOrCreate(['chave' => 'cndt'], ['preco' => 1.00, 'ativo' => true]);
});

/**
 * F5 (migração por-fonte, backward-compat): monitoramento à la carte convive com a escada
 * legada. Assinatura à la carte guarda `fontes` (plano_id null); custo/etapas/estorno vêm do
 * catálogo. `cndt` (R$1) é a fonte paga usada aqui.
 */
function participanteAssinaturaAlaCarteDe(User $user, string $doc = '11222333000181'): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => $doc, 'uf' => 'SP', 'razao_social' => 'ACME',
    ]);
}

it('custoCiclo à la carte lê o total precificado do catálogo, não o plano', function () {
    $user = User::factory()->create();
    $p = participanteAssinaturaAlaCarteDe($user);
    $a = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => null,
        'fontes' => ['cndt'], 'status' => 'ativo', 'frequencia_dias' => 30,
        'proxima_execucao_em' => now(),
    ]);

    expect($a->usaAlaCarte())->toBeTrue()
        ->and($a->custoCiclo())->toBe(1.0);
});

it('disparo à la carte cria lote SEM plano e COM fontes_selecionadas, cobra o total do catálogo', function () {
    Bus::fake();
    $user = User::factory()->create(['credits' => 100]);
    $p = participanteAssinaturaAlaCarteDe($user);
    $a = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => null,
        'fontes' => ['cndt'], 'status' => 'ativo', 'frequencia_dias' => 30,
        'proxima_execucao_em' => now(),
    ]);

    $consulta = app(DispararConsultaMonitoramento::class)->execute($a);

    expect($consulta->status)->toBe('pendente')
        ->and($consulta->consulta_lote_id)->not->toBeNull();

    $lote = ConsultaLote::find($consulta->consulta_lote_id);
    expect($lote->plano_id)->toBeNull()
        ->and($lote->fontes_selecionadas)->toBe(['cndt'])
        ->and((float) $lote->creditos_cobrados)->toBe(1.0);
    Bus::assertBatchCount(1);
});

it('mantém só as fontes vigentes no preço e no lote da assinatura antiga, sem trocar protestos', function () {
    Bus::fake();
    $user = User::factory()->create(['credits' => 100]);
    $fontes = ['cenprot_sp_protestos', 'cndt', 'protestos_resumo'];
    $a = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => participanteAssinaturaAlaCarteDe($user)->id,
        'fontes' => $fontes, 'status' => 'ativo', 'frequencia_dias' => 30, 'proxima_execucao_em' => now(),
    ]);

    expect($a->fontesSelecionadas())->toBe(['cndt'])
        ->and($a->fontesDoCiclo())->toBe(['cndt'])
        ->and($a->custoCiclo())->toBe(1.0);

    $consulta = app(DispararConsultaMonitoramento::class)->execute($a);
    $lote = ConsultaLote::findOrFail($consulta->consulta_lote_id);
    expect($a->fresh()->fontes)->toBe($fontes)
        ->and($lote->fontes_selecionadas)->toBe(['cndt'])
        ->and((float) $lote->creditos_cobrados)->toBe(1.0)
        ->and((float) $user->fresh()->credits)->toBe(99.0);
    Bus::assertBatchCount(1);
});

it('não converte retirada em plano, consulta gratuita sem teto ou autorização para dado sensível', function (array $fontes, string $erro) {
    Bus::fake();
    $user = User::factory()->create(['credits' => 100]);
    $a = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => participanteAssinaturaAlaCarteDe($user)->id,
        'fontes' => $fontes, 'status' => 'ativo', 'frequencia_dias' => 30, 'proxima_execucao_em' => now(),
    ]);

    expect($a->usaAlaCarte())->toBeTrue()
        ->and($a->custoCiclo())->toBe(0.0);

    $consulta = app(DispararConsultaMonitoramento::class)->execute($a);
    expect($consulta->status)->toBe('erro')
        ->and($consulta->error_code)->toBe($erro)
        ->and((float) $consulta->creditos_cobrados)->toBe(0.0)
        ->and($consulta->consulta_lote_id)->toBeNull()
        ->and($a->fresh()->fontes)->toBe($fontes)
        ->and((float) $user->fresh()->credits)->toBe(100.0);
    Bus::assertBatchCount(0);
})->with([
    'chave' => [['cenprot_sp_protestos'], 'fontes_retiradas'],
    'alias' => [['cenprot-sp-protestos'], 'fontes_retiradas'],
    'slug' => [['cenprot-sp/protestos'], 'fontes_retiradas'],
    'só restou cadastro' => [['cenprot_sp_protestos', 'cadastro'], 'fontes_retiradas'],
    'restou sensível sem declaração' => [['cenprot_sp_protestos', 'mandado_prisao'], 'finalidade_sensivel_ausente'],
]);

it('disparo legado (plano) segue com plano_id no lote e fontes null — backward-compat', function () {
    Bus::fake();
    $user = User::factory()->create(['credits' => 100]);
    $plano = MonitoramentoPlano::porCodigo('licitacao');
    $p = participanteAssinaturaAlaCarteDe($user);
    $a = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => $plano->id,
        'status' => 'ativo', 'frequencia_dias' => 30, 'proxima_execucao_em' => now(),
    ]);

    $consulta = app(DispararConsultaMonitoramento::class)->execute($a);

    $lote = ConsultaLote::find($consulta->consulta_lote_id);
    expect($lote->plano_id)->toBe($plano->id)
        ->and($lote->fontes_selecionadas)->toBeNull();
    Bus::assertBatchCount(1);
});

it('store aceita fontes[] e cria assinatura à la carte (plano_id null)', function () {
    $user = User::factory()->trialAtivo()->create();
    $p = participanteAssinaturaAlaCarteDe($user);

    actingAs($user)->post(route('app.monitoramento.assinatura.criar'), [
        'participante_id' => $p->id, 'fontes' => ['cndt'], 'frequencia' => 'mensal',
    ])->assertSuccessful();

    assertDatabaseHas('monitoramento_assinaturas', [
        'participante_id' => $p->id, 'user_id' => $user->id, 'plano_id' => null,
    ]);
    $a = MonitoramentoAssinatura::where('participante_id', $p->id)->first();
    expect($a->fontes)->toBe(['cndt']);
});

it('store rejeita seleção à la carte só-grátis (422) — não vira monitor gratuito sem teto', function () {
    $user = User::factory()->trialAtivo()->create();
    $p = participanteAssinaturaAlaCarteDe($user);

    actingAs($user)->post(route('app.monitoramento.assinatura.criar'), [
        'participante_id' => $p->id, 'fontes' => ['cadastro'], 'frequencia' => 'mensal',
    ])->assertStatus(422);

    expect(MonitoramentoAssinatura::where('participante_id', $p->id)->exists())->toBeFalse();
});
