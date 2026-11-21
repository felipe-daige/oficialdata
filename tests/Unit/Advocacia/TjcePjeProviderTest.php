<?php

use App\Services\Consultas\Providers\TjcePjeProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/*
 * PJe 1.x do TJCE, só por número, 1º e 2º grau. O mesmo núcleo do PJe do TJMG
 * (`PjeLegadoPorNumeroProvider`); os erros de origem são cobertos em TjmgPjeProviderTest.
 * Fixtures: HTML real de 2026-10-23 (`3036376-49.2024.8.06.0001` no 1º grau e a apelação no 2º),
 * nomes de partes e advogados trocados por fictícios. Contrato: docs/provedores/tjce/pje.md.
 */

if (! function_exists('tjcePjeFixture')) {
    function tjcePjeFixture(string $nome): string
    {
        return file_get_contents(base_path('tests/Fixtures/TjcePje/'.$nome));
    }
}

if (! function_exists('tjcePjePosts')) {
    function tjcePjePosts(): Illuminate\Support\Collection
    {
        return collect(Http::recorded())->map(fn ($par) => $par[0])->filter(fn ($r) => $r->method() === 'POST')->values();
    }
}

beforeEach(function () {
    config(['consultas.providers.tjce_pje.habilitado' => true, 'consultas.providers.tjce_pje.pausa_retentativa_ms' => 0,
        'consultas.providers.tjce_pje.pausa_entre_requisicoes_ms' => 0]);
    Http::preventStrayRequests();
});

it('1º grau: acha o número e lê a ficha inteira, paginada em seis páginas', function () {
    $seq = Http::fakeSequence()->push(tjcePjeFixture('formulario-1g.html'))->push(tjcePjeFixture('relacao-numero-1g.html'));
    foreach (range(1, 6) as $pagina) {
        $seq->push(tjcePjeFixture("ficha-1g-p{$pagina}.html"));
    }

    $r = app(TjcePjeProvider::class)->consultar('tjce-pje/primeiro-grau', ['processo' => '30363764920248060001']);
    $p = $r->raw['data'][0]['processos'][0] ?? [];

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.0)
        ->and($p['processo'])->toBe('3036376-49.2024.8.06.0001')
        ->and($p['grau'])->toBe(1)
        ->and($p['sistema_origem'])->toBe('PJe')
        ->and($p['classe'])->toBe('PROCEDIMENTO COMUM CÍVEL (7)')
        ->and($p['vara'])->toBe('7ª Vara da Fazenda Pública da Comarca de Fortaleza')
        ->and($p['ultimas_movimentacoes'])->toHaveCount(89)
        ->and($p['ultimas_movimentacoes'][0])->toBe(['data' => '29/09/2026 07:56:23', 'movimento' => 'Remetidos os Autos (em grau de recurso) para Instância Superior'])
        ->and($p['ativo'])->toContain('EMPRESA EXEMPLO S/A')
        ->and($p['passivo'])->toContain('ESTADO DO CEARA');

    $post = tjcePjePosts()->first();
    expect($post['fPP:numProcesso-inputNumeroProcessoDecoration:numProcesso-inputNumeroProcesso'])->toBe('3036376-49.2024.8.06.0001')
        ->and($post['fPP:j_id244'])->toBe('fPP:j_id244')
        ->and($post->url())->toStartWith('https://pje-consulta.tjce.jus.br/pje1grau/ConsultaPublica/listView.seam;jsessionid=');
});

it('2º grau: o recurso mantém o número e é lido no pje2grau', function () {
    Http::fakeSequence()->push(tjcePjeFixture('formulario-2g.html'))->push(tjcePjeFixture('relacao-numero-2g.html'))
        ->push(tjcePjeFixture('ficha-2g.html'));

    $r = app(TjcePjeProvider::class)->consultar('tjce-pje/segundo-grau', ['processo' => '30363764920248060001']);
    $p = $r->raw['data'][0]['processos'][0] ?? [];

    expect($r->status)->toBe('sucesso')
        ->and($p['grau'])->toBe(2)
        ->and($p['classe'])->toBe('APELAÇÃO CÍVEL (198)')
        ->and($p['vara'])->toBe('3º Gabinete da 2ª Câmara de Direito Público')
        ->and($p['ultimas_movimentacoes'])->toHaveCount(8)
        ->and($p['ultimas_movimentacoes'][0])->toBe(['data' => '13/10/2026 16:16:42', 'movimento' => 'Conclusos para decisão'])
        ->and(tjcePjePosts()->first()->url())->toStartWith('https://pje-consulta.tjce.jus.br/pje2grau/ConsultaPublica/listView.seam;jsessionid=');
});

it('conexão que cai no meio da paginação repete só aquela página, não a ficha inteira', function () {
    // Medido em 2026-10-23 no `0251402-28.2022` (126 atos, 10 páginas): o TJCE derruba a conexão TLS
    // de vez em quando ("unexpected eof"), e reler a ficha inteira a cada queda falhava as três vezes.
    $seq = Http::fakeSequence()->push(tjcePjeFixture('formulario-1g.html'))->push(tjcePjeFixture('relacao-numero-1g.html'))
        ->push(tjcePjeFixture('ficha-1g-p1.html'))->push(tjcePjeFixture('ficha-1g-p2.html'))
        ->pushResponse(Http::failedConnection('OpenSSL SSL_read: unexpected eof while reading'));
    foreach (range(3, 6) as $pagina) {
        $seq->push(tjcePjeFixture("ficha-1g-p{$pagina}.html"));
    }

    $r = app(TjcePjeProvider::class)->consultar('tjce-pje/primeiro-grau', ['processo' => '30363764920248060001']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['processos'][0]['ultimas_movimentacoes'])->toHaveCount(89)
        // formulário, relação, 6 páginas da ficha e UMA repetição.
        ->and(Http::recorded())->toHaveCount(9);
});

it('a repetição por queda de conexão fica no log, com o tempo da tentativa e sem a sessão', function () {
    // TJMG, 27/10/2026: uma leitura de 1,8 s levou 162,8 s, e nada dizia se foi requisição presa até o
    // limite de 60 s e repetida ou portal só lento — a decisão de mexer no limite depende disso.
    Log::spy();
    $seq = Http::fakeSequence()->push(tjcePjeFixture('formulario-1g.html'))->push(tjcePjeFixture('relacao-numero-1g.html'))
        ->push(tjcePjeFixture('ficha-1g-p1.html'))->push(tjcePjeFixture('ficha-1g-p2.html'))
        ->pushResponse(Http::failedConnection('cURL error 28: Operation timed out after 60001 milliseconds'));
    foreach (range(3, 6) as $pagina) {
        $seq->push(tjcePjeFixture("ficha-1g-p{$pagina}.html"));
    }

    app(TjcePjeProvider::class)->consultar('tjce-pje/primeiro-grau', ['processo' => '30363764920248060001']);

    Log::shouldHaveReceived('warning')->once()->with('pje.transporte.queda', Mockery::on(fn (array $c) => $c['portal'] === 'TJCE — PJe 1º grau'
        && $c['tentativa'] === 1 && $c['de'] === 3 && $c['curl'] === 28 && is_float($c['segundos'])
        && str_ends_with($c['caminho'], '/listView.seam') && ! str_contains(json_encode($c), 'jsessionid')));
});

it('número que o PJe do TJCE não tem é nao_encontrado', function () {
    Http::fakeSequence()->push(tjcePjeFixture('formulario-1g.html'))->push(tjcePjeFixture('relacao-vazia-1g.html'));

    $r = app(TjcePjeProvider::class)->consultar('tjce-pje/primeiro-grau', ['processo' => '30999910020248060001']);

    expect($r->status)->toBe('nao_encontrado')->and(tjcePjePosts())->toHaveCount(1);
});

it('não busca por documento nem número de outro tribunal, e desligada não sai para a rede', function (array $params, string $slug, bool $habilitado) {
    config(['consultas.providers.tjce_pje.habilitado' => $habilitado]);
    Http::fake();

    $r = app(TjcePjeProvider::class)->consultar($slug, $params);

    expect($r->status)->toBe('fatal')->and(Http::recorded())->toHaveCount(0);
})->with([
    // Desde 13/11/2026 o 1º grau busca por documento (TjcePjeDocumentoTest); o 2º grau segue só por número.
    'CNPJ no 2º grau' => [['documento' => '07954480000179'], 'tjce-pje/segundo-grau', true],
    'número do TJMG' => [['processo' => '50016511520268130460'], 'tjce-pje/primeiro-grau', true],
    'slug do TJMG' => [['processo' => '30363764920248060001'], 'tjmg-pje/primeiro-grau', true],
    'desligada' => [['processo' => '30363764920248060001'], 'tjce-pje/primeiro-grau', false],
]);
