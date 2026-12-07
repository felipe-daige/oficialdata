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
        ->and($resp->billable)->toBeFalse();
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
