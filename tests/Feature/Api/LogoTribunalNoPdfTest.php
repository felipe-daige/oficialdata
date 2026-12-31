<?php

use App\Support\LogoPdf;
use App\Support\LogoTribunal;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Logo do tribunal no PDF (25/11/2026). O GD da imagem não lê WEBP e o PNG transparente custa ao dompdf um
 * laço por pixel, então cada logo tem um JPEG pequeno em `images/orgaos/pdf/`, que o comprovante usa.
 */
it('todo tribunal da busca que tem logo na tela tem JPEG para o PDF', function () {
    $siglas = array_unique([...array_column(app(App\Services\Api\BuscaNacional\CoberturaBuscaNacional::class)->montar()['linhas'], 'tribunal'),
        'TJBA', 'TJSE', 'TJSP', 'TJMG', 'TJPR', 'TRT1', 'TRT20', 'TRF1', 'TRF5', 'TRF6', 'STJ', 'TSE']);
    $faltam = array_values(array_filter($siglas, fn (string $s) => LogoTribunal::para($s) !== null && LogoPdf::doArquivo(LogoTribunal::para($s)['logo']) === null));

    expect($faltam)->toBe([]);
});

it('o logo é JPEG pequeno, o único formato que o PDF embute sem decodificar', function () {
    $uri = (string) LogoPdf::doArquivo(LogoTribunal::para('TJBA')['logo']);
    $bin = base64_decode(substr($uri, strlen('data:image/jpeg;base64,')));

    expect($uri)->toStartWith('data:image/jpeg;base64,')
        ->and(getimagesizefromstring($bin)[2])->toBe(IMAGETYPE_JPEG)
        ->and(strlen($bin))->toBeLessThan(12_000);
});
