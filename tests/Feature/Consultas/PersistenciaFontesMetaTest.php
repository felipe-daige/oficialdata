<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * `_fontes_meta`: o código do provedor QUANDO DEU CERTO.
 *
 * `_fontes_erro` só nasce na falha, então a trilha do admin não tinha como distinguir um `200` de
 * um `201` — nem dizer se a chamada foi cobrada pela origem. O DTO já carrega `codigo` e
 * `billable`; até aqui os dois morriam na gravação.
 */
it('grava codigo e billable do provedor também no sucesso', function () {
    [$loteId, $participanteId] = montarLoteParticipante();

    (new PersistenciaCnpj)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        chave: 'cnd_federal',
        dados: ['cnd_federal' => ['status' => 'REGULAR'], 'consultas_realizadas' => ['cnd_federal']],
        status: 'sucesso',
        custoCreditos: 0.40,
        billable: true,
        codigo: 200,
    ));

    $meta = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()
        ->resultado_dados['_fontes_meta']['cnd_federal'];

    expect($meta['codigo'])->toBe(200)
        ->and($meta['billable'])->toBeTrue()
        ->and($meta['status'])->toBe('sucesso')
        ->and($meta['custo'])->toBe(0.40)
        ->and($meta['em'])->not->toBeEmpty();
});

it('acumula uma entrada de meta por fonte', function () {
    [$loteId, $participanteId] = montarLoteParticipante();
    $p = new PersistenciaCnpj;

    $p->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        chave: 'cnd_federal', dados: ['cnd_federal' => ['status' => 'REGULAR']], status: 'sucesso', codigo: 200,
    ));
    $p->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        chave: 'cndt', dados: ['cndt' => ['status' => 'REGULAR']], status: 'sucesso', codigo: 201,
    ));

    $meta = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()
        ->resultado_dados['_fontes_meta'];

    // `toBe` na lista de chaves seria falso-negativo: jsonb não preserva a ordem de inserção.
    expect($meta)->toHaveKeys(['cnd_federal', 'cndt'])
        ->and($meta['cnd_federal']['codigo'])->toBe(200)
        ->and($meta['cndt']['codigo'])->toBe(201);
});

it('a nova tentativa da mesma fonte substitui o código da anterior', function () {
    [$loteId, $participanteId] = montarLoteParticipante();
    $p = new PersistenciaCnpj;

    $p->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        chave: 'cnd_estadual', dados: [], status: 'retry', codigo: 600,
    ));
    $p->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        chave: 'cnd_estadual', dados: ['cnd_estadual' => ['status' => 'REGULAR']], status: 'sucesso', codigo: 200,
    ));

    $meta = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()
        ->resultado_dados['_fontes_meta']['cnd_estadual'];

    expect($meta['codigo'])->toBe(200)->and($meta['status'])->toBe('sucesso');
});
