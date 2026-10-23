<?php

use App\Services\Consultas\Providers\TjmgPjeProvider;
use Illuminate\Support\Facades\Http;

/*
 * PJe 1.x do TJMG, só por número, 1º grau — o acervo que ainda não migrou para o eproc.
 * Fixtures: HTML real de 2026-10-23 (`5003496-19.2025.8.13.0460`), nomes de partes e advogados
 * trocados por fictícios. Contrato: docs/provedores/tjmg/pje.md.
 */

if (! function_exists('tjmgPjeFixture')) {
    function tjmgPjeFixture(string $nome): string
    {
        return file_get_contents(base_path('tests/Fixtures/TjmgPje/'.$nome));
    }
}

if (! function_exists('tjmgPjePosts')) {
    function tjmgPjePosts(): Illuminate\Support\Collection
    {
        return collect(Http::recorded())->map(fn ($par) => $par[0])->filter(fn ($r) => $r->method() === 'POST')->values();
    }
}

if (! function_exists('tjmgPjeFicha')) {
    /** A ficha real do migrado: página 1 (GET) e as duas páginas seguintes da trilha (slider AJAX). */
    function tjmgPjeFicha($sequencia)
    {
        return $sequencia->push(tjmgPjeFixture('ficha-migrado-p1.html'))
            ->push(tjmgPjeFixture('ficha-migrado-p2.html'))
            ->push(tjmgPjeFixture('ficha-migrado-p3.html'));
    }
}

beforeEach(function () {
    config(['consultas.providers.tjmg_pje.habilitado' => true, 'consultas.providers.tjmg_pje.pausa_retentativa_ms' => 0]);
    Http::preventStrayRequests();
});

it('acha o número no PJe do TJMG e lê a ficha inteira: polos, órgão e a trilha paginada', function () {
    tjmgPjeFicha(Http::fakeSequence()->push(tjmgPjeFixture('formulario.html'))->push(tjmgPjeFixture('relacao-numero.html')));

    $r = app(TjmgPjeProvider::class)->consultar('tjmg-pje/primeiro-grau', ['processo' => '50034961920258130460']);
    $p = $r->raw['data'][0]['processos'][0] ?? [];

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.0)
        ->and($r->billable)->toBeFalse()
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($r->raw['data'][0]['processos'])->toHaveCount(1)
        ->and($p['processo'])->toBe('5003496-19.2025.8.13.0460')
        ->and($p['grau'])->toBe(1)
        ->and($p['sistema_origem'])->toBe('PJe')
        ->and($p['classe'])->toBe('[CÍVEL] CUMPRIMENTO PROVISÓRIO DE SENTENÇA (157)')
        ->and($p['vara'])->toBe('1ª Vara Cível, Criminal e de Execuções Penais da Comarca de Ouro Fino')
        ->and($p['ultimas_movimentacoes'])->toHaveCount(32)
        ->and($p['ultimas_movimentacoes'][0])->toBe(['data' => '16/07/2026 00:34:58', 'movimento' => 'Decorrido prazo de INSTITUICAO EXEMPLO DE PAGAMENTO S.A. em 15/07/2026 23:59.'])
        ->and(end($p['ultimas_movimentacoes']))->toBe(['data' => '02/12/2025 10:27:39', 'movimento' => 'Distribuído por dependência'])
        ->and($p['movimentacoes_nao_servidas'])->toBeFalse()
        ->and($p['partes_rotulos'])->toBe(['ativo', 'passivo'])
        ->and($p['ativo'])->toContain('EMPRESA EXEMPLO COMERCIO LTDA')
        ->and($p['passivo'])->toContain('INSTITUICAO EXEMPLO DE PAGAMENTO S.A.')
        ->and($p)->not->toHaveKey('partes_colecoes');

    $post = tjmgPjePosts()->first();
    expect($post['fPP:numProcesso-inputNumeroProcessoDecoration:numProcesso-inputNumeroProcesso'])->toBe('5003496-19.2025.8.13.0460')
        ->and($post['fPP:j_id261'])->toBe('fPP:j_id261')
        ->and($post->url())->toStartWith('https://pje-consulta-publica.tjmg.jus.br/pje/ConsultaPublica/listView.seam;jsessionid=');
});

it('número que o PJe do TJMG não tem é nao_encontrado: tabela vazia, rótulo sem número e nenhuma mensagem', function () {
    Http::fakeSequence()->push(tjmgPjeFixture('formulario.html'))->push(tjmgPjeFixture('relacao-vazia.html'));

    $r = app(TjmgPjeProvider::class)->consultar('tjmg-pje/primeiro-grau', ['processo' => '50099990020268130460']);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->raw['data'][0]['processos'])->toBe([])
        ->and($r->origemRespondeu)->toBeTrue()
        ->and(tjmgPjePosts())->toHaveCount(1);
});

it('mensagem de erro na pesquisa nunca vira "não encontrado": tenta 3 vezes e devolve retry', function () {
    $falha = str_replace('<dt></dt></dl>',
        '<dt><span class="rich-messages-label">dao.sgbd.error.codeDefault Falha na transação</span></dt></dl>',
        tjmgPjeFixture('relacao-vazia.html'));
    expect($falha)->not->toBe(tjmgPjeFixture('relacao-vazia.html'));
    $seq = Http::fakeSequence();
    foreach (range(1, 3) as $_) {
        $seq->push(tjmgPjeFixture('formulario.html'))->push($falha);
    }

    $r = app(TjmgPjeProvider::class)->consultar('tjmg-pje/primeiro-grau', ['processo' => '50099990020268130460']);

    expect($r->status)->toBe('retry')
        ->and($r->origemRespondeu)->toBeNull()
        ->and($r->mensagem)->not->toContain('jsessionid')
        ->and(tjmgPjePosts())->toHaveCount(3);
});

it('captcha religado na origem: não posta a pesquisa e devolve retry', function () {
    $religado = str_replace('if (false) {', 'if (true) {', tjmgPjeFixture('formulario.html'));
    expect($religado)->not->toBe(tjmgPjeFixture('formulario.html'));
    Http::fakeSequence()->push($religado)->push($religado)->push($religado);

    $r = app(TjmgPjeProvider::class)->consultar('tjmg-pje/primeiro-grau', ['processo' => '50034961920258130460']);

    expect($r->status)->toBe('retry')->and(tjmgPjePosts())->toHaveCount(0);
});

it('relação que devolve OUTRO número não confirma o processo pedido', function () {
    Http::fakeSequence()->push(tjmgPjeFixture('formulario.html'))->push(tjmgPjeFixture('relacao-numero.html'));

    $r = app(TjmgPjeProvider::class)->consultar('tjmg-pje/primeiro-grau', ['processo' => '50016511520268130460']);

    expect($r->status)->toBe('retry');
});

it('não busca por documento nem número de outro tribunal, e desligada não sai para a rede', function (array $params, string $slug, bool $habilitado) {
    config(['consultas.providers.tjmg_pje.habilitado' => $habilitado]);
    Http::fake();

    $r = app(TjmgPjeProvider::class)->consultar($slug, $params);

    expect($r->status)->toBe('fatal')->and(Http::recorded())->toHaveCount(0);
})->with([
    'CNPJ' => [['documento' => '02158163000107'], 'tjmg-pje/primeiro-grau', true],
    'número do TJBA' => [['processo' => '80230363220228050001'], 'tjmg-pje/primeiro-grau', true],
    'slug de outro grau' => [['processo' => '50034961920258130460'], 'tjmg-pje/segundo-grau', true],
    'desligada' => [['processo' => '50034961920258130460'], 'tjmg-pje/primeiro-grau', false],
]);
