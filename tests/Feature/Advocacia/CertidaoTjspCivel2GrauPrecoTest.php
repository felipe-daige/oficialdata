<?php

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\FonteRegistry;
use App\Support\Consultas\CustoFonte;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * `certidao_tjsp_civel_2grau` — a fonte que vendia sem preço (pendência #20, fechada em 2026-09-14).
 *
 * 🔴 **Ela estava VENDENDO sem linha em NENHUMA das duas tabelas**, e nada reclamava:
 *
 *   `advocacia.precos`               ausente → caía no default de R$ 1,00, metade da irmã idêntica
 *   `advocacia.custo_provedor_ciclo` ausente → o plano AO CUSTO não sabia o custo do ciclo
 *
 * Não é uma fonte "parecida" com a `certidao_tjsp`: `TjspCertidaoCivelSegundoGrauFonte` estende a
 * MESMA classe e só crava `instancia = '2'` — mesmos dois slugs pagos, mesma fatura.
 *
 * ⚠️ E a auditoria achou um segundo defeito, na irmã: `custo_provedor_ciclo` dizia **0,46**, número
 * estimado ("R$ 0,26 + R$ 0,20"). O ledger diz outra coisa, sem variância: `pedido-civel` custa
 * **R$ 0,28** (linhas #932 e #966, as duas `200 sucesso`) e `obter-cert-1grau` **R$ 0,24** — ciclo
 * de **R$ 0,52**. Era exatamente o erro que o docblock da irmã criminal tinha PREVISTO ("a simetria
 * teria escrito 0,46 aqui, R$ 0,06 abaixo do real"); só que o número errado era o do cível.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
});

test('🔴 o Corporativo parou de dar prejuízo: paga o CUSTO, não o piso abaixo dele', function () {
    // O cerne da pendência. Sem `custo_provedor_ciclo` o caminho AO CUSTO devolvia `null`, a decisão
    // caía no preço fixo do plano (R$ 0,40) e cada pedido saía R$ 0,12 abaixo do que a InfoSimples
    // fatura. Agora o tier paga o repasse medido.
    (new SubscriptionPlanSeeder)->run();

    $user = User::factory()->create();
    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'enterprise')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    // 🔴 Desde a franquia do topo (2026-09-14) o Corporativo paga R$ 0,00 DENTRO dela — a fonte
    // está inclusa. O que este teste sempre guardou continua valendo, só que ACIMA da franquia:
    // lá o tier volta ao repasse medido, nunca a um piso abaixo do custo.
    \App\Models\Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta']);
    $catalogo = app(CatalogoFontesAvulsas::class);
    $custo = CustoFonte::de('certidao_tjsp_civel_2grau');

    expect($custo)->toBe(0.28)
        ->and($catalogo->precoDe('certidao_tjsp_civel_2grau', [], $user->fresh()->id))->toBe(0.0);

    // Esgota a franquia e o repasse volta.
    // O medidor da franquia é o ledger `franquia_consumos` (não mais `provedor_custos`).
    \App\Models\FranquiaConsumoRegistro::create([
        'account_id' => $user->fresh()->accountOwner()->ownedAccount->id,
        'eixo' => \App\Support\Consultas\EixoFranquia::CONSULTAS, 'unidades' => 3000,
        'fonte_chave' => 'crf_fgts', 'alvo_chave' => 'PJ:esgota', 'created_at' => now(),
    ]);

    $preco = app(CatalogoFontesAvulsas::class)->precoDe('certidao_tjsp_civel_2grau', [], $user->fresh()->id);

    expect($preco)->toBe(0.28)
        ->and($preco)->toBeGreaterThanOrEqual($custo, 'o Corporativo voltou a vender abaixo do custo');
});

test('sem comprador conhecido a vitrine mostra o preço CHEIO, igual ao da irmã idêntica', function () {
    // É aqui que `advocacia.precos` manda: API, admin e vitrine pública chamam sem `$userId`.
    // Com a linha ausente a fonte anunciava R$ 1,00 ao lado de uma irmã de R$ 2,00 que faz as
    // MESMAS duas chamadas pagas.
    $catalogo = app(CatalogoFontesAvulsas::class);

    // Sem comprador vale o preço do Gratuito: a categoria `certidoes` (R$ 4,90 desde 06/10/2026).
    expect($catalogo->precoDe('certidao_tjsp_civel_2grau'))
        ->toBe((float) config('advocacia.preco_gratuito_por_categoria.certidoes'))->toBe(4.90)
        ->and($catalogo->precoDe('certidao_tjsp_civel_2grau'))->toBe($catalogo->precoDe('certidao_tjsp'));
});

test('o ciclo do cível é o MESMO do criminal do eproc — os dois medidos, nenhum estimado', function () {
    // `pedido-civel` R$ 0,28 = `pedido-criminal` R$ 0,28. A assimetria antiga (0,46 × 0,52) vinha
    // de estimativa, não de medição.
    //
    // 🟢 0,52 → 0,28 em 2026-09-18 (pendência #38): o `obter-cert-1grau` de R$ 0,24 saiu do ciclo
    // porque a CONFERÊNCIA deixou de passar pela revenda — o PDF vem de
    // `certidoes.tjsp.jus.br/certidao/download`, HTTP público e gratuito. Sobra só o `pedido-*`,
    // que continua pago porque protocolar exige conta GOV.BR prata/ouro.
    // ⚠️ Volta a 0,52 se as chaves `*_direta` saírem de `advocacia.fontes_publicas_liberadas`.
    expect(CustoFonte::de('certidao_tjsp'))->toBe(0.28)
        ->and(CustoFonte::de('certidao_tjsp_civel_2grau'))->toBe(0.28)
        ->and(CustoFonte::de('certidao_tjsp_criminal_eproc'))->toBe(0.28);
});

/**
 * 🔴 A guarda que teria pego isto sozinha — e que pega a PRÓXIMA.
 *
 * ⚠️ A varredura tem de sair da VITRINE, não do `FonteRegistry` (memory `feedback-registry-nao-e-vitrine`).
 * Pelo registry aparecem 8 "faltantes" que não faltam: seis são chaves de EXECUÇÃO (`*_direta`), que
 * nunca chegam à loja porque a precificação acontece antes do `CaminhoDiretoResolver` trocar a
 * instância (memory `feedback-preco-venda-nao-e-chave-de-execucao`), e duas são de REPASSE, cujo
 * preço vem do cartório e não de tabela nenhuma.
 */
test('🔴 toda fonte de 2 etapas À VENDA tem linha nas DUAS tabelas', function () {
    config()->set('advocacia.fontes_publicas_liberadas', array_keys((array) config('advocacia.precos')));

    $precos = (array) config('advocacia.precos');
    $ciclo = (array) config('advocacia.custo_provedor_ciclo');
    $registry = app(FonteRegistry::class);

    $cards = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $g) => $g['fontes'])
        ->pluck('chave');

    $faltando = [];

    foreach ($cards as $chave) {
        $fonte = $registry->get($chave);

        if (! $fonte instanceof FonteDuasEtapas || $fonte instanceof FontePrecoDinamico) {
            continue;
        }

        $sem = [];
        array_key_exists($chave, $precos) || $sem[] = 'advocacia.precos';
        array_key_exists($chave, $ciclo) || $sem[] = 'advocacia.custo_provedor_ciclo';

        if ($sem !== []) {
            $faltando[] = $chave.' (falta em '.implode(' e ', $sem).')';
        }
    }

    expect($faltando)->toBe(
        [],
        'Fonte de 2 etapas vendendo sem preço/custo declarado — ela cai no default de R$ 1,00 e o '.
        "plano AO CUSTO não sabe o repasse:\n  ".implode("\n  ", $faltando)
    );
});
