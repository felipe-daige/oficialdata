<?php

use App\Support\BuscaInicio;
use App\Support\Cnpj;

it('leva CPF e CNPJ válidos para Consultas com o documento', function (string $termo, string $documento) {
    expect(BuscaInicio::destino($termo))->toBe('/app/consultas?documento='.$documento);
})->with([
    'CPF com pontuação' => ['529.982.247-25', '52998224725'],
    'CPF só dígitos' => ['52998224725', '52998224725'],
    'CNPJ' => ['63.112.970/0001-07', '63112970000107'],
]);

it('reconhece CNPJ alfanumérico pelo dígito verificador', function () {
    $alfa = '12ABC34501DE35';
    expect(Cnpj::valido($alfa))->toBeTrue()
        ->and(BuscaInicio::destino('12.ABC.345/01DE-35'))->toBe('/app/consultas?documento='.$alfa);
});

it('abre a entrada da placa nos dois formatos', function (string $termo, string $placa) {
    expect(BuscaInicio::destino($termo))->toBe('/app/consultas?entrada=placa&placa='.$placa);
})->with([
    'Mercosul' => ['abc1d23', 'ABC1D23'],
    'antiga com hífen' => ['ABC-1234', 'ABC1234'],
]);

it('lê número curto, prefixo e CNM como matrícula', function (string $termo, string $matricula) {
    expect(BuscaInicio::destino($termo))->toBe('/app/consultas?'.http_build_query(['matricula' => $matricula]));
})->with([
    'número' => ['12345', '12345'],
    'com ponto' => ['12.345', '12.345'],
    'prefixo' => ['matrícula nº 4.567', '4.567'],
    'CNM' => ['1234562001234567', '1234562001234567'],
]);

it('nunca recusa: o que não se reconhece vai para o campo de busca', function (string $termo) {
    expect(BuscaInicio::destino($termo))->toBe('/app/consultas?'.http_build_query(['busca' => $termo]));
})->with([
    'nome' => ['Maria da Silva'],
    'CPF com dígito errado' => ['529.982.247-26'],
    'número de processo' => ['1000000-01.2025.8.26.0100'],
]);

it('sem termo abre Consultas limpa', function () {
    expect(BuscaInicio::destino('   '))->toBe('/app/consultas')
        ->and(BuscaInicio::destino(null))->toBe('/app/consultas');
});
