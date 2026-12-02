<?php

use App\Models\Account;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use App\Support\Planos\EscadaPlanos;
use App\Support\Planos\MatrizPlanos;
use Database\Seeders\SubscriptionPlanSeeder;

/**
 * Categoria INTEGRADOR (Felipe, 2026-10-30): um plano só, o Integrador a R$ 99/mês, com a
 * mensalidade devolvida INTEGRALMENTE em saldo e a taxa de cartório de atacado — R$ 2,90 na
 * pesquisa prévia, R$ 3,90 na visualização de matrícula e R$ 4,90 no inteiro teor.
 *
 * Nasceu porque o avulso da API (10/15/20) e os planos da escada não serviam a quem revende: a
 * R$ 149 o Profissional dominava o plano nos dois eixos (prateleira R$ 109 e taxa na cota 3/4/5).
 * A R$ 99 com 2,90/3,90/4,90 tudo aponta para o mesmo lado — mais barato na prateleira, mais
 * barato por ato, sem teto de cota — e não inverte contra o Escritório (2/2/3).
 *
 * ⚠️ Em 31/10/2026 o crédito SAIU (Felipe) e a mensalidade foi a R$ 129. Até 30/10 o plano custava
 * R$ 99 e devolvia os R$ 99 inteiros em saldo, o que significava receita de assinatura ZERO — a
 * mensalidade era desconto puro e só a taxa pagava a casa. Na revisão seguinte do mesmo dia,
 * passou a R$ 97 para apresentar dois dígitos frente aos R$ 297 do Escritório, sem crédito.
 */
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function usuarioIntegrador(): User
{
    $user = User::factory()->create();
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);

    return assinarPlanoTeste($user, 'integrador');
}

test('o plano integrador cobra R$ 197 e não devolve crédito', function () {
    (new SubscriptionPlanSeeder)->run();
    $plano = SubscriptionPlan::where('codigo', 'integrador')->firstOrFail();

    expect($plano->preco_mensal_centavos)->toBe(19700)
        ->and($plano->preco_anual_centavos)->toBe(236400)
        // 🔴 Zero: sem crédito de volta, a mensalidade é receita.
        ->and($plano->creditos_inclusos)->toBe(0.0)
                // Sem crédito não há acúmulo para limitar: o teto some junto.
        ->and($plano->rollover_cap_multiplicador)->toBe(0.0)
        ->and($plano->categoria())->toBe(SubscriptionPlan::CATEGORIA_INTEGRADOR);
});

test('o integrador não tem cota ordinária, então cartório nenhum entra na cota', function () {
    $caps = EscadaPlanos::caps(usuarioIntegrador());

    expect($caps['escada_ordinarias'] ?? false)->toBeFalse()
        ->and(EscadaPlanos::degrauCartorio($caps))->toBeNull()
        ->and(EscadaPlanos::cartorioNaCota($caps))->toBeFalse();
});

test('cobra a taxa de atacado do integrador na tela e na API', function (?string $canal) {
    $user = usuarioIntegrador();

    foreach (['pesquisa_previa_bens' => 2.90, 'registradores_matricula' => 3.90, 'registradores_certidao' => 4.90] as $fonte => $esperado) {
        $alvo = ['user_id' => $user->id] + ($canal !== null ? ['canal' => $canal] : []);
        $condicao = PrecoOnr::condicao($fonte, $alvo, $explicacao);

        expect($condicao['taxa'])->toBe($esperado)
            ->and($condicao['operacional'])->toBe(0.0)
            ->and($explicacao['motivo'])->toBe('taxa_integrador');
    }
})->with([null, MargemOnrResolver::CANAL_API]);

test('a execução fica por nossa conta: o total é emolumento + a taxa do integrador', function () {
    $alvo = ['user_id' => usuarioIntegrador()->id, 'canal' => MargemOnrResolver::CANAL_API];

    $detalhe = PrecoOnr::detalhar('registradores_matricula', 23.36, 0.48, $alvo);

    expect($detalhe['total'])->toBe(27.26)
        ->and($detalhe['custo_api'])->toBe(0.0)
        ->and($detalhe['taxa_servico'])->toBe(3.90);
});

/**
 * Em 31/10/2026 o Escritório passou a ter a MESMA taxa do Integrador, então "acima do Escritório"
 * deixou de valer — os dois empatam no piso da escada. O que sobra aqui é o que ainda sustenta o
 * plano: ele é mais barato por ato que o Profissional, que custa R$ 109 contra os R$ 99 dele.
 * A escada inteira, incluindo o empate, é assertada em `CartorioExtraordinarioTest`.
 */
test('a taxa do integrador fica abaixo do Profissional', function () {
    (new SubscriptionPlanSeeder)->run();

    foreach (PrecoOnr::FONTES as $fonte) {
        expect((float) config("planos.integradores.integrador.taxas.{$fonte}"))
            ->toBeLessThan((float) config("planos.onr.taxas_por_degrau.profissional.{$fonte}"));
    }
});

test('a taxa combinada com a conta vence a do plano integrador', function () {
    $user = usuarioIntegrador();
    $conta = $user->accountOwner()->ownedAccount()->first();
    config()->set('planos.onr.taxas_por_conta', [$conta->id => ['registradores_matricula' => 2.0]]);

    expect(PrecoOnr::condicao('registradores_matricula', ['user_id' => $user->id], $explicacao)['taxa'])->toBe(2.0)
        ->and($explicacao['motivo'])->toBe('preco_negociado')
        // Fonte fora do acordo volta para a taxa do plano.
        ->and(PrecoOnr::condicao('pesquisa_previa_bens', ['user_id' => $user->id])['taxa'])->toBe(2.90);
});

test('quem não assina o integrador não vê a taxa de atacado', function () {
    $semPlano = User::factory()->create();

    expect(PrecoOnr::condicao('registradores_matricula', ['user_id' => $semPlano->id])['taxa'])
        ->toBe((float) config('planos.onr.taxas.registradores_matricula'))
        // Pela API, o Gratuito paga o mesmo da tela (Felipe, 25/11/2026).
        ->and(PrecoOnr::condicao('registradores_matricula', ['user_id' => $semPlano->id, 'canal' => MargemOnrResolver::CANAL_API])['taxa'])
        ->toBe((float) config('planos.onr.taxas.registradores_matricula'));
});

test('a vitrine ganha a terceira aba, com o integrador sozinho nela', function () {
    (new SubscriptionPlanSeeder)->run();
    $colunas = MatrizPlanos::colunas(SubscriptionPlan::allActive());

    expect($colunas['integrador']['categoria'])->toBe('integrador')
        ->and(array_keys(MatrizPlanos::daCategoria($colunas, 'integrador')))->toBe(['integrador'])
        ->and(MatrizPlanos::categorias($colunas))->toBe([
            'juridico' => 'Jurídico', 'investigativo' => 'Investigativo', 'integrador' => 'Integrador',
        ]);
});

/**
 * Pedido do Felipe (30/10/2026): frase curta. A primeira versão repetia "+ emolumento" em três
 * linhas de 46 caracteres, que quebravam em duas ou três no card estreito. Agora o valor vem na
 * frente (o padrão da casa: "15 consultas gratuitas por mês"), o emolumento é dito UMA vez na nota
 * da cota, e nenhuma linha passa de 30 caracteres.
 */
test('o card do integrador tem linhas curtas, com o valor na frente', function () {
    (new SubscriptionPlanSeeder)->run();
    $colunas = MatrizPlanos::colunas(SubscriptionPlan::allActive());
    $frases = collect(MatrizPlanos::itensCard($colunas['integrador']))
        ->map(fn ($i) => implode('', MatrizPlanos::fraseItem($i[0], (string) $i[1])))->all();

    expect($frases)->toBe([
        'R$ 2,90 na pesquisa prévia',
        'R$ 3,90 na matrícula',
        'R$ 4,90 no inteiro teor',
        'Consultas pela API, sem cota',
        '1 usuário',
    ]);
    foreach ($frases as $frase) {
        expect(mb_strlen($frase))->toBeLessThanOrEqual(30);
    }
});

/**
 * O bloco de número grande do card não tem cota para mostrar (o plano não tem) e, desde 31/10/2026,
 * também não tem crédito. Ele passa a carregar a ECONOMIA contra o avulso da API, que é a oferta:
 * 10/15/20 → 2,90/3,90/4,90.
 *
 * 🔴 É o MENOR dos três descontos, não o maior. Com o avulso da API igual à tela do Gratuito
 * (29,90/29,90/39,90, Felipe, 25/11/2026) e o plano em 2,90/3,90/4,90, os reais são 90% na prévia, 86%
 * na matrícula e 87% no inteiro teor; anunciar 90% seria falso na matrícula, e o card não leva "até".
 * Derivado da config com `floor`.
 */
test('a cota do card anuncia a economia contra o avulso da API', function () {
    (new SubscriptionPlanSeeder)->run();
    $colunas = MatrizPlanos::colunas(SubscriptionPlan::allActive());

    expect(MatrizPlanos::cotaCard($colunas['integrador']))->toBe([
        'numero' => '−86%', 'por' => '', 'rotulo' => 'na taxa de cartório',
        'nota' => 'comparado ao avulso da API · emolumento à parte', 'data' => '86',
    ]);
});

/**
 * 🔴 A asserção que protege o cliente: o desconto anunciado é verdade em TODAS as três fontes, e é
 * exatamente o menor delas. Quebrar isto de propósito (trocar `min` por `max` no `cotaCard`) faz o
 * card prometer 75% quando a pesquisa prévia entrega 71%.
 */
test('a economia anunciada é verdade nas três fontes, e é a menor delas', function () {
    (new SubscriptionPlanSeeder)->run();
    $anunciado = (int) MatrizPlanos::cotaCard(
        MatrizPlanos::colunas(SubscriptionPlan::allActive())['integrador']
    )['data'];

    $reais = array_map(
        fn ($f) => (1 - (float) config("planos.integradores.integrador.taxas.{$f}")
            / PrecoOnr::taxaAvulsaApi($f)) * 100,
        PrecoOnr::FONTES,
    );

    foreach ($reais as $real) {
        expect($anunciado)->toBeLessThanOrEqual((int) floor($real));
    }
    expect($anunciado)->toBe((int) floor(min($reais)));
});

test('o card diz para quem é e resume o plano sem texto de Gratuito', function () {
    (new SubscriptionPlanSeeder)->run();
    $coluna = MatrizPlanos::colunas(SubscriptionPlan::allActive())['integrador'];

    expect($coluna['publico'])->toBe('Para quem revende por API')
        ->and($coluna['resumo'])->toBe([
            'R$ 197,00/mês, sem cota e sem crédito',
            'Cartório a R$ 2,90 / 3,90 / 4,90 + emolumento',
            'Consultas pela API, sem cota',
        ]);
});

test('paraPlano devolve a taxa do integrador para os textos de vitrine', function () {
    expect(PrecoOnr::paraPlano('registradores_matricula', 'integrador')['taxa'])->toBe(3.90);
});

/**
 * Decisão do Felipe em 30/10/2026: na categoria integrador o PLANO é o acesso. Abre exceção à
 * regra de 16/10 ("a porta é só `accounts.api_liberada_em`") porque um plano chamado Integrador
 * que não deixa integrar não se vende — quem assina já declarou o que vem fazer. O gate manual
 * continua valendo para todo o resto.
 */
test('assinar o integrador abre a API sem liberação manual', function () {
    $user = usuarioIntegrador();
    $conta = $user->accountOwner()->ownedAccount()->first();

    expect($conta->api_liberada_em)->toBeNull()
        ->and(\App\Support\AcessoApi::bloqueio($conta->fresh()))->toBeNull()
        ->and(\App\Support\AcessoApi::liberado($conta->fresh()))->toBeTrue();
});

test('fora da categoria integrador a liberação manual continua sendo a porta', function () {
    $user = assinarPlanoTeste(User::factory()->create(), 'escritorio');
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    $conta = $user->accountOwner()->ownedAccount()->first();

    expect(\App\Support\AcessoApi::bloqueio($conta->fresh()))->toBe(\App\Support\AcessoApi::BLOQUEIO_LIBERACAO);
});

/**
 * A home tem a própria lista de categorias (`HomeAoVivo`), com nomes que concordam com
 * "categoria": Jurídica, Investigativa. Ela é hardcoded, então categoria nova NÃO aparece lá só
 * por existir — foi assim que o Integrador ficou publicado em /precos e invisível na home.
 */
test('a home publica a categoria do integrador com os rótulos dele', function () {
    (new SubscriptionPlanSeeder)->run();
    $dados = \App\Support\Landing\HomeAoVivo::dados([], SubscriptionPlan::allActive());

    expect(array_keys($dados['categorias_planos']))->toBe(['juridico', 'investigativo', 'integrador'])
        ->and($dados['categorias_planos']['integrador']['nome'])->toBe('Integração')
        ->and(array_keys($dados['categorias_planos']['integrador']['planos']))->toBe(['integrador']);

    $card = $dados['categorias_planos']['integrador']['planos']['integrador'];
    expect(collect($card['itens_home'])->map(fn ($f) => implode('', $f))->all())->toBe([
        'R$ 2,90 na pesquisa prévia',
        'R$ 3,90 na matrícula',
        'R$ 4,90 no inteiro teor',
    ])->and($card['cota_home']['numero'])->toBe('−86%');
});

test('o plano declara tokens de API, senão a matriz anuncia o contrário do que ele vende', function () {
    (new SubscriptionPlanSeeder)->run();

    expect(SubscriptionPlan::where('codigo', 'integrador')->firstOrFail()->capabilities['api_tokens'])->toBeTrue();
});
