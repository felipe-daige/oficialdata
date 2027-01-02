<?php

use App\Services\Leiloes\FrazaoLeiloes;
use App\Services\Leiloes\NavegadorLeiloes;
use App\Services\Leiloes\TextoLeilao;
use Illuminate\Support\Facades\Http;

const URL_FRAZAO = 'https://www.frazaoleiloes.com.br/lote/45915-apartamento---jardim-inventado---sao-paulosp';

function fichaFrazao(array $troca = []): string
{
    return strtr(file_get_contents(base_path('tests/Fixtures/leiloes/frazao.html')), $troca);
}

it('lê as praças da Frazão pelo texto e o bairro pelo título', function () {
    expect((new FrazaoLeiloes)->ler(fichaFrazao(), URL_FRAZAO.'?x=1'))->toMatchArray([
        'codigo' => '45915', 'url' => URL_FRAZAO, 'tipo' => 'apartamento', 'modalidade' => 'extrajudicial', 'logradouro' => 'Rua das Nuvens', 'numero' => '475',
        'complemento' => 'apto 13', 'bairro' => 'Jardim Inventado', 'cep' => '00001123', 'contribuinte' => '00100200345', 'area_privativa' => 62.12, 'area_total' => 111.52,
        'ocupacao' => 'desocupado', 'alertas' => [], 'fotos' => ['https://cdn.frazaoleiloes.com.br/images/lot/22/52/500/225283.jpg'],
        'datas' => [['ordem' => 1, 'data' => '2031-01-11T14:30:00-03:00', 'valor' => 291495.0], ['ordem' => 2, 'data' => '2031-01-13T14:30:00-03:00', 'valor' => 145747.5]],
    ]);
});

it('acha o bairro nas formas de título da Frazão', function (string $titulo, string $bairro) {
    expect((new FrazaoLeiloes)->ler(fichaFrazao(['Apartamento - Jardim Inventado - São Paulo/SP' => $titulo]), URL_FRAZAO)['bairro'])->toBe($bairro);
})->with([['Prédio de 03 pavimentos na Vila Azul, São Paulo SP', 'Vila Azul'], ['Apartamento no Bairro Alto da Serra, São Paulo/SP', 'Alto da Serra'],
    ['Apartamento duplex DESOCUPADO e 02 vagas no Brejo Paulista, São Paulo SP', 'Brejo Paulista'], ['Casa DESOCUPADA em Vila Verde (Itapeva), São Paulo SP', 'Vila Verde'], ['Apartamento - Liberdade - São Paulo', 'Liberdade']]);

it('não chama prédio residencial de comercial', function () {
    expect(TextoLeilao::tipo('Prédio Residencial no Jardim Azul'))->toBe('outro')->and(TextoLeilao::tipo('Prédio de 03 pavimentos na Vila Azul'))->toBe('comercial');
});

it('não adivinha de qual praça é o lance inicial', function () {
    $sem = ['1º leilão: 11 de janeiro de 2031, às 14h30min - Lance Mínimo - R$ 291.495,00' => '', '2º leilão: 13 de janeiro de 2031, às 14h30min - Lance Mínimo - R$ 145.747,50' => ''];
    expect((new FrazaoLeiloes)->ler(fichaFrazao($sem), URL_FRAZAO))->toBeNull();
    $unica = $sem + ['<h4 class="label-grey">1º Leilão: 11/01/2031 às 14h30</h4><h4 class="label-grey">2º Leilão: 13/01/2031 às 14h30</h4>' => '<h4 class="label-grey">Leilão: 11/01/2031 às 13h00</h4>'];
    expect((new FrazaoLeiloes)->ler(fichaFrazao($unica), URL_FRAZAO)['datas'])->toBe([['ordem' => 1, 'data' => '2031-01-11T13:00:00-03:00', 'valor' => 291495.0]]);
});

it('usa o mapa do site da Frazão e só os lotes da capital', function () {
    Http::preventStrayRequests();
    $b = 'https://www.frazaoleiloes.com.br';
    Http::fake(["{$b}/sitemap-lotes.xml" => Http::response("<urlset><url><loc>{$b}/lote/1-casa-sao-paulo-sp</loc></url><url><loc>{$b}/lote/2-apartamento---liberdade---sao-paulo</loc></url><url><loc>{$b}/lote/3-casa-campo-limpo-paulista-sp</loc></url><url><loc>{$b}/leilao/4-sao-paulo-sp</loc></url></urlset>")]);
    $nav = new NavegadorLeiloes('frazao');
    expect((new FrazaoLeiloes)->listar($nav))->toBe(["{$b}/lote/1-casa-sao-paulo-sp", "{$b}/lote/2-apartamento---liberdade---sao-paulo"])
        ->and(fn () => $nav->pagina("{$b}/Auction/Index/3812"))->toThrow(RuntimeException::class);
});

it('avisa limite de renda só quando o texto enquadra o próprio imóvel', function (string $texto, array $alertas) {
    expect(TextoLeilao::fatos('Apartamento', $texto, 'Vila Azul')['alertas'])->toBe($alertas);
})->with([
    ['IMÓVEL ENQUADRADO COMO HABITAÇÃO DE INTERESSE SOCIAL – HIS-2, conforme Av.02, destinado a famílias com renda familiar mensal declarada.', ['limite_renda']],
    ['Unidade HIS 1 no 4º andar.', ['limite_renda']], ['Imóvel classificado como Habitação de Mercado Popular.', ['limite_renda']],
    ['Consulte eventuais ações, bem como de programa habitacional destinado à promoção do acesso à moradias HIS e HPM, conforme legislação aplicável.', []],
    ['Sujeito a comprovação de renda para financiamento.', []],
]);
