<?php

use App\Services\Consultas\ComprovanteArquivador;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Origem que fala API, não tela: Portal da Transparência (CGU).
 *
 * A evidência bruta existe do mesmo jeito — o payload que chegou — mas ela NÃO é uma página de
 * portal, e tratá-la como se fosse produz dois defeitos silenciosos:
 *
 *   1. arquivo `.html` contendo JSON: o acervo do cliente passa a mentir sobre o próprio conteúdo,
 *      e quem abrir o comprovante para conferir vê um arquivo que o navegador não sabe renderizar;
 *   2. captura de tela do JSON: a blade legenda a imagem como "a tela da origem como ela aparece",
 *      o que afirmaria a existência de uma tela que nunca existiu — além de gastar chromium por
 *      página para fotografar texto que já está no PDF.
 *
 * Contexto: as 4 fontes da CGU migraram para a API oficial em 2026-09-04 e saíram sem procedência
 * nenhuma (lote 565). A correção emite `corpo` + `formato: 'json'`; estes casos prendem o efeito.
 */
beforeEach(function () {
    Storage::fake('local');
    config()->set('consultas.comprovantes.arquivar', true);
    config()->set('consultas.comprovantes.paginas_origem.arquivar', true);
});

it('arquiva payload de API com extensão .json, não .html', function () {
    $json = json_encode([['id' => 1, 'tipoSancao' => ['descricaoPortal' => 'Suspensão']]]);

    $arquivo = app(ComprovanteArquivador::class)
        ->arquivarPaginaOrigem($json, 1, 'Ceis 26427482000154 pagina 1', 'json');

    expect($arquivo)->not->toBeNull()
        ->and($arquivo['path'])->toEndWith('.json')
        ->and(Storage::disk('local')->get($arquivo['path']))->toBe($json);
});

it('mantém .html como padrão para a origem raspada', function () {
    $arquivo = app(ComprovanteArquivador::class)
        ->arquivarPaginaOrigem('<html><body>tela</body></html>', 1, 'Siam 1 pagina 1');

    expect($arquivo['path'])->toEndWith('.html');
});

/** Formato desconhecido cai em `html` — extensão inventada não vira arquivo no acervo do cliente. */
it('formato fora do vocabulário não vira extensão nova', function () {
    $arquivo = app(ComprovanteArquivador::class)
        ->arquivarPaginaOrigem('conteudo', 1, 'Fonte X pagina 1', 'sh');

    expect($arquivo['path'])->toEndWith('.html');
});

/**
 * O byte arquivado tem de ser IDÊNTICO ao que a origem devolveu: é dele que sai o SHA-256 impresso
 * no comprovante, e qualquer reformatação (pretty-print, reencode) quebraria a conferência.
 */
it('arquiva o payload sem reformatar', function () {
    $cru = '[{"b":2,"a":1}]';

    $arquivo = app(ComprovanteArquivador::class)->arquivarPaginaOrigem($cru, 1, 'Ceis pagina 1', 'json');

    expect(Storage::disk('local')->get($arquivo['path']))->toBe($cru)
        ->and(hash('sha256', Storage::disk('local')->get($arquivo['path'])))->toBe(hash('sha256', $cru));
});

/**
 * A trava da imagem, no job que a produz. O `ProcessarConsultaJob` já não despacha o job quando não
 * há tela, mas `CapturarTelaOrigemJob` é reenfileirável (`release(15)` quando o resultado ainda não
 * fechou) e uma fonte com procedência MISTA — origem raspada + origem de API — chegaria até aqui.
 */
it('não fotografa página de API, mesmo se o job for despachado', function () {
    $job = new App\Jobs\CapturarTelaOrigemJob(
        loteId: 1, alvoTipo: 'participante', alvoId: 1, chaveFonte: 'ceis',
        userId: 1, rotulo: 'Ceis', documento: '26427482000154', alvoNome: 'AGIL LTDA',
    );

    $paginas = (function (array $bloco) {
        $m = new ReflectionMethod($this, 'paginasParaCapturar');
        $m->setAccessible(true);

        return $m->invoke($this, $bloco, '26427482000154');
    })->call($job, [
        'origem_paginas' => [
            ['arquivo' => 'comprovantes/1/a.json', 'formato' => 'json', 'url' => 'https://api.cgu/ceis'],
            ['arquivo' => 'comprovantes/1/b.html', 'formato' => 'html', 'url' => 'https://portal/tela'],
            // Sem `formato`: a origem raspada não o emite, e o default tem de continuar sendo tela.
            ['arquivo' => 'comprovantes/1/c.html', 'url' => 'https://portal/tela2'],
        ],
    ]);

    expect($paginas)->toHaveCount(2)
        ->and(array_column($paginas, 'arquivo'))
        ->toBe(['app/private/comprovantes/1/b.html', 'app/private/comprovantes/1/c.html']);
});
