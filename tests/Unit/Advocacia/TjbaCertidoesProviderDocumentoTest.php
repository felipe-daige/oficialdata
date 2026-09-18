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

/** A resposta da API como o tribunal a devolve para a certidão cível negativa da fixture. */
function apiTjbaNegativa(array $extra = []): array
{
    return $extra + [
        'numCertidao' => '01385492E', 'situacao' => '0', 'dataCriacaoString' => '17/09/2026',
        'cnpj' => '51093616000195', 'razaoSocial' => 'DOM PUB PRODUCOES E ESTRUTURAS LTDA',
        'tipoParticipacao' => '3', 'viewCertidaoCivelUnijudList' => [],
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
