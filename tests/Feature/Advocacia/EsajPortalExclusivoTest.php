<?php

use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * UMA busca por vez em cada PORTAL de tribunal — `EsajProvider::comPortalExclusivo` (2026-09-14).
 *
 * 🔴 **Por que mutex e não `rate_limit_por_segundo`.** O `ThrottleProvider` espaça o INÍCIO das
 * chamadas; cada busca do e-SAJ dura dezenas de segundos, então espaçar partidas em 350 ms ainda
 * deixa três buscas em voo. O que degrada o portal é a CONCORRÊNCIA — medido no TJSP, do host de
 * produção: 1 busca = 29 s; 4 simultâneas = 29 · 33 · 42 · **66 s**; 8 = duas recusadas na hora.
 * Com o teto antigo de 60 s, a nossa própria concorrência empurrava a fonte para fora da venda.
 *
 * ⚠️ E o portão é **best-effort de propósito**: se a fila estourar o teto, a busca SEGUE sem ele.
 * Um portão que lança derrubaria o job de uma consulta JÁ PAGA — o mesmo defeito que o stress do
 * `ThrottleProvider` encontrou. É a asserção mais importante deste arquivo.
 */
beforeEach(function () {
    Cache::flush();
    config()->set('consultas.providers.esaj.pausa_ms', 0);
    config()->set('consultas.providers.esaj.portal_exclusivo', true);
    config()->set('consultas.providers.esaj.espera_portal_s', 90);
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.tjsp.test',
        'cadernos' => ['primeiro-grau' => 'cpopg', 'segundo-grau' => 'cposg'],
        'timeout' => 120,
    ]);
    config()->set('consultas.providers.esaj.portais.tjal', [
        'url' => 'https://esaj.tjal.test',
        'cadernos' => ['primeiro-grau' => 'cpopg'],
    ]);

    Http::fake(fn () => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_sem_resultado.html'))));
});

/** O host que o portão tranca, lido do jeito que o provider lê. */
function chaveDoPortao(string $host): string
{
    return 'consultas:esaj:portal:'.$host;
}

it('tranca o portal enquanto a busca roda e devolve a vez no fim', function () {
    $provider = app(EsajProvider::class);

    // Durante a busca o lock existe; um segundo pretendente não o obteria.
    Http::fake(function () {
        expect(Cache::lock(chaveDoPortao('esaj.tjsp.test'), 5)->get())
            ->toBeFalse('o portal tinha de estar trancado DURANTE a busca');

        return Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_sem_resultado.html')));
    });

    $provider->consultar('esaj/tjsp/primeiro-grau', ['documento' => '60701190000104']);

    // E devolvida no fim: sem isto o tribunal ficaria trancado até o TTL expirar.
    expect(Cache::lock(chaveDoPortao('esaj.tjsp.test'), 5)->get())->toBeTrue();
});

it('🔴 o portão é por PORTAL: o TJAL não espera o TJSP', function () {
    // O `esaj` atende 12 tribunais. Um portão por PROVIDER faria Alagoas esperar São Paulo sem
    // nenhum motivo físico — são servidores diferentes.
    $tjsp = Cache::lock(chaveDoPortao('esaj.tjsp.test'), 30);
    expect($tjsp->get())->toBeTrue();

    $inicio = microtime(true);
    $resposta = app(EsajProvider::class)->consultar('esaj/tjal/primeiro-grau', ['documento' => '60701190000104']);

    expect(microtime(true) - $inicio)->toBeLessThan(2.0, 'o TJAL ficou preso no portão do TJSP')
        ->and($resposta->status)->not->toBe('fatal');

    $tjsp->release();
});

it('🔴 o portão CEDE em vez de derrubar consulta paga', function () {
    Log::spy();

    // Teto de fila ZERO: o pretendente desiste na hora. É o cenário de fila cheia, sem esperar 90 s
    // no teste — e o que precisa ficar provado é que a busca ACONTECE mesmo assim.
    config()->set('consultas.providers.esaj.espera_portal_s', 0);

    $ocupado = Cache::lock(chaveDoPortao('esaj.tjsp.test'), 30);
    $ocupado->get();

    $resposta = app(EsajProvider::class)->consultar('esaj/tjsp/primeiro-grau', ['documento' => '60701190000104']);

    // Nada de exceção, nada de `fatal`: a busca degrada para o comportamento de antes do portão.
    expect($resposta)->toBeInstanceOf(App\Services\Consultas\Dto\RespostaProvider::class)
        ->and($resposta->status)->not->toBe('fatal');

    Log::shouldHaveReceived('info')->withArgs(
        fn ($msg, $ctx = []) => $msg === 'e-SAJ: portão do portal cedeu por espera'
            && ($ctx['host'] ?? '') === 'esaj.tjsp.test'
    )->once();

    $ocupado->release();
});

it('quem cedeu NÃO libera o lock de quem estava lá', function () {
    // Liberar lock alheio abriria o portal para dois — o oposto do que ele existe para fazer.
    config()->set('consultas.providers.esaj.espera_portal_s', 0);

    $ocupado = Cache::lock(chaveDoPortao('esaj.tjsp.test'), 30);
    $ocupado->get();

    app(EsajProvider::class)->consultar('esaj/tjsp/primeiro-grau', ['documento' => '60701190000104']);

    expect(Cache::lock(chaveDoPortao('esaj.tjsp.test'), 5)->get())
        ->toBeFalse('o portal foi destrancado por quem não o trancou');

    $ocupado->release();
});

it('o interruptor desliga o portão sem deploy', function () {
    config()->set('consultas.providers.esaj.portal_exclusivo', false);

    $ocupado = Cache::lock(chaveDoPortao('esaj.tjsp.test'), 30);
    $ocupado->get();

    $inicio = microtime(true);
    app(EsajProvider::class)->consultar('esaj/tjsp/primeiro-grau', ['documento' => '60701190000104']);

    // Com o portão desligado a busca nem tenta o lock: passa direto, com o portal "ocupado".
    expect(microtime(true) - $inicio)->toBeLessThan(2.0);

    $ocupado->release();
});

it('slug sem portal configurado não tranca nada e continua fatal', function () {
    $resposta = app(EsajProvider::class)->consultar('esaj/naoexiste/primeiro-grau', ['documento' => '60701190000104']);

    expect($resposta->status)->toBe('fatal')
        // Nenhum lock órfão: o erro é NOSSO (slug sem host) e acontece antes do portão.
        ->and(Cache::lock(chaveDoPortao(''), 5)->get())->toBeTrue();
});

it('a config de produção declara o portão ligado e com teto de fila são', function () {
    $config = (array) require base_path('config/consultas.php');
    $esaj = $config['providers']['esaj'];

    expect($esaj['portal_exclusivo'])->toBeTrue();

    // 🔴 O teto precisa caber no orçamento do JOB, não só parecer generoso. O worker mata em 600 s
    // (`queue:work --timeout=600`) e um lote consulta VÁRIAS fontes: uma espera longa demais numa
    // fonte mataria o lote inteiro. Piso: uma busca lenta na frente (29–50 s medidos).
    expect($esaj['espera_portal_s'])->toBeGreaterThanOrEqual(60)
        ->and($esaj['espera_portal_s'])->toBeLessThanOrEqual(180);
});
