<?php

use App\Services\Leiloes\BiasiLeiloes;
use App\Services\Leiloes\NavegadorLeiloes;
use Illuminate\Support\Facades\Http;

const URL_BIASI = 'https://www.biasileiloes.com.br/lotes/66234/apartamento-vila-inventada-sao-paulo-sp';

function fichaBiasi(array $troca = []): string
{
    return strtr(file_get_contents(base_path('tests/Fixtures/leiloes/biasi.html')), $troca);
}

it('lê as duas praças da Biasi com o valor de cada uma', function () {
    expect((new BiasiLeiloes)->ler(fichaBiasi(), URL_BIASI.'?utm_source=x'))->toMatchArray([
        'codigo' => '66234', 'url' => URL_BIASI, 'titulo' => 'Apartamento em Vila Inventada', 'tipo' => 'apartamento', 'modalidade' => 'extrajudicial',
        'logradouro' => 'Rua das Nuvens', 'numero' => '113', 'complemento' => 'apto 12', 'bairro' => 'Vila Inventada', 'cep' => '00001123', 'contribuinte' => '00100200345',
        'area_total' => 75.6, 'avaliacao' => null, 'ocupacao' => 'ocupado', 'alertas' => [],
        'fotos' => ['https://cdn.biasileiloes.com.br/images/lot/16/31/1000/1631240.png'],
        'datas' => [['ordem' => 1, 'data' => '2031-01-14T14:00:00-03:00', 'valor' => 514101.3], ['ordem' => 2, 'data' => '2031-01-21T14:00:00-03:00', 'valor' => 478070.84]],
    ]);
});

it('usa o lance inicial quando a Biasi tem data única', function () {
    $html = fichaBiasi(['<p class="h4 ">1º Leilão dia 14/01/2031 às 14h00</p><p class="h4 ">2º Leilão dia 21/01/2031 às 14h00</p>' => '<p class="h4 ">Data: 11/01/2031 às 11h00</p>',
        ' 1ª praça: R$ 514.101,30 em 14/01/2031. 2ª praça: R$ 478.070,84 em 21/01/2031.' => ' Lance inicial R$ 514.101,30.']);
    expect((new BiasiLeiloes)->ler($html, URL_BIASI)['datas'])->toBe([['ordem' => 1, 'data' => '2031-01-11T11:00:00-03:00', 'valor' => 514101.3]]);
});

it('não repete na segunda praça o valor da primeira', function () {
    $datas = (new BiasiLeiloes)->ler(fichaBiasi([' 2ª praça: R$ 478.070,84 em 21/01/2031.' => '']), URL_BIASI)['datas'];
    expect(array_column($datas, 'ordem'))->toBe([1]);
});

it('deixa de fora lote removido, encerrado ou de outra cidade e recusa página estranha', function () {
    $biasi = new BiasiLeiloes;
    expect($biasi->ler('<html><head><title>Lote 005 removido - Biasi</title></head><body>x</body></html>', URL_BIASI))->toBeNull()
        ->and($biasi->ler(fichaBiasi(['Liberado para Lance' => 'Arrematado']), URL_BIASI))->toBeNull()
        ->and($biasi->ler(fichaBiasi(['"addressLocality":"São Paulo"' => '"addressLocality":"Osasco"']), URL_BIASI))->toBeNull()
        ->and(fn () => $biasi->ler('<html><body>Manutenção</body></html>', URL_BIASI))->toThrow(RuntimeException::class);
});

it('segue as páginas de cada leilão e guarda só os lotes da capital', function () {
    Http::preventStrayRequests();
    Http::fake([
        'www.biasileiloes.com.br/' => Http::response('<a href="/leilao/1/grande">a</a><a href="/leilao/1/grande">a</a>'),
        'www.biasileiloes.com.br/leilao/1/grande' => Http::response('<a href="/lotes/10/casa-sao-paulo-sp">a</a><a href="/lotes/11/casa-estancia-de-sao-paulo-campo-limpo-paulista-sp">a</a><a href="/leilao/1/grande/pagina/2">2</a><a href="/leilao/9/outro/pagina/2">2</a>'),
        'www.biasileiloes.com.br/leilao/1/grande/pagina/2' => Http::response('<a href="/lotes/12/sala-sao-paulosp">a</a><a href="/lotes/13/apartamento-sao-paulo-rio-grande-rs">a</a><a href="/leilao/1/grande/pagina/2">2</a>'),
    ]);
    expect((new BiasiLeiloes)->listar(new NavegadorLeiloes('biasi')))->toBe(['https://www.biasileiloes.com.br/lotes/10/casa-sao-paulo-sp', 'https://www.biasileiloes.com.br/lotes/12/sala-sao-paulosp']);
    Http::assertSentCount(3);
});
