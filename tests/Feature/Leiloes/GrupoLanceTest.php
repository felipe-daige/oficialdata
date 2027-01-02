<?php

use App\Services\Leiloes\GrupoLance;
use App\Services\Leiloes\NavegadorLeiloes;
use Illuminate\Support\Facades\Http;

const URL_GRUPO_LANCE = 'https://www.grupolance.com.br/sp/sao-paulo/imoveis/apartamentos/apartamento-122m2-28903';

function fichaGrupoLance(array $troca = []): string
{
    return strtr(file_get_contents(base_path('tests/Fixtures/leiloes/grupolance.html')), $troca);
}

it('lê o lote do Grupo Lance e busca o bairro no título quando o endereço não traz', function () {
    expect((new GrupoLance)->ler(fichaGrupoLance(), URL_GRUPO_LANCE.'?bnr=1'))->toMatchArray([
        'codigo' => '28903', 'url' => URL_GRUPO_LANCE, 'tipo' => 'apartamento', 'modalidade' => 'judicial', 'avaliacao' => 1200000.0,
        'logradouro' => 'Rua Inventada', 'numero' => '253', 'complemento' => 'Apto 31', 'bairro' => 'Vila Fictícia', 'contribuinte' => '00100200345',
        'area_privativa' => 122.0, 'fotos' => ['https://cdn.grupolance.com.br/batches/1e/28903/3e4f9aec5994f39df287c05da27671f8.png'],
        'datas' => [['ordem' => 1, 'data' => '2031-01-07T08:00:00-03:00', 'valor' => 1200000.0], ['ordem' => 2, 'data' => '2031-02-06T08:00:00-03:00', 'valor' => 900000.0]],
    ]);
});

it('aceita rua sem número e recusa outra cidade e lote encerrado no Grupo Lance', function () {
    $ler = fn (array $troca) => (new GrupoLance)->ler(fichaGrupoLance($troca), URL_GRUPO_LANCE);
    expect($ler(['253, Apto 31, São' => 'Vila Azul, São']))->toMatchArray(['numero' => 's/n', 'bairro' => 'Vila Azul'])
        ->and($ler(['Apto 31, São Paulo, SP' => 'Centro, Osasco, SP']))->toBeNull()->and($ler(['Em breve' => 'Encerrado']))->toBeNull();
});

it('segue as páginas da capital no Grupo Lance sem entrar em caminho fechado', function () {
    Http::preventStrayRequests();
    $b = 'https://www.grupolance.com.br';
    Http::fake(["{$b}/imoveis/sp/sao-paulo" => Http::response('<a href="/sp/sao-paulo/imoveis/casas/casa-1">a</a><a href="/imoveis/sp/sao-paulo?page=2&sort=x">2</a><a href="/sp/osasco/imoveis/casas/casa-9">o</a>'),
        "{$b}/imoveis/sp/sao-paulo?page=2" => Http::response('<a href="'.URL_GRUPO_LANCE.'?bnr=1">b</a>')]);
    $nav = new NavegadorLeiloes('grupolance');
    expect((new GrupoLance)->listar($nav))->toBe(["{$b}/sp/sao-paulo/imoveis/casas/casa-1", URL_GRUPO_LANCE])
        ->and(fn () => $nav->pagina("{$b}/ajax/lotes"))->toThrow(RuntimeException::class);
});
