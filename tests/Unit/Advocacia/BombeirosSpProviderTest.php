<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PmSpLicencaBombeirosFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\BombeirosSpProvider;
use Illuminate\Support\Facades\Http;

/**
 * Caminho próprio da `pm_sp_licenca_bombeiros`: a consulta pública de AVCB/CLCB por endereço do
 * Via Fácil Bombeiros (PM-SP). Páginas REAIS colhidas em 2026-10-01: o formulário, a resposta ao
 * captcha certo e ao errado, a lista de logradouros de "RUA ALFREDO PUJOL" e os dois detalhes
 * (número 930 com AVCB, 931 sem registro).
 */
function paginaBombeiros(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/BombeirosSp/{$arquivo}"));
}

function ocrBombeiros(?string ...$respostas): TwoCaptcha
{
    $ocr = Mockery::mock(TwoCaptcha::class);
    $ocr->shouldReceive('resolverImagem')->andReturn(...$respostas);

    return $ocr;
}

/**
 * @param  list<string>|string  $posts  resposta de cada POST do formulário, em ordem
 * @param  list<string>|string  $detalhes  resposta de cada GET de detalhe, em ordem
 */
function fakeBombeiros(array|string $posts = 'post-ok.html', array|string $detalhes = 'detalhe-avcb-830671.html', string $logradouros = 'logradouros-alfredo-pujol.html'): void
{
    $sequenciaPosts = Http::sequence();
    foreach ((array) $posts as $arquivo) {
        $sequenciaPosts->push(paginaBombeiros($arquivo), 200);
    }
    $sequenciaDetalhes = Http::sequence();
    foreach ((array) $detalhes as $arquivo) {
        $sequenciaDetalhes->push(paginaBombeiros($arquivo), 200);
    }

    Http::fake(function ($request) use ($sequenciaPosts, $sequenciaDetalhes, $logradouros) {
        if (str_contains($request->url(), 'PesquisarLogradouroHandler.ashx')) {
            return Http::response(paginaBombeiros($logradouros), 200);
        }
        if ($request->method() === 'POST') {
            return $sequenciaPosts($request);
        }
        if (str_contains($request->url(), 'codigoLogradouro=')) {
            return $sequenciaDetalhes($request);
        }

        return Http::response(paginaBombeiros('formulario.html'), 200);
    });
}

function paramsPujol(string $numero = '930'): array
{
    return ['endereco' => 'RUA ALFREDO PUJOL', 'municipio' => 'SAO PAULO', 'numero' => $numero];
}

beforeEach(function () {
    config()->set('consultas.providers.bombeiros_sp.base_url', 'https://bombeiros.test/sgsci/');
    config()->set('consultas.providers.bombeiros_sp.custo_captcha', 0.01);
    config()->set('advocacia.fontes_publicas_liberadas', ['pm_sp_licenca_bombeiros']);
});

it('provider: endereço com AVCB vira sucesso com o detalhe da licença e o custo do OCR', function () {
    fakeBombeiros();

    $resp = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('pm/sp/licenca-bombeiros', paramsPujol());

    expect($resp->status)->toBe('sucesso')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->price)->toBe(0.01)
        ->and($resp->origemRespondeu)->toBeTrue()
        ->and($resp->raw['data'][0])->toMatchArray([
            'tipo_licenca' => 'AVCB',
            'numero_licensa' => 'Nº 830671',
            'situacao' => 'AVCB Vigente',
            'endereco' => 'RUA ALFREDO PUJOL, 930',
            'complemento' => 'N/D',
            'municipio' => 'SAO PAULO',
            'bairro' => 'SANTANA',
            'ocupacao' => 'Residencial (A - 1)',
        ])
        ->and($resp->paginas)->not->toBeEmpty();
});

it('provider: o formulário vai com captcha, código do município e logradouro; o detalhe pelo código do logradouro', function () {
    fakeBombeiros();

    (new BombeirosSpProvider(ocrBombeiros('7fd6')))->consultar('x', paramsPujol());

    Http::assertSent(fn ($r) => str_contains($r->url(), 'PesquisarLogradouroHandler.ashx')
        && str_contains(urldecode($r->url()), 'Logradouro=ALFREDO PUJOL&')
        && str_contains(urldecode($r->url()), 'Municipio=SAO PAULO'));
    Http::assertSent(function ($r) {
        if ($r->method() !== 'POST') {
            return false;
        }
        $corpo = $r->data();

        return $corpo['Captcha$txtCaptcha'] === '7FD6'
            && $corpo['Captcha$hdnCpt'] === 'A3125AF667DFEA8C7E44817272D8F141'
            && $corpo['MunicipioPesquisa'] === '3550308'
            && $corpo['txtLogradouroPesquisa'] === 'ALFREDO PUJOL'
            && $corpo['txtNumero'] === '930'
            && $corpo['btnPesquisar'] === 'Pesquisar';
    });
    Http::assertSent(fn ($r) => str_contains($r->url(), 'codigoLogradouro=10192641')
        && str_contains($r->url(), 'codigoMunicipio=3550308')
        && str_contains($r->url(), 'numero=930'));
});

it('provider: o OCR é pedido com tamanho fixo de 4', function () {
    fakeBombeiros();
    $ocr = Mockery::mock(TwoCaptcha::class);
    $ocr->shouldReceive('resolverImagem')->withArgs(fn ($img, $opcoes) => $img !== '' && $opcoes['min'] === 4 && $opcoes['max'] === 4)->andReturn('7FD6');

    expect((new BombeirosSpProvider($ocr))->consultar('x', paramsPujol())->status)->toBe('sucesso');
});

it('provider: "Nenhum registro encontrado" é nada consta (612)', function () {
    fakeBombeiros(detalhes: 'detalhe-nenhum.html');

    $resp = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', paramsPujol('931'));

    expect($resp->status)->toBe('nao_encontrado')
        ->and($resp->raw['code'])->toBe(612)
        ->and($resp->billable)->toBeFalse()
        // 🔴 "vigente", nunca "emitida": as 75 licenças das duas vias medidas em 07/12/2026 eram
        // todas vigentes, então "nenhum registro" não prova que o imóvel nunca teve licença.
        ->and($resp->mensagem)->toContain('vigente')
        ->and($resp->mensagem)->not->toContain('emitida');
});

it('provider: logradouro sem correspondência exata na base dos Bombeiros é erro do alvo, não nada consta', function () {
    fakeBombeiros();

    $resp = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', [
        'endereco' => 'RUA QUE NAO EXISTE', 'municipio' => 'SAO PAULO', 'numero' => '10',
    ]);

    // 07/12/2026: era `erro_participante`, que NÃO estorna, enquanto a frase prometia "o valor volta
    // ao seu saldo". Com o endereço DIGITADO (`avcb_imovel`) o nome errado é o caso comum: `fatal`
    // com a origem tendo respondido devolve o valor, não vota no breaker e não retenta (repetir dá
    // o mesmo "não localizado").
    expect($resp->status)->toBe('fatal')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->origemRespondeu)->toBeTrue()
        ->and($resp->semRetentativa)->toBeTrue()
        ->and($resp->mensagem)->toContain('O valor volta ao seu saldo');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'codigoLogradouro='));
});

it('provider: a comparação do logradouro ignora acento, caixa e o tipo abreviado', function () {
    fakeBombeiros();

    $resp = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', [
        'endereco' => 'R. Alfredo Pujol', 'municipio' => 'São Paulo', 'numero' => '930',
    ]);

    expect($resp->status)->toBe('sucesso');
});

it('provider: captcha errado pede outro desafio e soma o custo de cada OCR', function () {
    fakeBombeiros(posts: ['post-captcha-errado.html', 'post-ok.html']);

    $resp = (new BombeirosSpProvider(ocrBombeiros('AAAA', '7FD6')))->consultar('x', paramsPujol());

    expect($resp->status)->toBe('sucesso')->and($resp->price)->toBe(0.02);
});

it('provider: captcha não resolvido nas tentativas é retry, sem cobrar o cliente', function () {
    config()->set('consultas.providers.bombeiros_sp.tentativas_captcha', 3);
    fakeBombeiros(posts: ['post-captcha-errado.html', 'post-captcha-errado.html']);

    $resp = (new BombeirosSpProvider(ocrBombeiros('AAAA', null, 'BBBB')))->consultar('x', paramsPujol());

    expect($resp->status)->toBe('retry')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->price)->toBe(0.03);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'codigoLogradouro='));
});

it('provider: detalhe que não se reconhece é retry, nunca nada consta', function () {
    Http::fake(function ($request) {
        if (str_contains($request->url(), 'PesquisarLogradouroHandler.ashx')) {
            return Http::response(paginaBombeiros('logradouros-alfredo-pujol.html'), 200);
        }
        if ($request->method() === 'POST') {
            return Http::response(paginaBombeiros('post-ok.html'), 200);
        }
        if (str_contains($request->url(), 'codigoLogradouro=')) {
            return Http::response('<html>Runtime Error</html>', 500);
        }

        return Http::response(paginaBombeiros('formulario.html'), 200);
    });

    expect((new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', paramsPujol())->status)->toBe('retry');
});

it('provider: origem fora do ar é retry', function () {
    Http::fake(['*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);

    expect((new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', paramsPujol())->status)->toBe('retry');
});

it('provider: endereço incompleto é fatal sem cobrança e não sai para a rede', function () {
    Http::fake();

    $resp = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', ['endereco' => 'RUA X', 'municipio' => '', 'numero' => '1']);

    expect($resp->status)->toBe('fatal')->and($resp->billable)->toBeFalse();
    Http::assertNothingSent();
});

it('contrato: a saída do provider passa pelo normalizar() da fonte sem ramo novo', function () {
    fakeBombeiros();
    $fonte = new PmSpLicencaBombeirosFonte;

    $resp = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar($fonte->slug(), $fonte->params([
        'logradouro' => 'RUA ALFREDO PUJOL', 'municipio' => 'SAO PAULO', 'numero_endereco' => '930',
    ]));
    $bloco = $fonte->normalizar($resp->raw, $resp->status)['pm_sp_licenca_bombeiros'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['identificadores'])->toBe(['numero_licenca' => '830671', 'tipo_licenca' => 'AVCB'])
        ->and($bloco['dados']['situacao'])->toBe('AVCB Vigente')
        ->and($bloco['mensagem'])->toBe('Licença do Corpo de Bombeiros neste endereço: AVCB Vigente.');
});

it('troca por env: provider e gate seguem a chave, sem token da revenda', function () {
    config()->set('consultas.infosimples_ativo', false);

    config()->set('consultas.pm_sp_licenca_bombeiros_provider', 'infosimples');
    expect((new PmSpLicencaBombeirosFonte)->provider())->toBe('infosimples')
        ->and((new PmSpLicencaBombeirosFonte)->pronta())->toBeFalse();

    config()->set('consultas.pm_sp_licenca_bombeiros_provider', 'bombeiros_sp');
    expect((new PmSpLicencaBombeirosFonte)->provider())->toBe('bombeiros_sp')
        ->and((new PmSpLicencaBombeirosFonte)->pronta())->toBeTrue()
        ->and(app(ProviderResolver::class)->resolver('bombeiros_sp')->nome())->toBe('bombeiros_sp');

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new PmSpLicencaBombeirosFonte)->pronta())->toBeFalse();
});

it('registry: a chave da fonte não muda com o caminho', function () {
    config()->set('consultas.pm_sp_licenca_bombeiros_provider', 'bombeiros_sp');

    expect(app(FonteRegistry::class)->get('pm_sp_licenca_bombeiros'))->toBeInstanceOf(PmSpLicencaBombeirosFonte::class);
});

// ── Logradouro: tipo da via e sugestões (07/12/2026) ─────────────────────────
// Medido em produção: em Itapecerica da Serra a base tem "RUA AVENIDA QUINZE DE NOVEMBRO" e "RUA
// QUINZE DE NOVEMBRO". "Avenida Quinze de Novembro, 100" trazia a CLCB da RUA (outro imóvel), porque
// o tipo era descartado dos dois lados. E nome com grafia diferente da base ("Estéfno" x "ESTÉFANO")
// voltava "não localizado" sem dizer o que existe.

function paramsItapecerica(string $endereco): array
{
    return ['endereco' => $endereco, 'municipio' => 'Itapecerica da Serra', 'numero' => '100'];
}

it('provider: tipo digitado diferente não pega a via de outro tipo', function () {
    fakeBombeiros(logradouros: 'logradouros-quinze-novembro-itapecerica.html');

    $resp = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', paramsItapecerica('Avenida Quinze de Novembro'));

    expect($resp->status)->toBe('sucesso');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'codigoLogradouro=10088943'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'codigoLogradouro=10089475'));
});

it('provider: tipo digitado igual pega só a via daquele tipo', function () {
    fakeBombeiros(logradouros: 'logradouros-quinze-novembro-itapecerica.html');

    (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', paramsItapecerica('Rua Quinze de Novembro'));

    Http::assertSent(fn ($r) => str_contains($r->url(), 'codigoLogradouro=10089475'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'codigoLogradouro=10088943'));
});

it('provider: tipo abreviado equivale ao tipo por extenso', function () {
    fakeBombeiros(logradouros: 'logradouros-quinze-novembro-itapecerica.html');

    (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', paramsItapecerica('Av. Quinze de Novembro'));

    Http::assertSent(fn ($r) => str_contains($r->url(), 'codigoLogradouro=10088943'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'codigoLogradouro=10089475'));
});

it('provider: nome sem tipo em vias de tipos diferentes não adivinha', function () {
    fakeBombeiros(logradouros: 'logradouros-ambiguo-sintetico.html');
    $ocr = Mockery::mock(TwoCaptcha::class);
    $ocr->shouldNotReceive('resolverImagem');

    $resp = (new BombeirosSpProvider($ocr))->consultar('x', ['endereco' => 'DAS FLORES', 'municipio' => 'SAO PAULO', 'numero' => '10']);

    expect($resp->status)->toBe('fatal')
        ->and($resp->origemRespondeu)->toBeTrue()
        ->and($resp->semRetentativa)->toBeTrue()
        ->and($resp->price)->toBe(0.0)
        ->and($resp->mensagem)->toContain('RUA DAS FLORES')
        ->and($resp->mensagem)->toContain('AVENIDA DAS FLORES')
        ->and($resp->raw['_sugestoes'])->toBe(['RUA DAS FLORES', 'AVENIDA DAS FLORES']);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'codigoLogradouro='));
});

it('provider: rua não localizada sugere os nomes parecidos da base', function (string $endereco, string $lista, string $esperado) {
    fakeBombeiros(logradouros: $lista);
    $ocr = Mockery::mock(TwoCaptcha::class);
    $ocr->shouldNotReceive('resolverImagem');

    $resp = (new BombeirosSpProvider($ocr))->consultar('x', ['endereco' => $endereco, 'municipio' => 'Guarujá', 'numero' => '1001']);

    expect($resp->status)->toBe('fatal')
        ->and($resp->raw['_sugestoes'][0] ?? null)->toBe($esperado)
        ->and(count($resp->raw['_sugestoes']))->toBeLessThanOrEqual(3)
        ->and($resp->mensagem)->toContain($esperado)
        ->and($resp->mensagem)->toContain('O valor volta ao seu saldo');
})->with([
    'grafia popular' => ['Avenida Miguel Estéfno', 'logradouros-miguel-estefno-guaruja.html', 'AVENIDA MIGUEL ESTÉFANO'],
    'nome longo' => ['Avenida Marjory da Silva Prado', 'logradouros-marjory-da-silva-prado-guaruja.html', 'AVENIDA MARJORI PRADO'],
]);

/*
 * Licença registrada com FAIXA de números (07/12/2026, caso real de cliente). O Via Fácil guarda o
 * imóvel por um número e o resto da fachada no complemento: "AVENIDA DOUTOR LINO DE MORAES LEME,
 * 1082, complemento 1090". A busca exata por 1086 responde "Nenhum registro", e o cliente que tem
 * AVCB recebia "não consta". O detalhe com número VAZIO lista todas as licenças da via (GET sem
 * captcha, medido), e é dali que sai a faixa. Fixture real colhida em 07/12/2026.
 */
function fakeBombeirosLino(?Closure $lista = null): void
{
    $lista ??= fn (string $html) => $html;

    Http::fake(function ($request) use ($lista) {
        $url = urldecode($request->url());
        if (str_contains($url, 'PesquisarLogradouroHandler.ashx')) {
            return Http::response(paginaBombeiros('logradouros-lino-de-moraes-leme.html'), 200);
        }
        if ($request->method() === 'POST') {
            return Http::response(paginaBombeiros('post-ok.html'), 200);
        }
        if (str_contains($url, 'codigoLogradouro=')) {
            return Http::response(preg_match('/[?&]numero=(&|$)/', $url) === 1
                ? $lista(paginaBombeiros('detalhe-lista-lino-de-moraes-leme.html'))
                : paginaBombeiros('detalhe-nenhum.html'), 200);
        }

        return Http::response(paginaBombeiros('formulario.html'), 200);
    });
}

function paramsLino(string $numero): array
{
    return ['endereco' => 'Avenida Doutor Lino de Moraes Leme', 'municipio' => 'São Paulo', 'numero' => $numero];
}

it('provider: número dentro da faixa registrada no complemento acha a licença', function (string $numero) {
    fakeBombeirosLino();

    $resp = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', paramsLino($numero));

    expect($resp->status)->toBe('sucesso')
        ->and($resp->price)->toBe(0.01)
        ->and($resp->raw['data'][0])->toMatchArray([
            'tipo_licenca' => 'AVCB',
            'numero_licensa' => 'Nº 769422',
            'situacao' => 'AVCB Vigente',
            'endereco' => 'AVENIDA DOUTOR LINO DE MORAES LEME, 1082',
            'complemento' => '1090',
        ])
        ->and($resp->raw['data'][0]['abrangencia'])->toContain('nº 1082')
        ->and($resp->raw['data'][0]['abrangencia'])->toContain('1090')
        ->and($resp->raw['data'][0]['abrangencia'])->toContain("nº {$numero}");
    Http::assertSent(fn ($r) => preg_match('/[?&]numero=(&|$)/', urldecode($r->url())) === 1);
})->with(['1084', '1086', '1088', '1090']);

it('provider: número do outro lado da via não herda a faixa', function () {
    fakeBombeirosLino();

    $resp = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', paramsLino('1085'));

    expect($resp->status)->toBe('nao_encontrado');
});

it('provider: sem licença no número, a resposta cita as licenças vizinhas do mesmo lado', function () {
    fakeBombeirosLino();

    $resp = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', paramsLino('1138'));

    expect($resp->status)->toBe('nao_encontrado')
        ->and($resp->raw['code'])->toBe(612)
        ->and($resp->mensagem)->toContain('Nenhuma licença')
        ->and($resp->mensagem)->toContain('1132')
        ->and($resp->mensagem)->not->toContain('1159')
        ->and($resp->raw['code_message'])->toBe($resp->mensagem);
});

it('provider: lista da via que não responde mantém o nada consta do número', function () {
    fakeBombeiros(detalhes: 'detalhe-nenhum.html');

    $resp = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', paramsPujol('931'));

    expect($resp->status)->toBe('nao_encontrado')
        ->and($resp->mensagem)->toBe('Nenhuma licença AVCB/CLCB/TAACB vigente para este endereço na consulta pública do '
            .'Corpo de Bombeiros. A consulta lista licenças vigentes: licença vencida pode não aparecer.');
});

it('provider: complemento só abrange o que escreve', function (int $base, string $complemento, int $pedido, bool $esperado) {
    expect(BombeirosSpProvider::complementoAbrange($base, $complemento, $pedido))->toBe($esperado);
})->with([
    'número da licença' => [1082, 'N/D', 1082, true],
    'faixa implícita' => [1082, '1090', 1086, true],
    'faixa invertida' => [372, '360', 364, true],
    'outro lado da via' => [1082, '1090', 1085, false],
    'fora da faixa' => [1082, '1090', 1092, false],
    'faixa longa demais' => [100, '900', 500, false],
    'faixa longa, ponta vale' => [100, '900', 900, true],
    'faixa escrita' => [75, '85 ao 91', 87, true],
    'faixa escrita não cobre o vão' => [75, '85 ao 91', 79, false],
    'lista' => [692, '698/700/702/704/710', 704, true],
    'lista não é faixa' => [692, '698/700/702/704/710', 706, false],
    '"e" é só o número' => [1190, 'e 1192', 1192, true],
    'CEP não é número' => [2165, '04378-400', 400, false],
    'outra rua' => [236, 'Rua Lacedemônia, 440', 440, false],
    'texto' => [290, 'CASA 01', 1, false],
    'bairro' => [1061, 'VILA PAULISTA', 1061, true],
]);

it('contrato: a faixa e as vizinhas chegam à mensagem do bloco do avcb_imovel', function () {
    fakeBombeirosLino();
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\AvcbImovelFonte;
    $alvo = ['imovel_logradouro' => 'Avenida Doutor Lino de Moraes Leme', 'imovel_cidade' => 'São Paulo'];

    $faixa = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar($fonte->slug(), $fonte->params($alvo + ['imovel_numero' => '1086']));
    $blocoFaixa = $fonte->normalizar($faixa->raw, $faixa->status)['avcb_imovel'];

    $nada = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar($fonte->slug(), $fonte->params($alvo + ['imovel_numero' => '1138']));
    $blocoNada = $fonte->normalizar($nada->raw, $nada->status)['avcb_imovel'];

    expect($blocoFaixa['identificadores'])->toBe(['numero_licenca' => '769422', 'tipo_licenca' => 'AVCB'])
        ->and($blocoFaixa['mensagem'])->toBe('Licença do Corpo de Bombeiros neste endereço: AVCB Vigente. '
            .'Licença registrada no nº 1082 (complemento: 1090), que abrange o nº 1086.')
        ->and($blocoNada['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($blocoNada['mensagem'])->toContain('nos nº 1132 (CLCB Vigente)');
});

it('provider: duas licenças no mesmo número vizinho aparecem como um número só', function () {
    // Medido na Av. Santa Catarina (07/12/2026): o nº 779 tem duas CLCB, e a frase repetia o número.
    fakeBombeirosLino(function (string $html) {
        $partes = explode('id="divCorpoDetalhe"', $html);
        $bloco1132 = collect($partes)->first(fn ($p) => str_contains($p, 'LINO DE MORAES LEME, 1132<'));

        return $html.'<div id="divCorpoDetalhe"'.$bloco1132;
    });

    $resp = (new BombeirosSpProvider(ocrBombeiros('7FD6')))->consultar('x', paramsLino('1138'));

    expect(substr_count($resp->mensagem, '1132'))->toBe(1)
        ->and($resp->mensagem)->toContain('nos nº 1132 (CLCB Vigente), 1094 (AVCB Vigente) e 1082 (AVCB Vigente)');
});
