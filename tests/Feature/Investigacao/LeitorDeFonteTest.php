<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Investigacao\FichaPessoa;
use App\Support\Pdf\Ficha;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
});

it('lê protesto com registro como restrição', function () {
    $r = Ficha::resultadoDaFonte('protestos', ['estado' => 'Consultado', 'bloco' => [
        'protestos' => [['cartorio' => '1º Tabelionato', 'valor' => '2300.00', 'data_protesto' => '2025-03-10']],
        'total_registros' => 1,
    ]]);

    expect($r)->toHaveKeys(['estado', 'tom', 'fato', 'frase', 'linhas', 'comercial', 'nome', 'orgao', 'logo', 'bloco'])
        ->and($r['estado'])->toBe('Consta')->and($r['tom'])->toBe('restricao')
        ->and($r['frase'])->not->toBe('')
        ->and($r['linhas'])->not->toBeEmpty()->each->toHaveKeys(['icone', 'rotulo', 'valor']);
});

it('ignora fonte sem informação e sem bloco', function () {
    expect(Ficha::resultadoDaFonte('protestos', ['estado' => 'Sem informação', 'bloco' => []]))->toBeNull();
});

it('não trata consulta sem resposta como achado', function (string $estado, array $bloco, string $esperado) {
    $r = Ficha::resultadoDaFonte('protestos', ['estado' => $estado, 'bloco' => $bloco]);

    expect($r['estado'])->toBe($esperado)->and($r['tom'])->not->toBe('restricao');
})->with([
    'em andamento' => ['Consulta em andamento', ['total_registros' => 1], 'Em Andamento'],
    'indisponível' => ['Consulta indisponível', ['total_registros' => 1], 'Fora do Ar'],
    'indeterminada' => ['Consulta indisponível', ['status_consulta' => 'INDETERMINADO'], 'Sem Emissão'],
    'sem bloco' => ['Consultado', [], 'Não Encontrado'],
]);

it('separa as respostas de um resultado por fonte', function () {
    $u = User::factory()->create(['is_admin' => true])->id;
    $lote = ConsultaLote::create(['user_id' => $u, 'status' => 'concluido', 'total_participantes' => 1,
        'fontes_selecionadas' => ['protestos', 'cnd_federal']]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'alvo_documento' => '52998224725', 'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => ['protestos' => ['total_registros' => 0], 'cnd_federal' => ['status' => 'Negativa']],
    ]);

    $linhas = app(FichaPessoa::class)->respostas($u, $resultado, '52998224725');

    expect(array_column($linhas, 'chave'))->toEqualCanonicalizing(['protestos', 'cnd_federal'])
        ->and($linhas[0])->toHaveKeys(['estado', 'bloco', 'resultado_id', 'consultado_em', 'comprovante_url'])
        ->not->toHaveKey('indicador')
        ->and($linhas[0]['resultado_id'])->toBe($resultado->id);
});
