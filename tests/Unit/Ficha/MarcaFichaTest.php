<?php

use App\Support\Ficha\MarcaFicha;

// Lê config e request: precisa do app de pé (tests/Unit não estende o TestCase por padrão).
uses(Tests\TestCase::class);

it('deriva domínio e url do FICHA_URL', function () {
    expect(MarcaFicha::ativo())->toBeTrue()
        ->and(MarcaFicha::dominio())->toBe('fichadoimovel.com.br')
        ->and(MarcaFicha::url('/certidoes'))->toBe('https://fichadoimovel.com.br/certidoes')
        ->and(MarcaFicha::url())->toBe('https://fichadoimovel.com.br')
        ->and(MarcaFicha::emailContato())->toBe('contato@fichadoimovel.com.br');
});

it('fica inerte sem FICHA_URL', function () {
    config(['app.ficha_url' => '']);

    expect(MarcaFicha::ativo())->toBeFalse()
        ->and(MarcaFicha::dominio())->toBe('')
        ->and(MarcaFicha::url('/x'))->toBe('')
        ->and(MarcaFicha::indexar())->toBeFalse();
});

it('tira o www do domínio', function () {
    config(['app.ficha_url' => 'https://www.fichadoimovel.com.br']);

    expect(MarcaFicha::dominio())->toBe('fichadoimovel.com.br');
});

it('não indexa por padrão e indexa quando o lançamento liga', function () {
    expect(MarcaFicha::indexar())->toBeFalse();

    config(['app.ficha_indexar' => true]);

    expect(MarcaFicha::indexar())->toBeTrue();
});

it('reconhece a requisição no host da Ficha, com e sem www', function () {
    foreach (['fichadoimovel.com.br' => true, 'www.fichadoimovel.com.br' => true, 'oficialdata.com.br' => false] as $host => $esperado) {
        app()->instance('request', Illuminate\Http\Request::create("https://{$host}/"));
        expect(MarcaFicha::requisicaoNoHost())->toBe($esperado);
    }
});

it('textos da marca sem travessão', function () {
    expect(MarcaFicha::NOME.MarcaFicha::FRASE.MarcaFicha::ASSINATURA)->not->toContain('—')
        ->and(MarcaFicha::NOME)->toBe('Ficha do Imóvel')
        ->and(MarcaFicha::ASSINATURA)->toBe('Um produto OficialData');
});
