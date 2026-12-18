<?php

use App\Support\Api\FaixaPrecoApi;

// Este arquivo grava no banco (usuário, assinatura) e não tinha transação: a linha sobrevivia ao
// teste e aparecia nos testes seguintes da mesma rodada.
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

/**
 * Faixa de preço do canal API (docs/plataforma/api/precos-por-faixa-e-protestos.md §3.3).
 *
 * A faixa sai do PROVIDER DECLARADO da fonte, nunca de `CustoFonte::de()`: aquele devolve R$ 0,00
 * para `cnd_estadual` porque a chave tem caminho direto liberado (MG), enquanto as outras UFs
 * seguem saindo pela InfoSimples a ~R$ 0,22. Ver §3.6 da spec.
 */
it('cobra a faixa propria em fonte de caminho nosso', function () {
    // Sem usuário vale o AVULSO (R$ 0,33): a vitrine sem comprador conhecido mostra o preço cheio.
    expect(FaixaPrecoApi::de('certidao_tjmg_civel'))->toBe(0.33)
        ->and(FaixaPrecoApi::de('trf6_eproc_processos'))->toBe(0.33)
        ->and(FaixaPrecoApi::de('car_imovel'))->toBe(0.33);
});

it('cobra a faixa de revenda quando o provider declarado e pago', function () {
    // `cafir_imovel` sai por InfoSimples e PODE sair por lá: preço do pior caminho, que é real.
    expect(FaixaPrecoApi::de('cafir_imovel'))->toBe(0.66);
});

/**
 * 🔴 **A `cnd_estadual` é UMA chave com DOIS preços, e quem decide é a UF do alvo.**
 *
 * Até 09/11/2026 ela estava em `api.faixa_propria_chaves`: um atalho que respondia faixa própria
 * ANTES de olhar o provider, justificado porque *"API própria nunca executa o provider de revenda
 * herdado"* — o pior caminho não podia acontecer. Em 10/11 o Felipe autorizou a revenda em UFs sem
 * caminho nosso, a premissa caiu, e manter o atalho cobraria R$ 0,19 do assinante por uma chamada
 * que custa R$ 0,28 ao provedor.
 *
 * O atalho saiu e no lugar entrou `api.faixa_por_uf_chaves`: a faixa pergunta ao
 * `CaminhoDiretoResolver` qual fonte de fato roda NAQUELE alvo e lê o `provider()` dela. Deixa de
 * ser aproximação pessimista e passa a ser o caminho real.
 */
it('cobra por UF: faixa propria onde o caminho e nosso, revenda onde nao e', function () {
    $assinante = usuarioNoPlano('integrador')->id;

    // MG tem caminho nosso (`sefaz_mg_cdt`): faixa própria.
    expect(FaixaPrecoApi::de('cnd_estadual', null, ['uf' => 'MG']))->toBe(0.33)
        ->and(FaixaPrecoApi::de('cnd_estadual', $assinante, ['uf' => 'MG']))->toBe(0.19);

    // AC não tem, e está autorizada à revenda: faixa de revenda, que cobre os R$ 0,28 de custo.
    expect(FaixaPrecoApi::de('cnd_estadual', null, ['uf' => 'AC']))->toBe(0.66)
        ->and(FaixaPrecoApi::de('cnd_estadual', $assinante, ['uf' => 'AC']))->toBe(0.39);

    // 🔴 SEM UF não há o que resolver, e aí vale o pior caminho — o lado certo do erro: a vitrine
    // sem UF mostra o preço CARO. Anunciar menos do que se cobra é que não tem conserto.
    expect(FaixaPrecoApi::de('cnd_estadual'))->toBe(0.66);
});

it('estoura quando o provider da fonte nao esta classificado', function () {
    config(['api.provedores_pagos' => [], 'api.provedores_proprios' => []]);

    // `cafir_imovel`, e não `cnd_estadual`: esta última sai pela lista de faixa própria antes de
    // chegar ao provider, então nunca alcançaria o `LogicException`.
    FaixaPrecoApi::de('cafir_imovel');
})->throws(LogicException::class);

it('deixa o preco proprio subir acima da faixa, nunca descer', function () {
    config(['api.precos_por_fonte' => ['protestos' => 4.49, 'certidao_tjmg_civel' => 0.05]]);

    expect(FaixaPrecoApi::precoDe('protestos'))->toBe(4.49)
        ->and(FaixaPrecoApi::precoDe('certidao_tjmg_civel'))->toBe(0.33);
});

/**
 * Degrau de assinatura (Felipe, 09/11/2026): quem assina o plano Integrador paga a faixa cheia de
 * desconto; quem chama sem plano paga o avulso. Mesma lógica que o card do Integrador já anuncia
 * nas taxas de cartório (9,90 contra 2,90).
 */
it('cobra o avulso de quem nao assina o plano integrador', function () {
    $semPlano = \App\Models\User::factory()->create();

    expect(FaixaPrecoApi::precoDe('certidao_tjmg_civel', userId: $semPlano->id))->toBe(0.33)
        ->and(FaixaPrecoApi::precoDe('cafir_imovel', userId: $semPlano->id))->toBe(0.66);
});

it('cobra a faixa de assinante de quem tem plano integrador', function () {
    $assinante = usuarioNoPlano('integrador');

    expect(FaixaPrecoApi::precoDe('certidao_tjmg_civel', userId: $assinante->id))->toBe(0.19)
        ->and(FaixaPrecoApi::precoDe('cafir_imovel', userId: $assinante->id))->toBe(0.39);
});

it('mantem preco proprio de fonte igual nos dois degraus', function () {
    $semPlano = \App\Models\User::factory()->create();
    $assinante = usuarioNoPlano('integrador');

    // Protestos tem preço próprio: aplicar o degrau levaria a completa a R$ 7,63, perto dos
    // R$ 8,10 do concorrente, e o argumento de "metade do preço" iria junto.
    expect(FaixaPrecoApi::precoDe('protestos', userId: $semPlano->id))->toBe(4.49)
        ->and(FaixaPrecoApi::precoDe('protestos', userId: $assinante->id))->toBe(4.49)
        ->and(FaixaPrecoApi::precoDe('protestos_resumo', userId: $semPlano->id))->toBe(1.49);
});

/**
 * 🔴 Piso de fonte sensível × faixa — a exceção escrita de 09/11/2026 (decisão do Felipe).
 *
 * O piso existe para não vender abaixo do custo: as cinco investigativas declaram
 * `custoCreditos() = 1,00` contra a faixa. Fonte sensível de origem GRATUITA não tem custo para
 * proteger, e a `certidao_tjmg_criminal` saía a R$ 1,00 pela API contra R$ 0,33 da cível — mesma
 * origem (RUPE), mesmo robô, mesmo trabalho — só porque o piso preservava o `preco_fonte_default`.
 *
 * O teste prova as duas metades: a criminal desce para a faixa E as investigativas NÃO descem.
 * Sem a segunda asserção, a exceção poderia vazar para onde o custo é real.
 */
it('a faixa vence o piso sensivel so na lista escrita', function () {
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $api = ['canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API, 'tipo' => 'cnpj', 'documento' => '63112970000107'];

    $cond = null;
    expect($catalogo->precoDe('certidao_tjmg_criminal', $api, null, $cond))->toBe(0.33);

    // As sensíveis de custo REAL continuam no piso — é o que a exceção não pode derrubar.
    // A `investigativa_cpf` tem preço próprio, o mesmo da tela (R$ 19,90, 18/12/2026).
    foreach (['investigativa_cpf' => 19.90, 'titular_telefone' => 1.00, 'confirmacao_veicular' => 1.00] as $chave => $preco) {
        $cond = null;
        expect($catalogo->precoDe($chave, $api, null, $cond))->toBe($preco, $chave);
    }

    // Fora da lista, a criminal volta ao piso: é a lista que decide, não o nome da fonte.
    config(['api.faixa_vence_piso_sensivel' => []]);
    $cond = null;
    expect($catalogo->precoDe('certidao_tjmg_criminal', $api, null, $cond))->toBe(1.00);
});
