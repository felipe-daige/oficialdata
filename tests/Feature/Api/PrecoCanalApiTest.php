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

test('tarifa padrão da API é trinta centavos por consulta (Felipe, 2026-10-16)', function () {
    expect((float) config('api.preco_consulta'))->toBe(0.30);
    $catalogo = app(CatalogoApisProprias::class);

    // Só a API com endpoint publica preço; a em preparação segue "a definir" (2026-10-14).
    foreach (['processos-tjgo'] as $slug) { // CNDT: só admin desde 2026-10-16, sem preço publicado
        foreach ($catalogo->porSlug($slug)->precos() as $preco) {
            expect($preco)->toBe(0.30, $slug);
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
                // 🔴 Piso de R$ 0,30 por consulta na API (2026-10-16), inclusive para quem tem a fonte
                // de graça ou ao custo na tela: toda chamada custa saldo.
                // Preço próprio de canal (`api.precos_por_fonte`, CAR a R$ 2,99 em 2026-10-20) fora da cortesia.
                ->toBe($codigo === 'enterprise' ? max($esperado, round(App\Support\Consultas\CustoFonte::de($chave), 2)) : (config("api.precos_por_fonte.{$chave}") !== null ? max($esperado, (float) config("api.precos_por_fonte.{$chave}")) : (App\Support\Consultas\AcordoComercial::permiteGratuidade($chave) ? $esperado : max(1.0, $esperado))), "{$chave} no plano {$codigo}");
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
    // Pela API soma só o piso de R$ 0,30 por consulta (2026-10-16): captcha e robô são nossos.
    expect($tela)->toBeGreaterThan(0.0)
        ->and($api)->toBe(round($tela + (float) config('api.preco_consulta'), 2));

    $margem = app(\App\Services\Entitlements\EntitlementService::class)->margemOnrPercentual($user);
    expect($margem)->toBe(0.0);
});
