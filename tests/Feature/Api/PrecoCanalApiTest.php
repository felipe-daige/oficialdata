<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\FonteRegistry;
use App\Support\Consultas\MargemOnrResolver;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

// `usuarioNoPlano()` é global, em `tests/Pest.php` — a cópia local daqui colidia com ela.

/**
 * As fontes de robô/integração própria publicadas como API nossa — sem as três de repasse e sem as
 * de PREÇO DECIDIDO.
 *
 * 🔴 A exclusão do preço próprio entrou em 09/11/2026, quando o conserto da `cnd_estadual`
 * desmascarou a falha seguinte: `protestos_resumo` custa R$ 0,28 e o Corporativo paga R$ 0,40 (o
 * piso de tier), então "paga o custo do provedor" é falso para ela — e sempre foi. Não é perda:
 * R$ 0,40 está ACIMA do custo. É que protestos tem preço decidido pelo Felipe (R$ 2,99 e R$ 9,90 na
 * tela, R$ 1,49 e R$ 4,49 na API), e preço decidido não se compara com custo, pelo mesmo motivo que
 * `FontePrecoDinamico` já ficava de fora.
 *
 * A falha estava ESCONDIDA atrás da `cnd_estadual`: o `foreach` para na primeira divergência.
 */
function chavesProprias(): array
{
    $registry = app(FonteRegistry::class);
    $comPrecoProprio = array_keys((array) config('api.precos_por_fonte', []));

    return collect(app(CatalogoApisProprias::class)->todas())
        // Spec multi-fonte (busca nacional) não tem UMA fonte, e o preço dela é por busca, não pela faixa.
        ->map(fn ($spec) => (string) $spec->chaveFonte())
        ->filter(fn (string $chave) => $chave !== '')
        // "Em breve" sem fonte (30/11/2026): não há provider para decidir a faixa, e a porta está fechada.
        ->reject(fn (string $chave) => $registry->get($chave) === null)
        ->filter(fn (string $chave) => ! ($registry->get($chave) instanceof FontePrecoDinamico))
        ->reject(fn (string $chave) => in_array($chave, $comPrecoProprio, true))
        ->values()
        ->all();
}

test('a tarifa da API tem duas faixas: R$ 0,19 no caminho nosso, R$ 0,39 na revenda (Felipe, 2026-11-08)', function () {
    expect((float) config('api.faixa_propria'))->toBe(0.19)
        ->and((float) config('api.preco_revenda'))->toBe(0.39)
        // O piso da taxa de cartório é OUTRO número e não acompanhou a queda: baixá-lo junto
        // derrubaria o preço do ato de quem paga ao custo, que não foi o que se decidiu.
        ->and((float) config('api.piso_taxa_cartorio'))->toBe(0.30);

    $catalogo = app(CatalogoApisProprias::class);

    // Só a API com endpoint publica preço; a em preparação segue "a definir" (2026-10-14).
    foreach (['processos-tjgo-primeiro-grau'] as $slug) { // CNDT: só admin desde 2026-10-16, sem preço publicado
        $chave = (string) $catalogo->porSlug($slug)->chaveFonte();

        foreach ($catalogo->porSlug($slug)->precos() as $preco) {
            expect($preco)->toBe(\App\Support\Api\FaixaPrecoApi::precoDe($chave), $slug);
        }
    }
});

test('Corporativo paga o custo do provedor atual na tela', function () {
    $user = usuarioNoPlano('enterprise');
    $catalogo = app(CatalogoFontesAvulsas::class);

    // Dentro da franquia o Corporativo recebe CORTESIA nas fontes de caminho nosso (D1/D12/D13,
    // 14/09/2026; `CatalogoFontesAvulsas::regraComercial`). Enquanto toda fonte publicada custava
    // R$ 0, cortesia e custo davam o mesmo número; as APIs por tribunal de 21/11/2026 trouxeram
    // fontes com captcha (TJBA eproc e TJRR Projudi, R$ 0,04), e ali a cortesia fica ABAIXO do
    // custo. O que o tier promete é nunca pagar acima do custo.
    foreach (chavesProprias() as $chave) {
        expect($catalogo->precoDe($chave, [], $user->id))
            ->toBeLessThanOrEqual(round(App\Support\Consultas\CustoFonte::de($chave), 2), $chave);
    }
});

test('API respeita custo do Corporativo e tabela de canal dos demais planos', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    $canal = ['canal' => MargemOnrResolver::CANAL_API];

    // Em TODOS os planos, inclusive no que a recebe de graça na tela: o benefício de assinatura
    // não segue para o canal, senão um token do Corporativo revenderia consulta a custo zero.
    foreach (['free', 'profissional', 'enterprise'] as $codigo) {
        $user = usuarioNoPlano($codigo);

        foreach (chavesProprias() as $chave) {
            // 🔴 Desde 2026-11-08 o valor é a FAIXA da fonte (R$ 0,19 caminho nosso, R$ 0,39
            // revenda), elevada pelo preço próprio quando houver — e é o MESMO em todo plano,
            // inclusive para quem tem a fonte de graça ou ao custo na tela: toda chamada custa
            // saldo. A faixa também é o piso: nenhum plano desce dela.
            // Fonte SENSÍVEL conserva o piso próprio dela (R$ 1,00), que é acima da faixa: ali a
            // faixa é só piso, senão a chamada sairia abaixo do custo declarado.
            $faixa = \App\Support\Api\FaixaPrecoApi::precoDe($chave);
            // O piso sensível depende do plano de quem chama (`AcordoComercial::pisoSeAplica`), então
            // o esperado sai do preço já resolvido para ESTE usuário, nunca de um literal.
            $esperado = App\Support\Consultas\AcordoComercial::ehSensivel($chave)
                ? round(max($catalogo->precoDe($chave, $canal, $user->id), $faixa), 2)
                : $faixa;

            expect($catalogo->precificar([$chave], $user->id, $canal)['total'])
                ->toBe($esperado, "{$chave} no plano {$codigo}");
        }
    }
});

test('fonte revendida não pega o preço de canal — ela nem é API nossa', function () {
    $user = usuarioNoPlano('enterprise');
    $catalogo = app(CatalogoFontesAvulsas::class);
    $canal = ['canal' => MargemOnrResolver::CANAL_API];

    // `historico_veicular` custa R$ 3,00 de repasse à Direct Data. Vendê-la a R$ 0,15 seria
    // prejuízo por chamada — o guard de `publicadaNaApi()` existe exatamente para isto.
    expect($catalogo->precificar(['historico_veicular'], $user->id, $canal)['total'])
        ->toBeGreaterThan((float) config('api.preco_revenda'));
});

test('repasse de cartório sai pelo custo da origem no Corporativo, e com a margem de canal na API', function () {
    $user = usuarioNoPlano('enterprise');
    $previa = app(FonteRegistry::class)->get('pesquisa_previa_bens');

    $tela = (float) $previa->precoPara(['uf' => 'SP', 'user_id' => $user->id]);
    $api = (float) $previa->precoPara([
        'uf' => 'SP',
        'user_id' => $user->id,
        'canal' => MargemOnrResolver::CANAL_API,
    ]);

    // Margem ZERO no topo: o que se cobra na tela é o emolumento + custo de origem, nada nosso.
    // Pela API soma só o piso da taxa de cartório, R$ 0,30 (`api.piso_taxa_cartorio`): captcha e robô são nossos.
    expect($tela)->toBeGreaterThan(0.0)
        ->and($api)->toBe(round($tela + (float) config('api.piso_taxa_cartorio'), 2));

    $margem = app(\App\Services\Entitlements\EntitlementService::class)->margemOnrPercentual($user);
    expect($margem)->toBe(0.0);
});
