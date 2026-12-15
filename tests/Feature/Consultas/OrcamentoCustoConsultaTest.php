<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\PjeConsultaPublicaProvider;
use App\Support\Consultas\OrcamentoCustoConsulta;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Felipe, 24/11/2026: "mesmo com o teto não pode exceder o que o usuário paga, não podemos ficar no
 * prejuízo". O teto por fonte só barrava a 2ª repetição: dois graus do PJe do TJBA repetindo iam a
 * R$ 7,33 numa busca nacional de R$ 3,90 (o lote 1170 custou R$ 14,23).
 */
function loteDeOrcamento(array $resumo, array $fontes = ['tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau'], int $alvos = 1): ConsultaLote
{
    [$loteId] = montarLoteParticipante();
    DB::table('consulta_lotes')->where('id', $loteId)->update([
        'resultado_resumo' => json_encode($resumo), 'fontes_selecionadas' => json_encode($fontes), 'total_participantes' => $alvos,
    ]);

    return ConsultaLote::find($loteId);
}

function buscaNacionalDeOrcamento(array $precos, ?int $cota = null): ConsultaLote
{
    $fontes = array_keys($precos);

    return loteDeOrcamento(['busca_nacional' => ['fontes' => $fontes, 'precos' => $precos, 'cota_registro_id' => $cota]], $fontes);
}

function gastoRegistrado(int $loteId, string $fonte, float $reais): void
{
    DB::table('provedor_custos')->insert([
        'provedor' => 'tjba_pje', 'slug' => 'tjba-pje', 'fonte_chave' => $fonte, 'custo_reais' => $reais,
        'consulta_lote_id' => $loteId, 'status' => 'retry', 'created_at' => now(),
    ]);
}

beforeEach(function () {
    config([
        'consultas.orcamento_custo.fontes' => ['tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau'],
        'consultas.orcamento_custo.reserva_busca_nacional' => 0.95,
        'consultas.orcamento_custo.valor_unidade_padrao' => 1.46,
        'advocacia.custo_impostos_taxas_pct' => 15,
        'api.busca_nacional.preco_avulso' => 3.90,
    ]);
});

it('busca nacional paga: o pago menos imposto e reserva, dividido entre os graus que ainda não rodaram', function () {
    // R$ 3,90 rateado em 3 tribunais; líquido 3,315 − reserva 0,95 = 2,365 para os dois graus.
    $lote = buscaNacionalDeOrcamento(['tjba_pje_primeiro_grau' => 1.30, 'tjba_pje_segundo_grau' => 1.30, 'tjsp' => 1.30]);

    expect(OrcamentoCustoConsulta::restante($lote, 'tjba_pje_primeiro_grau', null))->toBe(1.18);

    // O 1º grau gastou R$ 1,00: o 2º leva o resto inteiro.
    gastoRegistrado($lote->id, 'tjba_pje_primeiro_grau', 1.00);
    expect(OrcamentoCustoConsulta::restante($lote, 'tjba_pje_segundo_grau', null))->toBe(1.36);

    // Os dois já gastaram: a repetição do 1º grau só tem o que sobrou.
    gastoRegistrado($lote->id, 'tjba_pje_segundo_grau', 1.20);
    expect(OrcamentoCustoConsulta::restante($lote, 'tjba_pje_primeiro_grau', null))->toBe(0.16);

    gastoRegistrado($lote->id, 'tjba_pje_primeiro_grau', 0.50);
    expect(OrcamentoCustoConsulta::restante($lote, 'tjba_pje_primeiro_grau', null))->toBe(0.0);
});

it('busca nacional em cortesia vale como avulsa, nunca como zero', function () {
    $lote = buscaNacionalDeOrcamento(['tjba_pje_primeiro_grau' => 0.0, 'tjba_pje_segundo_grau' => 0.0]);

    expect(OrcamentoCustoConsulta::restante($lote, 'tjba_pje_segundo_grau', null))->toBe(1.18);
});

it('busca nacional pela cota vale a unidade do plano (mensalidade ÷ consultas do mês)', function () {
    $lote = buscaNacionalDeOrcamento(['tjba_pje_primeiro_grau' => 0.0, 'tjba_pje_segundo_grau' => 0.0], cota: 7);
    assinarPlanoTeste(\App\Models\User::find($lote->user_id), 'essencial');

    // 🔴 Cota diária (08/12/2026): Essencial R$ 49 ÷ (10 × 30) = 0,1633; líquido 0,1388 não cobre a
    // reserva de 0,95 dos outros tribunais, e o TJBA PJe fica sem orçamento. Era R$ 49 ÷ 15 = 0,91 por
    // grau. Decisão pendente do Felipe (quantas unidades vale a busca nacional na cota diária).
    expect(OrcamentoCustoConsulta::restante($lote, 'tjba_pje_primeiro_grau', null))->toBe(0.0);
});

it('busca nacional pela cota num plano mensal (acordo) segue com orçamento', function () {
    $lote = buscaNacionalDeOrcamento(['tjba_pje_primeiro_grau' => 0.0, 'tjba_pje_segundo_grau' => 0.0], cota: 7);
    $dono = \App\Models\User::find($lote->user_id);
    assinarPlanoTeste($dono, 'essencial');
    $plano = $dono->fresh()->subscription->plan;
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, ['consultas_inclusas_dia' => 0, 'consultas_inclusas_mes' => 15])]);

    // R$ 49 ÷ 15 = 3,2667; líquido 2,7767 − 0,95 = 1,8267, metade para cada grau.
    expect(OrcamentoCustoConsulta::restante($lote, 'tjba_pje_primeiro_grau', null))->toBe(0.91);
});

it('cota sem mensalidade conhecida usa a menor unidade da escada', function () {
    $lote = buscaNacionalDeOrcamento(['tjba_pje_primeiro_grau' => 0.0], cota: 7);

    // 1,46 × 0,85 = 1,241 − 0,95 = 0,291.
    expect(OrcamentoCustoConsulta::restante($lote, 'tjba_pje_primeiro_grau', null))->toBe(0.29);
});

it('consulta avulsa: o que pagou pelo alvo menos o custo máximo das outras fontes', function () {
    config(['advocacia.custo_maximo.tjsp_x' => 0.30]);
    $lote = loteDeOrcamento([], ['tjba_pje_segundo_grau', 'tjsp_x']);

    // (2,00 + 0,50) × 0,85 = 2,125 − 0,30 = 1,825.
    expect(OrcamentoCustoConsulta::restante($lote, 'tjba_pje_segundo_grau', ['tjba_pje_segundo_grau' => 2.00, 'tjsp_x' => 0.50]))->toBe(1.82);
});

it('consulta avulsa com vários alvos conta só o gasto desta execução', function () {
    $lote = loteDeOrcamento([], ['tjba_pje_segundo_grau'], alvos: 3);
    gastoRegistrado($lote->id, 'tjba_pje_segundo_grau', 1.50); // de outro alvo

    expect(OrcamentoCustoConsulta::restante($lote, 'tjba_pje_segundo_grau', ['tjba_pje_segundo_grau' => 2.00]))->toBe(1.70)
        ->and(OrcamentoCustoConsulta::restante($lote, 'tjba_pje_segundo_grau', ['tjba_pje_segundo_grau' => 2.00], ['tjba_pje_segundo_grau' => 1.50]))->toBe(0.20);
});

it('sem preço de venda (lote de plano, monitoramento) ou fonte de custo fixo, não há orçamento', function () {
    $lote = loteDeOrcamento([], ['tjba_pje_segundo_grau']);

    expect(OrcamentoCustoConsulta::restante($lote, 'tjba_pje_segundo_grau', null))->toBeNull()
        ->and(OrcamentoCustoConsulta::restante($lote, 'tjsp_x', ['tjsp_x' => 1.0]))->toBeNull();
});

it('o job passa o orçamento à origem em buscas e não chama quando não cabe nem uma', function () {
    config([
        'consultas.providers.tjba_pje.habilitado' => true, 'consultas.providers.tjba_pje.busca_partes_habilitada' => true,
        'consultas.providers.tjba_pje.custo_captcha' => 0.04,
        'services.twocaptcha.key' => 'teste', 'consultas.retry.auto.max_tentativas' => 2, 'consultas.retry.auto.cooldown_segundos' => 0,
        'consultas.retry.auto.teto_gasto_reais' => 0, 'advocacia.fontes_publicas_liberadas' => ['tjba_pje_segundo_grau'],
    ]);
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    DB::table('consulta_lotes')->where('id', $loteId)->update(['fontes_selecionadas' => json_encode(['tjba_pje_segundo_grau'])]);

    $pedidas = [];
    \Pest\Laravel\partialMock(PjeConsultaPublicaProvider::class)->shouldReceive('consultar')
        ->andReturnUsing(function (string $slug, array $params) use (&$pedidas) {
            $pedidas[] = $params['max_buscas'] ?? null;

            return new RespostaProvider('retry', 200, [], 'O PJe TJBA não confirmou uma pesquisa completa.', false, 1.20);
        });

    // R$ 2,00 × 0,85 = 1,70: a 1ª leva 42 buscas (a config ainda corta em 40), a 2ª o que sobrou
    // dos R$ 1,20 gastos (0,50 → 12), e a 3ª não cabe: não chama a origem.
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId, tabId: 'tab-test',
        consultasIncluidas: ['tjba_pje_segundo_grau'], alvo: ['cnpj' => '19131243000197', 'documento' => '19131243000197'],
        etapas: ['Preparando', 'Processos'], precosVenda: ['tjba_pje_segundo_grau' => 2.00],
    );

    expect($pedidas)->toBe([42, 12])
        ->and((float) DB::table('provedor_custos')->where('consulta_lote_id', $loteId)->sum('custo_reais'))->toBe(2.40);
    $erro = ((array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados)['_fontes_erro']['tjba_pje_segundo_grau'];
    expect($erro['status'])->toBe('retry');
});
