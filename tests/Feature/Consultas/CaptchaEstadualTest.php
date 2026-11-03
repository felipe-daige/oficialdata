<?php

use App\Services\Captcha\ImagemEstadual;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Providers\SefazMaCndProvider;
use App\Services\Consultas\Providers\SefazMsPndfisProvider;
use Illuminate\Support\Facades\Http;

it('solver inválido ou CapSolver sem chave fecha API antes da rede sem fallback', function (string $uf, string $motor) {
    Http::preventStrayRequests();
    Http::fake();
    config()->set('consultas.providers.sefaz_'.strtolower($uf).'.ocr_api', $motor);
    config()->set('services.capsolver.key', '');
    $padrao = new TwoCaptcha('chave-2captcha-nao-usar');
    $p = $uf === 'MS' ? new SefazMsPndfisProvider($padrao) : new SefazMaCndProvider($padrao);
    expect($p->consultar('', ['documento' => '63112970000107', 'somente_um_ato' => true])->status)->toBe('retry');
    Http::assertNothingSent();
})->with(['MS', 'MA'])->with(['capsolver', 'motor-invalido']);

it('configuração OCR API não altera o leitor web nem consulta solver alternativo', function (string $uf) {
    Http::fake();
    config()->set('consultas.providers.sefaz_'.strtolower($uf).'.ocr_api', 'capsolver');
    $padrao = new TwoCaptcha('chave-2captcha-local');
    expect(ImagemEstadual::selecionar($uf, false, $padrao))->toBe($padrao);
    config()->set('consultas.providers.sefaz_'.strtolower($uf).'.ocr_api', '2captcha');
    expect(ImagemEstadual::selecionar($uf, true, $padrao))->toBe($padrao);
    Http::assertNothingSent();
})->with(['MS', 'MA']);
