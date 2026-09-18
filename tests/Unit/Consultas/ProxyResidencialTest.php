<?php

use App\Services\Consultas\Cndt\CndtOrigem;
use App\Services\Rpa\EstadoLeitura;
use App\Support\ProxyResidencial;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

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

/**
 * Nó residencial ruim não pode virar veredito sobre a origem: era isso que abria o disjuntor e
 * tirava a CNDT do catálogo por 10 min enquanto a origem respondia normalmente.
 */
it('repete o desafio trocando de no quando o transporte falha', function () {
    configurarProxy();
    config(['rpa.cndt.via_proxy_residencial' => true, 'rpa.cndt.tentativas_transporte' => 3]);

    $voltas = 0;
    Http::fake(function () use (&$voltas) {
        $voltas++;
        if ($voltas < 3) {
            throw new ConnectionException('504 do proxy');
        }

        return Http::response(['token' => 'tok', 'imagem' => 'jpeg'], 200);
    });

    $origem = new CndtOrigem;
    $resultado = $origem->desafio();

    expect($voltas)->toBe(3);
    expect($resultado['estado'])->toBe(EstadoLeitura::SUCESSO->value);
    expect($resultado['token'])->toBe('tok');
});

it('a emissao sai pelo no que SERVIU o desafio, nao pelo primeiro tentado', function () {
    configurarProxy();
    config(['rpa.cndt.via_proxy_residencial' => true, 'rpa.cndt.tentativas_transporte' => 3]);

    $voltas = 0;
    Http::fake(function () use (&$voltas) {
        $voltas++;
        if ($voltas === 1) {
            throw new ConnectionException('504 do proxy');
        }

        return Http::response(['token' => 'tok', 'imagem' => 'jpeg'], 200);
    });

    $origem = new CndtOrigem;
    $origem->desafio();

    $no = (new ReflectionProperty(CndtOrigem::class, 'no'))->getValue($origem);
    expect($no)->toBe(1);

    $metodo = new ReflectionMethod(CndtOrigem::class, 'http');
    $proxy = (fn () => $this->options)->call($metodo->invoke($origem, 30))['proxy'];
    expect($proxy)->toContain('_session-');
});

it('desiste com ORIGEM_INALCANCAVEL depois de esgotar as voltas', function () {
    configurarProxy();
    config(['rpa.cndt.via_proxy_residencial' => true, 'rpa.cndt.tentativas_transporte' => 2]);

    $voltas = 0;
    Http::fake(function () use (&$voltas) {
        $voltas++;
        throw new ConnectionException('504 do proxy');
    });

    $resultado = (new CndtOrigem)->desafio();

    expect($voltas)->toBe(2);
    expect($resultado['estado'])->not->toBe(EstadoLeitura::SUCESSO->value);
    expect($resultado['codigo'])->toBe('ORIGEM_INALCANCAVEL');
});

/**
 * A tabela de quem vai direto e quem vai pelo proxy é MEDIDA. Este teste não prova a medição —
 * prova que ninguém a alterou sem querer. Trocar de servidor invalida a medida inteira: refazer,
 * e só então mexer aqui.
 *
 * Levantada em 2026-09-06 com número INEXISTENTE (a origem devolve `400`/`204` e nada é cobrado) e
 * **remedida em 2026-09-14 com processo REAL de cada TRT**, tirado do DJEN do dia: 19 dos 22
 * entregaram a ficha. Sondar com número que não existe prova que a PORTA abre; só o processo real
 * prova que ela entrega — e foi a diferença entre as duas rodadas que moveu o TRT15.
 *
 * 🔴 **TRT15 saiu da lista dos diretos.** Em 3 processos e nos 2 graus, direto ele responde em
 * 0,1 s com "o PJe não entregou o código de confirmação" — não serve o desafio do captcha; pelo
 * proxy, o mesmo processo devolve 48 movimentações até o dia. Ele estava aqui desde a rodada de
 * número inexistente, que não exercita o captcha.
 *
 * ⚠️ O TRT23 continua declarado DIRETO e isso está certo — o que mudou nele foi outra coisa: a
 * origem pôs o desafio anti-robô do Anubis na frente da API, e as duas fontes dele saíram da
 * venda (`advocacia.fontes_em_manutencao`). Rota de saída e decisão comercial são eixos
 * diferentes, e misturá-los aqui esconderia a volta dele.
 */
it('o gate de proxy do PJe reflete a medicao por tribunal', function () {
    $portais = config('consultas.providers.pje_consulta_api.portais');

    foreach ([6, 8, 9, 10, 11, 16, 18, 20, 23, 24] as $t) {
        expect($portais["trt{$t}"]['via_proxy_residencial'] ?? true)
            ->toBeFalse("TRT{$t} foi medido acessível DIRETO — não deveria pagar proxy");
    }

    // 403 direto na API (2,4,5,7,13,14,17,21,22) + ambíguos (1 = 202, 19 = 405) + o 15, que
    // responde direto mas não serve o captcha (remedido em 2026-09-14).
    // Ausência da chave é o default `true`, que é o lado seguro.
    foreach ([1, 2, 4, 5, 7, 13, 14, 15, 17, 19, 21, 22] as $t) {
        expect($portais["trt{$t}"]['via_proxy_residencial'] ?? true)
            ->toBeTrue("TRT{$t} não foi provado direto — tem de continuar no proxy");
    }
});
