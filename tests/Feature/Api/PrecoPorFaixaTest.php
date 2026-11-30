<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\FonteRegistry;
use App\Support\Api\FaixaPrecoApi;

// Este arquivo grava no banco (usuário, assinatura) e não tinha transação: a linha sobrevivia ao
// teste e aparecia nos testes seguintes da mesma rodada.
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

/**
 * Guarda de custo da §3.6 da spec: nenhuma API aberta pode ser vendida abaixo do que a chamada nos
 * custa. A comparação usa o custo DECLARADO (`advocacia.custo_provedor`, ou o `custoCreditos()` da
 * fonte quando a tabela não tem linha) porque o banco de teste nasce vazio — o cruzamento com o
 * histórico real de `provedor_custos` é o comando `api:conferir-faixa-preco`, que roda na produção.
 */
it('reconhece quando a faixa cobre o custo declarado da fonte de revenda', function () {
    expect(FaixaPrecoApi::precoCobreCusto('cnd_estadual'))->toBeTrue()
        ->and(FaixaPrecoApi::precoCobreCusto('cafir_imovel'))->toBeTrue()
        ->and(FaixaPrecoApi::precoCobreCusto('protestos'))->toBeTrue();
});

it('acusa quando a faixa de revenda fica abaixo do custo declarado', function () {
    config(['api.preco_revenda' => 0.10, 'api.preco_revenda_avulsa' => 0.10]);

    // 🔴 `cafir_imovel`, e não `cnd_estadual`: esta última entrou em `api.faixa_propria_chaves` em
    // 09/11/2026 (este canal nunca a revende), então ela não é mais precificada pela faixa de
    // revenda e baixá-la não a atinge. `cafir_imovel` custa R$ 0,26 e segue saindo pela revenda.
    expect(FaixaPrecoApi::precoCobreCusto('cafir_imovel'))->toBeFalse();
});

it('nao cobra custo de provedor de fonte que roda por caminho nosso', function () {
    // `car_imovel` tem R$ 0,20 na tabela, de quando era revendida; hoje sai pelo SICAR, sem fatura.
    expect(FaixaPrecoApi::precoCobreCusto('car_imovel'))->toBeTrue();
});

it('classifica o provider de toda fonte publicada na api', function () {
    foreach (app(CatalogoApisProprias::class)->todas() as $spec) {
        $chave = $spec->chaveFonte();

        if ($chave === null || app(FonteRegistry::class)->get($chave) === null) {
            continue;
        }

        expect(fn () => FaixaPrecoApi::de($chave))->not->toThrow(LogicException::class);
    }
});

it('nao vende nenhuma api aberta abaixo do custo declarado', function () {
    foreach (app(CatalogoApisProprias::class)->todas() as $spec) {
        $chave = $spec->chaveFonte();
        $fonte = $chave === null ? null : app(FonteRegistry::class)->get($chave);

        // Fonte de repasse (emolumento) tem preço dinâmico: quem garante a nossa parte é o PrecoOnr.
        if (! $spec->integravel() || $fonte === null || $fonte instanceof FontePrecoDinamico) {
            continue;
        }

        expect(FaixaPrecoApi::precoCobreCusto($chave))
            ->toBeTrue("{$spec->slug()} vendida abaixo do custo declarado");
    }
});

it('na API a faixa vence o preco de tabela da fonte', function () {
    $canal = ['canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API];
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $user = \App\Models\User::factory()->create();

    // Na tela a certidão cível do TJMG custa R$ 4,90; pela API ela é caminho nosso e sai pela
    // faixa. Canal vence tier E tabela.
    expect($catalogo->precificar(['certidao_tjmg_civel'], $user->id, $canal)['total'])
        ->toBe(FaixaPrecoApi::precoDe('certidao_tjmg_civel', userId: $user->id))
        // Usuário sem plano Integrador: avulso.
        ->toBe(0.33)
        ->and($catalogo->precoDe('certidao_tjmg_civel', [], $user->id))->toBeGreaterThan(1.0);

    // 🔴 A irmã CRIMINAL é sensível, mas desde 09/11/2026 a faixa VENCE o piso nela (decisão do
    // Felipe, `api.faixa_vence_piso_sensivel`): o piso protege custo, e a origem desta é gratuita —
    // o R$ 1,00 que ela cobrava era o `preco_fonte_default`, não um custo. Mesma origem e mesmo
    // robô da cível, que já saía a R$ 0,33.
    //
    // O piso de dado sensível com custo REAL continua intacto, e é o teste logo abaixo que guarda
    // essa metade — as cinco investigativas seguem em R$ 1,00.
    expect($catalogo->precificar(['certidao_tjmg_criminal'], $user->id, $canal)['total'])->toBe(0.33);
});

it('mantem o piso de fonte sensivel, que custa mais que a faixa', function () {
    $canal = ['canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API];
    $user = \App\Models\User::factory()->create();

    // As cinco investigativas declaram `custoCreditos() = 1.00` e têm piso próprio de fonte
    // sensível. A faixa de revenda (R$ 0,39) é MENOR que isso: se ela virasse o preço, a chamada
    // sairia abaixo do custo. Para fonte sensível a faixa volta a ser só piso.
    expect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)
        ->precificar(['investigativa_cpf'], $user->id, $canal)['total'])
        ->toBe(1.0)
        ->and(FaixaPrecoApi::precoCobreCusto('investigativa_cpf'))->toBeFalse();
});
