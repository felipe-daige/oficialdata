<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\Trf3PjeSegundoGrauFonte;
use App\Services\Consultas\PjeLegado\PonteNavegadorPje;
use App\Services\Consultas\Providers\PjeConsultaPublicaProvider;
use App\Services\Monitoramento\ElegibilidadeVarreduraJudicial;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/*
 * TRF3 2º grau pela consulta pública PJe 2.x (16/11/2026): a API é a do TJDFT/TRF1, mas o Akamai só
 * deixa passar navegador. Portal com `via_navegador` sai pela ponte `rpa/pje-transporte` (fetch na aba
 * do Chrome honesto). Rajada derruba o Akamai, então: uma busca por consulta, sem janela recente, uma
 * ficha e trava de ritmo. Medição em docs/provedores/trf3/smokes.md.
 */

if (! function_exists('trf3ApiProcesso')) {
    function trf3ApiProcesso(string $numero): array
    {
        return ['idProcesso' => 'D-U5vHIZ4cEiDwR7m-'.substr($numero, 0, 7), 'numeroProcesso' => $numero,
            'classeJudicial' => 'APELAÇÃO CÍVEL', 'assunto' => 'Impostos', 'partes' => [],
            'ultimaMovimentacao' => 'Conclusos (01/10/2026 10:00:00)', 'dataAutuacao' => '2020-01-01'];
    }

    function trf3ApiRelacao(array $numeros, int $tamanho = 300): string
    {
        return json_encode(['status' => 'ok', 'code' => '200', 'messages' => [],
            'result' => array_map('trf3ApiProcesso', $numeros),
            'pageInfo' => ['current' => 1, 'last' => 1, 'size' => $tamanho, 'count' => count($numeros)]]);
    }
}

beforeEach(function () {
    config()->set('consultas.providers.pje_consulta_publica.portais.trf3.segundo-grau', [
        'url' => 'https://pje2g-consultapublica.trf3.jus.br', 'via_navegador' => true,
        'teto_relacao' => 300, 'tamanho_busca' => 300, 'janela_recente' => false, 'max_fichas' => 1,
        'intervalo_minimo_s' => 0,
    ]);
    Cache::forget('pje_consulta_publica:ritmo:trf3.segundo-grau');
    Http::preventStrayRequests();
});

it('a busca por CNPJ sai inteira pela ponte do navegador, com uma ficha só e nenhuma janela extra', function () {
    $pedidos = [];
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldReceive('requisitar')->andReturnUsing(function (string $sessao, string $url) use (&$pedidos) {
        $pedidos[] = compact('sessao', 'url');
        $caminho = (string) parse_url($url, PHP_URL_PATH);

        return ['http' => 200, 'corpo' => $caminho === '/v1/processos'
            // 300 = teto: no TJDFT isto dispararia a busca da janela recente; aqui não.
            ? trf3ApiRelacao(array_map(fn ($i) => sprintf('%07d-66.1977.4.03.6100', $i), range(1, 300)))
            : json_encode(['status' => 'ok', 'result' => str_ends_with($caminho, '/dados') ? ['orgaoJulgador' => '6ª Turma'] : []])];
    });
    $ponte->shouldReceive('fechar')->once();
    app()->instance(PonteNavegadorPje::class, $ponte);

    $r = app(PjeConsultaPublicaProvider::class)->consultar('pje-consulta-publica/trf3/segundo-grau', ['documento' => '00000000000191']);
    $buscas = array_filter($pedidos, fn ($p) => parse_url($p['url'], PHP_URL_PATH) === '/v1/processos');
    $fichas = array_filter($pedidos, fn ($p) => parse_url($p['url'], PHP_URL_PATH) !== '/v1/processos');

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(300)
        ->and($buscas)->toHaveCount(1)
        ->and(reset($buscas)['url'])->toContain('documento=00000000000191')->toContain('size=300')
        ->and(array_unique(array_column($pedidos, 'sessao')))->toHaveCount(1)
        // Uma ficha = dados, movimentações, os dois polos e os documentos.
        ->and($fichas)->toHaveCount(5);
    Http::assertNothingSent();
});

it('sem a ponte a busca vira retry e nada sai por HTTP direto', function () {
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldReceive('requisitar')->andReturnNull();
    $ponte->shouldReceive('fechar');
    app()->instance(PonteNavegadorPje::class, $ponte);

    expect(app(PjeConsultaPublicaProvider::class)->consultar('pje-consulta-publica/trf3/segundo-grau', ['documento' => '00000000000191'])->status)->toBe('retry');
    Http::assertNothingSent();
});

it('trava de ritmo: a segunda consulta dentro do intervalo não vai à origem', function () {
    config()->set('consultas.providers.pje_consulta_publica.portais.trf3.segundo-grau.intervalo_minimo_s', 90);
    $chamadas = 0;
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldReceive('requisitar')->andReturnUsing(function () use (&$chamadas) {
        $chamadas++;

        return ['http' => 200, 'corpo' => trf3ApiRelacao([])];
    });
    $ponte->shouldReceive('fechar');
    app()->instance(PonteNavegadorPje::class, $ponte);
    $p = app(PjeConsultaPublicaProvider::class);

    expect($p->consultar('pje-consulta-publica/trf3/segundo-grau', ['documento' => '63112970000107'])->status)->toBe('nao_encontrado');
    $antes = $chamadas;
    $r = $p->consultar('pje-consulta-publica/trf3/segundo-grau', ['documento' => '63112970000107']);

    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('ritmo')->and($chamadas)->toBe($antes);
    Cache::forget('pje_consulta_publica:ritmo:trf3.segundo-grau');
});

it('portal sem navegador segue por HTTP direto (TJDFT intacto)', function () {
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldNotReceive('requisitar');
    app()->instance(PonteNavegadorPje::class, $ponte);
    config()->set('consultas.providers.pje_consulta_publica.max_fichas', 0);
    Http::fake(['*' => Http::response(trf3ApiRelacao([]))]);

    expect(app(PjeConsultaPublicaProvider::class)->consultar('pje-consulta-publica/tjdft/primeiro-grau', ['documento' => '63112970000107'])->status)->toBe('nao_encontrado');
    Http::assertSentCount(1);
});

it('a fonte do 2º grau do TRF3 é federal, busca por documento e entra na varredura de CNPJ', function () {
    $fonte = new Trf3PjeSegundoGrauFonte;

    expect($fonte->chave())->toBe('trf3_pje_segundo_grau')
        ->and($fonte->provider())->toBe('pje_consulta_publica')
        ->and($fonte->slug())->toBe('pje-consulta-publica/trf3/segundo-grau')
        ->and($fonte->tribunaisAtendidos())->toBe(['4.03'])
        ->and($fonte->grausAtendidos())->toBe([2])
        ->and($fonte->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($fonte->origemPorExtenso())->toBe('O Tribunal Regional Federal da 3ª Região (TRF3)')
        ->and((new ElegibilidadeVarreduraJudicial)->evidencia($fonte, 'PJ'))->not->toBeNull()
        ->and(config('advocacia.esferas.trf3_pje_segundo_grau'))->toBe('federal')
        ->and(array_map(fn ($f) => $f->chave(), app(FonteRegistry::class)->todas()))->toContain('trf3_pje_segundo_grau');
});

it('as chamadas pela ponte saem espaçadas pelo pausa_entre_requisicoes_ms do portal', function () {
    config()->set('consultas.providers.pje_consulta_publica.portais.trf3.segundo-grau.pausa_entre_requisicoes_ms', 150);
    $momentos = [];
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldReceive('requisitar')->andReturnUsing(function (string $s, string $url) use (&$momentos) {
        $momentos[] = microtime(true);

        return ['http' => 200, 'corpo' => parse_url($url, PHP_URL_PATH) === '/v1/processos'
            ? trf3ApiRelacao(['0001730-66.1977.4.03.6100'])
            : json_encode(['status' => 'ok', 'result' => []])];
    });
    $ponte->shouldReceive('fechar');
    app()->instance(PonteNavegadorPje::class, $ponte);

    app(PjeConsultaPublicaProvider::class)->consultar('pje-consulta-publica/trf3/segundo-grau', ['documento' => '00000000000191']);

    expect($momentos)->toHaveCount(6);
    foreach (array_slice($momentos, 1) as $i => $t) {
        expect($t - $momentos[$i])->toBeGreaterThanOrEqual(0.14);
    }
});
