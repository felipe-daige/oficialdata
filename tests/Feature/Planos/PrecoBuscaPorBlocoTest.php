<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\Consultas\FranquiaCota;
use App\Support\Consultas\EixoFranquia;

/*
 * Além da cota do dia, cada bloco de 5 tribunais do alvo custa 1 excedente (Felipe, 16/12/2026).
 * Contrato: docs/plataforma/camada-consultas/cota-diaria.md
 */

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

const TRIBUNAIS_DO_BLOCO = [
    'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'tjal_esaj_primeiro_grau', 'tjal_esaj_segundo_grau', 'tjce_esaj_primeiro_grau',
    'tjac_esaj_primeiro_grau', 'tjam_esaj_primeiro_grau', 'tjms_esaj_primeiro_grau', 'tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau',
    'tjsc_eproc_primeiro_grau', 'tjsc_eproc_segundo_grau',
];

beforeEach(function () {
    config()->set('advocacia.busca_processual.preco_unico', true);
});

function contaDoBloco(): User
{
    $user = usuarioNoPlano('escritorio');
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta de teste']);

    return $user->fresh();
}

test('cada bloco de 5 tribunais custa R$ 0,50 além da cota', function (int $tribunais, float $total) {
    $preco = app(CatalogoFontesAvulsas::class)->precificar(array_slice(TRIBUNAIS_DO_BLOCO, 0, $tribunais), contaDoBloco()->id);

    expect($preco['total'])->toBe($total);
})->with([[1, 0.5], [2, 0.5], [5, 0.5], [6, 1.0], [10, 1.0], [12, 1.5]]);

test('a cota cobre os primeiros blocos e o resto é cobrado por bloco inteiro', function () {
    $user = contaDoBloco();
    $conta = Account::where('owner_user_id', $user->id)->value('id');
    FranquiaConsumoRegistro::create(['account_id' => $conta, 'eixo' => EixoFranquia::CONSULTAS, 'unidades' => 74,
        'fonte_chave' => 'cndt', 'alvo_chave' => 'x', 'created_at' => now()]);
    expect(app(FranquiaCota::class)->restante($user, EixoFranquia::CONSULTAS))->toBe(1);

    $preco = app(CatalogoFontesAvulsas::class)->precificar(TRIBUNAIS_DO_BLOCO, $user->id);
    $r = app(ExecutarLoteAvulsoService::class)->aplicarFranquia($user, ['cliente:1' => $preco]);

    expect($r['cobertas'])->toHaveCount(5)
        ->and(round(array_sum($r['precos_por_alvo']['cliente:1']['precos']), 2))->toBe(1.0);
});

test('tribunal fora da cota do dia não encarece nem barateia os que estão nela', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    $user = contaDoBloco();
    $sozinho = $catalogo->precificar(['tjba_pje_primeiro_grau'], $user->id)['total'];

    $junto = $catalogo->precificar(['tjal_esaj_primeiro_grau', 'tjba_pje_primeiro_grau', 'tjal_esaj_segundo_grau'], $user->id);

    expect($junto['precos']['tjba_pje_primeiro_grau'])->toBe($sozinho)
        ->and(round($junto['precos']['tjal_esaj_primeiro_grau'] + $junto['precos']['tjal_esaj_segundo_grau'], 2))->toBe(0.5);
});
