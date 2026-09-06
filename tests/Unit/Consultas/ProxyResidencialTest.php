<?php

use App\Services\Consultas\Cndt\CndtOrigem;
use App\Support\ProxyResidencial;

/**
 * A montagem da saída residencial é frágil de um jeito silencioso: sufixo mandado errado não dá
 * erro, dá saída em outro país — e a origem recusa igual. Estes testes fixam a forma.
 */
function configurarProxy(array $sobrepor = []): void
{
    config(['rpa.proxy_residencial' => array_merge([
        'ativo' => true,
        'host' => 'geo.iproyal.com',
        'porta' => 12321,
        'usuario' => 'usuario',
        'senha' => 'segredo',
        'tipo' => 'http',
        'pais' => 'country-br',
        'sessao_ttl' => 'lifetime-30m',
    ], $sobrepor)]);
}

it('monta a URL com pais, sessao e validade como sufixos da SENHA, nesta ordem', function () {
    configurarProxy();

    expect(ProxyResidencial::url('abc123'))
        ->toBe('http://usuario:segredo_country-br_session-abc123_lifetime-30m@geo.iproyal.com:12321');
});

it('omite o sufixo de sessao quando nao ha sessao pegajosa', function () {
    configurarProxy();

    expect(ProxyResidencial::url())
        ->toBe('http://usuario:segredo_country-br_lifetime-30m@geo.iproyal.com:12321');
});

it('nao inventa sufixo a partir de config vazia', function () {
    configurarProxy(['pais' => '', 'sessao_ttl' => '']);

    expect(ProxyResidencial::url('x'))->toBe('http://usuario:segredo_session-x@geo.iproyal.com:12321');
});

it('escapa credencial para nao quebrar a URL', function () {
    configurarProxy(['usuario' => 'user@dominio', 'senha' => 'p@ss:word']);

    expect(ProxyResidencial::url())->toContain('user%40dominio:p%40ss%3Aword_country-br');
});

it('devolve null quando desligado ou sem host/porta', function () {
    configurarProxy(['ativo' => false]);
    expect(ProxyResidencial::url('a'))->toBeNull();

    configurarProxy(['host' => '']);
    expect(ProxyResidencial::url('a'))->toBeNull();

    configurarProxy(['porta' => 0]);
    expect(ProxyResidencial::url('a'))->toBeNull();
});

/**
 * O gate da CNDT existe porque o bloqueio é do IP de saída e muda nos dois sentidos: com ele
 * desligado a fonte fala direto e não gasta banda paga.
 */
it('a CNDT so aplica o proxy quando o gate esta ligado', function () {
    configurarProxy();

    $opcoes = function (bool $gate): array {
        config(['rpa.cndt.via_proxy_residencial' => $gate]);
        $metodo = new ReflectionMethod(CndtOrigem::class, 'http');

        return (fn () => $this->options)->call($metodo->invoke(new CndtOrigem, 30));
    };

    expect($opcoes(false))->not->toHaveKey('proxy');
    expect($opcoes(true)['proxy'] ?? null)->toContain('geo.iproyal.com:12321');
});

it('a CNDT usa o MESMO no no desafio e na emissao', function () {
    configurarProxy();
    config(['rpa.cndt.via_proxy_residencial' => true]);

    $origem = new CndtOrigem;
    $metodo = new ReflectionMethod(CndtOrigem::class, 'http');
    $proxyDe = fn () => (fn () => $this->options)->call($metodo->invoke($origem, 30))['proxy'];

    expect($proxyDe())->toBe($proxyDe());
    expect($proxyDe())->not->toBe(
        (fn () => $this->options)->call($metodo->invoke(new CndtOrigem, 30))['proxy']
    );
});
