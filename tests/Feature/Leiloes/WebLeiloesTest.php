<?php

use App\Services\Leiloes\NavegadorLeiloes;
use App\Services\Leiloes\WebLeiloes;
use Illuminate\Support\Facades\Http;

const URL_WEB = 'https://www.webleiloes.com.br/api/core/publico/lotes/38';

function fichaWeb(array $troca = []): string
{
    return json_encode(array_replace_recursive(json_decode(file_get_contents(base_path('tests/Fixtures/leiloes/web.json')), true), $troca));
}

it('lê o JSON público da WebLeilões sem levar o nome das partes', function () {
    $lote = (new WebLeiloes)->ler(fichaWeb(), URL_WEB);
    expect($lote)->toMatchArray([
        'codigo' => '38', 'url' => 'https://www.webleiloes.com.br/lote/apartamento-51m2-vila-ficticia-sao-paulo-sp-38/', 'tipo' => 'apartamento', 'modalidade' => 'judicial',
        'avaliacao' => 317986.08, 'logradouro' => 'Rua Inventada', 'numero' => '140', 'complemento' => 'apto 101', 'bairro' => 'Vila Fictícia', 'cep' => '00001010',
        'area_privativa' => 51.77, 'ocupacao' => 'ocupado', 'alertas' => ['direitos'], 'fotos' => ['https://www.webleiloes.com.br/api/core/publico/fotos/350'],
        'datas' => [['ordem' => 1, 'data' => '2031-02-19T14:00:00-03:00', 'valor' => 317986.08], ['ordem' => 2, 'data' => '2031-03-11T14:00:00-03:00', 'valor' => 158993.04]],
    ])->and(json_encode($lote, JSON_UNESCAPED_UNICODE))->not->toContain('Pessoa Inventada');
});

it('entende os endereços soltos da WebLeilões e a vaga com vírgula trocada', function () {
    $ler = fn (array $troca) => (new WebLeiloes)->ler(fichaWeb($troca), URL_WEB);
    expect($ler(['endereco' => 'Rua Azul · 49 · Vila Azul · São Paulo/SP'])['numero'])->toBe('49')
        ->and($ler(['endereco' => 'Rua Azul · Lote 01 · Vila Azul · São Paulo/SP'])['numero'])->toBe('s/n')
        ->and($ler(['titulo' => 'Vaga de garagem, 9m²', 'descricao' => 'Vaga com área privativa de 9.900m².', 'areaUtil' => 9])['area_privativa'])->toBe(9.0)
        ->and($ler(['titulo' => 'Imóvel residencial, 125m²', 'subcategoria' => 'casas'])['tipo'])->toBe('casa');
});

it('deixa fora da WebLeilões o que não é imóvel em leilão', function (array $troca) {
    expect((new WebLeiloes)->ler(fichaWeb($troca), URL_WEB))->toBeNull();
})->with([[['status' => 2]], [['vendaDireta' => true]], [['categoria' => 'veiculos']], [['titulo' => 'Moldes para extrusão']], [['cidade' => 'Osasco']]]);

it('lista a capital pelo mapa da WebLeilões', function () {
    Http::preventStrayRequests();
    Http::fake(['https://www.webleiloes.com.br/sitemap.xml' => Http::response('<loc>https://www.webleiloes.com.br/lote/casa-sao-paulo-sp-38/</loc><loc>https://www.webleiloes.com.br/lote/casa-osasco-sp-9/</loc>')]);
    expect((new WebLeiloes)->listar(new NavegadorLeiloes('web')))->toBe([URL_WEB]);
});
