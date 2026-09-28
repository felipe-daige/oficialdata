<?php

use App\Support\Cadastro\OrigemUtm;

it('guarda so as chaves conhecidas', function () {
    $json = json_encode(['utm_source' => 'google', 'utm_campaign' => 'cnd', 'hack' => 'x', 'referrer' => 'https://www.google.com/']);

    expect(OrigemUtm::sanitizar($json))->toBe([
        'utm_source' => 'google',
        'utm_campaign' => 'cnd',
        'referrer' => 'https://www.google.com/',
    ]);
});

it('trunca valor gigante e descarta valor que nao e texto', function () {
    $json = json_encode(['utm_source' => str_repeat('a', 500), 'utm_medium' => ['aninhado' => 1], 'gclid' => 123]);

    $saida = OrigemUtm::sanitizar($json);

    expect(mb_strlen($saida['utm_source']))->toBe(200);
    expect($saida)->not->toHaveKey('utm_medium');
    expect($saida)->not->toHaveKey('gclid');
});

it('devolve null para json invalido, vazio ou sem chave util', function (?string $entrada) {
    expect(OrigemUtm::sanitizar($entrada))->toBeNull();
})->with([null, '', 'nao-e-json', '[]', '{"hack":"x"}', '"texto"']);
