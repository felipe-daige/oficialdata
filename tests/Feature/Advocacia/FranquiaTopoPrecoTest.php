<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\Consultas\CustoFonte;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\PesoConsulta;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A gratuidade do topo (D1, D12, D13 — 2026-09-14).
 *
 * 🔴 Dentro da franquia o modo é CORTESIA; acima dela volta a CUSTO, que é o comportamento que o
 * tier já tinha antes desta spec. O teto não constrói um caminho novo: ele desliga o caminho novo
 * e cai no atual.
 *
 * A cortesia entrega duas coisas de uma vez, e a segunda sai de graça: `AcordoComercial::regra()`
 * já degrada cortesia para `custo` em toda `FontePrecoDinamico`, então matrícula e certidão de
 * inteiro teor saem pelo emolumento PURO, margem 0 — que é exatamente a regra de emolumento
 * pedida (D5), sem tocar em `margem_onr_pct` e sem listar cartório nenhum.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    (new SubscriptionPlanSeeder)->run();
});

function assinanteDoTopoFranquia(): User
{
    $user = usuarioNoPlano('enterprise');
    Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

/**
 * Grava N CHAMADAS de `crf_fgts` no ledger da franquia (`franquia_consumos`), não N unidades
 * soltas — cada chamada pesa `EixoFranquia::unidades('crf_fgts')` (hoje 3), então `$chamadas`
 * chamadas somam `$chamadas * 3` unidades. Nome do parâmetro mantido por compatibilidade com os
 * call sites; o docblock antigo ("N unidades") mentia sobre o que a função de fato escrevia.
 */
function consumirUnidadesDaFranquia(User $user, int $chamadas): void
{
    $conta = $user->accountOwner()->ownedAccount->id;
    $peso = EixoFranquia::unidades('crf_fgts');

    foreach (range(1, $chamadas) as $i) {
        FranquiaConsumoRegistro::create([
            'account_id' => $conta,
            'eixo' => EixoFranquia::CONSULTAS,
            'unidades' => $peso,
            'fonte_chave' => 'crf_fgts',
            'alvo_chave' => "PJ:{$i}",
            'created_at' => now(),
        ]);
    }
}

test('dentro da franquia, fonte InfoSimples sai R$ 0,00', function () {
    $user = assinanteDoTopoFranquia();

    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))->toBe(0.0);
});

test('🔴 acima da franquia, a mesma fonte sai AO CUSTO — nem tabela, nem zero', function () {
    $user = assinanteDoTopoFranquia();
    consumirUnidadesDaFranquia($user, 3000);

    $preco = app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id);

    expect($preco)->toBe(CustoFonte::de('crf_fgts'))
        ->and($preco)->toBeGreaterThan(0.0)
        ->and($preco)->toBeLessThan(1.0);
});

test('a franquia decrementa pelo PESO: fonte cara esgota mais rapido', function () {
    $user = assinanteDoTopoFranquia();

    // Base R$ 0,10 (2026-09-30, era R$ 0,30): `crf_fgts` custa R$ 0,26 → ceil(0.26/0.10) = 3, não
    // mais 1 — é a MESMA fonte que `consumirUnidadesDaFranquia` usa abaixo, então 1.000 chamadas
    // dela somam 3.000 unidades: a franquia inteira.
    expect(PesoConsulta::de('crf_fgts'))->toBe(3);

    // 999 × 3 = 2.997 < 3.000: ainda dentro da franquia.
    consumirUnidadesDaFranquia($user, 999);
    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))->toBe(0.0);

    // 1.000 × 3 = 3.000: cruzou a franquia.
    consumirUnidadesDaFranquia($user, 1);
    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))
        ->toBe(CustoFonte::de('crf_fgts'));
});

test('Direct Data continua cobrada dentro da franquia (D7)', function () {
    $user = assinanteDoTopoFranquia();

    // `protestos` custa R$ 3,50 de tabela de provedor. Grátis aqui seria fatura de três dígitos
    // num alvo com muitos protestos — e o critério é o PROVEDOR, não o transporte.
    expect(app(CatalogoFontesAvulsas::class)->precoDe('protestos', [], $user->id))
        ->toBeGreaterThan(1.0);
});

test('🔴 trial (topo SEM assinatura) nao tem franquia e mantem o piso de R$ 1', function () {
    // O trial resolve `enterprise` como benefício, mas não cria assinatura — e quem não assina não
    // recebe o que a assinatura paga. Foi a decisão de 2026-09-10 e continua valendo.
    $user = User::factory()->create();

    expect(app(CatalogoFontesAvulsas::class)->precoDe('crf_fgts', [], $user->id))
        ->toBeGreaterThanOrEqual(1.0);
});

test('plano SEM franquia declarada nao ganha cortesia por omissao', function () {
    // Sem cota nenhuma declarada (nem do mês, nem do dia), o Comercial paga, nunca R$ 0,00 por
    // ausência de capability: os 80% do plano sobre o Gratuito, com piso no custo.
    $user = usuarioNoPlano('corporativo');
    $plano = $user->subscription->plan;
    $plano->update(['capabilities' => array_diff_key((array) $plano->capabilities, array_flip(['consultas_inclusas_mes', 'consultas_inclusas_dia', 'cartorio_inclusos_dia', 'excedente_cota']))]);
    Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta']);
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->precoDe('crf_fgts', [], $user->fresh()->id))
        ->toBe(round($catalogo->precoGratuitoDe('crf_fgts') * 0.20, 2))
        ->toBeGreaterThan((float) CustoFonte::de('crf_fgts'));
});
