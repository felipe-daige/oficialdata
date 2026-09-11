<?php

use App\Models\Certidao;
use App\Models\User;
use App\Services\Arquivos\ArquivoUsuarioService;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * 🔴 `blocoDoRegistro()` é o único bloco do presenter que vai PARA O BANCO — o
 * `certidoes:vincular-orfaos` o grava em `resultado_dados`. Sem `comprovante_arquivo` o card
 * nasce fora da convenção: `preservarComprovanteAnterior()` não tem o que preservar numa
 * reemissão, e todo consumidor que resolve o documento pelo ponteiro (API pública, reuso de
 * certidão vigente, mapa de origem da central) não enxerga o arquivo. Medido em 2026-09-09:
 * 6 blocos `certidao_tjsp_*` assim, dos lotes 457/458.
 */
it('o bloco que vai para o resultado leva o ponteiro do arquivo, não só a URL da central', function () {
    $user = User::factory()->create();
    $path = "comprovantes/{$user->id}/2026/08/Certidao Tjsp Civel 63112970000107__01M18ESDW3JSHEBWTT6HP447ZQ.pdf";

    $registro = Certidao::create([
        'user_id' => $user->id,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '63112970000107',
        'tipo' => 'certidao_tjsp_civel',
        'status' => 'Negativa',
        'certidao_codigo' => 'ABC-123',
        'arquivo_path' => $path,
    ]);

    $bloco = app(ResultadoDetalhePresenter::class)->blocoDoRegistro($registro);

    expect($bloco['comprovante_arquivo'])->toBe($path)
        // A URL da central continua servindo o link da tela.
        ->and($bloco['comprovante'])->toContain('/app/arquivos/');
});

it('certidão sem arquivo não inventa ponteiro', function () {
    $user = User::factory()->create();

    $bloco = app(ResultadoDetalhePresenter::class)->blocoDoRegistro(Certidao::create([
        'user_id' => $user->id,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '63112970000107',
        'tipo' => 'certidao_tjsp_civel',
        'status' => 'Negativa',
    ]));

    expect($bloco['comprovante_arquivo'])->toBeNull()
        ->and($bloco['comprovante'])->toBeNull();
});

it('o arquivo do bloco persistido aparece na central com a origem da consulta', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $path = "comprovantes/{$user->id}/2026/08/Certidao Tjsp Civel 63112970000107__01M18ESDW3JSHEBWTT6HP447ZQ.pdf";
    Storage::disk('local')->put($path, '%PDF-1.7');

    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $user->id,
        'status' => \App\Models\ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
    ]);

    $registro = Certidao::create([
        'user_id' => $user->id,
        'alvo_tipo' => 'participante',
        'alvo_documento' => '63112970000107',
        'tipo' => 'certidao_tjsp_civel',
        'status' => 'Negativa',
        'arquivo_path' => $path,
    ]);

    \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['certidao_tjsp_civel' => app(ResultadoDetalhePresenter::class)->blocoDoRegistro($registro)],
    ]);

    $arquivo = app(ArquivoUsuarioService::class)->listar($user)->firstWhere('path', $path);

    expect($arquivo['origem_ref'])->not->toBeNull()
        ->and($arquivo['historico_url'])->toBe(route('app.consulta.lote.show', $lote->id).'?fonte=certidao_tjsp_civel');
});
