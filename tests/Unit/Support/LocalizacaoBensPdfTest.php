<?php

use App\Services\Mapas\ImagensLocalizacaoComprovante;
use App\Services\Relatorios\LocalizacaoBensPdf;

it('projeta apenas endereço explícito sem notas privadas nem localização inferida', function () {
    expect(LocalizacaoBensPdf::endereco(['descricao' => 'Rua falsa', 'municipio' => 'São Paulo']))->toBeNull();
    expect(LocalizacaoBensPdf::endereco(['detalhes' => ['endereco' => [
        'logradouro' => 'Rua de teste', 'numero' => 10, 'nota' => 'SEGREDO', 'user_id' => 99,
    ]]]))->toBe(['logradouro' => 'Rua de teste', 'numero' => 10]);
});

it('busca imagens uma vez por endereço e preserva dados quando não há imagem', function () {
    $imagens = Mockery::mock(ImagensLocalizacaoComprovante::class);
    $endereco = ['logradouro' => 'Rua de teste', 'numero' => '10', 'municipio' => 'São Paulo', 'uf' => 'SP'];
    $imagens->shouldReceive('para')->once()->with($endereco)->andReturn(null);
    $bem = ['tipo' => 'imovel_uniao', 'endereco' => $endereco, 'identificador' => 'RIP-1'];
    $dados = (new LocalizacaoBensPdf($imagens))->preparar([
        'bens' => [$bem], 'basePropria' => [$bem], 'empresas' => [['bens' => [$bem]]],
        'enderecosPrivados' => [['tipo' => 'endereco', 'endereco' => $endereco]],
    ]);
    expect($dados['bens'][0]['localizacao_pdf'])->toBeNull()
        ->and($dados['basePropria'][0]['identificador'])->toBe('RIP-1')
        ->and($dados['enderecosPrivados'][0]['endereco'])->toBe($endereco);
    Mockery::close();
});
