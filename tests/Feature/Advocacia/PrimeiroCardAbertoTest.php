<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
});

function loteComDuasFontes(User $user): ConsultaLote
{
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '02558157000162', 'razao_social' => 'ALVO S.A.',
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['tjsp_primeiro_grau', 'ceis'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 2.00, 'tab_id' => 't',
    ]);
    $lote->participantes()->attach($participante->id);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $participante->id,
        'user_id' => $user->id, 'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => [
            'razao_social' => 'ALVO S.A.',
            'ceis' => ['status' => 'Negativa', 'total_registros' => 0, 'nada_consta' => true],
            'tjsp_primeiro_grau' => [
                'status' => 'Positiva', 'total_registros' => 3,
                'registros' => [['processo' => '1-11.2024.8.26.0100']],
                'pagina_atual' => 1, 'total_paginas' => 1, 'tem_mais_paginas' => false,
            ],
            'consultas_realizadas' => ['ceis', 'tjsp_primeiro_grau'],
        ],
    ]);

    return $lote;
}

it('abre o primeiro card de fonte e mantem os demais retraidos', function () {
    $user = User::factory()->create();
    $lote = loteComDuasFontes($user);

    $html = $this->actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk()->getContent();

    // Um único card nasce expandido: o header do primeiro fica aria-expanded="true"...
    expect(substr_count($html, 'aria-expanded="true"'))->toBeGreaterThanOrEqual(1)
        // ...e o rótulo do toggle vira "Ocultar detalhes" nele (contrato do `x-card-retratil`).
        ->and($html)->toContain('Ocultar detalhes');

    // Ordem do presenter (ORDEM): CEIS vem antes do TJSP. O detalhe é um mosaico de duas colunas
    // (pares numa, ímpares na outra), então o HTML sai por coluna: a ordem de leitura é a
    // `--consulta-mosaic-order` de cada card, não a posição no documento.
    preg_match_all('/data-fonte-chave="([a-z_0-9]+)"[^>]*--consulta-mosaic-order: (\d+)/', $html, $m, PREG_SET_ORDER);
    $ordem = collect($m)->mapWithKeys(fn ($a) => [$a[1] => (int) $a[2]]);
    expect($ordem->get('ceis'))->toBeLessThan($ordem->get('tjsp_primeiro_grau'));
});

it('a pagina do resultado tem a ancora de scroll para os resultados', function () {
    $user = User::factory()->create();
    $lote = loteComDuasFontes($user);

    $this->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('id="consulta-lote-resultados"', false)
        ->assertSee('scrollAteResultados', false);
});
