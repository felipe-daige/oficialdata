<?php

use App\Services\Leiloes\GloboLeiloes;
use App\Services\Leiloes\NavegadorLeiloes;
use Illuminate\Support\Facades\Http;

const URL_GLOBO = 'https://globoleiloes.com.br/leiloes/lote-575-sp-sao-paulo-vila-ficticia-apartamento-343m2/5134';

function fichaGlobo(array $troca = []): string
{
    $html = file_get_contents(base_path('tests/Fixtures/leiloes/globo.html'));
    preg_match('/data-page="([^"]+)"/', $html, $m);
    $pagina = json_decode(html_entity_decode($m[1]), true);
    $pagina['props']['lot'] = array_replace_recursive($pagina['props']['lot'], $troca);

    return '<div data-page="'.e(json_encode($pagina)).'"></div>';
}

it('lê o lote da Globo, com fim de cada praça no horário de São Paulo e aviso de habitação popular', function () {
    expect((new GloboLeiloes)->ler(fichaGlobo(), URL_GLOBO.'?x=1'))->toMatchArray([
        'codigo' => '5134', 'url' => URL_GLOBO, 'tipo' => 'apartamento', 'modalidade' => 'extrajudicial', 'avaliacao' => 297000.0,
        'logradouro' => 'Rua Inventada', 'numero' => '88', 'complemento' => 'apto 1611', 'bairro' => 'Vila Fictícia', 'cep' => '00001180',
        'contribuinte' => '00100200345', 'area_privativa' => 34.32, 'area_total' => 52.75, 'ocupacao' => null, 'alertas' => ['limite_renda'],
        'fotos' => ['https://d1etsb4iun2r36.cloudfront.net/auctions/lots/images/thumb_575-abc.webp'],
        'datas' => [['ordem' => 1, 'data' => '2031-02-02T14:47:00-03:00', 'valor' => 297000.0], ['ordem' => 2, 'data' => '2031-02-12T14:47:00-03:00', 'valor' => 210000.5]],
    ]);
});

it('deixa fora o que não é imóvel aberto da capital e não completa cadastro cortado', function () {
    $ler = fn (array $troca) => (new GloboLeiloes)->ler(fichaGlobo($troca), URL_GLOBO);
    expect($ler(['status' => 3]))->toBeNull()->and($ler(['auction' => ['status' => 4]]))->toBeNull()
        ->and($ler(['city' => 'Osasco']))->toBeNull()->and($ler(['subcategory' => ['type' => 'Outros']]))->toBeNull();
    $semDigito = $ler(['complement' => 'Apto. 04, Torre B', 'description' => 'Inscrição imobiliária (IPTU): 5723004018.']);
    expect($semDigito['contribuinte'])->toBeNull()->and($semDigito['alertas'])->toBe([])->and($semDigito['complemento'])->toBe('apto 4')
        ->and(fn () => (new GloboLeiloes)->ler(fichaGlobo(['id' => 9]), URL_GLOBO))->toThrow(RuntimeException::class);
});

it('percorre só os mapas de lotes da Globo', function () {
    Http::preventStrayRequests();
    $b = 'https://globoleiloes.com.br';
    Http::fake(["{$b}/sitemap.xml" => Http::response("<loc>{$b}/sitemap-lots-1.xml</loc><loc>{$b}/sitemap-static.xml</loc>"),
        "{$b}/sitemap-lots-1.xml" => Http::response('<loc>'.URL_GLOBO."</loc><loc>{$b}/leiloes/lote-2-sp-bauru-centro-casa/7</loc>")]);
    expect((new GloboLeiloes)->listar(new NavegadorLeiloes(['pausa' => 1] + config('leiloes.fontes.globo'))))->toBe([URL_GLOBO]);
});
