<?php

use App\Models\Account;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\Consultas\MargemOnrResolver;

/*
 * Preço com a cota diária (Felipe, 08/12/2026): dentro da cota R$ 0; fora dela, a consulta da cota
 * sai a R$ 0,50 na tela (nunca acima do Gratuito, sensível com o piso); revenda e o resto saem pelo
 * preço do Gratuito, sem desconto de plano. Na API, o preço do canal de sempre.
 * Spec: docs/superpowers/specs/2026-12-08-planos-cota-diaria-design.md
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
});

function contaPrecoDiaria(string $codigo): User
{
    $user = usuarioNoPlano($codigo);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

test('consulta da cota fora da cota sai a R$ 0,50 na tela', function () {
    $user = contaPrecoDiaria('profissional');

    expect(app(CatalogoFontesAvulsas::class)->precoDe('certidao_tjto_civel_1g', [], $user->id))->toBe(0.5);
});

test('o excedente nunca passa do preço do Gratuito da fonte', function () {
    // Override do admin a R$ 0,30: o Gratuito paga isso, o assinante não pode pagar mais.
    \App\Models\FontePreco::create(['chave' => 'certidao_tjto_civel_1g', 'preco' => 0.30, 'ativo' => true]);
    $user = contaPrecoDiaria('profissional');

    expect(app(CatalogoFontesAvulsas::class)->precoDe('certidao_tjto_civel_1g', [], $user->id))->toBe(0.3);
});

test('a busca processual de preço único fora da cota é UMA consulta: um excedente para todos os tribunais', function () {
    config(['advocacia.busca_processual.preco_unico' => true]);
    $user = contaPrecoDiaria('profissional');
    $tribunais = ['tjsp_esaj_primeiro_grau', 'tjal_esaj_primeiro_grau', 'tjce_esaj_primeiro_grau'];
    $r = app(CatalogoFontesAvulsas::class)->precificar($tribunais, $user->id);

    expect(round(array_sum(array_intersect_key($r['precos'], array_flip($tribunais))), 2))
        ->toBe(round(max(0.5, \App\Support\Consultas\BuscaProcessual::piso($tribunais)), 2));
});

test('revenda sai pelo preço do Gratuito, sem desconto do plano', function (string $codigo) {
    // A CND Federal tem caminho próprio liberado desde 22/12/2026 e, por ele, custa R$ 0 e é
    // ordinária. Sem esse caminho ela volta à revenda, que é o caso medido aqui.
    config(['advocacia.fontes_publicas_liberadas' => array_values(array_diff(
        config('advocacia.fontes_publicas_liberadas'), ['cnd_federal_direta'],
    ))]);
    expect(\App\Support\Planos\EscadaPlanos::ordinaria('cnd_federal'))->toBeFalse();

    $user = contaPrecoDiaria($codigo);
    $cat = app(CatalogoFontesAvulsas::class);
    $gratuito = $cat->precoDe('cnd_federal', [], null);

    expect($cat->precoDe('cnd_federal', [], $user->id))->toBe($gratuito)
        ->and($cat->precificar(['cnd_federal'], $user->id)['precos']['cnd_federal'])->toBe($gratuito);
})->with(['essencial', 'corporativo']);

test('fonte de localização sai da cota do dia e entra na especial; o preço de tabela fica', function () {
    $user = contaPrecoDiaria('corporativo');
    $cat = app(CatalogoFontesAvulsas::class);
    $caps = \App\Support\Planos\EscadaPlanos::caps($user);

    expect(\App\Support\Consultas\EixoFranquia::de('investigativa_cpf', true, false, false, \App\Support\Planos\EscadaPlanos::diaria($caps)))->toBe(\App\Support\Consultas\EixoFranquia::ESPECIAIS)
        ->and($cat->precoDe('investigativa_cpf', [], $user->id))->toBe($cat->precoDe('investigativa_cpf', [], null));
});

test('fonte grátis na tabela segue grátis', function () {
    $user = contaPrecoDiaria('essencial');

    expect(app(CatalogoFontesAvulsas::class)->precoDe('cadastro', [], $user->id))->toBe(0.0);
});

test('pela API vale o preço do canal, o mesmo do Gratuito, nunca o excedente da tela', function () {
    $user = contaPrecoDiaria('escritorio');
    $alvo = ['canal' => MargemOnrResolver::CANAL_API];
    $cat = app(CatalogoFontesAvulsas::class);

    expect($cat->precoDe('certidao_tjto_civel_1g', $alvo, $user->id))
        ->toBe($cat->precoDe('certidao_tjto_civel_1g', $alvo, \App\Models\User::factory()->create()->id));
});

test('lote de 26 consultas da cota no Profissional: 25 a R$ 0 e a 26ª a R$ 0,50', function () {
    $user = contaPrecoDiaria('profissional');
    $cat = app(CatalogoFontesAvulsas::class);
    $precos = [];
    for ($i = 1; $i <= 26; $i++) {
        $precos['alvo'.$i] = $cat->precificar(['certidao_tjto_civel_1g'], $user->id);
    }

    $r = app(\App\Services\Consultas\ExecutarLoteAvulsoService::class)->aplicarFranquia($user, $precos);
    $valores = array_map(fn ($p) => $p['precos']['certidao_tjto_civel_1g'], $r['precos_por_alvo']);

    expect(count($r['cobertas']))->toBe(25)
        ->and(array_sum(array_slice($valores, 0, 25)))->toBe(0.0)
        ->and($valores['alvo26'])->toBe(0.5);
});
