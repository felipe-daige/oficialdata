<?php

use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Consultas\FranquiaCota;
use App\Support\Api\PrecoBuscaNacional;
use App\Support\Consultas\EixoFranquia;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Preço da busca processual nacional (docs/plataforma/api/busca-processual-nacional.md §3.6):
 * por BUSCA, não por tribunal. 3,90 avulso · 2,90 assinante integrador · 0 + 1 unidade com cota.
 */
function contaBuscaNacional(?string $plano = null): User
{
    $dono = $plano === null ? User::factory()->create() : usuarioNoPlano($plano);
    app(AccountService::class)->ensureForOwner($dono);

    return $dono->refresh();
}

const FONTES_BUSCA_TESTE = ['tjsp_esaj_primeiro_grau', 'tjsc_eproc_primeiro_grau', 'trf4_processos_primeiro_grau'];

it('quem não assina paga o avulso de 3,90 pela busca inteira', function () {
    expect(PrecoBuscaNacional::cotar(contaBuscaNacional(), FONTES_BUSCA_TESTE))
        ->toMatchArray(['coberta' => false, 'total' => 3.90, 'motivo' => 'avulso']);
});

it('assinante integrador, sem cota ordinária, paga 2,90', function () {
    expect(PrecoBuscaNacional::cotar(contaBuscaNacional('integrador'), FONTES_BUSCA_TESTE))
        ->toMatchArray(['coberta' => false, 'total' => 2.90, 'motivo' => 'assinante']);
});

it('plano da escada, de cota diária, paga a busca fora da cota', function () {
    // 09/12/2026: a unidade do dia não paga uma busca de dezenas de tribunais.
    expect(PrecoBuscaNacional::cotar(contaBuscaNacional('escritorio'), FONTES_BUSCA_TESTE))
        ->toMatchArray(['coberta' => false, 'total' => 3.90, 'motivo' => 'avulso']);
});

it('cota mensal (acordo) sai a R$ 0 e coberto', function () {
    $cotado = PrecoBuscaNacional::cotar(cotaMensalNoPlano(contaBuscaNacional('escritorio')), FONTES_BUSCA_TESTE);

    expect($cotado)->toMatchArray(['coberta' => true, 'total' => 0.0, 'motivo' => 'cota'])
        ->and(array_values($cotado['precos']))->toBe([0.0, 0.0, 0.0]);
});

it('o preço da busca é rateado pelos tribunais e soma exato', function () {
    $cotado = PrecoBuscaNacional::cotar(contaBuscaNacional(), FONTES_BUSCA_TESTE);

    expect(array_keys($cotado['precos']))->toBe(FONTES_BUSCA_TESTE)
        ->and(round(array_sum($cotado['precos']), 2))->toBe(3.90)
        ->and($cotado['precos']['tjsp_esaj_primeiro_grau'])->toBe(1.30);
});

it('rateio em centavos: partes iguais e o resto na primeira fonte', function () {
    $precos = PrecoBuscaNacional::ratear(3.90, ['a', 'b', 'c', 'd', 'e', 'f', 'g']);

    expect(round(array_sum($precos), 2))->toBe(3.90)
        ->and($precos['b'])->toBe(0.55)
        ->and($precos['g'])->toBe(0.55)
        ->and($precos['a'])->toBe(0.60);
});

it('acordo de cortesia não muda o preço da busca', function () {
    $this->seed([\Database\Seeders\SubscriptionPlanSeeder::class, \Database\Seeders\PlanoPersonalizadoSeeder::class]);
    $dono = contaBuscaNacional();
    \App\Models\AccountSubscription::create([
        'user_id' => $dono->id,
        'subscription_plan_id' => \App\Models\SubscriptionPlan::where('codigo', \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO)->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now()->subDay(),
        'acordo_personalizado' => [
            'modo_consultas' => 'cortesia', 'cenprot_liberado' => false, 'beneficios' => [], 'fontes' => [],
            'termina_em' => now()->addDays(15)->toIso8601String(),
        ],
    ]);
    $dono->unsetRelation('subscription');

    expect(\App\Support\Consultas\AcordoComercial::para($dono)['modo_consultas'] ?? null)->toBe('cortesia');

    $cotado = PrecoBuscaNacional::cotar($dono, FONTES_BUSCA_TESTE);

    // Cortesia zera a TELA, nunca a chamada de robô: fora da cota a busca custa o avulso.
    expect($cotado['total'])->toBe($cotado['coberta'] ? 0.0 : 3.90)
        ->and($cotado['motivo'])->not->toBe('cortesia');
});

it('o reaproveitamento custa 0,30', function () {
    expect(PrecoBuscaNacional::reaproveitado())->toBe(0.30);
});

it('reservarBusca grava UMA linha de 1 unidade e a cota passa a refletir o consumo', function () {
    $dono = cotaMensalNoPlano(contaBuscaNacional('escritorio'));
    $cota = app(FranquiaCota::class);
    $limite = $cota->limite($dono, EixoFranquia::CONSULTAS);

    // Deixa sobrar exatamente uma unidade.
    FranquiaConsumoRegistro::create([
        'account_id' => $dono->ownedAccount->id, 'eixo' => EixoFranquia::CONSULTAS,
        'unidades' => $limite - 1, 'fonte_chave' => 'cnd_federal', 'alvo_chave' => 'participante:1',
        'created_at' => now(),
    ]);

    expect($cota->cabeBusca($dono))->toBeTrue();

    $lote = \App\Models\ConsultaLote::create(['user_id' => $dono->id, 'status' => 'processando', 'tab_id' => (string) \Illuminate\Support\Str::uuid(), 'total_participantes' => 1]);
    $id = $cota->reservarBusca($dono, 'participante:9', $lote->id);
    $linha = FranquiaConsumoRegistro::find($id);

    expect($linha)->not->toBeNull()
        ->and($linha->unidades)->toBe(1)
        ->and($linha->eixo)->toBe(EixoFranquia::CONSULTAS)
        ->and($linha->fonte_chave)->toBe(PrecoBuscaNacional::CHAVE_COTA)
        ->and($linha->consulta_lote_id)->toBe($lote->id)
        ->and($cota->cabeBusca($dono))->toBeFalse()
        ->and($cota->reservarBusca($dono, 'participante:9', $lote->id))->toBeNull();
});

it('sem cota nenhuma (Gratuito) não cabe e não reserva', function () {
    $dono = contaBuscaNacional();

    expect(app(FranquiaCota::class)->cabeBusca($dono))->toBeFalse()
        ->and(app(FranquiaCota::class)->reservarBusca($dono, 'participante:1', 1))->toBeNull();
});
