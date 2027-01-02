<?php

use App\Services\Leiloes\LeiloesJudiciais;
use App\Services\Leiloes\NavegadorLeiloes;
use Illuminate\Support\Facades\Http;

const URL_JUDICIAIS = 'https://www.leiloesjudiciais.com.br/lote/900/71';

/** Monta a página no formato do site: uma lista única, em que cada valor aponta para a posição de outro. */
function paginaJudiciais(array $dados): string
{
    $lista = [];
    $guardar = function ($valor) use (&$guardar, &$lista) {
        $posicao = count($lista);
        $lista[] = null;
        $lista[$posicao] = is_array($valor) ? array_map($guardar, $valor) : $valor;

        return $posicao;
    };
    $guardar(['data' => $dados]);

    return '<html><body><script type="application/json" id="__NUXT_DATA__">'.json_encode($lista, JSON_UNESCAPED_UNICODE).'</script></body></html>';
}

function loteJudiciais(array $troca = []): array
{
    return $troca + ['lote_id' => 71, 'leilao_id' => 900, 'nm_titulo_lote' => 'Conjunto nº 34 c/ 87,03m² - São Paulo/SP', 'nm_cidade' => 'São Paulo', 'nm_estado' => 'SP',
        'nm_categoria' => 'Imóveis', 'nm_subcategoria' => 'Apartamentos', 'nm_statuslote' => 'Aberto para Lance', 'vl_lanceinicial' => '247950.00', 'vl_lanceinicialsegundoleilao' => null, 'vl_lanceminimo' => '413250.00',
        'nm_descricao' => '<p>INSCRIÇÃO FISCAL nº 001.002.0034-5. O CONJUNTO nº 34, à Rua INVENTADA nº 412, com a área total de 107,80 m2, sendo 87,03 m2 de área útil de 20,76 m2 de área comum.</p><p>Local dos bens: Rua Inventada, nº 412, conjunto nº 34, Vila Fictícia, São Paulo/SP</p><p>EXEQUENTE: PESSOA INVENTADA</p>',
        'fotos' => [['nm_path' => 'I_1_2_A.webp'], ['nm_path' => '../x.webp']]];
}

function fichaJudiciais(array $lote = [], array $leilao = []): string
{
    return paginaJudiciais(['dadosLeilao-900' => $leilao + ['id' => 900, 'nm_statusmontagem' => 'Aberto para Lances', 'nm_statusleilao' => 'Judicial Online', 'tp_judicial_extrajudicial' => 2,
        'datas' => [['dt' => '2031-02-18 10:00:00-03'], ['dt' => '2031-03-18 10:00:00-03'], ['dt' => '2031-04-18 10:00:00-03']]],
        'dadosLotes-900-71' => ['lote' => loteJudiciais($lote)]]);
}

it('lê o lote da Leilões Judiciais sem levar o nome das partes', function () {
    $lote = (new LeiloesJudiciais)->ler(fichaJudiciais(), URL_JUDICIAIS);
    expect($lote)->toMatchArray([
        'codigo' => '71', 'url' => URL_JUDICIAIS, 'tipo' => 'comercial', 'modalidade' => 'judicial', 'avaliacao' => 413250.0,
        'logradouro' => 'Rua Inventada', 'numero' => '412', 'complemento' => 'conjunto 34', 'bairro' => 'Vila Fictícia', 'contribuinte' => '00100200345', 'area_privativa' => 87.03, 'alertas' => [],
        'datas' => [['ordem' => 1, 'data' => '2031-02-18T10:00:00-03:00', 'valor' => 247950.0]],
        'fotos' => ['https://s3-sa-east-1.amazonaws.com/906de634c48fb7d34136160b4c353ae4/public/fotos/imoveis/640x480/I_1_2_A.webp'],
    ])->and(json_encode($lote, JSON_UNESCAPED_UNICODE))->not->toContain('INVENTADA')
        ->and((new LeiloesJudiciais)->ler(fichaJudiciais(['vl_lanceinicialsegundoleilao' => '200000.00']), URL_JUDICIAIS)['datas'])->toHaveCount(2);
});

it('entende os endereços da matrícula na Leilões Judiciais', function (string $descricao, string $titulo, array $esperado) {
    expect((new LeiloesJudiciais)->ler(fichaJudiciais(['nm_descricao' => $descricao, 'nm_titulo_lote' => $titulo]), URL_JUDICIAIS))->toMatchArray($esperado);
})->with([
    'sem rótulo' => ['Sobrado situado na Avenida Azul, n.º 1.664, Parque Azul, Bairro do Jardim Azul, São Paulo/SP.', 'Casa 250m² - São Paulo/SP', ['logradouro' => 'Avenida Azul', 'numero' => '1664', 'bairro' => 'Jardim Azul']],
    'subdistrito' => ['Loja sita à Avenida Dr. Azul 134 no 7º Subdistrito Consolação, com a área útil de 310,90m2', 'Loja nº 134 c/ 310,90m² - Edifício Azul - São Paulo/SP', ['logradouro' => 'Avenida Dr. Azul', 'numero' => '134', 'complemento' => 'loja 134', 'bairro' => 'Consolação']],
    'sem número' => ['TERRENO à Rua Azul, constituído pelo lote 10 da quadra Q, no 13º Subdistrito, Butantã, medindo 10,00m', 'Terreno c/ 500m² - Vila Azul - São Paulo/SP', ['logradouro' => 'Rua Azul', 'numero' => 's/n', 'bairro' => 'Vila Azul']],
]);

it('avisa parte e direitos pelo título e não usa a área de uma unidade em lote com várias', function () {
    $ler = fn (string $titulo) => (new LeiloesJudiciais)->ler(fichaJudiciais(['nm_titulo_lote' => $titulo]), URL_JUDICIAIS);
    expect($ler('50% Conjunto nº 34 - São Paulo/SP')['alertas'])->toBe(['parte_ideal'])->and($ler('Direitos - Conjunto 34 - São Paulo/SP')['alertas'])->toBe(['direitos'])
        ->and($ler('Conjuntos 31 a 36 - São Paulo/SP'))->toMatchArray(['area_privativa' => null, 'area_total' => null, 'contribuinte' => null, 'complemento' => null]);
});

it('não toma o nome do prédio pelo tipo da vaga', function () {
    $vaga = ['nm_subcategoria' => 'Vagas de garagem', 'nm_titulo_lote' => 'Vaga de garagem nº 33 Ed. Casa Azul - SP'];
    expect((new LeiloesJudiciais)->ler(fichaJudiciais($vaga), URL_JUDICIAIS))->toMatchArray(['tipo' => 'vaga', 'complemento' => null]);
});

it('deixa fora da Leilões Judiciais o que não é imóvel da capital em leilão', function (array $lote, array $leilao) {
    expect((new LeiloesJudiciais)->ler(fichaJudiciais($lote, $leilao), URL_JUDICIAIS))->toBeNull();
})->with([[['nm_cidade' => 'Osasco'], []], [['nm_categoria' => 'Veículos'], []], [[], ['nm_statusleilao' => 'Venda Direta']], [['nm_statuslote' => 'Arrematado'], []]]);

it('lista a capital sem pedir a página fechada da Leilões Judiciais', function () {
    Http::preventStrayRequests();
    $b = 'https://www.leiloesjudiciais.com.br';
    Http::fake(["{$b}/imoveis/apartamentos/sp" => Http::response(paginaJudiciais(['busca' => ['items' => [loteJudiciais(), loteJudiciais(['lote_id' => 72, 'nm_cidade' => 'Osasco'])]]])),
        "{$b}/imoveis/*" => Http::response(paginaJudiciais(['busca' => ['items' => []]])),
        "{$b}/leilao/900" => Http::response(paginaJudiciais(['dadosLotes-900' => [loteJudiciais(['lote_id' => 73])]]))]);
    $nav = new NavegadorLeiloes('judiciais');
    expect((new LeiloesJudiciais)->listar($nav))->toBe([URL_JUDICIAIS, "{$b}/lote/900/73"])
        ->and(fn () => $nav->pagina("{$b}/imoveis/casas/sp?pagina=2"))->toThrow(RuntimeException::class);
});
