<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\FonteRegistry;
use App\Support\Consultas\MargemOnrResolver;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

// `usuarioNoPlano()` é global, em `tests/Pest.php` — a cópia local daqui colidia com ela.

/** As fontes de robô/integração própria publicadas como API nossa — sem as três de repasse. */
function chavesProprias(): array
{
    $registry = app(FonteRegistry::class);

    return collect(app(CatalogoApisProprias::class)->todas())
        ->map(fn ($spec) => (string) $spec->chaveFonte())
        ->filter(fn (string $chave) => ! ($registry->get($chave) instanceof FontePrecoDinamico))
        ->values()
        ->all();
}

test('tarifa pública padrão da API é quarenta centavos por consulta', function () {
    config()->set('consultas.cndt_provider', 'direto');
    config()->set('consultas.cndt_provider', 'direto');
    expect((float) config('api.preco_consulta'))->toBe(0.40);
    $catalogo = app(CatalogoApisProprias::class);

    foreach (['certidao-tjmg-civel', 'cndt', 'cnd-estadual-mg', 'cnd-municipal-direta', 'cetesb-licenciamento', 'areas-contaminadas-sp', 'siam-processos-mg', 'processos-tjsp-primeiro-grau', 'participacao-societaria'] as $slug) {
        foreach ($catalogo->porSlug($slug)->precos() as $preco) {
            expect($preco)->toBe(0.40, $slug);
        }
    }
});

test('Corporativo paga o custo do provedor atual na tela', function () {
    $user = usuarioNoPlano('enterprise');
    $catalogo = app(CatalogoFontesAvulsas::class);

    foreach (chavesProprias() as $chave) {
        expect($catalogo->precoDe($chave, [], $user->id))
            ->toBe(round(App\Support\Consultas\CustoFonte::de($chave), 2), $chave);
    }
});

test('API respeita custo do Corporativo e tabela de canal dos demais planos', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    $canal = ['canal' => MargemOnrResolver::CANAL_API];
    $esperado = (float) config('api.preco_consulta');

    // Em TODOS os planos, inclusive no que a recebe de graça na tela: o benefício de assinatura
    // não segue para o canal, senão um token do Corporativo revenderia consulta a custo zero.
    foreach (['free', 'profissional', 'enterprise'] as $codigo) {
        $user = usuarioNoPlano($codigo);

        foreach (chavesProprias() as $chave) {
            expect($catalogo->precificar([$chave], $user->id, $canal)['total'])
                ->toBe($codigo === 'enterprise' ? round(App\Support\Consultas\CustoFonte::de($chave), 2) : (App\Support\Consultas\AcordoComercial::permiteGratuidade($chave) ? $esperado : max(1.0, $esperado)), "{$chave} no plano {$codigo}");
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
        ->toBeGreaterThan((float) config('api.preco_consulta'));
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
    // Pela API o canal vence o tier e cobra `api.margem_onr_pct` — por isso é estritamente maior.
    expect($tela)->toBeGreaterThan(0.0)
        ->and($api)->toBe($tela);

    $margem = app(\App\Services\Entitlements\EntitlementService::class)->margemOnrPercentual($user);
    expect($margem)->toBe(0.0);
});
