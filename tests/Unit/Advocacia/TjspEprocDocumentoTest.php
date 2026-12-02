<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoProcessosTjspEprocPrimeiroGrau;
use App\Services\Api\EspecificacaoProcessosTjspEprocSegundoGrau;
use App\Services\Captcha\CapSolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjspEprocPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEprocSegundoGrauFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\TjspEprocPublicoProvider;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * eproc do TJSP por CPF/CNPJ pela consulta avançada PÚBLICA (`tjsp@consulta_publica_eproc`), sem login.
 *
 * Medido em 01/12/2026 (docs/provedores/tjsp/smokes.md): um Turnstile por host (1º e 2º grau), e a ação
 * assinada `consultar_processos_por_documento_parte` responde JSON uma vez por órgão (`SP`, `EF`, `CR`
 * no 1º grau; `TJSP` no 2º), com teto de 1.000 linhas por órgão. As fixtures são o formulário real e
 * respostas reais com os nomes de pessoa trocados.
 */
beforeEach(function () {
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128, 'tipo' => 'http']);
    config()->set('consultas.providers.tjsp_eproc.habilitado', true);
    config()->set('consultas.providers.tjsp_eproc.pausa_ms', 0);
});

function eprocAvancada(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Eproc/{$nome}"));
}

/** Corpo JSON com `$n` linhas de número distinto, a partir da linha real da fixture. */
function eprocAvancadaLinhas(int $n, int $serie): string
{
    $j = json_decode(eprocAvancada('tjsp_consulta_avancada_sp.json'), true);
    $linha = $j['resultados'][0];
    $j['resultados'] = array_map(fn (int $i) => ['nr_processo' => sprintf('%d%06d6320258260609', $serie, $i)] + $linha, range(1, $n));

    return json_encode($j);
}

/** Responde as telas dos dois graus; `$porOrgao` traz o corpo da relação e `$captcha2g` a validação do 2º. */
function eprocAvancadaFake(array $porOrgao, ?string $captcha2g = null): void
{
    Http::fake(function (Request $r) use ($porOrgao, $captcha2g) {
        $segundo = str_contains($r->url(), 'eproc2g');

        return match (true) {
            $r->method() === 'GET' => Http::response(eprocAvancada($segundo ? 'tjsp_consulta_avancada_2g.html' : 'tjsp_consulta_avancada_1g.html')),
            str_contains($r->url(), 'validar_captcha') => Http::response($segundo && $captcha2g !== null ? $captcha2g : '{"Status":"Ok"}', $segundo && $captcha2g !== null ? 500 : 200),
            default => Http::response($porOrgao[$r->data()['orgao'] ?? ''] ?? 'sem resposta', isset($porOrgao[$r->data()['orgao'] ?? '']) ? 200 : 500),
        };
    });
}

function eprocAvancadaProvider(int $captchas = 2): TjspEprocPublicoProvider
{
    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->times($captchas)->andReturn('token-de-teste');

    return new TjspEprocPublicoProvider($capsolver);
}

const EPROC_CAPTCHA_RECUSADO = '<?xml version="1.0" encoding="iso-8859-1"?><erros><erro descricao="Captcha Inválido"/></erros>';

function eprocAvancadaVazia(): string
{
    return eprocAvancada('tjsp_consulta_avancada_vazio.json');
}

it('busca o CNPJ nos dois graus e entrega no formato da família, com o grau em cada processo', function () {
    eprocAvancadaFake([
        'SP' => eprocAvancada('tjsp_consulta_avancada_sp.json'), 'EF' => eprocAvancada('tjsp_consulta_avancada_ef.json'),
        'CR' => eprocAvancada('tjsp_consulta_avancada_cr.json'), 'TJSP' => eprocAvancadaLinhas(2, 9),
    ]);

    $r = eprocAvancadaProvider()->consultar('tjsp-eproc/processos', ['documento' => '63025530000104']);
    $data = $r->raw['data'][0];
    $primeiro = $data['processos'][0];

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.02)
        ->and($r->origemRespondeu)->toBeTrue()
        ->and(array_column($data['processos'], 'grau'))->toBe([1, 1, 1, 1, 1, 1, 2, 2])
        ->and($data['total_encontrado'])->toBe(8)
        ->and(array_map(fn ($a) => $a['total_encontrado'], $data['acervos']))->toBe(['SP' => 3, 'EF' => 3, 'CR' => 0, 'TJSP' => 2])
        ->and($data['parcial'])->toBeFalse()
        ->and($data['relacao_limitada'])->toBeFalse()
        ->and($primeiro['processo'])->toBe('4001598-63.2025.8.26.0609')
        ->and($primeiro['distribuicao'])->toBe('24/08/2025')
        ->and($primeiro['classe'])->toBe('PROCEDIMENTO DO JUIZADO ESPECIAL CÍVEL')
        ->and($primeiro['vara'])->toContain('Taboão da Serra')
        ->and($primeiro['reu'])->toBe('UNIVERSIDADE DE SAO PAULO')
        ->and($primeiro['ultimas_movimentacoes'])->toBe([['data' => '15/10/2025', 'movimento' => 'Baixa Definitiva']])
        ->and($primeiro['leitura_rasa'])->toBeTrue()
        ->and($primeiro['ficha_url'])->toStartWith('https://eproc-consulta.tjsp.jus.br/consulta_1g/externo_controlador.php?acao=tjsp@consulta_publica_eproc/exibir_processo');

    Http::assertSent(fn (Request $q) => $q->method() === 'POST'
        && str_contains($q->url(), 'acao=tjsp@consulta_publica_eproc/consultar_processos_por_documento_parte&hash=')
        && $q->data()['tipoPesquisa'] === 'CP'
        && $q->data()['strDocParte'] === '63.025.530/0001-04'
        && ($q->data()['chkExibirBaixados'] ?? null) === 'on'
        && $q->data()['cf-turnstile-response'] === 'token-de-teste');
    expect(Http::recorded()->map(fn ($par) => $par[0]->header('User-Agent')[0] ?? '')->unique()->values()->all())
        ->toBe(['GuzzleHttp/7']);
});

it('o recurso com o número da ação não some: o mesmo número conta uma vez em cada grau', function () {
    eprocAvancadaFake(['SP' => eprocAvancada('tjsp_consulta_avancada_sp.json'), 'EF' => eprocAvancadaVazia(),
        'CR' => eprocAvancadaVazia(), 'TJSP' => eprocAvancada('tjsp_consulta_avancada_sp.json')]);

    $processos = eprocAvancadaProvider()->consultar('tjsp-eproc/processos', ['documento' => '63025530000104'])->raw['data'][0]['processos'];

    expect($processos)->toHaveCount(6)->and(array_unique(array_column($processos, 'processo')))->toHaveCount(3);
});

it('com o grau pedido só aquele grau é consultado, com um captcha', function () {
    eprocAvancadaFake(['TJSP' => eprocAvancada('tjsp_consulta_avancada_ef.json')]);

    $r = eprocAvancadaProvider(1)->consultar('tjsp-eproc/processos', ['documento' => '63025530000104', 'grau' => 2]);

    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.01)->and(array_column($r->raw['data'][0]['processos'], 'grau'))->toBe([2, 2, 2]);
    Http::assertNotSent(fn (Request $q) => str_starts_with($q->url(), 'https://eproc-consulta.tjsp.jus.br/'));
});

it('junta duas partes do mesmo polo e lê o CPF com a máscara de CPF', function () {
    eprocAvancadaFake(['SP' => eprocAvancadaVazia(), 'EF' => eprocAvancada('tjsp_consulta_avancada_ef.json'), 'CR' => eprocAvancadaVazia(), 'TJSP' => eprocAvancadaVazia()]);

    $r = eprocAvancadaProvider()->consultar('tjsp-eproc/processos', ['documento' => '52998224725']);

    expect($r->raw['data'][0]['processos'][2]['autor'])->toBe('PESSOA FICTICIA 1 | PESSOA FICTICIA 2');
    Http::assertSent(fn (Request $q) => ($q->data()['strDocParte'] ?? null) === '529.982.247-25');
});

it('aponta em que polo está o alvo, pelo nome que a fonte manda junto do documento', function () {
    eprocAvancadaFake(['SP' => eprocAvancada('tjsp_consulta_avancada_sp.json'), 'EF' => eprocAvancadaVazia(), 'CR' => eprocAvancadaVazia(), 'TJSP' => eprocAvancadaVazia()]);
    $fonte = new TjspEprocPrimeiroGrauFonte;
    $params = $fonte->params(['cnpj' => '63025530000104', 'razao_social' => 'Universidade de São Paulo']);

    $processo = eprocAvancadaProvider(1)->consultar($fonte->slug(), $params)->raw['data'][0]['processos'][0];

    expect($params['alvo_nome'])->toBe('Universidade de São Paulo')
        ->and($processo['parte_consultada'])->toBe('UNIVERSIDADE DE SAO PAULO')
        ->and($processo['parte_consultada_polo'])->toBe('Reu');
});

it('vazio nos dois graus é nada consta e declara os dois captchas', function () {
    eprocAvancadaFake(array_fill_keys(['SP', 'EF', 'CR', 'TJSP'], eprocAvancadaVazia()));

    $r = eprocAvancadaProvider()->consultar('tjsp-eproc/processos', ['documento' => '63112970000107']);

    expect($r->status)->toBe('nao_encontrado')->and($r->price)->toBe(0.02);
});

it('grau que falha na primeira tentativa é lido na segunda, com sessão e captcha novos', function () {
    $validacoes = 0;
    Http::fake(function (Request $r) use (&$validacoes) {
        $segundo = str_contains($r->url(), 'eproc2g');
        if (str_contains($r->url(), 'validar_captcha') && $segundo && ++$validacoes === 1) {
            return Http::response(EPROC_CAPTCHA_RECUSADO, 500);
        }

        return match (true) {
            $r->method() === 'GET' => Http::response(eprocAvancada($segundo ? 'tjsp_consulta_avancada_2g.html' : 'tjsp_consulta_avancada_1g.html')),
            str_contains($r->url(), 'validar_captcha') => Http::response('{"Status":"Ok"}'),
            $segundo => Http::response(eprocAvancadaLinhas(1, 9)),
            default => Http::response(eprocAvancadaVazia()),
        };
    });

    $r = eprocAvancadaProvider(3)->consultar('tjsp-eproc/processos', ['documento' => '63025530000104']);

    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.03)
        ->and($r->raw['data'][0]['parcial'])->toBeFalse()
        ->and(array_column($r->raw['data'][0]['processos'], 'grau'))->toBe([2]);
});

it('um grau fora com processos no outro entrega o que achou e diz que é parcial', function () {
    \Illuminate\Support\Facades\Log::spy();
    eprocAvancadaFake(['SP' => eprocAvancada('tjsp_consulta_avancada_sp.json'), 'EF' => eprocAvancadaVazia(), 'CR' => eprocAvancadaVazia()], EPROC_CAPTCHA_RECUSADO);

    $r = eprocAvancadaProvider(3)->consultar('tjsp-eproc/processos', ['documento' => '63025530000104']);
    $bloco = (new TjspEprocPrimeiroGrauFonte)->normalizar($r->raw, $r->status)['tjsp_eproc_primeiro_grau'];

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.03)
        ->and($bloco['status'])->toBe('Positiva')
        ->and($bloco['relacao_parcial'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('2º grau')
        ->and($bloco['total_registros'])->toBe(3);
    \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $m, array $c) => $c['grau'] === 2 && str_contains($c['motivo'], 'Captcha Inválido'))->atLeast()->once();
});

// `retry` e não `indeterminado`: indeterminado é cobrado, e aqui não há nada entregue.
it('um grau fora e o outro vazio é retry, nunca nada consta nem cobrança', function (array $porOrgao, ?string $captcha2g) {
    eprocAvancadaFake($porOrgao, $captcha2g);

    $r = eprocAvancadaProvider(3)->consultar('tjsp-eproc/processos', ['documento' => '63025530000104']);

    expect($r->status)->toBe('retry')
        ->and($r->price)->toBe(0.03)
        ->and((new TjspEprocPrimeiroGrauFonte)->normalizar($r->raw, $r->status))->toBe([]);
})->with([
    'captcha do 2º grau recusado' => [fn () => array_fill_keys(['SP', 'EF', 'CR'], eprocAvancadaVazia()), EPROC_CAPTCHA_RECUSADO],
    'um órgão do 1º grau sem JSON' => [fn () => ['SP' => eprocAvancadaVazia(), 'EF' => '<html>Falha</html>', 'CR' => eprocAvancadaVazia(), 'TJSP' => eprocAvancadaVazia()], null],
]);

it('os dois graus fora é retry com o custo gasto e o motivo', function () {
    eprocAvancadaFake([], EPROC_CAPTCHA_RECUSADO);

    $r = eprocAvancadaProvider(4)->consultar('tjsp-eproc/processos', ['documento' => '63025530000104']);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.04)->and($r->mensagem)->toContain('SP')->toContain('Captcha Inválido');
});

it('a relação é limitada quando UM órgão chega ao teto, nunca pela soma deles', function (array $porOrgao, bool $limitada) {
    eprocAvancadaFake($porOrgao + ['CR' => eprocAvancadaVazia(), 'TJSP' => eprocAvancadaVazia()]);

    $r = eprocAvancadaProvider()->consultar('tjsp-eproc/processos', ['documento' => '29979036000140']);
    $bloco = (new TjspEprocPrimeiroGrauFonte)->normalizar($r->raw, $r->status)['tjsp_eproc_primeiro_grau'];

    expect($bloco['relacao_limitada'])->toBe($limitada)->and(str_contains($bloco['mensagem'], 'pode haver mais processos'))->toBe($limitada);
})->with([
    '995 num órgão' => [fn () => ['SP' => eprocAvancadaLinhas(995, 4), 'EF' => eprocAvancadaVazia()], true],
    // Medido em produção em 01/12/2026: o Banco do Brasil volta com 822 no SP, e só o índice de
    // distribuição tem 48.777 processos dele desde jul/2025. O corte de 1.000 vem antes de um filtro.
    '822 num órgão (Banco do Brasil)' => [fn () => ['SP' => eprocAvancadaLinhas(822, 4), 'EF' => eprocAvancadaVazia()], true],
    '600 + 500, nenhum no teto' => [fn () => ['SP' => eprocAvancadaLinhas(600, 4), 'EF' => eprocAvancadaLinhas(500, 6)], false],
]);

it('o resultado diz o grau de cada processo e não afirma total de movimentações que não leu', function () {
    eprocAvancadaFake(['SP' => eprocAvancada('tjsp_consulta_avancada_sp.json'), 'EF' => eprocAvancadaVazia(), 'CR' => eprocAvancadaVazia(), 'TJSP' => eprocAvancadaLinhas(1, 9)]);

    $r = eprocAvancadaProvider()->consultar('tjsp-eproc/processos', ['documento' => '63025530000104']);
    $fonte = new TjspEprocPrimeiroGrauFonte;
    $registros = $fonte->normalizar($r->raw, $r->status)['tjsp_eproc_primeiro_grau']['registros'];

    expect(array_column($registros, 'instancia'))->toBe(['1º grau', '1º grau', '1º grau', '2º grau'])
        ->and($registros[0])->not->toHaveKey('total_movimentacoes')
        ->and($registros[0]['ultima_movimentacao'])->toContain('Baixa Definitiva')
        ->and($fonte->dadosProcessoDe($r->raw['data'][0]['processos'][3])['grau'])->toBe(2)
        ->and($fonte->dadosProcessoDe($r->raw['data'][0]['processos'][0])['grau'])->toBe(1);
});

it('documento inválido, número de processo ou slug desconhecido não saem para a origem', function () {
    Http::fake();
    $p = new TjspEprocPublicoProvider(Mockery::mock(CapSolver::class));

    expect($p->consultar('tjsp-eproc/processos', ['documento' => '123'])->status)->toBe('erro_participante')
        ->and($p->consultar('tjsp-eproc/processos', ['processo' => '40015986320258260609'])->status)->toBe('erro_participante')
        ->and($p->consultar('tjsp-eproc/processos', ['documento' => '63025530000104', 'grau' => 3])->status)->toBe('erro_participante')
        ->and($p->consultar('tjsp-eproc/outra', ['documento' => '63025530000104'])->status)->toBe('erro_participante');
    Http::assertNothingSent();
});

it('sem saída residencial nada sai e não se gasta captcha', function () {
    config()->set('rpa.proxy', ['ativo' => false]);
    config()->set('rpa.proxy_residencial', ['ativo' => false]);
    Http::fake();

    $r = (new TjspEprocPublicoProvider(Mockery::mock(CapSolver::class)))->consultar('tjsp-eproc/processos', ['documento' => '63025530000104']);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
});

it('cada grau é uma consulta: um host, um captcha, cobrada à parte', function (string $slug, int $grau, string $host, string $outroHost) {
    eprocAvancadaFake(['SP' => eprocAvancada('tjsp_consulta_avancada_sp.json'), 'EF' => eprocAvancadaVazia(), 'CR' => eprocAvancadaVazia(),
        'TJSP' => eprocAvancadaLinhas(2, 9)]);

    $r = eprocAvancadaProvider(1)->consultar($slug, ['documento' => '63025530000104']);

    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.01)
        ->and(array_unique(array_column($r->raw['data'][0]['processos'], 'grau')))->toBe([$grau]);
    Http::assertSent(fn (Request $q) => str_starts_with($q->url(), $host));
    Http::assertNotSent(fn (Request $q) => str_starts_with($q->url(), $outroHost));
})->with([
    '1º grau' => ['tjsp-eproc/primeiro-grau', 1, 'https://eproc-consulta.tjsp.jus.br/', 'https://eproc2g-consulta.tjsp.jus.br/'],
    '2º grau' => ['tjsp-eproc/segundo-grau', 2, 'https://eproc2g-consulta.tjsp.jus.br/', 'https://eproc-consulta.tjsp.jus.br/'],
]);

it('grau único que não responde é retry, nunca nada consta', function () {
    eprocAvancadaFake([], EPROC_CAPTCHA_RECUSADO);

    $r = eprocAvancadaProvider(2)->consultar('tjsp-eproc/segundo-grau', ['documento' => '63025530000104']);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.02)
        ->and((new TjspEprocSegundoGrauFonte)->normalizar($r->raw, $r->status))->toBe([]);
});

it('as fontes são uma por grau, só por documento, e nunca disputam número', function () {
    foreach ([[new TjspEprocPrimeiroGrauFonte, 'tjsp_eproc_primeiro_grau', 'tjsp-eproc/primeiro-grau', [1]],
        [new TjspEprocSegundoGrauFonte, 'tjsp_eproc_segundo_grau', 'tjsp-eproc/segundo-grau', [2]]] as [$f, $chave, $slug, $graus]) {
        expect($f->chave())->toBe($chave)
            ->and($f->slug())->toBe($slug)
            ->and($f->provider())->toBe('tjsp_eproc')
            ->and($f->grausAtendidos())->toBe($graus)
            ->and($f->tribunaisAtendidos())->toBe(['8.26'])
            ->and($f->sistema())->toBe('eproc')
            ->and($f->aceitaNumeroProcesso())->toBeFalse()
            ->and($f->reconheceNumero('40015986320258260609'))->toBeFalse()
            ->and($f->aceitaPessoa())->toBe(['PF', 'PJ'])
            ->and($f->custoCreditos())->toBe(0.01)
            ->and($f->params(['cnpj' => '63025530000104', 'grau' => 2]))->not->toHaveKey('grau');
    }

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new TjspEprocPrimeiroGrauFonte)->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_eproc_primeiro_grau']);
    expect((new TjspEprocPrimeiroGrauFonte)->pronta())->toBeTrue()->and((new TjspEprocSegundoGrauFonte)->pronta())->toBeFalse();

    config()->set('consultas.providers.tjsp_eproc.habilitado', false);
    expect((new TjspEprocPrimeiroGrauFonte)->pronta())->toBeFalse();
});

it('as duas fontes estão registradas, a combinada não, e o roteador por número continua no e-SAJ', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_eproc_primeiro_grau', 'tjsp_eproc_segundo_grau']);
    $registro = app(FonteRegistry::class);

    expect($registro->get('tjsp_eproc_primeiro_grau'))->toBeInstanceOf(TjspEprocPrimeiroGrauFonte::class)
        ->and($registro->get('tjsp_eproc_segundo_grau'))->toBeInstanceOf(TjspEprocSegundoGrauFonte::class)
        ->and(collect($registro->todas())->map->chave()->all())->not->toContain('tjsp_eproc_processos')
        ->and(app(ProviderResolver::class)->resolver('tjsp_eproc')->nome())->toBe('tjsp_eproc')
        ->and(app(TribunalRouter::class)->resolver('40015986320258260609', 1)?->chave())->toBe('tjsp_esaj_primeiro_grau');
});

it('está publicada por grau na tela, na busca nacional e na API', function () {
    foreach (['tjsp_eproc_primeiro_grau', 'tjsp_eproc_segundo_grau'] as $chave) {
        expect(config('advocacia.fontes_publicas_liberadas'))->toContain($chave)
            ->and(config('advocacia.grupos.processual.fontes'))->toContain($chave)
            ->and(config("varredura_judicial.fontes.{$chave}.pessoas"))->toBe(['PF', 'PJ'])
            ->and(config('planos.ordinarias'))->toContain($chave);
    }
    $catalogo = app(CatalogoApisProprias::class)->todas();

    expect(config('advocacia.fontes_publicas_liberadas'))->not->toContain('tjsp_eproc_processos')
        ->and(config('api.provedores_proprios'))->toContain('tjsp_eproc')
        ->and($catalogo)->toHaveKeys(['processos-tjsp-eproc-primeiro-grau', 'processos-tjsp-eproc-segundo-grau'])
        ->and($catalogo)->not->toHaveKey('processos-tjsp-eproc');
});

it('a API é uma por grau, por CPF/CNPJ, e está aberta', function () {
    foreach ([[app(EspecificacaoProcessosTjspEprocPrimeiroGrau::class), 'processos-tjsp-eproc-primeiro-grau', 'tjsp_eproc_primeiro_grau', '1º grau'],
        [app(EspecificacaoProcessosTjspEprocSegundoGrau::class), 'processos-tjsp-eproc-segundo-grau', 'tjsp_eproc_segundo_grau', '2º grau']] as [$spec, $slug, $chave, $grau]) {
        expect($spec->slug())->toBe($slug)
            ->and($spec->chaveFonte())->toBe($chave)
            ->and($spec->integravel())->toBeTrue()
            ->and($spec->nome())->toContain($grau)
            ->and(array_column($spec->parametros(), 'nome'))->toBe(['cpf_cnpj'])
            ->and(array_column($spec->camposResposta(), 'caminho'))->not->toContain('registros[].total_movimentacoes');
    }
});

it('a documentação pública não promete paginação nem campo que esta origem não entrega', function () {
    $spec = app(EspecificacaoProcessosTjspEprocSegundoGrau::class);
    $notas = json_encode($spec->notas(), JSON_UNESCAPED_UNICODE);
    $exemplo = $spec->exemploResposta()['registros'][0];

    expect($notas)->not->toContain('25 em 25')->not->toContain('pagine')
        ->and($notas)->toContain('Não é certidão')
        ->and($exemplo)->toHaveKeys(['processo', 'instancia', 'classe', 'vara', 'partes', 'parte_consultada', 'ultima_movimentacao'])
        ->and($exemplo)->not->toHaveKeys(['valor_acao', 'total_movimentacoes', 'situacao', 'foro'])
        ->and($exemplo['instancia'])->toBe('2º grau');
});
