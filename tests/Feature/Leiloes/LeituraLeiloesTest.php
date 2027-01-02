<?php

use App\Services\Leiloes\ColetaRecusada;
use App\Services\Leiloes\MegaLeiloes;
use App\Services\Leiloes\NavegadorLeiloes;
use App\Services\Leiloes\ZukLeiloes;
use Illuminate\Support\Facades\Http;

const URL_MEGA_LEITURA = 'https://www.megaleiloes.com.br/imoveis/apartamentos/sp/sao-paulo/lote-j123456';
const URL_ZUK_LEITURA = 'https://www.portalzuk.com.br/imovel/sp/sao-paulo/vila-inventada/rua-dos-cometas-15/99999-123456';

function fichaLeituraLeiloes(string $fonte): string
{
    return file_get_contents(base_path('tests/Fixtures/leiloes/'.$fonte.'.html'));
}

it('lê as duas praças só no resumo Mega e descarta textos de terceiros', function () {
    $imovel = (new MegaLeiloes)->ler(fichaLeituraLeiloes('mega'), URL_MEGA_LEITURA.'?utm_source=lista');
    expect($imovel)->toMatchArray([
        'codigo' => 'J123456',
        'url' => URL_MEGA_LEITURA,
        'titulo' => 'Apartamento em Vila Inventada',
        'tipo' => 'apartamento',
        'modalidade' => 'judicial',
        'logradouro' => 'Rua das Nuvens',
        'numero' => '14',
        'complemento' => 'apto 18',
        'bairro' => 'Vila Inventada',
        'cep' => null,
        'contribuinte' => '00000100234',
        'area_privativa' => 72.45,
        'area_total' => 105.63,
        'area_terreno' => null,
        'avaliacao' => 321000.5,
        'ocupacao' => 'ocupado',
        'alertas' => [],
    ])->and($imovel['datas'])->toBe([
        ['ordem' => 1, 'data' => '2031-02-05T14:10:00-03:00', 'valor' => 321000.5],
        ['ordem' => 2, 'data' => '2031-02-12T14:10:00-03:00', 'valor' => 160500.25],
    ])->and($imovel)->not->toHaveKeys(['descricao', 'html', 'autor', 'reu', 'processo']);
});

it('usa a Data da praça única da Mega, mesmo com Início e outro preço no carrossel', function () {
    $bloco = <<<'HTML'
        <div class="instance active">
          <span class="card-first-instance-date">Início: 22/01/2031 às 10:00</span>
          <span class="card-first-instance-date">Data: 30/01/2031 às 11:05</span>
          <span class="card-instance-value">R$ 87.432,10</span>
        </div>
    HTML;
    $html = preg_replace('~<div class="instance first active">.*?</div>\s*<div class="instance active">.*?</div>~s', $bloco, fichaLeituraLeiloes('mega'));
    expect((new MegaLeiloes)->ler($html, URL_MEGA_LEITURA)['datas'])
        ->toBe([['ordem' => 1, 'data' => '2031-01-30T11:05:00-03:00', 'valor' => 87432.1]]);
});

it('lê a Zuk sem usar contagem regressiva, desconto ou anúncios relacionados', function () {
    $imovel = (new ZukLeiloes)->ler(fichaLeituraLeiloes('zuk'), URL_ZUK_LEITURA.'?origem=busca');
    expect($imovel)->toMatchArray([
        'codigo' => '99999-123456',
        'url' => URL_ZUK_LEITURA,
        'titulo' => 'Casa em Vila Inventada',
        'tipo' => 'casa',
        'modalidade' => 'extrajudicial',
        'logradouro' => 'Rua dos Cometas',
        'numero' => '15',
        'complemento' => 'Casa 2',
        'bairro' => 'Vila Inventada',
        'cep' => '00001123',
        'contribuinte' => '00100200345',
        'area_privativa' => 52.79,
        'area_total' => null,
        'area_terreno' => 109.23,
        'ocupacao' => 'desocupado',
        'alertas' => [],
    ])->and($imovel['datas'])->toBe([
        ['ordem' => 1, 'data' => '2031-03-15T10:01:00-03:00', 'valor' => 150003.12],
    ]);
});

it('associa o valor à data de cada leilão da Zuk', function () {
    $segunda = <<<'HTML'
        <li class="card-action-item">
            <span class="card-action-item-text">2º leilão</span>
            <span class="card-action-item-date">20/03/31 às 15h07</span>
            <span class="card-action-item-value">R$ 95.000,99</span>
        </li></ul>
    HTML;
    $html = str_replace('</ul>', $segunda, fichaLeituraLeiloes('zuk'));
    expect((new ZukLeiloes)->ler($html, URL_ZUK_LEITURA)['datas'])->toBe([
        ['ordem' => 1, 'data' => '2031-03-15T10:01:00-03:00', 'valor' => 150003.12],
        ['ordem' => 2, 'data' => '2031-03-20T15:07:00-03:00', 'valor' => 95000.99],
    ]);
});

it('identifica o bem ofertado e os ônus, sem transformar cláusulas genéricas em alertas', function ($titulo, $texto, $tipo, $alertas) {
    $html = preg_replace('~<h1.*?</h1>~', '<h1>'.$titulo.'</h1>', fichaLeituraLeiloes('mega'));
    $html = preg_replace('~<div class="content">.*?</div>~s', '<div class="content">'.$texto.'</div>', $html);
    $imovel = (new MegaLeiloes)->ler($html, URL_MEGA_LEITURA);
    expect($imovel['tipo'])->toBe($tipo)
        ->and($imovel['alertas'])->toBe($alertas);
})->with([
    ['Nua-propriedade de 50% do apartamento', 'Usufruto vitalício.', 'apartamento', ['parte_ideal', 'nua_propriedade', 'usufruto']],
    ['Parte ideal de casa', 'Direitos sobre a casa.', 'casa', ['parte_ideal', 'direitos']],
    ['Vaga de garagem', 'Leilão restrito aos condôminos.', 'vaga', ['so_condominos']],
    ['Terreno', 'Lance de 50% do valor da avaliação.', 'terreno', []],
    ['Sala comercial', 'Fração ideal do terreno. Alienação fiduciária. Direitos do comprador.', 'comercial', []],
    ['Apartamento com vaga', 'Fração ideal de 3,5% do terreno. Sorteio entre condôminos. Evicção de direitos.', 'apartamento', []],
    ['Imóvel', 'LOTE 02: DIREITOS QUE O EXECUTADO POSSUI SOBRE O IMÓVEL.', 'outro', ['direitos']],
]);

it('ignora cadastro em área maior e nunca transcreve texto livre no título', function () {
    $html = str_replace(['0023-4.', 'Apartamento 72'], ['0023-4 (em área maior).', 'Direitos sobre Apartamento 72'], fichaLeituraLeiloes('mega'));
    $imovel = (new MegaLeiloes)->ler($html, URL_MEGA_LEITURA);
    expect($imovel['contribuinte'])->toBeNull()
        ->and($imovel['titulo'])->toBe('Apartamento em Vila Inventada')
        ->and($imovel['alertas'])->toBe(['direitos']);
});

it('exclui encerrados, testes, suspensos e imóveis fora da capital', function ($fonte, $de, $para) {
    $html = str_replace($de, $para, fichaLeituraLeiloes($fonte));
    $imovel = $fonte === 'mega' ? (new MegaLeiloes)->ler($html, URL_MEGA_LEITURA) : (new ZukLeiloes)->ler($html, URL_ZUK_LEITURA);
    expect($imovel)->toBeNull();
})->with([
    ['mega', 'Em breve', 'Encerrado'],
    ['mega', 'Em breve', 'Suspenso'],
    ['mega', 'Apartamento 72', 'TESTE OPERACIONAL'],
    ['mega', 'São Paulo, SP', 'Santos, SP'],
    ['zuk', 'Encerra em', 'Leilão encerrado em'],
    ['zuk', 'São Paulo / SP', 'Santos / SP'],
]);

it('sinaliza página alterada em vez de completar o registro com outros cartões', function () {
    expect(fn () => (new MegaLeiloes)->ler('<html>formato novo</html>', URL_MEGA_LEITURA))->toThrow(RuntimeException::class);
    $html = str_replace('card-action-item-date', 'formato-novo', fichaLeituraLeiloes('zuk'));
    expect(fn () => (new ZukLeiloes)->ler($html, URL_ZUK_LEITURA))->toThrow(RuntimeException::class);
    $html = str_replace('12/02/2031', '31/02/2031', fichaLeituraLeiloes('mega'));
    expect(fn () => (new MegaLeiloes)->ler($html, URL_MEGA_LEITURA))->toThrow(RuntimeException::class);
});

it('deduplica o rastreamento e para na página repetida', function () {
    $segunda = str_replace('j123456', 'j123457', URL_MEGA_LEITURA);
    Http::fakeSequence()
        ->push('<a class="card-title" href="'.URL_MEGA_LEITURA.'?utm_source=a">Apartamento</a>')
        ->push('<a class="card-title" href="'.$segunda.'?utm_source=b">Apartamento</a>')
        ->push('<a class="card-title" href="'.$segunda.'?utm_source=c">Apartamento</a>');

    expect((new MegaLeiloes)->listar(new NavegadorLeiloes('mega')))->toBe([URL_MEGA_LEITURA, $segunda]);
    Http::assertSentCount(3);
});

it('abre os bairros da Zuk só na zona que encheu a página', function () {
    config(['leiloes.fontes.zuk.pausa' => 1]);
    $bairro = '/leilao-de-imoveis/b/todos-imoveis/sp/capital/sao-paulo/zona-sul/vila-inventada';
    Http::fake(function ($request) use ($bairro) {
        $ids = match (true) {
            str_ends_with($request->url(), $bairro) => [200],
            str_ends_with($request->url(), '/zona-sul') => range(101, 130),
            default => [101],
        };
        $cartoes = implode('', array_map(fn ($id) => '<div class="card-property"><a href="'.str_replace('123456', '123'.$id, URL_ZUK_LEITURA).'?utm_source=a">Casa</a></div>', $ids));

        return Http::response($cartoes.'<div class="card-property"><a href="/imovel/sp/santos/vila/rua/11111-222222">Outro município</a></div>
            <a href="/ajax-lote">Mais</a><a href="'.$bairro.'">Bairro</a>');
    });
    expect((new ZukLeiloes)->listar(new NavegadorLeiloes('zuk')))
        ->toHaveCount(31)->toContain(str_replace('123456', '123200', URL_ZUK_LEITURA));
    // Capital, cinco zonas e um bairro: as quatro zonas com folga não pedem bairro nenhum.
    Http::assertSentCount(7);
});

it('recusa host, protocolo e caminhos de robôs antes do pedido', function ($fonte, $url) {
    Http::fake();
    expect(fn () => (new NavegadorLeiloes($fonte))->pagina($url))->toThrow(RuntimeException::class);
    Http::assertNothingSent();
})->with([
    ['mega', 'https://www.megaleiloes.com.br.exemplo.invalid/login'],
    ['mega', 'http://www.megaleiloes.com.br/imoveis'],
    ['mega', 'https://www.megaleiloes.com.br/login?voltar=1'],
    ['mega', URL_MEGA_LEITURA.'?pagina-habilitados=2'],
    ['mega', URL_MEGA_LEITURA.'?x=1&pagina%2Dlances=1'],
    ['zuk', 'https://www.portalzuk.com.br/ajax-lote-mais'],
    ['zuk', 'https://www.portalzuk.com.br/ajax-modal123'],
    ['zuk', 'https://www.portalzuk.com.br/edital/100'],
    ['zuk', 'https://www.portalzuk.com.br/auditorio-virtual'],
    ['zuk', 'https://www.portalzuk.com.br/minha-conta'],
]);

it('valida o destino antes de seguir o redirecionamento', function ($destino) {
    Http::fake(['*' => Http::response('', 302, ['Location' => $destino])]);
    expect(fn () => (new NavegadorLeiloes('mega'))->pagina(URL_MEGA_LEITURA))->toThrow(RuntimeException::class);
    Http::assertSentCount(1);
})->with(['//externo.invalid/imovel', '/login']);

it('interrompe a fonte após a recusa, sem tentar outra página', function (int $status) {
    Http::fake(['*' => Http::response('', $status)]);
    $nav = new NavegadorLeiloes('mega');
    expect(fn () => (new MegaLeiloes)->listar($nav))->toThrow(ColetaRecusada::class);
    expect(fn () => $nav->pagina(URL_MEGA_LEITURA))->toThrow(ColetaRecusada::class);
    Http::assertSentCount(1);
})->with([403, 429]);

it('rejeita a resposta HTTP inesperada e a listagem vazia', function () {
    Http::fakeSequence()->push('', 500)->push('<main>Sem imóveis</main>');
    expect(fn () => (new NavegadorLeiloes('mega'))->pagina(URL_MEGA_LEITURA))->toThrow(RuntimeException::class);
    expect(fn () => (new MegaLeiloes)->listar(new NavegadorLeiloes('mega')))->toThrow(RuntimeException::class);
});

it('usa a metragem do título quando a ficha só descreve o terreno', function () {
    $html = preg_replace('~<h1.*?</h1>~', '<h1>Casa 120 m² - Vila Inventada</h1>', fichaLeituraLeiloes('mega'));
    $html = preg_replace('~<div class="content">.*?</div>~s', '<div class="content">Uma casa e seu terreno, com área do terreno de 250,00 m².</div>', $html);
    $imovel = (new MegaLeiloes)->ler($html, URL_MEGA_LEITURA);
    expect($imovel['area_privativa'])->toBe(120.0)->and($imovel['area_terreno'])->toBe(250.0)->and($imovel['alertas'])->toBe([]);
});

it('lê a modalidade da Zuk por quem vende, sem se guiar por processo citado no texto', function ($vendedor, $modalidade) {
    $html = preg_replace('~<(\w+)[^>]*class="property-main-content"[^>]*>~', '$0<figure class="box-action-bank"><a href="#"><img src="x.png" alt="'.$vendedor.'"></a></figure>', preg_replace('~extrajudicial|alienação fiduciária~iu', '', fichaLeituraLeiloes('zuk')), 1, $trocas);
    expect($trocas)->toBe(1)
        ->and((new ZukLeiloes)->ler($html, URL_ZUK_LEITURA)['modalidade'])->toBe($modalidade);
})->with([
    ['Tribunal de Justiça do Estado', 'judicial'],
    ['Banco Inventado S/A', 'extrajudicial'],
    ['Inventada Home Equity FIDC', 'extrajudicial'],
    ['Outros Comitentes', null],
]);

it('avisa quando a Zuk vende contrato, metade ou nua-propriedade', function (string $descricao, string $observacoes, array $alertas) {
    $html = preg_replace('~(<div class="property-info-text">).*?(</div>)~s', '${1}'.$descricao.'${2}<div class="property-info-text div-text-observacoes">'.$observacoes.'</div>', fichaLeituraLeiloes('zuk'), 1, $trocas);
    expect($trocas)->toBe(1)->and((new ZukLeiloes)->ler($html, URL_ZUK_LEITURA)['alertas'])->toBe($alertas);
})->with([
    ['DIREITOS DO FIDUCIANTE - Apartamento 71', '', ['direitos']],
    ['Direitos do Promissário Comprador - Casa', '', ['direitos']],
    ['Direitos do Compromissário Comprador', '', ['direitos']],
    ['Apartamento 12', 'Alienação de apenas METADE IDEAL DO IMÓVEL (50%). Nua Propriedade: sem uso enquanto durar o Usufruto Vitalício.', ['parte_ideal', 'nua_propriedade', 'usufruto']],
    ['Apartamento 12, com fração ideal de 3,0674% no terreno', 'Av. 5: usufruto cancelado. Ciente da penhora sobre os direitos decorrentes da alienação fiduciária.', []],
]);

it('lê sala e posto como comercial e a área construída da casa', function () {
    foreach (['Salas Comerciais', 'Escritórios', 'Posto de Combustível', 'Lojas'] as $titulo) {
        expect(App\Services\Leiloes\TextoLeilao::tipo($titulo))->toBe('comercial');
    }
    $fatos = App\Services\Leiloes\TextoLeilao::fatos('Casa à venda', 'Casa. Área terreno 133,00m² . Área construída 99,20m² .', 'Vila');
    expect($fatos['area_privativa'])->toBe(99.2)->and($fatos['area_terreno'])->toBe(133.0);
});

it('guarda só o endereço das fotos do próprio anúncio, sem repetir', function () {
    [$a, $b] = [str_repeat('a', 32), str_repeat('b', 32)];
    $mega = 'https://cdn1.megaleiloes.com.br/batches/';
    $html = str_replace('</body>', "<img src=\"{$mega}123456/{$a}_670x380.jpg\"><img src=\"{$mega}123456/{$a}_670x380.jpg\"><img src=\"{$mega}999999/{$b}_670x380.jpg\"><img src=\"https://outro.test/{$b}_670x380.jpg\"></body>", fichaLeituraLeiloes('mega'));
    expect((new MegaLeiloes)->ler($html, URL_MEGA_LEITURA)['fotos'])->toBe(["{$mega}123456/{$a}_670x380.jpg"]);

    $zuk = 'https://imagens.portalzuk.com.br/';
    $html = str_replace('</body>', "<img src=\"{$zuk}detalhe/2026/12/{$a}.jpg\"><img src=\"{$zuk}mini/2026/12/{$b}.jpg\"><img src=\"{$zuk}comitentes/{$b}.png\"></body>", fichaLeituraLeiloes('zuk'));
    expect((new ZukLeiloes)->ler($html, URL_ZUK_LEITURA)['fotos'])->toBe(["{$zuk}detalhe/2026/12/{$a}.jpg"])
        ->and((new ZukLeiloes)->ler(fichaLeituraLeiloes('zuk'), URL_ZUK_LEITURA)['fotos'])->toBe([]);
});
