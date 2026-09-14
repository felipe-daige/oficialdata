<?php

use App\Services\Consultas\ThrottleProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * A pausa entre consultas — `ThrottleProvider`.
 *
 * 🔴 **Por que ela é global, e não um `sleep` no provider.** O lock vive no CACHE (em produção,
 * `database`), então os 3 workers disputam a MESMA janela: sem isso cada processo respeitaria o
 * próprio ritmo e a origem veria 3× o combinado. Medido em 2026-09-14, 8 processos concorrentes no
 * contêiner de produção com janela de 500 ms: retornos em +0,00 · 0,50 · 1,00 · 1,50 · 2,00 · 2,50 ·
 * 3,00 · 3,50 s — espaçamento exato, deriva zero.
 *
 * ⚠️ **O contêiner de teste usa `CACHE_STORE: array`**, que é POR PROCESSO. Os testes abaixo provam
 * a janela e a aritmética; a prova de que o lock cruza processo exige o cache real e foi feita à mão
 * (harness em `assets-privados/`, ver `docs/plataforma/camada-consultas/`).
 */
it('não bloqueia provider sem rate limit (minhareceita)', function () {
    $t = new ThrottleProvider;
    $inicio = microtime(true);
    $t->aguardar('minhareceita');
    $t->aguardar('minhareceita');
    expect(microtime(true) - $inicio)->toBeLessThan(0.5);
});

it('respeita a janela mínima no infosimples', function () {
    config()->set('consultas.providers.infosimples.rate_limit_por_segundo', 5); // janela 0,2s
    $t = new ThrottleProvider;
    $inicio = microtime(true);
    $t->aguardar('infosimples');
    $t->aguardar('infosimples');
    expect(microtime(true) - $inicio)->toBeGreaterThanOrEqual(0.18);
});

it('a janela vale para TODA a fila, não só para o segundo da série', function () {
    config()->set('consultas.providers.infosimples.rate_limit_por_segundo', 10); // janela 0,1s
    $t = new ThrottleProvider;

    $inicio = microtime(true);
    for ($i = 0; $i < 5; $i++) {
        $t->aguardar('infosimples');
    }

    // 5 chamadas = 4 janelas. Se o throttle só espaçasse o par, isto passaria perto de zero.
    expect(microtime(true) - $inicio)->toBeGreaterThanOrEqual(0.38);
});

/**
 * 🔴 O e-SAJ não é protegido por CADÊNCIA — e isto é asserção, não esquecimento, para ninguém somar
 * um `rps` aqui achando que conserta algo.
 *
 * `consultas.providers.esaj` declara só `pausa_ms` (350 ms), que é um `usleep` DENTRO de um
 * processo, entre as requisições de uma mesma busca. Ele não coordena os 3 workers: sozinho,
 * deixaria três consultas simultâneas batendo no mesmo portal.
 *
 * ⚠️ E isso tem custo MEDIDO no TJSP (2026-09-14): 1 requisição serial custa 29 s; 4 simultâneas
 * custam 29 · 33 · 42 · **66 s**. Foi parte do que encostava a fonte no antigo teto de 60 s.
 *
 * ✅ **O conserto veio em 2026-09-14, e NÃO foi um rps:** `EsajProvider::comPortalExclusivo()`
 * serializa UMA busca por vez em cada PORTAL (lock por host, valendo entre os 3 workers). Um
 * `rate_limit_por_segundo` aqui teria a aparência do conserto sem o efeito — ele espaça o INÍCIO
 * das chamadas, e com buscas de dezenas de segundos isso deixa três em voo assim mesmo. Somado a
 * isso, a chave do throttle é por PROVIDER e o `esaj` atende 12 tribunais: um teto único faria o
 * TJAL esperar o TJSP à toa. Ver `EsajPortalExclusivoTest`.
 */
it('o e-SAJ segue SEM rps — quem o protege é o portão por portal, não cadência', function () {
    $config = (array) require base_path('config/consultas.php');
    $esaj = $config['providers']['esaj'];

    expect($esaj['rate_limit_por_segundo'] ?? null)->toBeNull('Se ganhou rps, releia o docblock: a chave é por PROVIDER e serializaria os 12 tribunais. O teto dele é o portão por portal.')
        ->and($esaj['portal_exclusivo'] ?? false)->toBeTrue('O portão por portal é o que substitui o rps aqui — sem ele a origem fica sem teto nenhum.')
        ->and($esaj['pausa_ms'] ?? 0)->toBeGreaterThan(0, 'A pausa dentro da busca continua sendo educação com origem pública.');

    // O throttle é no-op para ele: não custa tempo nenhum.
    $t = new ThrottleProvider;
    $inicio = microtime(true);
    $t->aguardar('esaj');
    $t->aguardar('esaj');
    expect(microtime(true) - $inicio)->toBeLessThan(0.2);
});

/**
 * 🔴 O PRECIPÍCIO do lock, medido em 2026-09-14 — e a folga que nos separa dele.
 *
 * `aguardar()` segura o lock DURANTE a espera, então o enésimo da fila leva ~(n-1) × janela só para
 * ADQUIRIR. O `block(10)` desiste em 10 s e lança `LockTimeoutException` — que ninguém captura no
 * caminho principal (`ProcessarConsultaJob::consultarFonte`), então ela derrubaria o job de uma
 * consulta JÁ PAGA. Stress real com 15 processos e janela de 1 s: 12 passaram, **3 estouraram** em
 * ~10 s, exatamente onde a conta manda.
 *
 * Tolerância = 10 s / janela + 1 = **10 × rps + 1** chamadas concorrentes.
 *
 * Hoje a concorrência real é 3 (três workers, um `queue:work` cada, e nenhum controller chama o
 * throttle de forma síncrona), contra 11 tolerados na InfoSimples: a falha NÃO é alcançável. Este
 * teste existe para o dia em que alguém escalar worker ou baixar um `rps` — aí ele cai antes da
 * produção, e o comentário explica o porquê.
 */
it('🔴 todo rate limit configurado tolera mais concorrência do que a real', function () {
    // Concorrência real = 3 workers. A margem cobre escalar para o dobro sem susto.
    $margem = 8;

    $config = (array) require base_path('config/consultas.php');

    foreach ($config['providers'] as $nome => $provider) {
        $rps = (float) ($provider['rate_limit_por_segundo'] ?? 0);

        if ($rps <= 0) {
            continue; // sem teto: não há fila, não há precipício
        }

        $toleradas = (int) floor(10 * $rps) + 1;

        expect($toleradas)->toBeGreaterThanOrEqual(
            $margem,
            "O provider `{$nome}` está a {$rps} req/s: a partir de {$toleradas} chamadas concorrentes ".
            'o `block(10)` lança LockTimeoutException e derruba o job de uma consulta já paga. '.
            'Suba o rps, ou trate a exceção em `ThrottleProvider::aguardar()`.'
        );
    }
});

/**
 * 🔴 Fila cheia CEDE a pausa — nunca derruba a consulta (2026-09-14).
 *
 * Era o único caminho do motor em que uma espera terminava em EXCEÇÃO: a `LockTimeoutException`
 * subia por `ProcessarConsultaJob::consultarFonte` (cujo laço de fontes não tem `try`) e matava o
 * job de uma consulta JÁ PAGA. Agora ele segue sem a pausa e registra.
 *
 * ⚠️ Furar a cadência é o mal MENOR de propósito: a origem responde a isso com código que já
 * sabemos tratar (`retry`, com auto-retry e estorno), enquanto o job morto não entrega nem devolve.
 * É a mesma escolha do portão por portal do e-SAJ — os dois mecanismos de espera degradam igual.
 */
it('🔴 fila cheia não derruba consulta paga: segue sem a pausa e registra', function () {
    Log::spy();
    config()->set('consultas.providers.infosimples.rate_limit_por_segundo', 1);
    // Fila curta: o que se mede é a REGRA (cede e segue), não o relógio. Com o teto real de 10 s
    // cada um destes testes gastaria 10 s da suíte para provar a mesma coisa.
    config()->set('consultas.throttle.espera_fila_s', 1);

    // Alguém já segura o lock e não vai soltar dentro da janela de espera.
    $ocupado = Cache::lock('consultas:throttle:infosimples:lock', 30);
    expect($ocupado->get())->toBeTrue();

    $inicio = microtime(true);
    // Sem o conserto isto lançaria LockTimeoutException.
    (new ThrottleProvider)->aguardar('infosimples');
    $gasto = microtime(true) - $inicio;

    Log::shouldHaveReceived('warning')->withArgs(
        fn ($msg, $ctx = []) => $msg === 'throttle: fila cheia, consulta seguiu SEM a pausa'
            && ($ctx['provider'] ?? '') === 'infosimples'
    )->once();

    // Esperou a fila e desistiu — não passou direto nem ficou preso para sempre.
    expect($gasto)->toBeLessThan(9.0)
        ->and($gasto)->toBeGreaterThanOrEqual(0.5, 'cedeu sem sequer tentar a fila');

    $ocupado->release();
});

it('quem cedeu a pausa NÃO libera o lock de quem estava na frente', function () {
    config()->set('consultas.providers.infosimples.rate_limit_por_segundo', 1);
    config()->set('consultas.throttle.espera_fila_s', 1);

    $ocupado = Cache::lock('consultas:throttle:infosimples:lock', 30);
    $ocupado->get();

    (new ThrottleProvider)->aguardar('infosimples');

    // Liberar lock alheio deixaria dois processos espaçando contra a mesma janela.
    expect(Cache::lock('consultas:throttle:infosimples:lock', 5)->get())
        ->toBeFalse('a pausa foi destrancada por quem não a trancou');

    $ocupado->release();
});
