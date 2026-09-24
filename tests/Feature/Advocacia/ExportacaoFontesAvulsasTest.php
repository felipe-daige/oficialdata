<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\ConsultaReportService;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/** Lote à la carte (plano_id null) com duas fontes compradas. */
function loteAvulsoExportavel(User $user): ConsultaLote
{
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '02558157000162', 'razao_social' => 'ALVO S.A.',
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['tjsp_primeiro_grau', 'ceis', 'cndt'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 3.00, 'tab_id' => 't',
    ]);
    $lote->participantes()->attach($participante->id);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $participante->id,
        'user_id' => $user->id, 'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => [
            'razao_social' => 'ALVO S.A.', 'situacao_cadastral' => 'ATIVA',
            'tjsp_primeiro_grau' => [
                'status' => 'Positiva', 'total_registros' => 140,
                'pagina_atual' => 1, 'total_paginas' => 40,
                'paginas_coletadas' => [1, 2, 3, 4, 5, 6], 'tem_mais_paginas' => true,
            ],
            'ceis' => ['status' => 'Negativa', 'total_registros' => 0, 'nada_consta' => true],
            'cndt' => ['status' => 'Negativa', 'data_validade' => '12/08/2026'],
            'consultas_realizadas' => ['tjsp_primeiro_grau', 'ceis', 'cndt'],
        ],
    ]);

    return $lote;
}

it('planilha do lote avulso traz uma coluna por fonte comprada', function () {
    $user = User::factory()->create();
    $lote = loteAvulsoExportavel($user);

    $csv = app(ConsultaReportService::class)->gerarCsv($lote);
    [$cabecalho, $linha] = array_slice(explode(PHP_EOL, $csv), 0, 2);

    // Toda fonte comprada ganha coluna — inclusive a CNDT, cuja coluna dedicada só existe em
    // lote de PLANO. Uma vez cada, sem duplicar.
    expect($cabecalho)->toContain('TJSP/SAJ — Processos do 1º grau')
        ->and($cabecalho)->toContain('CEIS')
        ->and(substr_count($cabecalho, 'CNDT'))->toBe(1);

    // O veredito sozinho esconderia o tamanho: 140 processos e relação parcial precisam aparecer.
    expect($linha)->toContain('Positiva (140 registros, 6 de 40 páginas)')
        ->and($linha)->toContain('Negativa (0 registros)')
        ->and($linha)->toContain('Negativa (validade 12/08/2026)');
});

it('lote de plano nao ganha colunas avulsas', function () {
    $user = User::factory()->create();
    $lote = loteAvulsoExportavel($user);
    $lote->update(['plano_id' => null, 'fontes_selecionadas' => null]);

    $csv = app(ConsultaReportService::class)->gerarCsv($lote);
    $cabecalho = explode(PHP_EOL, $csv)[0];

    expect($cabecalho)->not->toContain('TJSP')
        ->and($cabecalho)->toContain('CNPJ');
});

it('fonte que falhou aparece como Falha na planilha, nao como vazio', function () {
    $user = User::factory()->create();
    $lote = loteAvulsoExportavel($user);

    $resultado = $lote->resultados()->first();
    $dados = $resultado->resultado_dados;
    unset($dados['tjsp_primeiro_grau']);
    $dados['_fontes_erro'] = ['tjsp_primeiro_grau' => ['codigo' => 615, 'status' => 'retry', 'tentativas' => 1]];
    $resultado->update(['resultado_dados' => $dados]);

    $csv = app(ConsultaReportService::class)->gerarCsv($lote);

    expect(explode(PHP_EOL, $csv)[1])->toContain('Falha (615)');
});
