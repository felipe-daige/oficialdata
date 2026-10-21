<?php

use App\Models\User;
use App\Services\Admin\TrilhaConsultasService;
use App\Services\Admin\TrilhaExecucoesService;
use App\Services\Admin\TrilhaMonitoramentoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * 20/10/2026: a trilha admin empilhava quatro listas, e a de execuções repetia as chamadas dos
 * pedidos e das verificações (77% das linhas em 7 dias). Agora são quatro abas, uma por unidade:
 * pedidos, certidões monitoradas, processos/OAB monitorados e fora de pedido.
 */
function tabResultado(int $loteId, int $participanteId, string $fonte = 'cnd_federal'): void
{
    DB::table('consulta_resultados')->insert([
        'consulta_lote_id' => $loteId, 'participante_id' => $participanteId, 'consultado_em' => now(),
        'resultado_dados' => json_encode(['_fontes_meta' => [$fonte => ['status' => 'sucesso', 'codigo' => 200]]]),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Um lote disparado por uma assinatura de monitoramento de CNPJ. */
function tabDisparo(int $userId, int $participanteId, string $status = 'ativo'): array
{
    $assinatura = DB::table('monitoramento_assinaturas')->insertGetId([
        'user_id' => $userId, 'participante_id' => $participanteId, 'modo' => 'vencimento', 'status' => $status,
        'fontes' => json_encode(['cnd_federal']), 'frequencia_dias' => 30,
        'proxima_execucao_em' => now()->addDays(20), 'created_at' => now()->subDays(10), 'updated_at' => now(),
    ]);
    $lote = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $userId, 'status' => 'concluido', 'origem' => 'renovacao_certidao', 'total_participantes' => 1,
        'creditos_cobrados' => 0.98, 'tab_id' => 'mon-'.$assinatura, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('monitoramento_consultas')->insert([
        'user_id' => $userId, 'participante_id' => $participanteId, 'assinatura_id' => $assinatura, 'tipo' => 'assinatura',
        'status' => 'sucesso', 'creditos_cobrados' => 0.98, 'consulta_lote_id' => $lote, 'created_at' => now(), 'updated_at' => now(),
    ]);
    tabResultado($lote, $participanteId);

    return [$assinatura, $lote];
}

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
    [$this->pedido, $this->participante, $this->dono] = montarLoteParticipante();
    tabResultado($this->pedido, $this->participante);
    [$this->assinatura, $this->disparo] = tabDisparo($this->dono, $this->participante);
});

it('separa o pedido do disparo do monitoramento', function () {
    $trilha = app(TrilhaConsultasService::class);

    expect(collect($trilha->lotes(['tipo_lote' => TrilhaConsultasService::LOTE_PEDIDO])->items())->pluck('id')->all())->toBe([$this->pedido])
        ->and(collect($trilha->lotes(['tipo_lote' => TrilhaConsultasService::LOTE_MONITORAMENTO])->items())->pluck('id')->all())->toBe([$this->disparo])
        // Sem a chave, os dois — a leitura de sempre.
        ->and($trilha->lotes([])->total())->toBe(2)
        ->and($trilha->loteDeMonitoramento($this->disparo))->toBeTrue()
        ->and($trilha->loteDeMonitoramento($this->pedido))->toBeFalse();
});

it('a renovação pedida à mão conta como monitoramento mesmo sem a amarra', function () {
    DB::table('monitoramento_consultas')->where('consulta_lote_id', $this->disparo)->delete();

    expect(app(TrilhaConsultasService::class)->loteDeMonitoramento($this->disparo))->toBeTrue();
});

it('a aba de pedidos não mostra o disparo, e a de certidões mostra a assinatura e o disparo', function () {
    $pedidos = $this->actingAs($this->admin)->get('/app/admin/consultas')->assertOk()->getContent();
    expect($pedidos)->toContain('data-consulta-lote="'.$this->pedido.'"')
        ->not->toContain('data-consulta-lote="'.$this->disparo.'"')
        ->not->toContain('Verificações do monitoramento')
        ->not->toContain('data-trilha-execucoes');

    $this->actingAs($this->admin)->get('/app/admin/consultas?aba=certidoes')->assertOk()
        ->assertSee('Certidões monitoradas — CNPJ e CPF')
        ->assertSee('data-certidao-monitorada="'.$this->assinatura.'"', false)
        ->assertSee('data-consulta-lote="'.$this->disparo.'"', false)
        ->assertDontSee('data-consulta-lote="'.$this->pedido.'"', false)
        ->assertSee('renova antes de vencer')
        ->assertSee('PART');
});

it('o link direto para um disparo abre na aba de certidões', function () {
    $this->actingAs($this->admin)->get('/app/admin/consultas?lote='.$this->disparo)->assertOk()
        ->assertSee('data-certidao-monitorada', false)
        ->assertSee('data-consulta-lote="'.$this->disparo.'"', false);

    $this->actingAs($this->admin)->get('/app/admin/consultas?aba=certidoes&lote='.$this->pedido)->assertOk()
        ->assertDontSee('data-certidao-monitorada', false)
        ->assertSee('data-consulta-lote="'.$this->pedido.'"', false);
});

it('conta as assinaturas por situação e filtra os encerrados', function () {
    tabDisparo($this->dono, $this->participante, 'cancelado');
    $svc = app(TrilhaMonitoramentoService::class);

    expect((array) $svc->contagemCertidoes([]))->toBe(['ativos' => 1, 'pausados' => 0, 'encerrados' => 1])
        ->and($svc->certidoes(['monitoramento_situacao' => 'encerrado'])->total())->toBe(1)
        // A contagem não se curva ao filtro de situação: o placar mostra as três.
        ->and((array) $svc->contagemCertidoes(['monitoramento_situacao' => 'encerrado']))->toBe(['ativos' => 1, 'pausados' => 0, 'encerrados' => 1]);

    $ativa = collect($svc->certidoes([])->items())->firstWhere('id', $this->assinatura);
    expect($ativa->situacao)->toBe('ativo')
        ->and($ativa->disparos)->toBe(1)
        ->and($ativa->cobrado)->toBe(0.98)
        ->and($ativa->fontes_nomes)->toHaveCount(1)
        ->and($svc->certidoes(['q' => '19.131.243/0001-97'])->total())->toBe(2)
        ->and($svc->certidoes(['user' => $this->admin->id])->total())->toBe(0);
});

it('fora de pedido não repete a chamada do lote nem a da varredura', function () {
    $custo = fn (array $c) => DB::table('provedor_custos')->insert(array_merge([
        'provedor' => 'eproc', 'slug' => 'x', 'fonte_chave' => 'tjmg_eproc_primeiro_grau', 'custo_reais' => 0.01,
        'billable' => true, 'code' => 200, 'status' => 'sucesso', 'created_at' => now(),
    ], $c));
    $custo(['consulta_lote_id' => $this->pedido, 'origem' => 'consulta']);
    $custo(['origem' => 'monitoramento']);
    $custo(['origem' => 'vigilancia_parte']);
    $custo(['origem' => 'canario']);
    $custo(['origem' => null, 'custo_reais' => 0.04]);

    $svc = app(TrilhaExecucoesService::class);
    $fora = collect($svc->execucoes(['fora_de_pedido' => true])->items());

    expect($fora->pluck('origem')->all())->toEqualCanonicalizing(['canario', null])
        ->and((int) $svc->resumo(['fora_de_pedido' => true])->chamadas)->toBe(2)
        ->and(round((float) $svc->resumo(['so_monitoramento' => true])->custo, 2))->toBe(0.02);

    $this->actingAs($this->admin)->get('/app/admin/consultas?aba=fora')->assertOk()
        ->assertSee('Fora de pedido — chamadas a fornecedor sem pedido nem monitoramento')
        ->assertSee('SEM CLIENTE')
        ->assertDontSee('data-consulta-lote', false);
});

it('as abas levam pessoa e período, e a de processos mostra o custo do fornecedor', function () {
    $html = $this->actingAs($this->admin)->get('/app/admin/consultas?aba=processos&user='.$this->dono.'&de=2026-10-01')
        ->assertOk()
        ->assertSee('Monitoramentos — processos, partes e OAB')
        // O custo do fornecedor mora no cartão "Cobrado líquido" desde o redesenho (21/10/2026).
        ->assertSee('data-cartao="Cobrado líquido"', false)
        ->assertSee("custo R$\u{A0}", false)
        ->assertDontSee('data-consulta-lote', false)
        ->getContent();

    expect($html)->toContain('aba=certidoes&amp;user='.$this->dono.'&amp;de=2026-10-01')
        ->toContain('aba=fora&amp;user='.$this->dono.'&amp;de=2026-10-01');
});
