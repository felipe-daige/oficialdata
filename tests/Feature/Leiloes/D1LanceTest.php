<?php

use App\Services\Leiloes\D1Lance;
use App\Services\Leiloes\NavegadorLeiloes;
use Illuminate\Support\Facades\Http;

const URL_D1 = 'https://d1lance.com.br/lote/vila-ficticia-sao-paulosp/2616';

function fichaD1(array $troca = []): string
{
    return strtr(file_get_contents(base_path('tests/Fixtures/leiloes/d1.html')), $troca);
}

it('lê o lote da D1 com o fim de cada praça', function () {
    expect((new D1Lance)->ler(fichaD1(), URL_D1.'?x=1'))->toMatchArray([
        'codigo' => '2616', 'url' => URL_D1, 'tipo' => 'apartamento', 'modalidade' => 'judicial', 'avaliacao' => 520000.0, 'logradouro' => 'Avenida Inventada',
        'numero' => '545', 'complemento' => 'apto 72', 'bairro' => 'Vila Fictícia', 'cep' => '00001000', 'contribuinte' => '00100200345',
        'area_privativa' => 67.85, 'ocupacao' => 'ocupado', 'alertas' => [],
        'fotos' => ['https://midia.d1lance.com.br/public/imgs/lotes/imagens/otimizadas/w960/lote_202612021748559.webp.webp', 'https://midia.d1lance.com.br/public/imgs/lotes/imagens/w960/lote_20251208130227._j_p_g.webp'],
        'datas' => [['ordem' => 1, 'data' => '2031-02-04T15:00:00-03:00', 'valor' => 516127.45], ['ordem' => 2, 'data' => '2031-02-24T15:00:00-03:00', 'valor' => 387095.59]],
    ]);
});

it('avisa quando a D1 vende direitos', function () {
    expect((new D1Lance)->ler(fichaD1(['</strong> Propriedade' => '</strong> Direitos sobre o imóvel']), URL_D1)['alertas'])->toContain('direitos');
});

it('deixa fora veículo, móveis, venda direta e lote encerrado da D1', function (array $troca) {
    expect((new D1Lance)->ler(fichaD1($troca), URL_D1))->toBeNull();
})->with([[['Apartamento em São Paulo/SP' => 'Carro em São Paulo/SP']], [['Apartamento em São Paulo/SP' => 'Bens Diversos em São Paulo/SP']],
    [['AGUARDANDO_INICIO' => 'ENCERRADO']], [['<span>JUDICIAL</span>' => '<span>VENDA DIRETA</span>']]]);

it('lista só os lotes da capital na D1, com a pausa que o site pede', function () {
    Http::preventStrayRequests();
    Http::fake(['https://d1lance.com.br/sitemap.xml' => Http::response('<loc>'.URL_D1.'</loc><loc>https://d1lance.com.br/lote/centro-capivarisp/5</loc><loc>https://d1lance.com.br/quem-somos</loc>')]);
    expect((new D1Lance)->listar(new NavegadorLeiloes('dlance')))->toBe([URL_D1])->and(config('leiloes.fontes.dlance.pausa'))->toBe(20);
});
