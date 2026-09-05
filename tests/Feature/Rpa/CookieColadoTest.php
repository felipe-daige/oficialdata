<?php

use App\Services\Rpa\CookieColado;

/**
 * O extrator existe porque a instrução falhou com gente de verdade (2026-08-19): pedir "copie o
 * cabeçalho Cookie no DevTools" depende de escolher a requisição certa E a seção certa do painel.
 * Cada caso abaixo é uma forma que o navegador realmente oferece copiar.
 */
it('aceita Copy as cURL com aspas simples', function () {
    $curl = "curl 'https://ridigital.org.br/PO/DefaultPO.aspx' \\\n"
        ."  -H 'accept: text/html' \\\n"
        ."  -H 'cookie: ASP.NET_SessionId=abc123; TS01=xyz' \\\n"
        ."  -H 'user-agent: Mozilla/5.0'";

    expect(CookieColado::extrair($curl)['cookie'])->toBe('ASP.NET_SessionId=abc123; TS01=xyz');
});

it('aceita Copy as cURL com -b', function () {
    expect(CookieColado::extrair("curl 'https://x' -b 'ASP.NET_SessionId=abc; a=1'")['cookie'])
        ->toBe('ASP.NET_SessionId=abc; a=1');
});

it('acha a linha cookie no meio de um bloco de headers colado', function () {
    $bloco = "Request Headers\naccept: */*\ncookie: ASP.NET_SessionId=zzz; b=2\nuser-agent: Chrome";

    expect(CookieColado::extrair($bloco)['cookie'])->toBe('ASP.NET_SessionId=zzz; b=2');
});

it('aceita o rótulo numa linha e o valor na seguinte, como o painel do Chrome quebra', function () {
    expect(CookieColado::extrair("referer\nhttps://x\ncookie\nASP.NET_SessionId=qqq; c=3")['cookie'])
        ->toBe('ASP.NET_SessionId=qqq; c=3');
});

it('aceita o valor puro', function () {
    expect(CookieColado::extrair('ASP.NET_SessionId=puro; d=4')['cookie'])->toBe('ASP.NET_SessionId=puro; d=4');
});

it('🔴 recusa headers de RESPOSTA de CDN de terceiro — o caso que aconteceu de verdade', function () {
    $colado = "https://cdn-prod.securiti.ai/consent/iab-gdpr-sdk-latest.js\nRequest Method\nGET\n"
        ."Status Code\n200 OK\nserver\nAmazonS3\nx-amz-cf-id\nP5sPn\nx-cache\nHit from cloudfront\n"
        .'user-agent
Mozilla/5.0';

    $r = CookieColado::extrair($colado);

    expect($r['cookie'])->toBeNull()
        ->and($r['erro'])->toContain('CDN')
        ->and($r['erro'])->toContain('ridigital.org.br');
});

it('🔴 recusa quando só vieram cookies de analytics — requisição errada', function () {
    $r = CookieColado::extrair('cookie: _ga=GA1.2.3; _gid=GA1.2.4; OptanonConsent=abc');

    expect($r['cookie'])->toBeNull()
        ->and($r['erro'])->toContain('analytics');
});

it('recusa vazio sem inventar erro genérico', function () {
    expect(CookieColado::extrair('   ')['erro'])->toBe('Nada foi colado.');
});

it('não vaza o valor ao listar os nomes', function () {
    expect(CookieColado::nomes('ASP.NET_SessionId=segredo; TS01=outro'))->toBe(['ASP.NET_SessionId', 'TS01']);
});

it('🔴 aceita o "Copy as cURL (cmd)" do Windows, com escape de acento circunflexo', function () {
    // Formato real do Chrome no Windows: `^"` por aspas, `^%^` por `%`, `^&` por `&`,
    // `\^"` por aspas literais dentro do valor. Sem desfazer isso, `%2f` chegaria como
    // `^%^2f` e a sessão não abriria — falha silenciosa e confusa.
    $cmd = 'curl --url ^"https://ridigital.org.br/ListagemPedidosPO.aspx^" ^'."\n"
        .'  -H ^"accept-language: pt,en;q=0.9^" ^'."\n"
        .'  -b ^"_ga=GA1.1.1; ASP.NET_SessionId=abc123def; GCILB=^\^"5246a980^\^"; '
        .'onr_ud_X=89fE^%^2fPUU^%^3d^&j1g^%^3d=OJx6^%^2b2^%^3d^" ^'."\n"
        .'  -H ^"dnt: 1^"';

    $r = \App\Services\Rpa\CookieColado::extrair($cmd);

    expect($r['erro'])->toBeNull()
        ->and($r['cookie'])->toContain('ASP.NET_SessionId=abc123def')
        // o `%` volta a ser `%`, e não `^%^`
        ->and($r['cookie'])->toContain('onr_ud_X=89fE%2fPUU%3d')
        // o `&` dentro do valor sobrevive
        ->and($r['cookie'])->toContain('&j1g%3d=OJx6%2b2%3d')
        // as aspas literais do GCILB voltam a ser aspas
        ->and($r['cookie'])->toContain('GCILB="5246a980"')
        ->and($r['cookie'])->not->toContain('^');
});

it('não confunde o cURL do bash com o do Windows', function () {
    $bash = "curl 'https://ridigital.org.br/x' -b 'ASP.NET_SessionId=zzz; a=1'";

    expect(\App\Services\Rpa\CookieColado::extrair($bash)['cookie'])->toBe('ASP.NET_SessionId=zzz; a=1');
});
