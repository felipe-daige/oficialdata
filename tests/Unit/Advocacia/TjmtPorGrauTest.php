<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjmtProcessosPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmtProcessosSegundoGrauFonte;
use App\Services\Consultas\Providers\TjmtConsultaProcessualProvider;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Support\Facades\Http;

/*
 * TJMT separado por grau (Felipe, 01/12/2026: consultas sempre separadas em 1º e 2º grau, cada uma
 * cobrada). A Consulta Processual do TJMT não filtra grau (o SPA só tem número, parte, OAB, comarca
 * e ano; medido em 02/12/2026), então a página de um grau lê uma JANELA fixa de páginas da origem e
 * fica com os itens do grau. A combinada segue como motor interno (monitoramento, vigilância, OAB).
 */

beforeEach(function () {
    config()->set('consultas.providers.tjmt_consulta', [
        'habilitado' => true,
        'url' => 'https://tjmt.test/consultaprocessual',
        'origem' => 'https://consultaprocessual.tjmt.test',
        'timeout' => 5,
        'max_fichas' => 60,
        'paginas_maximas' => 166,
        'pausa_ms' => 0,
        'busca_por_oab' => false,
        'janela_por_grau' => 3,
    ]);
    Http::preventStrayRequests();
});

if (! function_exists('tjmtGrauFixture')) {
    function tjmtGrauFixture(string $nome): array
    {
        return json_decode(file_get_contents(base_path("tests/Fixtures/Tjmt/{$nome}.json")), true);
    }
}

if (! function_exists('tjmtGrauItem')) {
    /** Item da relação com número próprio; o 1º grau alterna PJe (1) e Apolo (0), como na origem. */
    function tjmtGrauItem(int $i, int $grau): array
    {
        $base = tjmtGrauFixture('busca_documento_bb')['itens'][0];

        return [
            'numeroUnico' => sprintf('%07d', $i).'2020248110041',
            'codigoProcesso' => (string) (1000 + $i),
            'idGrauJurisdicao' => $grau === 2 ? 2 : ($i % 2 === 0 ? 1 : 0),
            'idSistema' => $grau === 2 ? 2 : ($i % 2 === 0 ? 1 : 5),
            'segredo' => false,
        ] + $base;
    }
}

if (! function_exists('tjmtGrauFakeRelacao')) {
    /** Relação paginada por Skip/Take; a ficha devolve o grau e o sistema do próprio item. */
    function tjmtGrauFakeRelacao(array $itens): void
    {
        $porNumero = [];
        foreach ($itens as $item) {
            $porNumero[$item['numeroUnico']][] = $item;
        }

        Http::fake(function ($request) use ($itens, $porNumero) {
            $caminho = (string) parse_url($request->url(), PHP_URL_PATH);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);

            if (str_ends_with($caminho, '/ProcessosJudiciais/v2')) {
                $lista = isset($q['numeroUnico']) ? ($porNumero[$q['numeroUnico']] ?? []) : $itens;
                $pagina = array_slice($lista, (int) $q['Skip'], (int) $q['Take']);

                return Http::response(['pagina' => 1, 'totalPaginas' => 1, 'totalRegistros' => count($lista),
                    'itens' => $pagina === [] ? null : $pagina]);
            }

            if (preg_match('#/ProcessosJudiciais/(\d{20})/(\d+)$#', $caminho, $m)) {
                $item = collect($porNumero[$m[1]] ?? [])->firstWhere('codigoProcesso', $m[2]);

                return $item === null ? Http::response('', 404) : Http::response(['numeroUnico' => $m[1], 'codigoProcesso' => $m[2],
                    'idGrauJurisdicao' => $item['idGrauJurisdicao'], 'idSistema' => $item['idSistema']] + tjmtGrauFixture('detalhe_agravo'));
            }

            return Http::response('', 404);
        });
    }
}

if (! function_exists('tjmtGrauSkips')) {
    /** @return list<int> */
    function tjmtGrauSkips(): array
    {
        return collect(Http::recorded())
            ->map(fn ($par) => $par[0]->url())
            ->filter(fn (string $url) => str_contains($url, '/ProcessosJudiciais/v2'))
            ->map(function (string $url) {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

                return (int) $q['Skip'];
            })->values()->all();
    }
}

it('lê a janela de páginas da origem e fica só com o grau pedido', function () {
    $itens = array_map(fn (int $i) => tjmtGrauItem($i, $i % 2 === 0 ? 1 : 2), range(1, 150));
    tjmtGrauFakeRelacao($itens);

    $r = (new TjmtConsultaProcessualProvider)->consultar('tjmt/consulta-processual/primeiro-grau', ['documento' => '00000000000191']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and(tjmtGrauSkips())->toBe([0, 60, 120])
        ->and(array_unique(array_column($d['processos'], 'grau')))->toBe([1])
        ->and($d['processos'])->toHaveCount(75)
        ->and($d['total_encontrado'])->toBe(75)
        ->and($d['total_origem'])->toBe(150)
        ->and($d['pagina_atual'])->toBe(1)
        ->and($d['paginas'])->toBe(1)
        ->and($d['fichas_truncadas'])->toBe(15)
        ->and($d['grau'])->toBe(1);
    // Ficha só de item do grau: o 2º grau não gasta tempo de origem na consulta do 1º.
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/ProcessosJudiciais/0000001'));
});

it('para de ler quando a relação acaba antes da janela', function () {
    tjmtGrauFakeRelacao(array_map(fn (int $i) => tjmtGrauItem($i, 2), range(1, 10)));

    $r = (new TjmtConsultaProcessualProvider)->consultar('tjmt/consulta-processual/segundo-grau', ['documento' => '00000000000191']);

    expect(tjmtGrauSkips())->toBe([0])
        ->and($r->raw['data'][0]['processos'])->toHaveCount(10)
        ->and($r->raw['data'][0]['paginas'])->toBe(1);
});

it('a página N do grau é a N-ésima janela fixa da origem', function () {
    tjmtGrauFakeRelacao(array_map(fn (int $i) => tjmtGrauItem($i, 2), range(1, 400)));

    $r = (new TjmtConsultaProcessualProvider)->consultar('tjmt/consulta-processual/segundo-grau', ['documento' => '00000000000191', 'pagina' => 2]);
    $d = $r->raw['data'][0];

    // 400 itens = 7 páginas de 60 na origem = 3 janelas de 3.
    expect(tjmtGrauSkips())->toBe([180, 240, 300])
        ->and($d['pagina_atual'])->toBe(2)
        ->and($d['paginas'])->toBe(3);
});

it('janela sem o grau, com relação a seguir, não afirma nada consta', function () {
    $itens = [...array_map(fn (int $i) => tjmtGrauItem($i, 2), range(1, 180)), ...array_map(fn (int $i) => tjmtGrauItem($i, 1), range(181, 200))];
    tjmtGrauFakeRelacao($itens);

    $r = (new TjmtConsultaProcessualProvider)->consultar('tjmt/consulta-processual/primeiro-grau', ['documento' => '00000000000191']);
    $bloco = (new TjmtProcessosPrimeiroGrauFonte)->normalizar($r->raw)['tjmt_processos_primeiro_grau'];

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['processos'])->toBe([])
        ->and($r->raw['data'][0]['paginas'])->toBe(2)
        ->and($bloco['status'])->toBe('Indeterminado')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['tem_mais_paginas'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('1º grau')->toContain('200');
});

it('relação inteira sem o grau é nada consta e diz o grau', function () {
    tjmtGrauFakeRelacao(array_map(fn (int $i) => tjmtGrauItem($i, 2), range(1, 5)));

    $r = (new TjmtConsultaProcessualProvider)->consultar('tjmt/consulta-processual/primeiro-grau', ['documento' => '00000000000191']);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->mensagem)->toContain('1º grau');
});

it('com mais páginas, o card diz quantos do grau vieram e o total dos dois graus', function () {
    tjmtGrauFakeRelacao(array_map(fn (int $i) => tjmtGrauItem($i, $i % 2 === 0 ? 1 : 2), range(1, 400)));

    $r = (new TjmtConsultaProcessualProvider)->consultar('tjmt/consulta-processual/segundo-grau', ['documento' => '00000000000191']);
    $bloco = (new TjmtProcessosSegundoGrauFonte)->normalizar($r->raw)['tjmt_processos_segundo_grau'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['registros'])->toHaveCount(90)
        ->and($bloco['tem_mais_paginas'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('90 processo(s) do 2º grau')->toContain('180')->toContain('400')
        ->and($bloco['registros'][0]['instancia'])->toStartWith('2º grau');
});

it('por número, a fonte de um grau traz só a instância do seu grau', function () {
    $numero = '00076201020198110004';
    $primeiro = ['numeroUnico' => $numero, 'codigoProcesso' => '11', 'idGrauJurisdicao' => 1, 'idSistema' => 1] + tjmtGrauItem(1, 1);
    $segundo = ['numeroUnico' => $numero, 'codigoProcesso' => '22', 'idGrauJurisdicao' => 2, 'idSistema' => 2] + tjmtGrauItem(2, 2);
    tjmtGrauFakeRelacao([$primeiro, $segundo]);

    $r = (new TjmtConsultaProcessualProvider)->consultar('tjmt/consulta-processual/segundo-grau', ['processo' => $numero]);

    expect($r->status)->toBe('sucesso')
        ->and(array_column($r->raw['data'][0]['processos'], 'grau'))->toBe([2])
        ->and(array_column($r->raw['data'][0]['processos'], 'codigo_processo'))->toBe(['22']);
    Http::assertNotSent(fn ($req) => str_ends_with((string) parse_url($req->url(), PHP_URL_PATH), "/{$numero}/11"));
});

it('número que só corre no outro grau é nada consta neste grau', function () {
    $numero = '00076201020198110004';
    tjmtGrauFakeRelacao([['numeroUnico' => $numero, 'codigoProcesso' => '11', 'idGrauJurisdicao' => 0, 'idSistema' => 5] + tjmtGrauItem(1, 1)]);

    $r = (new TjmtConsultaProcessualProvider)->consultar('tjmt/consulta-processual/segundo-grau', ['processo' => $numero]);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->mensagem)->toContain('2º grau');
});

it('slug desconhecido é recusado sem sair para a origem', function () {
    Http::fake();

    expect((new TjmtConsultaProcessualProvider)->consultar('tjmt/consulta-processual/terceiro-grau', ['documento' => '00000000000191'])->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('as fontes são uma por grau; o monitoramento segue na combinada, numa chamada só', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['tjmt_processos', 'tjmt_processos_primeiro_grau', 'tjmt_processos_segundo_grau']]);

    foreach ([[new TjmtProcessosPrimeiroGrauFonte, 'tjmt_processos_primeiro_grau', 'tjmt/consulta-processual/primeiro-grau', [1]],
        [new TjmtProcessosSegundoGrauFonte, 'tjmt_processos_segundo_grau', 'tjmt/consulta-processual/segundo-grau', [2]]] as [$f, $chave, $slug, $graus]) {
        expect($f->chave())->toBe($chave)->and($f->slug())->toBe($slug)->and($f->provider())->toBe('tjmt_consulta')
            ->and($f->grausAtendidos())->toBe($graus)->and($f->tribunaisAtendidos())->toBe(['8.11'])
            ->and($f->custoCreditos())->toBe(0.0)->and($f->pronta())->toBeTrue()
            // 166 páginas de 60 na origem, lidas de 3 em 3: 56 páginas de até 180 itens.
            ->and($f->paginaMaximaConsultavel())->toBe(56)->and($f->paginasPorChamada())->toBe(180);
    }

    $registro = app(FonteRegistry::class);
    expect($registro->get('tjmt_processos_primeiro_grau'))->toBeInstanceOf(TjmtProcessosPrimeiroGrauFonte::class)
        ->and($registro->get('tjmt_processos_segundo_grau'))->toBeInstanceOf(TjmtProcessosSegundoGrauFonte::class)
        ->and(app(TribunalRouter::class)->resolver('0007620-10.2019.8.11.0004', 2)?->chave())->toBe('tjmt_processos')
        ->and(app(TribunalRouter::class)->resolver('0007620-10.2019.8.11.0004', 1)?->chave())->toBe('tjmt_processos');
});

it('está publicada por grau na tela e na API; a busca nacional segue na combinada', function () {
    foreach (['tjmt_processos_primeiro_grau', 'tjmt_processos_segundo_grau'] as $chave) {
        expect(config('advocacia.fontes_publicas_liberadas'))->toContain($chave)
            ->and(config('advocacia.grupos.processual.fontes'))->toContain($chave)
            ->and(config("advocacia.catalogo_fontes.{$chave}.uf_escopo"))->toBe(['MT'])
            ->and(config("advocacia.esferas.{$chave}"))->toBe('estadual')
            ->and(config("advocacia.precos_por_plano.{$chave}.essencial"))->toBe(0.60)
            ->and(config('planos.ordinarias'))->toContain($chave)
            ->and(config("orgaos.por_fonte.{$chave}"))->toBe('tjmt')
            ->and(config("consultas.fonte_nome.{$chave}"))->not->toBeNull()
            // Busca nacional: a combinada, uma chamada (02/12/2026); a por grau fica em pendências.
            ->and(config("varredura_judicial.fontes.{$chave}"))->toBeNull();
    }
    $catalogo = app(CatalogoApisProprias::class)->todas();

    expect(config('advocacia.fontes_publicas_liberadas'))->toContain('tjmt_processos')
        ->and(config('advocacia.grupos.processual.fontes'))->not->toContain('tjmt_processos')
        ->and(config('varredura_judicial.fontes.tjmt_processos.pessoas'))->toBe(['PF', 'PJ'])
        ->and($catalogo)->toHaveKeys(['processos-tjmt-primeiro-grau', 'processos-tjmt-segundo-grau'])
        ->and($catalogo)->not->toHaveKey('processos-tjmt')
        ->and($catalogo['processos-tjmt-primeiro-grau']->chaveFonte())->toBe('tjmt_processos_primeiro_grau')
        ->and($catalogo['processos-tjmt-segundo-grau']->nome())->toContain('2º grau')
        ->and($catalogo['processos-tjmt-segundo-grau']->integravel())->toBeTrue();
});
