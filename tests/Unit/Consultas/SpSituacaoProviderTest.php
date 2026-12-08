<?php

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\PrefeituraSituacaoProvider;
use App\Services\Consultas\Providers\SpCertidaoImovelProvider;
use App\Services\Consultas\Providers\SpSituacaoProvider;

/**
 * Situação fiscal do imóvel em São Paulo (08/12/2026): sai do formulário ANÔNIMO da certidão de IPTU
 * (`SpCertidaoImovelProvider`). Sem login a prefeitura diz SE há débito (certidão negativa ou a tela
 * de recusa), mas não os valores: os extratos da recusa pedem o SenhaWeb (medido em 08/12/2026).
 */
function certidaoSp(RespostaProvider $resposta, ?array &$params = null): SpCertidaoImovelProvider
{
    $mock = Mockery::mock(SpCertidaoImovelProvider::class);
    $mock->shouldReceive('consultar')->once()->andReturnUsing(function (string $slug, array $p) use ($resposta, &$params) {
        $params = $p;

        return $resposta;
    });

    return $mock;
}

function paramsSp(): array
{
    return ['inscricao' => '001.071.0393-1', 'inscricao_informada' => '001.071.0393-1', 'sistema' => 'sp_certidao_anonima',
        'base_url' => 'https://duc.prefeitura.sp.gov.br/certidoes', 'municipio' => 'São Paulo', 'uf' => 'SP'];
}

$contexto = ['inscricao' => '001.071.0393-1', 'municipio' => 'São Paulo', 'uf' => 'SP'];

it('certidão negativa vira "sem débito", com os totais zerados e sem o PDF', function () use ($contexto) {
    $params = null;
    $sp = new SpSituacaoProvider(certidaoSp(new RespostaProvider('sucesso', 200, $contexto + [
        'emitida' => true, 'status' => 'Negativa', 'numero_certidao' => '0002665489-2026',
        'certidao_pdf_base64' => base64_encode('%PDF-1.4'), 'certidao_texto' => 'texto',
    ], billable: false, price: 0.0, origemRespondeu: true), $params));

    $resp = $sp->consultar('x', paramsSp());

    expect($resp->status)->toBe('sucesso')
        ->and($resp->raw)->toMatchArray([
            'municipio' => 'São Paulo', 'inscricao' => '001.071.0393-1', 'tem_debito' => false,
            'valores_informados' => true, 'iptu_em_aberto' => [], 'divida_ativa' => [], 'total_iptu' => 0.0, 'total_divida' => 0.0,
        ])
        ->and($resp->raw)->not->toHaveKey('certidao_pdf_base64')
        ->and($resp->raw)->not->toHaveKey('numero_certidao')
        ->and($params['inscricao'])->toBe('001.071.0393-1');
});

it('recusa por débito vira "com débito" sem valores, nunca zero', function () use ($contexto) {
    $sp = new SpSituacaoProvider(certidaoSp(new RespostaProvider('sucesso', 200, $contexto + [
        'emitida' => false, 'status' => 'Positiva',
        'mensagem' => 'Não foi possivel emitir a certidão para SQL informado. O débito pode estar no SQL informado ou no SQL ascendente.',
    ], billable: false, price: 0.0, origemRespondeu: true)));

    $resp = $sp->consultar('x', paramsSp());

    expect($resp->status)->toBe('sucesso')
        ->and($resp->raw['tem_debito'])->toBeTrue()
        ->and($resp->raw['valores_informados'])->toBeFalse()
        ->and($resp->raw)->not->toHaveKey('total_iptu')
        ->and($resp->raw)->not->toHaveKey('total_divida')
        ->and($resp->raw['mensagem_prefeitura'])->toContain('SQL ascendente');
});

it('certidão emitida com situação que não lemos é retry sem retentativa', function () use ($contexto) {
    $sp = new SpSituacaoProvider(certidaoSp(new RespostaProvider('sucesso', 200, $contexto + [
        'emitida' => true, 'status' => null, 'certidao_pdf_base64' => 'x',
    ], billable: false, price: 0.0, origemRespondeu: true)));

    $resp = $sp->consultar('x', paramsSp());

    expect($resp->status)->toBe('retry')
        ->and($resp->semRetentativa)->toBeTrue()
        ->and($resp->origemRespondeu)->toBeTrue()
        ->and($resp->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('SQL inexistente e falhas da certidão passam como vieram', function (string $status, bool $semRetentativa) use ($contexto) {
    $sp = new SpSituacaoProvider(certidaoSp(new RespostaProvider($status, 200, $contexto + ['mensagem' => 'motivo'], 'motivo',
        billable: false, price: 0.0, origemRespondeu: true, semRetentativa: $semRetentativa)));

    $resp = $sp->consultar('x', paramsSp());

    expect($resp->status)->toBe($status)
        ->and($resp->mensagem)->toBe('motivo')
        ->and($resp->semRetentativa)->toBe($semRetentativa)
        ->and($resp->billable)->toBeFalse();
})->with([['nao_encontrado', false], ['retry', true], ['retry', false], ['fatal', false]]);

it('o roteador manda o sistema sp_certidao_anonima para o driver de São Paulo', function () use ($contexto) {
    app()->instance(SpSituacaoProvider::class, new SpSituacaoProvider(certidaoSp(new RespostaProvider('sucesso', 200, $contexto + [
        'emitida' => true, 'status' => 'Negativa',
    ], billable: false, price: 0.0, origemRespondeu: true))));

    expect((new PrefeituraSituacaoProvider)->consultar('x', paramsSp())->raw['tem_debito'])->toBeFalse();
});
