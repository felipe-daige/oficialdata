<?php

use App\Support\Consultas\BuscaProcessual;

/*
 * Preço único da busca processual (Felipe, 10/11/2026) —
 * docs/produtos/monitoramento-processos/preco-unico-busca-processual.md.
 *
 * Os cinco tribunais abaixo são robôs nossos com busca por documento; o custo de captcha é fixado
 * aqui em R$ 0,06 para os números não dependerem da medição de produção.
 */

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

const TRIBUNAIS_BUSCA_UNICA = [
    'tjsp_esaj_primeiro_grau',
    'tjsp_esaj_segundo_grau',
    'tjmg_eproc_primeiro_grau',
    'tjrj_eproc_primeiro_grau',
    'tjsc_eproc_primeiro_grau',
];

beforeEach(function () {
    config()->set('advocacia.busca_processual.preco_unico', true);
    config()->set('advocacia.custo_medido_captcha', array_fill_keys(TRIBUNAIS_BUSCA_UNICA, 0.06));
    config()->set('advocacia.custo_maximo', []);
    config()->set('advocacia.custo_impostos_taxas_pct', 15);
});

test('abrange tribunal de robô próprio com busca por documento', function () {
    expect(BuscaProcessual::abrange('tjsp_esaj_primeiro_grau'))->toBeTrue();
});

test('fonte paga da categoria processos fica fora, e certidão também', function () {
    // `tjsp_primeiro_grau` é FonteProcessual com busca por documento, mas sai pela InfoSimples:
    // cair para R$ 0,25 venderia abaixo do custo de revenda.
    expect(BuscaProcessual::abrange('tjsp_primeiro_grau'))->toBeFalse()
        ->and(BuscaProcessual::abrange('certidao_stj'))->toBeFalse();
});

test('com a flag desligada nada é abrangido', function () {
    config()->set('advocacia.busca_processual.preco_unico', false);

    expect(BuscaProcessual::ativa())->toBeFalse()
        ->and(BuscaProcessual::abrange('tjsp_esaj_primeiro_grau'))->toBeFalse();
});

test('piso da busca é custo real mais uma margem só, com impostos', function () {
    // (3 × 0,06 + 0,10) / 0,85 = 0,329… → 0,33; (0,06 + 0,10) / 0,85 → 0,19; (0,30 + 0,10) / 0,85 → 0,48.
    expect(BuscaProcessual::piso(array_slice(TRIBUNAIS_BUSCA_UNICA, 0, 3)))->toBe(0.33)
        ->and(BuscaProcessual::piso(['tjsp_esaj_primeiro_grau']))->toBe(0.19)
        ->and(BuscaProcessual::piso(TRIBUNAIS_BUSCA_UNICA))->toBe(0.48);
});

test('custo do tribunal usa o máximo declarado antes da medição', function () {
    config()->set('advocacia.custo_maximo', ['tjsp_esaj_primeiro_grau' => 1.60]);

    expect(BuscaProcessual::custoDe('tjsp_esaj_primeiro_grau'))->toBe(1.60)
        ->and(BuscaProcessual::custoDe('tjsp_esaj_segundo_grau'))->toBe(0.06);
});

function contaBuscaUnica(string $codigo): App\Models\User
{
    $user = usuarioNoPlano($codigo);
    App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de teste']);

    return $user->fresh();
}

function parceiroBuscaUnica(): App\Models\User
{
    $user = contaBuscaUnica('free');
    (new Database\Seeders\PlanoPersonalizadoSeeder)->run();
    $user->subscription()->update([
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'acordo_personalizado' => json_encode(App\Support\Consultas\AcordoComercial::condicoesDaOferta('parceiro_brasil_salomao')),
    ]);

    return $user->fresh();
}

function precoBuscaUnica(App\Models\User $user, array $chaves): array
{
    return app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->precificar($chaves, $user->id);
}

test('gratuito paga o tribunal sem o piso de R$ 1,00 por fonte', function () {
    $free = contaBuscaUnica('free');

    expect(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe('tjsp_esaj_primeiro_grau', [], $free->id))->toBe(0.25);
});

test('gratuito tem piso de R$ 1,00 por busca, não por tribunal', function () {
    $free = contaBuscaUnica('free');

    expect(precoBuscaUnica($free, ['tjsp_esaj_primeiro_grau'])['total'])->toBe(1.0)
        ->and(precoBuscaUnica($free, array_slice(TRIBUNAIS_BUSCA_UNICA, 0, 3))['total'])->toBe(1.0)
        ->and(precoBuscaUnica($free, TRIBUNAIS_BUSCA_UNICA)['total'])->toBe(1.25);
});

test('comercial paga o excedente da cota diária uma vez pela busca, não por tribunal', function () {
    // Cota diária (08/12/2026): busca fora da cota = R$ 0,50, acima do piso de custo (antes R$ 0,33).
    expect(precoBuscaUnica(contaBuscaUnica('corporativo'), array_slice(TRIBUNAIS_BUSCA_UNICA, 0, 3))['total'])->toBe(0.5);
});

test('topo paga uma margem por busca, não uma por tribunal', function () {
    $topo = parceiroBuscaUnica();

    expect(precoBuscaUnica($topo, array_slice(TRIBUNAIS_BUSCA_UNICA, 0, 3))['total'])->toBe(0.33)
        ->and(precoBuscaUnica($topo, TRIBUNAIS_BUSCA_UNICA)['total'])->toBe(0.48);
});

test('o rateio fecha no total e nenhum tribunal sai de graça', function () {
    foreach ([contaBuscaUnica('free'), contaBuscaUnica('corporativo'), parceiroBuscaUnica()] as $user) {
        foreach ([['tjsp_esaj_primeiro_grau'], array_slice(TRIBUNAIS_BUSCA_UNICA, 0, 3), TRIBUNAIS_BUSCA_UNICA] as $chaves) {
            $r = precoBuscaUnica($user, $chaves);

            expect(round(array_sum($r['precos']), 2))->toBe($r['total']);
            foreach ($r['precos'] as $preco) {
                expect($preco)->toBeGreaterThan(0.0);
            }
        }
    }
});

test('certidão na mesma seleção sai como sairia sozinha', function () {
    config()->set('advocacia.custo_provedor.certidao_stj', 0.0);
    $free = contaBuscaUnica('free');
    $sozinha = app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe('certidao_stj', [], $free->id);

    $r = precoBuscaUnica($free, [...array_slice(TRIBUNAIS_BUSCA_UNICA, 0, 3), 'certidao_stj']);

    expect($r['precos']['certidao_stj'])->toBe($sozinha)
        ->and($r['total'])->toBe(round($sozinha + 1.0, 2));
});

test('override do admin em fonte_precos continua soberano', function () {
    App\Models\FontePreco::updateOrCreate(['chave' => 'tjsp_esaj_primeiro_grau'], ['preco' => 3.90, 'ativo' => true]);

    expect(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe('tjsp_esaj_primeiro_grau', [], contaBuscaUnica('free')->id))->toBe(3.9);
});

test('sem a flag, o tribunal sai pela tabela de hoje', function () {
    config()->set('advocacia.busca_processual.preco_unico', false);
    $free = contaBuscaUnica('free');
    $tabela = (float) config('advocacia.preco_gratuito_por_categoria.processos');

    expect(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe('tjsp_esaj_primeiro_grau', [], $free->id))->toBe($tabela)
        ->and(precoBuscaUnica($free, ['tjsp_esaj_primeiro_grau'])['total'])->toBe($tabela);
});

test('o preço diz quando o piso da busca entrou, para a tela explicar o total', function () {
    $free = contaBuscaUnica('free');

    expect(precoBuscaUnica($free, ['tjsp_esaj_primeiro_grau'])['piso_busca_aplicado'])->toBeTrue()
        ->and(precoBuscaUnica($free, TRIBUNAIS_BUSCA_UNICA)['piso_busca_aplicado'])->toBeFalse();
});

test('a cotação da tela avisa quando o total inclui o mínimo por busca', function () {
    config()->set('advocacia.fontes_publicas_liberadas', TRIBUNAIS_BUSCA_UNICA);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('consultas.fontes_pausadas', []);
    $free = contaBuscaUnica('free');

    $r = $this->actingAs($free)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['tjsp_esaj_primeiro_grau'], 'quantidade' => 1, 'tipos_pessoa' => ['PJ'],
    ])->assertOk();

    expect($r->json('custo_total_reais'))->toEqual(1.0)
        ->and($r->json('piso_busca_aplicado'))->toBeTrue();
});
