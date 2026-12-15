<?php

use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Dto\SigefDetalhesResultadoV1;
use App\Services\Consultas\Fontes\Advocacia\SigefDetalhesParcelaFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\RpaSigefDetalhesProvider;
use App\Services\Rpa\RpaClient;
use App\Support\Consultas\CustoFonte;
use Illuminate\Support\Facades\Http;

function sigefFichaComprovada(): array
{
    return json_decode(file_get_contents(base_path('tests/Fixtures/Sigef/detalhes-rpa.json')), true, flags: JSON_THROW_ON_ERROR);
}

it('valida ficha própria e adapta CNS preservando zeros máscaras e registro', function () {
    $r = sigefFichaComprovada();
    $dto = SigefDetalhesResultadoV1::deRpa($r, $r['codigo_parcela_consultado']);
    expect($dto)->not->toBeNull();
    $bloco = (new SigefDetalhesParcelaFonte)->normalizar(['code' => 200, 'data' => [$dto->paraProvider()]])['sigef_detalhes_parcela'];
    expect($bloco['matricula'])->toBe('4528')->and($bloco['cns'])->toBe('06.354-5')
        ->and($bloco['codigo_imovel'])->toBe('0000357789400')->and($bloco['uf'])->toBe('MT')
        ->and($bloco['municipio'])->toBe('Itiquira')->and($bloco['registro_confirmado'])->toBeFalse()
        ->and($bloco['detentores'][0]['cpf_cnpj'])->toBe('**.*72.350/0001**')
        ->and((new SigefDetalhesParcelaFonte)->arquivoDoRpa($bloco))->toBe('rpa/sigef/teste-detalhes.pdf');
});

it('DTO recusa UUID inválido divergente ficha incompleta e comprovante inseguro', function () {
    $r = sigefFichaComprovada();
    $codigo = $r['codigo_parcela_consultado'];
    expect(SigefDetalhesResultadoV1::deRpa($r, '../segredo'))->toBeNull();
    foreach ([['estado' => 'FALHA'], ['codigo_parcela_consultado' => '11111111-2222-3333-4444-555555555555'],
        ['informacoes_parcela' => []], ['registro' => []], ['area_georreferenciada' => []],
        ['identificacao_detentor' => []], ['secoes_lidas' => []], ['arquivo' => '../segredo.pdf'],
        ['informacoes_parcela' => array_replace($r['informacoes_parcela'], ['codigo' => 'outro'])],
        ['registro' => array_replace($r['registro'], ['matricula' => '4528 (1 de 12)'])]] as $m) {
        expect(SigefDetalhesResultadoV1::deRpa(array_replace($r, $m), $codigo))->toBeNull();
    }
});

it('registro tem três estados e texto desconhecido não confirma titularidade', function ($situacao, $esperado) {
    $r = sigefFichaComprovada();
    $r['registro']['situacao'] = $situacao;
    $r['registro']['municipio_uf'] = 'Itiquira';
    $dto = SigefDetalhesResultadoV1::deRpa($r, $r['codigo_parcela_consultado']);
    $b = (new SigefDetalhesParcelaFonte)->normalizar(['code' => 200, 'data' => [$dto->paraProvider()]])['sigef_detalhes_parcela'];
    expect($b['registro_confirmado'])->toBe($esperado)->and($b['uf'])->toBeNull();
})->with([['Confirmado', true], ['Não confirmado', false], [null, null], ['Não foi confirmado', null], ['Em análise', null]]);

it('não transporta vértices ou limites mesmo que o robô os envie', function () {
    $r = sigefFichaComprovada() + ['vertices' => [['codigo' => 'v']], 'limites' => [['tipo' => 'L']]];
    $dto = SigefDetalhesResultadoV1::deRpa($r, $r['codigo_parcela_consultado']);
    expect($dto->paraProvider())->not->toHaveKeys(['vertices', 'limites']);
});

it('ausência exige sinal explícito UUID e PDF e não fabrica um bem', function () {
    $codigo = sigefFichaComprovada()['codigo_parcela_consultado'];
    $r = ['estado' => 'VAZIO', 'codigo_parcela_consultado' => $codigo, 'ausencia_explicita' => true,
        'mensagem' => 'Não foram encontradas parcelas.', 'arquivo' => 'rpa/sigef/ausencia.pdf'];
    $dto = SigefDetalhesResultadoV1::deRpa($r, $codigo);
    expect($dto)->not->toBeNull();
    $b = (new SigefDetalhesParcelaFonte)->normalizar(['code' => 200, 'data' => [$dto->paraProvider()]])['sigef_detalhes_parcela'];
    expect($b['nada_consta'])->toBeTrue()->and($b['codigo_parcela'])->toBeNull();
    foreach ([['ausencia_explicita' => false], ['mensagem' => 'Login'], ['arquivo' => null],
        ['informacoes_parcela' => ['codigo' => $codigo]]] as $m) {
        expect(SigefDetalhesResultadoV1::deRpa(array_replace($r, $m), $codigo))->toBeNull();
    }
});

it('falhas próprias encerram sem cobrança pendência ou revenda', function (string $codigo, string $status) {
    config(['sigef.detalhes.habilitado' => true]);
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('sigefDetalhesParcela')->once()->andReturn(['estado' => 'FALHA', 'codigo' => $codigo]);
    $r = (new RpaSigefDetalhesProvider($rpa))->consultar('incra/sigef/detalhes-parcela', ['codigo_parcela' => sigefFichaComprovada()['codigo_parcela_consultado']]);
    $resultado = new ResultadoFonte(chave: 'sigef_detalhes_parcela', dados: [], status: $r->status, billable: $r->billable, codigo: $r->httpCode);
    expect($r->status)->toBe($status)->and($r->billable)->toBeFalse()->and($r->price)->toBe(0.0)
        ->and($r->origemRespondeu)->toBeFalse()->and($resultado->ehFalhaEstornavel())->toBeTrue()
        ->and($resultado->ehPenduravel())->toBeFalse();
})->with([
    ['F5_REJEITOU', 'fatal'], ['TIMEOUT', 'retry'], ['CAPTCHA_NAO_RESOLVIDO', 'retry'], ['SESSAO_EXPIRADA', 'retry'],
    ['CANCELADO', 'fatal'], ['UUID_DIVERGENTE', 'fatal'], ['FICHA_INCOMPLETA', 'fatal'],
]);

it('gate independente e UUID inválido não alcançam o navegador', function () {
    config(['sigef.habilitado' => true, 'sigef.provider' => 'rpa_sigef_parcelas', 'sigef.detalhes.habilitado' => false]);
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldNotReceive('sigefDetalhesParcela');
    $provider = new RpaSigefDetalhesProvider($rpa);
    foreach (['../x', sigefFichaComprovada()['codigo_parcela_consultado']] as $codigo) {
        expect($provider->consultar('incra/sigef/detalhes-parcela', ['codigo_parcela' => $codigo])->status)->toBe('fatal');
    }
    expect(config('sigef.habilitado'))->toBeTrue()->and(config('sigef.provider'))->toBe('rpa_sigef_parcelas');
});

it('fonte e resolver preservam chave comercial sem credenciais ou documento do alvo', function () {
    config(['sigef.detalhes.provider' => 'rpa_sigef_detalhes', 'sigef.detalhes.habilitado' => false]);
    $fonte = new SigefDetalhesParcelaFonte;
    $codigo = sigefFichaComprovada()['codigo_parcela_consultado'];
    expect($fonte->chave())->toBe('sigef_detalhes_parcela')->and($fonte->pronta())->toBeFalse()
        ->and($fonte->params(['codigo_parcela' => $codigo, 'documento' => '52998224725']))->toBe(['codigo_parcela' => $codigo])
        ->and($fonte->aplicavelPara(['parcela_codigo' => 'invalido']))->toBeFalse()
        ->and(app(ProviderResolver::class)->resolver('rpa_sigef_detalhes')->nome())->toBe('rpa_sigef_detalhes');
    config(['advocacia.custo_proprio.sigef_detalhes_parcela' => null, 'advocacia.custo_provedor.sigef_detalhes_parcela' => 0.30]);
    expect(CustoFonte::de('sigef_detalhes_parcela'))->toBe(0.0);
    config(['sigef.detalhes.provider' => 'infosimples']);
    expect(CustoFonte::de('sigef_detalhes_parcela'))->toBe(0.30);
});

it('cliente roteia detalhes para nó SIGEF e envia somente UUID e autenticação', function () {
    config(['rpa.token' => 'token-teste', 'sigef.base_url' => 'http://sigef-teste:3000']);
    Http::fake(['sigef-teste:3000/*' => Http::response(sigefFichaComprovada())]);
    $codigo = sigefFichaComprovada()['codigo_parcela_consultado'];
    app(RpaClient::class)->sigefDetalhesParcela($codigo);
    Http::assertSent(fn ($r) => $r->url() === 'http://sigef-teste:3000/sigef/parcelas/detalhes'
        && $r->data() === ['codigo_parcela' => $codigo] && $r->hasHeader('Authorization', 'Bearer token-teste'));
});
