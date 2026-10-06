<?php

use App\Services\Consultas\Fontes\Advocacia\TjtoSprocHistoricoFonte;
use App\Services\Consultas\Providers\TjtoSprocProvider;
use App\Services\Consultas\Sproc\TjtoSprocParser;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Support\Facades\Http;

function sprocFixture(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/Sproc/'.$nome.'.html'));
}

beforeEach(function () {
    config(['consultas.providers.tjto_sproc.habilitado' => true,
        'advocacia.fontes_publicas_liberadas' => ['tjto_sproc_historico']]);
});

it('distingue cadastros da matriz e filiais nas duas páginas reais', function () {
    $p = app(TjtoSprocParser::class);
    $a = $p->partes(sprocFixture('partes_p1'));
    $b = $p->partes(sprocFixture('partes_p2'));
    $todas = array_merge($a['partes'], $b['partes']);
    $confirmadas = array_values(array_filter($todas, fn ($r) => $r['documento'] === '29979036000140'));
    expect($a['total'])->toBe(119)->and($todas)->toHaveCount(119)
        ->and($a['tem_proxima'])->toBeTrue()->and($b['tem_proxima'])->toBeFalse()
        ->and($confirmadas)->toHaveCount(1)->and($confirmadas[0]['id'])->toBe('1535448');
});

it('lê as 19 páginas reais sem fabricar CNJ ou presumir total na continuação', function () {
    $p = app(TjtoSprocParser::class);
    $numeros = [];
    for ($i = 1; $i <= 19; $i++) {
        $r = $p->processos(sprocFixture('processos_p'.$i));
        expect($r['pagina'])->toBe($i)->and($r['total'])->toBe($i === 1 ? 372 : null)
            ->and($r['tem_proxima'])->toBe($i < 19);
        $numeros = array_merge($numeros, array_column($r['processos'], 'processo'));
    }
    expect(array_unique($numeros))->toHaveCount(372)->and($numeros[0])->toBe('2008.0006.1600-8/0');
});

it('preserva todos os atos reais e a baixa por digitalização', function () {
    $r = app(TjtoSprocParser::class)->ficha(sprocFixture('ficha'), '2009.0005.5892-8/0');
    expect($r['ultimas_movimentacoes'])->toHaveCount(22)
        ->and($r['ultimas_movimentacoes'][0]['movimento'])->toContain('BAIXA POR DIGITALIZAÇÃO')
        ->and($r['partes'])->toHaveCount(2)->and($r['classe'])->toBe('AÇÃO PREVIDENCIÁRIA');
});

it('não considera login ou erro uma negativa processual', function () {
    expect(fn () => app(TjtoSprocParser::class)->partes('<form>Login</form>'))->toThrow(RuntimeException::class);
    expect(fn () => app(TjtoSprocParser::class)->ficha(sprocFixture('ficha'), '2000.0000.0000-0/0'))->toThrow(RuntimeException::class);
});

function sprocHttpReal(bool $repetir = false): void
{
    Http::preventStrayRequests();
    Http::fake(function ($request) use ($repetir) {
        $url = parse_url($request->url());
        parse_str($url['query'] ?? '', $q);
        $page = isset($q['NRAbsolutePage']) ? (int) $q['NRAbsolutePage'] + 1 : 1;
        if (str_ends_with($url['path'], 'ResConProcParte_Certidao.asp')) {
            return Http::response(sprocFixture('partes_p'.$page));
        }
        if (str_ends_with($url['path'], 'ResConProc02.asp')) {
            return Http::response('Ficha temporariamente indisponível', 503);
        }
        expect($q['TXT_PARAM1'])->toBe('1535448');

        return Http::response(sprocFixture('processos_p'.($repetir ? 1 : $page)));
    });
}

it('busca somente o cadastro com CNPJ exato e entrega relação integral mesmo sem ficha', function () {
    sprocHttpReal();
    $r = app(TjtoSprocProvider::class)->consultar('tjto-sproc/historico', ['documento' => '29979036000140', 'nome_parte' => 'INSTITUTO NACIONAL DO SEGURO SOCIAL']);
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.0)
        ->and($r->raw['data'][0]['processos'])->toHaveCount(372)
        ->and($r->raw['data'][0]['fichas_truncadas'])->toBe(372);
    expect($r->paginas[0]['sha256'])->toBe(hash('sha256', $r->paginas[0]['html']))
        ->and($r->paginas[0]['bytes'])->toBe(strlen($r->paginas[0]['html']));
    $bloco = (new TjtoSprocHistoricoFonte)->normalizar($r->raw)['tjto_sproc_historico'];
    expect($bloco['acervo_historico'])->toBeTrue()->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['total_detalhados'])->toBe(0);
    Http::assertSentCount(22);
});

it('rejeita página repetida em vez de entregar carteira incompleta', function () {
    sprocHttpReal(true);
    $r = app(TjtoSprocProvider::class)->consultar('tjto-sproc/historico', ['documento' => '29979036000140', 'nome_parte' => 'INSTITUTO NACIONAL DO SEGURO SOCIAL']);
    expect($r->status)->toBe('retry')->and($r->raw['data'][0]['processos'])->toBe([]);
});

it('documento divergente é indeterminado sem consultar processos de homônimo', function () {
    sprocHttpReal();
    $r = app(TjtoSprocProvider::class)->consultar('tjto-sproc/historico', ['documento' => '00000000000000', 'nome_parte' => 'INSTITUTO NACIONAL DO SEGURO SOCIAL']);
    expect($r->status)->toBe('indeterminado')->and($r->raw['data'][0]['processos'])->toBe([]);
    Http::assertSentCount(2);
});

it('consulta protocolo antigo diretamente e recusa URLs ou CNJ', function () {
    Http::fake(['*ResConProc02.asp*' => Http::response(sprocFixture('ficha'))]);
    $p = app(TjtoSprocProvider::class);
    expect($p->consultar('tjto-sproc/historico', ['processo' => '2009.0005.5892-8/0'])->status)->toBe('sucesso')
        ->and($p->consultar('tjto-sproc/historico', ['processo' => 'http://localhost'])->status)->toBe('erro_participante')
        ->and($p->consultar('tjto-sproc/historico', ['processo' => '00000010220088272742'])->status)->toBe('erro_participante');
    Http::assertSentCount(1);
});

it('gate desligado não consulta e histórico nunca vira destino CNJ', function () {
    Http::fake();
    $f = new TjtoSprocHistoricoFonte;
    expect($f->pronta())->toBeTrue()->and($f->tribunaisAtendidos())->toBe([])
        ->and($f->aceitaBuscaPorDocumento())->toBeFalse()->and($f->aceitaNumeroProcesso())->toBeFalse()
        ->and(app(TribunalRouter::class)->resolver('00000010220088272742', 1))->not->toBeInstanceOf(TjtoSprocHistoricoFonte::class);
    config(['consultas.providers.tjto_sproc.habilitado' => false]);
    expect($f->pronta())->toBeFalse()
        ->and(app(TjtoSprocProvider::class)->consultar('tjto-sproc/historico', [])->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('exibe o histórico sem oferecer monitoramento do protocolo antigo', function () {
    $f = app(TjtoSprocHistoricoFonte::class);
    $registro = app(TjtoSprocParser::class)->ficha(sprocFixture('ficha'), '2009.0005.5892-8/0');
    $resultado = new \App\Models\ConsultaResultado;
    $resultado->status = 'sucesso';
    $resultado->resultado_dados = $f->normalizar(['data' => [['processos' => [$registro]]]]);
    expect($f->registrosDe(['data' => [['processos' => [$registro]]]]))->toBe([]);
    $blocos = app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos($resultado);
    expect($blocos)->toHaveCount(1)
        ->and($blocos[0]['chave'])->toBe('tjto_sproc_historico')
        ->and($blocos[0]['listas'][0]['linhas'])->not->toBeEmpty()
        ->and($blocos[0]['listas'][0]['processos'] ?? [])->toBeEmpty();
});
