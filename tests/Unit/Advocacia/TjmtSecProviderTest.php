<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Providers\TjmtSecProvider;
use App\Services\Consultas\Tjmt\SecModalidade;
use App\Support\PdfTexto;
use Illuminate\Support\Facades\Http;

/**
 * SEC/TJMT — contrato medido em 2026-10-15 (emissões reais), respostas reproduzidas aqui sem dado
 * pessoal. Contrato: docs/provedores/tjmt/certidoes-sec.md.
 */
beforeEach(function () {
    config()->set('consultas.providers.tjmt_sec', [
        'habilitado' => true, 'api' => 'https://sec-api.test', 'sec2' => 'https://sec2.test/sec2gestao',
        'origem' => 'https://sec.test', 'recaptcha_chave' => 'chave-v3', 'timeout' => 5, 'custo_captcha' => 0.01,
        'user_agent' => 'Mozilla/5.0 teste',
    ]);
});

if (! function_exists('tjmtSecTexto')) {
    function tjmtSecTexto(string $nome): string
    {
        return file_get_contents(base_path("tests/Fixtures/TjmtSec/{$nome}.txt"));
    }
}

if (! function_exists('tjmtSecProvider')) {
    /** Provider com captcha e extrator falsos; `$texto` é o texto que o "PDF" terá. */
    function tjmtSecProvider(string $texto = '', ?string $token = 'tok-v3'): TjmtSecProvider
    {
        $captcha = Mockery::mock(CapSolver::class);
        $captcha->shouldReceive('resolverRecaptchaV3')->andReturn($token);
        $pdf = new class($texto) extends PdfTexto
        {
            public function __construct(private string $texto) {}

            public function extrair(string $pdf): string
            {
                return str_starts_with($pdf, '%PDF') ? $this->texto : '';
            }
        };

        return new TjmtSecProvider($captcha, $pdf);
    }
}

if (! function_exists('tjmtSecFake')) {
    /** @param  array<string, mixed>  $rotas  sufixo do caminho → resposta (ou Closure) */
    function tjmtSecFake(array $rotas): void
    {
        $rotas += [
            '/captcha' => Http::response('jpg', 200, ['Captcha-Key' => 'k1']),
            '/pessoa/consultar-documento' => Http::response(['errorNumber' => 0, 'result' => ['nome' => 'PESSOA TESTE DA SILVA', 'comparacaoDataNascimento' => true]]),
        ];
        Http::fake(function ($request) use ($rotas) {
            $caminho = (string) parse_url($request->url(), PHP_URL_PATH);
            foreach ($rotas as $sufixo => $resposta) {
                if (str_ends_with($caminho, $sufixo)) {
                    return $resposta instanceof Closure ? $resposta($request) : $resposta;
                }
            }

            return Http::response('nao mapeado', 404);
        });
    }
}

if (! function_exists('tjmtSecConsultar')) {
    function tjmtSecConsultar(TjmtSecProvider $p, string $tipo, int $grau, array $params = [])
    {
        return $p->consultar((new SecModalidade($tipo, $grau))->slug(), $params + ['documento' => '52998224725', 'birthdate' => '01/01/1990']);
    }
}

if (! function_exists('tjmtSecCaminho')) {
    function tjmtSecCaminho($request): string
    {
        return (string) parse_url($request->url(), PHP_URL_PATH);
    }
}

it('modalidades: chave, slug e volta do slug', function () {
    $m = new SecModalidade('eleitoral', 2);

    expect((new SecModalidade('civel', 1))->chave())->toBe('certidao_tjmt_civel')
        ->and((new SecModalidade('criminal', 1))->chave())->toBe('certidao_tjmt_criminal')
        ->and((new SecModalidade('civel', 2))->chave())->toBe('certidao_tjmt_civel_2g')
        ->and((new SecModalidade('criminal', 2))->chave())->toBe('certidao_tjmt_criminal_2g')
        ->and((new SecModalidade('eleitoral', 1))->chave())->toBe('certidao_tjmt_eleitoral_1g')
        ->and($m->chave())->toBe('certidao_tjmt_eleitoral_2g')
        ->and($m->slug())->toBe('tjmt-sec/2/eleitoral')
        ->and(SecModalidade::deSlug('tjmt-sec/2/eleitoral')?->chave())->toBe('certidao_tjmt_eleitoral_2g')
        ->and(SecModalidade::deSlug('tjmt-sec/3/civel'))->toBeNull()
        ->and(SecModalidade::todas())->toHaveCount(6);
});

it('1º grau cível: consulta a pessoa com nascimento, emite com tipoCertidao ["2"], baixa e confere o PDF', function () {
    tjmtSecFake([
        '/certidao/emitir-certidao-negativa-com-busca' => Http::response(['errorNumber' => 0, 'result' => ['hash' => 'h/+==']]),
        '/documento/obter-documento' => Http::response('%PDF-1.4 fake', 200, ['Content-Type' => 'application/pdf']),
    ]);

    $r = tjmtSecConsultar(tjmtSecProvider(tjmtSecTexto('proprio_1g_civel')), 'civel', 1);
    $d = $r->raw['data'][0];

    Http::assertSent(fn ($req) => str_ends_with(tjmtSecCaminho($req), '/pessoa/consultar-documento')
        && str_contains($req->url(), 'dataNascimento=01%2F01%2F1990') && $req->hasHeader('gToken', 'tok-v3'));
    Http::assertSent(fn ($req) => str_ends_with(tjmtSecCaminho($req), '/certidao/emitir-certidao-negativa-com-busca')
        && $req['tipoCertidao'] === ['2'] && $req['nomeParte'] === 'PESSOA TESTE DA SILVA' && $req->hasHeader('certivaoNegativa', 'true'));
    Http::assertSent(fn ($req) => str_ends_with(tjmtSecCaminho($req), '/documento/obter-documento') && $req['hash'] === 'h/+==');
    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.01)
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($d['veredito'])->toBe('NEGATIVA')
        ->and($d['grau'])->toBe(1)->and($d['tipo'])->toBe('civel')
        ->and($d['numero'])->toBe('26743377')
        ->and($d['data_referencia'])->toBe('15/10/2026')
        ->and($d['validade_dias'])->toBe(30)->and($d['validade_uteis'])->toBeTrue()
        ->and($d['sem_documento'])->toBeFalse()
        ->and(base64_decode($d['comprovante_bytes_base64']))->toBe('%PDF-1.4 fake');
});

it('1º grau criminal emite com tipoCertidao ["1"]', function () {
    tjmtSecFake([
        '/certidao/emitir-certidao-negativa-com-busca' => Http::response(['errorNumber' => 0, 'result' => ['hash' => 'h']]),
        '/documento/obter-documento' => Http::response('%PDF-1.4 fake', 200),
    ]);

    $r = tjmtSecConsultar(tjmtSecProvider(tjmtSecTexto('proprio_1g_criminal')), 'criminal', 1);

    Http::assertSent(fn ($req) => str_ends_with(tjmtSecCaminho($req), '/certidao/emitir-certidao-negativa-com-busca') && $req['tipoCertidao'] === ['1']);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['numero'])->toBe('26743379');
});

it('2º grau criminal: DTO do backend novo e PDF por guid', function () {
    tjmtSecFake([
        '/certidao/emitir-certidao-negativa' => Http::response(['sucesso' => true, 'certidao' => 'guid-1', 'processos' => false]),
        '/certidao/obter-certidao-pdf' => Http::response('%PDF-1.4 fake', 200),
    ]);

    $r = tjmtSecConsultar(tjmtSecProvider(tjmtSecTexto('proprio_2g_criminal')), 'criminal', 2);

    Http::assertSent(fn ($req) => str_contains($req->url(), 'sec2.test/sec2gestao/certidao/emitir-certidao-negativa')
        && $req['idOpcaoCertidao'] === 1 && $req['idTipoCertidao'] === 1 && $req['idTipoSituacaoProcesso'] === 3
        && $req['requerido'] === 'PESSOA TESTE DA SILVA' && $req['requeridoCpfCnpj'] === '52998224725');
    Http::assertSent(fn ($req) => str_contains($req->url(), 'obter-certidao-pdf') && str_contains($req->url(), 'idCertidao=guid-1'));
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['numero'])->toBe('317750/2026')
        ->and($r->raw['data'][0]['validade_dias'])->toBe(60);
});

it('2º grau cível usa idTipoCertidao 2', function () {
    tjmtSecFake([
        '/certidao/emitir-certidao-negativa' => Http::response(['sucesso' => true, 'certidao' => 'guid-c', 'processos' => false]),
        '/certidao/obter-certidao-pdf' => Http::response('%PDF-1.4 fake', 200),
    ]);

    $r = tjmtSecConsultar(tjmtSecProvider(tjmtSecTexto('proprio_2g_civel')), 'civel', 2);

    Http::assertSent(fn ($req) => str_contains($req->url(), 'emitir-certidao-negativa') && $req['idTipoCertidao'] === 2);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['tipo'])->toBe('civel');
});

it('eleitoral 2º grau usa idOpcaoCertidao 4 e tipo 3, sem situação', function () {
    tjmtSecFake([
        '/certidao/emitir-certidao-negativa' => Http::response(['sucesso' => true, 'certidao' => 'guid-2', 'processos' => false]),
        '/certidao/obter-certidao-pdf' => Http::response('%PDF-1.4 fake', 200),
    ]);

    $r = tjmtSecConsultar(tjmtSecProvider(tjmtSecTexto('proprio_eleit_2g')), 'eleitoral', 2);

    Http::assertSent(fn ($req) => str_contains($req->url(), 'emitir-certidao-negativa') && $req['idOpcaoCertidao'] === 4
        && $req['idTipoCertidao'] === 3 && ! isset($req['idTipoSituacaoProcesso']));
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['tipo'])->toBe('eleitoral');
});

it('eleitoral 1º grau: confere homônimos, emite e baixa a certidão eleitoral — inclusive positiva', function () {
    tjmtSecFake([
        '/parte-homonima/verificar-partes-homonimas-eleitoral' => Http::response(['errorNumber' => 0, 'result' => true]),
        '/certidao/emitir-certidao-eleitoral-com-busca' => Http::response(['errorNumber' => 0, 'result' => ['hash' => 'he']]),
        '/documento/obter-documento-da-certidao-eleitoral' => Http::response('%PDF-1.4 fake', 200),
        '/pessoa/consultar-documento' => Http::response(['errorNumber' => 0, 'result' => ['nome' => 'REU TESTE DE SOUZA', 'comparacaoDataNascimento' => true]]),
    ]);

    $r = tjmtSecConsultar(tjmtSecProvider(tjmtSecTexto('positivo_eleit_1g')), 'eleitoral', 1, ['documento' => '11144477735', 'birthdate' => '1980-02-02']);
    $d = $r->raw['data'][0];

    Http::assertSent(fn ($req) => str_contains($req->url(), 'verificar-partes-homonimas-eleitoral') && $req['CPFRequerido'] === '11144477735'
        && $req['DataNascimento'] === '02/02/1980' && $req['tipoCertidao'] === ['1'] && $req['NomeRequerido'] === 'REU TESTE DE SOUZA');
    Http::assertSent(fn ($req) => str_ends_with(tjmtSecCaminho($req), '/documento/obter-documento-da-certidao-eleitoral') && $req['hash'] === 'he');
    expect($r->status)->toBe('sucesso')
        ->and($d['veredito'])->toBe('POSITIVA')
        ->and($d['quantidade_processos'])->toBe(1);
});

it('eleitoral 1º grau com homônimo não autorizado (errorNumber 99) não emite: fatal', function () {
    tjmtSecFake([
        '/parte-homonima/verificar-partes-homonimas-eleitoral' => Http::response(['errorNumber' => 99, 'errorMessage' => 'Não autorizada'], 500),
    ]);

    $r = tjmtSecConsultar(tjmtSecProvider(), 'eleitoral', 1);

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'emitir-certidao-eleitoral'));
    expect($r->status)->toBe('fatal')->and($r->origemRespondeu)->toBeTrue();
});

it('2º grau com processos: veredito Positiva SEM documento, cobrado', function () {
    tjmtSecFake([
        '/certidao/emitir-certidao-negativa' => Http::response(['sucesso' => false, 'processos' => true,
            'mensagem' => 'Com base nas informações digitadas, Nome: <b>X</b> e CPF: <b>Y</b>, o sistema não pode emitir a certidão negativa.']),
    ]);

    $r = tjmtSecConsultar(tjmtSecProvider(), 'criminal', 2);
    $d = $r->raw['data'][0];

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'obter-certidao-pdf'));
    expect($r->status)->toBe('sucesso')
        ->and($d['veredito'])->toBe('POSITIVA')
        ->and($d['sem_documento'])->toBeTrue()
        ->and($d)->not->toHaveKey('comprovante_bytes_base64')
        ->and($d['mensagem_origem'])->not->toContain('<b>');
});

it('1º grau com errorNumber 99 (HTTP 500) é recusa SEM veredito: fatal, estornado', function () {
    tjmtSecFake([
        '/certidao/emitir-certidao-negativa-com-busca' => Http::response(['errorNumber' => 99,
            'errorMessage' => '<p>Prezado(a), será necessário criar um pedido … Central de Distribuição.</p>'], 500),
    ]);

    $r = tjmtSecConsultar(tjmtSecProvider(), 'criminal', 1);

    expect($r->status)->toBe('fatal')->and($r->origemRespondeu)->toBeTrue()
        ->and($r->mensagem)->toContain('pedido')->not->toContain('<p>');
});

it('sem nome da pessoa não emite (o 2º grau aceitaria e imprimiria em branco)', function () {
    tjmtSecFake([
        '/pessoa/consultar-documento' => Http::response(['errorNumber' => 0, 'result' => ['nome' => '', 'comparacaoDataNascimento' => true]]),
    ]);

    $r = tjmtSecConsultar(tjmtSecProvider(), 'civel', 2);

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'emitir-certidao-negativa'));
    expect($r->status)->toBe('fatal');
});

it('data de nascimento que não confere: não emite, fatal', function () {
    tjmtSecFake([
        '/pessoa/consultar-documento' => Http::response(['errorNumber' => 0, 'result' => ['nome' => 'PESSOA TESTE DA SILVA', 'comparacaoDataNascimento' => false]]),
    ]);

    $r = tjmtSecConsultar(tjmtSecProvider(), 'civel', 1);

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'emitir'));
    expect($r->status)->toBe('fatal')->and($r->mensagem)->toContain('nascimento');
});

it('PDF de outra modalidade, outro CPF ou sem nome é DOCUMENTO_DIVERGENTE (fatal), nunca nada consta', function (Closure $texto) {
    tjmtSecFake([
        '/certidao/emitir-certidao-negativa' => Http::response(['sucesso' => true, 'certidao' => 'g', 'processos' => false]),
        '/certidao/obter-certidao-pdf' => Http::response('%PDF-1.4 fake', 200),
    ]);

    $r = tjmtSecConsultar(tjmtSecProvider($texto()), 'civel', 2);

    expect($r->status)->toBe('fatal')->and($r->raw['motivo'] ?? null)->toBe('DOCUMENTO_DIVERGENTE')
        ->and($r->origemRespondeu)->toBeTrue();
})->with([
    'outro tipo' => [fn () => tjmtSecTexto('proprio_2g_criminal')],
    'outro grau' => [fn () => tjmtSecTexto('proprio_1g_civel')],
    'outro CPF' => [fn () => str_replace('529.982.247-25', '111.444.777-35', tjmtSecTexto('proprio_2g_civel'))],
    'nome em branco' => [fn () => tjmtSecTexto('proprio_2g_civel_sem_nome')],
    'sem veredito' => [fn () => str_replace('NADA CONSTA', 'XXXX', tjmtSecTexto('proprio_2g_civel'))],
]);

it('sem CPF ou sem nascimento não chama a origem', function (array $params) {
    Http::fake();

    expect(tjmtSecConsultar(tjmtSecProvider(), 'civel', 1, $params)->status)->toBe('fatal');
    Http::assertNothingSent();
})->with([
    'cpf curto' => [['documento' => '123']],
    'sem nascimento' => [['birthdate' => '']],
    'cnpj' => [['documento' => '00000000000191']],
]);

it('captcha não resolvido é retry', function () {
    tjmtSecFake([]);

    expect(tjmtSecConsultar(tjmtSecProvider(token: null), 'civel', 1)->status)->toBe('retry');
});

it('origem fora do ar é retry', function () {
    Http::fake(['*' => Http::response('erro', 502)]);

    expect(tjmtSecConsultar(tjmtSecProvider(), 'civel', 1)->status)->toBe('retry');
});

it('PDF que não é PDF é retry', function () {
    tjmtSecFake([
        '/certidao/emitir-certidao-negativa-com-busca' => Http::response(['errorNumber' => 0, 'result' => ['hash' => 'h']]),
        '/documento/obter-documento' => Http::response('<html>erro</html>', 200),
    ]);

    expect(tjmtSecConsultar(tjmtSecProvider(tjmtSecTexto('proprio_1g_civel')), 'civel', 1)->status)->toBe('retry');
});

it('desligado não chama a origem', function () {
    config()->set('consultas.providers.tjmt_sec.habilitado', false);
    Http::fake();

    expect(tjmtSecConsultar(tjmtSecProvider(), 'civel', 1)->status)->toBe('retry');
    Http::assertNothingSent();
});
