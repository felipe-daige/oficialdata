<?php

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Services\Investigacao\DispararBuscaNacionalWeb;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O preview de preço (`calcular-custo`) precisa aplicar a MESMA cota da franquia que o débito real
 * (`executar`) aplica — fix #1, 2026-09-30.
 *
 * Antes desta correção, `calcularCustoFontes()` precificava o lote inteiro, cru, sem nunca chamar
 * `ExecutarLoteAvulsoService::aplicarFranquia()`. Um assinante com cota sobrando e saldo R$ 0 via o
 * resumo dizer "Saldo insuficiente" (`saldo_suficiente: false`) e o botão Executar travado, para um
 * lote que — se ele clicasse mesmo assim pelo app, não fosse o próprio botão travado — sairia a
 * R$ 0,00 no débito real, porque `executar()` SEMPRE aplicou a cota.
 */
beforeEach(function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    // A cota cobre fonte ORDINÁRIA: na lista e com custo nosso até `planos.reserva_ordinaria`. O
    // exemplo era a `cnd_federal`, que é paga à InfoSimples e por isso é extraordinária (fora da cota).
    expect(App\Support\Planos\EscadaPlanos::ordinaria('certidao_stj'))->toBeTrue()
        ->and(App\Support\Planos\EscadaPlanos::ordinaria('cnd_federal'))->toBeFalse();
});

function assinanteComCotaSemSaldo(int $consultasInclusas): array
{
    $user = usuarioNoPlano('essencial');
    $plano = $user->subscription->plan;
    // Cota diária (08/12/2026): a cota do teste é a do DIA; a mensal acompanha para o zero valer.
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, [
        'consultas_inclusas_dia' => $consultasInclusas,
        'consultas_inclusas_mes' => $consultasInclusas,
    ])]);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    $user = $user->fresh();

    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'PART',
        'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]);

    // Saldo R$ 0 de propósito — é o ponto do teste: a cota, não o saldo, tem que cobrir o lote.
    expect((float) $user->credits)->toBe(0.0);

    return [$user, $pid];
}

test('preview com cota sobrando mostra total R$ 0 e libera o Executar, mesmo com saldo R$ 0', function () {
    [$user, $pid] = assinanteComCotaSemSaldo(consultasInclusas: 10);

    $preview = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['certidao_stj'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PJ'],
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid]],
    ])->assertOk();

    expect((float) $preview->json('custo_total_reais'))->toBe(0.0)
        ->and($preview->json('saldo_suficiente'))->toBeTrue()
        ->and($preview->json('franquia_celulas_cobertas'))->toBe(1)
        ->and($preview->json('franquia_unidades'))->toBe(1)
        ->and($preview->json('franquia_por_eixo'))->toBe(['consultas' => 1]);
});

test('a busca nacional no mesmo pedido conserva a cota diária e confirma só a parte do lote', function () {
    config(['api.busca_nacional.preco_avulso' => 4.50, 'api.busca_nacional.cortesia' => '']);
    [$user, $pid] = assinanteComCotaSemSaldo(consultasInclusas: 1);
    $user->forceFill(['is_admin' => true, 'credits' => 10])->save();

    $pedido = [
        'fontes' => ['certidao_stj', 'busca_processual_nacional'],
        'quantidade' => 1, 'tipos_pessoa' => ['PJ'], 'participante_ids' => [$pid],
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid]],
        'fluxo' => 'alvos', 'frequencia' => 'uma_vez', 'tab_id' => (string) Str::uuid(),
        'finalidade_sensivel' => 'Análise de Risco',
    ];
    $previa = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()
        ->assertJsonPath('total_lote_reais', 0)
        ->assertJsonPath('precos_por_fonte_reais.certidao_stj', 0)
        ->assertJsonPath('precos_por_fonte_reais.busca_processual_nacional', 4.5)
        ->assertJsonPath('custo_total_reais', 4.5)
        ->assertJsonPath('franquia_por_eixo', ['consultas' => 1])
        ->assertJsonPath('franquia_por_fonte.0.chave', 'certidao_stj');

    Bus::fake();
    $nacional = ConsultaLote::create(['user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1]);
    $this->mock(DispararBuscaNacionalWeb::class)->shouldReceive('disparar')->once()
        ->with(Mockery::any(), Mockery::any(), '19131243000197', 'PJ', null, $pedido['finalidade_sensivel'], 'consultas')
        ->andReturn($nacional);
    $envio = $this->postJson('/app/consulta/nova/fontes/executar', $pedido + [
        'total_confirmado' => $previa->json('total_lote_reais'),
    ])->assertOk()->assertJsonPath('busca_nacional_lote_ids', [$nacional->id]);
    $comum = ConsultaLote::findOrFail($envio->json('consulta_lote_id'));
    expect($comum->fontes_selecionadas)->toBe(['certidao_stj'])
        ->and((float) $comum->creditos_cobrados)->toBe(0.0);
});

test('o preview casa com o débito real: cota cobrindo também não debita nada no executar', function () {
    Bus::fake();
    [$user, $pid] = assinanteComCotaSemSaldo(consultasInclusas: 10);

    $preview = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['certidao_stj'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PJ'],
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid]],
    ])->assertOk();

    $resp = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['certidao_stj'],
        'tab_id' => 'tab-cota-preview',
    ])->assertOk();

    $lote = ConsultaLote::find($resp->json('consulta_lote_id'));

    expect((float) $preview->json('custo_total_reais'))->toBe((float) $lote->creditos_cobrados)
        ->and((float) $lote->creditos_cobrados)->toBe(0.0)
        ->and((float) $user->fresh()->credits)->toBe(0.0);
});

test('sem cota (plano sem a capability) o preview continua cobrando o preço cheio e bloqueia', function () {
    [$user, $pid] = assinanteComCotaSemSaldo(consultasInclusas: 0);

    $preview = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['certidao_stj'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PJ'],
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid]],
    ])->assertOk();

    expect((float) $preview->json('custo_total_reais'))->toBeGreaterThan(0.0)
        ->and($preview->json('saldo_suficiente'))->toBeFalse()
        ->and($preview->json('franquia_celulas_cobertas'))->toBe(0);
});

test('fonte extraordinária (paga à revenda) não gasta a cota do dia: sem cota especial, o preview cobra e bloqueia sem saldo', function () {
    [$user, $pid] = assinanteComCotaSemSaldo(consultasInclusas: 10);
    // Desde 16/12/2026 a extraordinária barata (custo até R$ 2) cai na cota especial do mês
    // (`EixoFranquia::ESPECIAIS`), e a `cnd_federal` é uma delas. Zerar a especial isola o que este
    // teste prova: fora da cota do dia e sem especial, ela cobra.
    $plano = $user->subscription->plan;
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, ['especiais_inclusas_mes' => 0])]);
    $user = $user->fresh();

    $preview = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['cnd_federal'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PJ'],
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid]],
    ])->assertOk();

    expect((float) $preview->json('custo_total_reais'))->toBeGreaterThan(0.0)
        ->and($preview->json('saldo_suficiente'))->toBeFalse()
        ->and($preview->json('franquia_celulas_cobertas'))->toBe(0);
});
