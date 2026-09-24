<?php

use App\Services\Correcao\BcbClient;
use Illuminate\Support\Facades\Http;

it('Taxa Legal vem da série oficial do BCB (SGS 29543)', function () {
    Http::fake(['api.bcb.gov.br/dados/serie/bcdata.sgs.29543/*' => Http::response([
        ['data' => '01/08/2024', 'valor' => '0.605306'],
        ['data' => '01/09/2024', 'valor' => '0.676227'],
    ])]);

    $pontos = (new BcbClient)->buscarSerie('taxa_legal');

    // A 1ª taxa publicada não se perde: vira a variação entre a base (jul) e ago.
    expect($pontos)->toBe([
        ['mes' => '2024-07-01', 'valor' => 100.0],
        ['mes' => '2024-08-01', 'valor' => 100.605306],
        ['mes' => '2024-09-01', 'valor' => round(100.605306 * 1.00676227, 6)],
    ]);
});

it('TR mensal vem da série do 1º dia do mês (SGS 7811) numa chamada só', function () {
    // A série diária (226) exigia 1 chamada por ano e só ia até 2010: débito anterior ficava sem
    // correção nenhuma, calado.
    Http::fake(['api.bcb.gov.br/dados/serie/bcdata.sgs.7811/*' => Http::response([
        ['data' => '01/03/1991', 'valor' => '8.5000'],
        ['data' => '01/04/1991', 'valor' => '8.9300'],
    ])]);

    $pontos = (new BcbClient)->buscarSerie('tr');

    Http::assertSentCount(1);
    expect($pontos[0])->toBe(['mes' => '1991-02-01', 'valor' => 100.0])
        ->and($pontos[1])->toBe(['mes' => '1991-03-01', 'valor' => 108.5]);
});
