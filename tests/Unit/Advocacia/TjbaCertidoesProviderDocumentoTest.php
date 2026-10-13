<?php

use App\Services\Consultas\Providers\TjbaCertidoesProvider;
use App\Services\Consultas\Tjba\ConferenciaDocumentoTjba;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Http;

if (! function_exists('textoTjba')) {
    function textoTjba(string $nome): string
    {
        return (string) file_get_contents(base_path("tests/Fixtures/Tjba/{$nome}.txt"));
    }
}

beforeEach(function () {
    config()->set('consultas.providers.tjba_certidoes.url', 'https://portalcertidoesws.tjba.jus.br');
    config()->set('consultas.providers.tjba_certidoes.documento_prazo_s', 20);
    config()->set('consultas.providers.tjba_certidoes.documento_limite_processos', 6000);
});

it('descobre CNJs únicos na certidão positiva sem baixar PDF ou prometer carteira integral', function () {
    $linha = ['processo' => '80000010020268050001', 'cpfCnpj' => '51093616000195', 'sistema' => 'PJE', 'instancia' => 1];
    Http::fake(['*' => Http::response(apiTjbaNegativa(['situacao' => '1', 'viewCertidaoCivelUnijudList' => [$linha, $linha]]))]);
    $rpa = Mockery::mock(RpaClient::class);
    $r = providerTjba($rpa)->consultar('tjba-certidoes/carteira', paramsTjba());
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['quantidade_linhas'])->toBe(2)
        ->and($r->raw['data'][0]['quantidade_processos'])->toBe(1)
        ->and($r->raw['data'][0]['carteira_integral_tjba'])->toBeFalse()
        ->and($r->raw['data'][0]['processos'][0]['movimentacoes_nao_servidas'])->toBeTrue();
    Http::assertSentCount(1);
});

it('certidão vazia não prova ausência na descoberta e linha de outro documento é recusada', function () {
    Http::fakeSequence()->push(apiTjbaNegativa())->push(apiTjbaNegativa(['situacao' => '1',
        'viewCertidaoCivelUnijudList' => [['processo' => '80000010020268050001', 'cpfCnpj' => '29979036000140', 'sistema' => 'PJE', 'instancia' => 1]]]));
    $provider = providerTjba(Mockery::mock(RpaClient::class));
    expect($provider->consultar('tjba-certidoes/carteira', paramsTjba())->status)->toBe('indeterminado')
        ->and($provider->consultar('tjba-certidoes/carteira', paramsTjba())->status)->toBe('retry');
});

/** A resposta da API como o tribunal a devolve para a certidão cível negativa da fixture. */
function apiTjbaNegativa(array $extra = []): array
{
    return $extra + [
        'numCertidao' => '01385492E', 'situacao' => '0', 'dataCriacaoString' => '17/09/2026',
        'cnpj' => '51093616000195', 'razaoSocial' => 'DOM PUB PRODUCOES E ESTRUTURAS LTDA',
        'tipoParticipacao' => '3', 'modeloCertidao' => '1', 'viewCertidaoCivelUnijudList' => [],
    ];
}

function paramsTjba(array $extra = []): array
{
    return $extra + [
        'instancia' => 'primeiro_grau', 'tipo_pessoa' => 'PJ', 'modelo' => '1', 'tipo_participacao' => '3',
        'documento' => '51093616000195', 'razao_social' => 'DOM PUB PRODUCOES E ESTRUTURAS LTDA',
        'endereco' => 'CANAPOLIS/MG', 'natureza' => '/A..ES C.VEIS\s*.\s*1. GRAU/u',
    ];
}

function providerTjba(RpaClient $rpa): TjbaCertidoesProvider
{
    return new TjbaCertidoesProvider($rpa, new ConferenciaDocumentoTjba);
}

it('o PDF que sai no prazo e confere vai JUNTO do veredito', function () {
    Http::fake(['portalcertidoesws.tjba.jus.br/*' => Http::response(apiTjbaNegativa())]);
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('tjbaDocumento')->once()->with('primeiro_grau', '51093616000195', '01385492E', 20)
        ->andReturn(['estado' => 'SUCESSO', 'arquivo' => 'rpa/tjba/x.pdf', 'texto' => textoTjba('civel-negativa-pj')]);

    $dados = providerTjba($rpa)->consultar('tjba-certidoes/emitir', paramsTjba())->raw['data'][0];

    expect($dados['documento_estado'])->toBe('pronto')
        ->and($dados['arquivo_rpa'])->toBe('rpa/tjba/x.pdf')
        // O texto do PDF é usado e DESCARTADO: não vai no `raw`, que o motor persiste.
        ->and(json_encode($dados))->not->toContain('CERTIFICO');
});

it('robô que falha ou estoura o prazo deixa o PDF PENDENTE para o job — o veredito sai igual', function () {
    Http::fake(['portalcertidoesws.tjba.jus.br/*' => Http::response(apiTjbaNegativa())]);
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('tjbaDocumento')->once()->andReturn(['estado' => 'FALHA', 'codigo' => 'TIMEOUT']);

    $resp = providerTjba($rpa)->consultar('tjba-certidoes/emitir', paramsTjba());
    $dados = $resp->raw['data'][0];

    expect($resp->status)->toBe('sucesso')
        ->and($dados['situacao'])->toBe('0')
        ->and($dados['documento_estado'])->toBe('pendente')
        ->and($dados['documento_tribunal'])->toMatchArray(['numero' => '01385492E', 'instancia' => 'primeiro_grau']);
});

it('data de distribuição vem de dataUltimaDistribuicao (epoch ms), no dia de São Paulo', function () {
    // Grafia real da API medida em 2026-10-05 na lista do INSS; `dataDistribuicao` não existe nela.
    Http::fake(['portalcertidoesws.tjba.jus.br/*' => Http::response(apiTjbaNegativa([
        'situacao' => '1', 'viewCertidaoCivelUnijudList' => [
            ['processo' => '00005300220128050185', 'sistema' => 'PJE', 'instancia' => 1, 'dataUltimaDistribuicao' => 1341457200000],
        ],
    ]))]);
    config()->set('consultas.providers.tjba_certidoes.documento_prazo_s', 0);

    $dados = providerTjba(Mockery::mock(RpaClient::class))->consultar('tjba-certidoes/emitir', paramsTjba())->raw['data'][0];

    expect($dados['processos'][0]['distribuicao'])->toBe('05/07/2012');
});

it('🔴 acima do teto de processos NEM chama o robô — o portal não monta a tela', function () {
    $processos = array_map(fn ($i) => ['processo' => (string) $i], range(1, 6001));
    Http::fake(['portalcertidoesws.tjba.jus.br/*' => Http::response(apiTjbaNegativa([
        'situacao' => '1', 'viewCertidaoCivelUnijudList' => $processos,
    ]))]);
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldNotReceive('tjbaDocumento');

    $dados = providerTjba($rpa)->consultar('tjba-certidoes/emitir', paramsTjba())->raw['data'][0];

    expect($dados['documento_estado'])->toBe('grande_demais');
});

it('🔴 PDF que contradiz a API é DIVERGENTE e não é anexado', function () {
    // A API diz POSITIVA; o PDF (a fixture negativa) diz NÃO CONSTAR.
    Http::fake(['portalcertidoesws.tjba.jus.br/*' => Http::response(apiTjbaNegativa([
        'situacao' => '1', 'viewCertidaoCivelUnijudList' => [['processo' => '1']],
    ]))]);
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('tjbaDocumento')->once()
        ->andReturn(['estado' => 'SUCESSO', 'arquivo' => 'rpa/tjba/x.pdf', 'texto' => textoTjba('civel-negativa-pj')]);

    $dados = providerTjba($rpa)->consultar('tjba-certidoes/emitir', paramsTjba())->raw['data'][0];

    expect($dados['documento_estado'])->toBe('divergente')
        ->and($dados)->not->toHaveKey('arquivo_rpa')
        ->and($dados['documento_divergencia'])->toContain('CONSTA');
});

it('prazo zero manda tudo para o job, sem tentar junto', function () {
    config()->set('consultas.providers.tjba_certidoes.documento_prazo_s', 0);
    Http::fake(['portalcertidoesws.tjba.jus.br/*' => Http::response(apiTjbaNegativa())]);
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldNotReceive('tjbaDocumento');

    expect(providerTjba($rpa)->consultar('tjba-certidoes/emitir', paramsTjba())->raw['data'][0]['documento_estado'])
        ->toBe('pendente');
});

it('envia o polo selecionado no cível de segundo grau como o portal público', function (string $polo) {
    config()->set('consultas.providers.tjba_certidoes.documento_prazo_s', 0);
    Http::fake(['*' => Http::response(apiTjbaNegativa(['tipoParticipacao' => $polo]))]);
    $provider = providerTjba(Mockery::mock(RpaClient::class));
    $r = $provider->consultar('tjba-certidoes/emitir', paramsTjba([
        'instancia' => 'segundo_grau', 'tipo_participacao' => $polo,
    ]));
    expect($r->status)->toBe('sucesso');
    Http::assertSent(fn ($request) => $request->url() === 'https://portalcertidoesws.tjba.jus.br/api/pessoaJuridica/'
        && $request['tipoParticipacao'] === $polo && $request['modeloCertidao'] === '1');
    Http::assertSentCount(1);
})->with(['passivo' => '1', 'ativo' => '2', 'ambos' => '3']);

it('recusa 400 em segundo grau não declara indisponibilidade universal nem ausência de processos', function () {
    Http::fake(['*' => Http::response(['erro' => 'Pedido recusado'], 400)]);
    $r = providerTjba(Mockery::mock(RpaClient::class))->consultar('tjba-certidoes/emitir', paramsTjba(['instancia' => 'segundo_grau']));
    expect($r->status)->toBe('retry');
    Http::assertSentCount(1);
});

it('modelo retornado divergente e insolvência sem positivo homologado não viram carteira', function () {
    Http::fake(['*' => Http::response(apiTjbaNegativa(['situacao' => '1']))]);
    $provider = providerTjba(Mockery::mock(RpaClient::class));
    expect($provider->consultar('tjba-certidoes/carteira', paramsTjba(['modelo' => '4']))->status)->toBe('indeterminado')
        ->and($provider->consultar('tjba-certidoes/carteira', paramsTjba(['modelo' => '5']))->status)->toBe('fatal');
    Http::assertSentCount(1);
});
