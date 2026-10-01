<?php

use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * 🔴 TJSP 1º grau — a trilha passou a vir SOB DEMANDA (medido em 2026-10-01).
 *
 * Entre 30/09 e 01/10 o `show.do` do `cpopg` deixou de trazer as movimentações: a ficha vem com o
 * botão "Exibir movimentações" e um `containerMovimentacoes` vazio, e a lista mora em
 * `carregarMovimentacoesAjax.do?processo.codigo=…`, de 5 em 5, com paginação por cursor (input
 * `cursorMovimentacoesPaginado` na 1ª página, linha `trCursorMovimentacoes` nas seguintes). Sem
 * isto o monitoramento do TJSP gravava zero movimentações e cobrava a verificação.
 *
 * Fixtures = HTML REAL do processo `1003480-75.2024.8.26.0115`, capturado em 2026-10-01. A última
 * página é a 2ª real com a linha do cursor removida (é o que a origem serve quando acabou).
 * Estudo: docs/produtos/monitoramento-processos/estudo-cobertura-e-fila.md §achado 1.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', 'https://esaj.test');
    config()->set('consultas.providers.esaj.pausa_ms', 0);
    config()->set('consultas.providers.esaj.max_fichas', 25);
});

function esajSobDemandaFixture(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Esaj/{$nome}.html"));
}

function esajSobDemandaFake(): void
{
    Http::fake(function (Request $request) {
        $url = urldecode($request->url());

        if (str_contains($url, 'carregarMovimentacoesAjax.do')) {
            return Http::response(esajSobDemandaFixture(
                str_contains($url, 'cursor=') ? 'tjsp_cpopg_movimentacoes_ultima_pagina' : 'tjsp_cpopg_movimentacoes_pagina1'
            ));
        }

        if (str_contains($url, 'cbPesquisa=DOCPARTE')) {
            return Http::response(esajSobDemandaFixture('tjsp_cpopg_relacao'));
        }

        return Http::response(esajSobDemandaFixture('tjsp_cpopg_ficha_movimentacoes_sob_demanda'));
    });
}

it('busca a trilha do 1º grau no AJAX, seguindo o cursor até a última página', function () {
    esajSobDemandaFake();

    $processo = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['processo' => '10034807520248260115'])
        ->raw['data'][0]['processos'][0];

    expect($processo['ultimas_movimentacoes'])->toHaveCount(10)
        ->and($processo['ultimas_movimentacoes'][0]['data'])->toBe('14/04/2026')
        ->and($processo['ultimas_movimentacoes'][0]['movimento'])->toContain('Certidão de Publicação Expedida')
        ->and($processo)->not->toHaveKey('movimentacoes_nao_servidas');

    $ajax = collect(Http::recorded())->map(fn ($par) => urldecode($par[0]->url()))
        ->filter(fn ($url) => str_contains($url, 'carregarMovimentacoesAjax.do'))->values();

    // A 1ª página pelo código do processo; a 2ª com o cursor que a 1ª entregou.
    expect($ajax)->toHaveCount(2)
        ->and($ajax[0])->toContain('processo.codigo=3700033HM0000')
        ->and($ajax[1])->toContain('cursor=TPTLUzNe5sESISGljZ96ibjQbJNX3Bc2reOhWApMojNmgYc_O3LO9TKkMX1dF9ywOJk9URCcdM9ymBulIXXVH07NQrK4vn4erg');
});

it('na relação por documento lê só as páginas recentes de cada ficha', function () {
    config()->set('consultas.providers.esaj.max_fichas', 2);
    config()->set('consultas.providers.esaj.max_paginas_movimentacao_relacao', 1);
    esajSobDemandaFake();

    $processos = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['documento' => '02558157000162'])
        ->raw['data'][0]['processos'];

    $ajax = collect(Http::recorded())->filter(fn ($par) => str_contains($par[0]->url(), 'carregarMovimentacoesAjax.do'));

    // 25 fichas × N páginas de 5 tornaria a busca por documento lenta demais para o portal; a
    // relação traz as 5 mais recentes por ficha, que é o que a varredura compara.
    expect($ajax)->toHaveCount(2)
        ->and($processos[0]['ultimas_movimentacoes'])->toHaveCount(5)
        ->and($processos[1]['ultimas_movimentacoes'])->toHaveCount(5);
});
