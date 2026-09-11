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

/** Resultado com N processos numa relação do TJSP. */
function loteComProcessos(User $user, int $quantidade): ConsultaLote
{
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '02558157000162', 'razao_social' => 'ALVO',
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['tjsp_primeiro_grau'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1.00, 'tab_id' => 't',
    ]);
    $lote->participantes()->attach($participante->id);

    $registros = [];
    for ($i = 1; $i <= $quantidade; $i++) {
        $registros[] = ['processo' => sprintf('%07d-11.2024.8.26.0100', $i), 'classe' => 'Execução Fiscal'];
    }

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'user_id' => $user->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => [
            'razao_social' => 'ALVO',
            'tjsp_primeiro_grau' => [
                'status' => 'Positiva', 'nada_consta' => false,
                'total_registros' => $quantidade, 'registros' => $registros,
                'pagina_atual' => 1, 'total_paginas' => 40, 'tem_mais_paginas' => true,
            ],
            'consultas_realizadas' => ['tjsp_primeiro_grau'],
        ],
    ]);

    return $lote;
}

it('corta a relacao longa e oferece o toggle, sem esconder registro nenhum', function () {
    $user = User::factory()->create();
    $lote = loteComProcessos($user, 140);

    $html = $this->actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk()->getContent();

    // Contador no título + botão do toggle.
    expect($html)->toContain('Registros encontrados')
        ->toContain('aria-label="140 registros"')
        ->toContain('data-lista-visiveis="5"')
        ->toContain('Mostrar mais 135 registros')
        ->toContain('data-registros-encontrados')
        ->toContain('rounded border border-gray-100 bg-gray-50 px-3 py-2.5')
        ->toContain('data-registro-resultado')
        ->toContain('data-registro-layout="minimalista"')
        ->toContain('data-registro-principal')
        ->toContain('data-registro-titulo')
        ->toContain('data-registro-metadados')
    // Nada é perdido: o 1º e o 140º continuam no HTML (o resto só nasce oculto).
        ->toContain('0000001-11.2024.8.26.0100')
        ->toContain('0000140-11.2024.8.26.0100')
    // O bloco oculto rola dentro de si em vez de esticar o card.
        ->toContain('max-height: 30rem');
});

it('relacao curta nao ganha toggle nem contador', function () {
    $user = User::factory()->create();
    $lote = loteComProcessos($user, 4);

    // O texto do botão também vive dentro do JS da página, então o que prova a ausência é o
    // atributo do botão renderizado — não o rótulo.
    $this->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('Registros encontrados')
        ->assertDontSee('data-lista-alvo', false);
});

it('a partir do sexto registro mostra somente cinco por padrao', function () {
    $user = User::factory()->create();
    $lote = loteComProcessos($user, 6);

    $this->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('data-lista-visiveis="5"', false)
        ->assertSee('Mostrar mais 1 registro');
});

it('destaca o titulo e deixa identificador longo em largura total depois dos dados de leitura rapida', function () {
    $html = view('autenticado.consulta.partials._registro-estruturado', [
        'linha' => 'Nome: Fazenda Exemplo · Parcela: dca4a53a-236c-439e-aaa6-d2bb66a5e179 · Matrícula: 4528 · Área (ha): 175.6627',
        'varianteRegistro' => 'resultado',
    ])->render();

    expect($html)
        ->toContain('data-registro-titulo')
        ->toContain('data-registro-metadados')
        ->toContain('data-registro-campo-longo')
        ->toContain('grid grid-cols-1')
        ->toContain('sm:grid-cols-2')
        ->toContain('sm:col-span-2')
        ->toContain('text-sm font-semibold leading-snug text-gray-800')
        ->toContain('text-sm font-medium leading-snug text-gray-600')
        ->toContain('font-medium leading-relaxed text-gray-800')
        ->and(strpos($html, 'Matrícula'))->toBeLessThan(strpos($html, 'Parcela'));
});
