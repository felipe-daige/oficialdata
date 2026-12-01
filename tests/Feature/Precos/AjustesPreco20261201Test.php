<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Monitoramento\PrecoMonitoramento;
use App\Support\Consultas\CustoFonte;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Dois ajustes de preço decididos pelo Felipe em 01/12/2026.
 */
it('certidão criminal do TJMG custa o mesmo que as outras certidões, e segue sensível', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    $certidoes = (float) config('advocacia.preco_gratuito_por_categoria.certidoes');

    expect(array_key_exists('certidao_tjmg_criminal', (array) config('advocacia.fontes_sensiveis')))->toBeTrue()
        ->and($catalogo->precoGratuitoDe('certidao_tjmg_criminal'))->toBe($certidoes)
        ->and($catalogo->precoGratuitoDe('certidao_tjmg_criminal'))->toBe($catalogo->precoGratuitoDe('certidao_tjmg_civel'))
        // Antecedentes da polícia também são certidão sensível, mas não de tribunal: ficam na investigação.
        ->and($catalogo->categoriaDePreco('antecedentes_pf'))->toBe('investigacao');
});

it('no plano ao custo, fonte paga sem custo cadastrado nunca sai de graça', function () {
    $user = usuarioNoPlano('enterprise');
    $plano = $user->subscription->plan;
    // Acima da franquia: sem ela o motor chega na regra de custo.
    $plano->update(['capabilities' => array_diff_key((array) $plano->capabilities,
        array_flip(['consultas_inclusas_mes', 'processos_monitorados_inclusos']))]);
    $user = $user->fresh();
    config(['advocacia.custo_provedor' => [], 'advocacia.custo_provedor_ciclo' => [],
        'advocacia.custo_provedor_tabela' => [], 'advocacia.custo_maximo' => []]);
    $preco = app(PrecoMonitoramento::class);

    expect(CustoFonte::de('tjrj_processos'))->toBeNull()
        ->and($preco->porVarreduraDaFonte($user, 'tjrj_processos'))->toBeGreaterThan(0.0)
        // Custo zero MEDIDO (robô próprio) continua grátis: só o desconhecido mudou.
        ->and(CustoFonte::de('tjsp_segundo_grau'))->toBe(0.0)
        ->and($preco->porVarreduraDaFonte($user, 'tjsp_segundo_grau'))->toBe(0.0);
});
