<?php

use App\Services\Consultas\Fontes\CrfFgtsFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\RpaCrfFgtsProvider;
use App\Services\Rpa\RpaClient;

/**
 * CRF FGTS pelo robô próprio na CAIXA — a MESMA fonte `crf_fgts`, com outro provider.
 *
 * 🔴 O provider devolve o envelope no formato da InfoSimples de propósito: é o que faz o
 * "sem empregador" estornar e o "IRREGULAR/PGFN" virar INDETERMINADO pelo código que já existe na
 * `CrfFgtsFonte` — dois caminhos, uma regra de veredito. Textos medidos em 2026-09-28.
 *
 * Contrato e medições: docs/provedores/caixa/crf-fgts.md
 */
function crfRoboCom(array $resposta): RpaCrfFgtsProvider
{
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('crfFgtsConsultar')->andReturn($resposta);

    return new RpaCrfFgtsProvider($rpa);
}

const CRF_SEM_EMPREGADOR = 'Não foi possível verificar a regularidade junto à CAIXA. Solicitamos tentar mais tarde. '
    .'Caso persista solicitamos comparecer a uma das Agências da CAIXA para obter esclarecimentos adicionais.';

it('REGULAR com certificado vira sucesso no formato InfoSimples, com o PDF do robô', function () {
    $resp = crfRoboCom([
        'estado' => 'SUCESSO',
        'situacao' => 'REGULAR',
        'frase' => 'A empresa abaixo identificada esta REGULAR no FGTS.',
        'inscricao' => '00.360.305/0001-04',
        'razao_social' => 'CAIXA ECONOMICA FEDERAL',
        'certificado' => [
            'numero' => '2026090402220022635496',
            'validade_inicio' => '04/09/2026',
            'validade_fim' => '03/10/2026',
            'obtido_em' => '28/09/2026 01:34:10',
        ],
        'arquivo' => 'rpa/crf-fgts/crf-00360305000104-2026090402220022635496.pdf',
    ])->consultar('caixa/regularidade', ['cnpj' => '00360305000104']);

    expect($resp->status)->toBe('sucesso');

    $bloco = (new CrfFgtsFonte)->normalizar($resp->raw, $resp->status)['crf_fgts'];

    expect($bloco['status'])->toBe('Regular')
        ->and($bloco['certidao_codigo'])->toBe('2026090402220022635496')
        ->and($bloco['emissao_data'])->toBe('04/09/2026')
        ->and($bloco['data_validade'])->toBe('03/10/2026')
        ->and($bloco['conseguiu_emitir'])->toBeTrue()
        ->and($bloco['arquivo_rpa'])->toBe('rpa/crf-fgts/crf-00360305000104-2026090402220022635496.pdf')
        ->and((new CrfFgtsFonte)->arquivoDoRpa($bloco))->toBe('rpa/crf-fgts/crf-00360305000104-2026090402220022635496.pdf');
});

it('🔴 REGULAR SEM número de certificado não é regular — vira falha, não veredito', function () {
    $resp = crfRoboCom([
        'estado' => 'SUCESSO',
        'situacao' => 'REGULAR',
        'frase' => 'A empresa abaixo identificada esta REGULAR no FGTS.',
        'certificado' => ['numero' => null],
    ])->consultar('caixa/regularidade', ['cnpj' => '00360305000104']);

    expect($resp->status)->toBe('retry');
});

it('"sem empregador" chega como o 620 da InfoSimples e vira Sem registro cobrado, sem estorno', function () {
    $resp = crfRoboCom([
        'estado' => 'SUCESSO',
        'situacao' => 'NAO_VERIFICADA',
        'frase' => CRF_SEM_EMPREGADOR,
        'inscricao' => '98.765.432/0001-98',
    ])->consultar('caixa/regularidade', ['cnpj' => '98765432000198']);

    // 🔴 `httpCode` é o código que a trilha do admin exibe: ele precisa ser o MESMO `620` do
    // envelope, como na revenda. Com `200` o lote #951 aparecia "falha permanente · 200".
    expect($resp->status)->toBe('erro_participante')
        ->and($resp->httpCode)->toBe(620)
        ->and($resp->raw['code'])->toBe(620)
        ->and($resp->origemRespondeu)->toBeTrue();

    expect((new CrfFgtsFonte)->blocoDedupReembolsavel($resp->raw))->toBeNull();

    $bloco = (new CrfFgtsFonte)->normalizar($resp->raw, $resp->status)['crf_fgts'];

    expect($bloco['status'])->toBe('SEM_REGISTRO')
        ->and($bloco['mensagem'])->not->toContain('estornado');
});

it('IRREGULAR com PGFN preserva a situação lida e fica INDETERMINADO, nunca Regular', function () {
    $frase = 'A empresa abaixo identificada encontra-se em situação IRREGULAR perante a '
        .'Procuradoria-Geral da Fazenda Nacional e com impedimentos na CAIXA.';

    $resp = crfRoboCom([
        'estado' => 'SUCESSO',
        'situacao' => 'IRREGULAR',
        'frase' => $frase,
    ])->consultar('caixa/regularidade', ['cnpj' => '11222333000181']);

    expect($resp->status)->toBe('erro_participante');

    // Não estorna: a CAIXA respondeu sobre o alvo, como no lote 450.
    expect((new CrfFgtsFonte)->blocoDedupReembolsavel($resp->raw))->toBeNull();

    $bloco = (new CrfFgtsFonte)->normalizar($resp->raw, $resp->status)['crf_fgts'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['situacao_pgfn'])->toBe('Irregular')
        ->and($bloco['situacao_fgts'])->toBe('Impedimentos na CAIXA');
});

it('falha passageira do robô é retry — sem cobrança nem veredito', function () {
    $resp = crfRoboCom([
        'estado' => 'FALHA',
        'codigo' => 'DESAFIO_ANTIBOT',
        'mensagem' => 'A CAIXA pediu verificação anti-robô (ShieldSquare) desta vez.',
        'recuperavel' => true,
    ])->consultar('caixa/regularidade', ['cnpj' => '00360305000104']);

    expect($resp->status)->toBe('retry')
        ->and($resp->billable)->toBeFalse()
        ->and((new CrfFgtsFonte)->normalizar($resp->raw, $resp->status))->toBe([]);
});

it('proxy ausente no nó é fatal: repetir não resolve, exige gente', function () {
    $resp = crfRoboCom([
        'estado' => 'FALHA',
        'codigo' => 'CREDENCIAL_AUSENTE',
        'mensagem' => 'RPA_CRF_PROXY_SERVIDOR vazio',
    ])->consultar('caixa/regularidade', ['cnpj' => '00360305000104']);

    expect($resp->status)->toBe('fatal');
});

it('sem documento nem chama o robô', function () {
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldNotReceive('crfFgtsConsultar');

    $resp = (new RpaCrfFgtsProvider($rpa))->consultar('caixa/regularidade', ['cnpj' => '']);

    expect($resp->status)->toBe('fatal');
});

it('o interruptor é a config: InfoSimples por padrão, robô só quando ligado', function () {
    config()->set('consultas.crf_fgts_provider', 'infosimples');
    expect((new CrfFgtsFonte)->provider())->toBe('infosimples');

    config()->set('consultas.crf_fgts_provider', 'rpa_crf_fgts');
    expect((new CrfFgtsFonte)->provider())->toBe('rpa_crf_fgts')
        ->and(app(ProviderResolver::class)->resolver('rpa_crf_fgts')->nome())->toBe('rpa_crf_fgts');
});

it('no ramo do robô, pronta() depende do RPA e não do token da InfoSimples', function () {
    config()->set('consultas.crf_fgts_provider', 'rpa_crf_fgts');
    config()->set('consultas.infosimples_ativo', false);

    config()->set('rpa.token', 'x');
    expect((new CrfFgtsFonte)->pronta())->toBeTrue();

    config()->set('rpa.token', '');
    expect((new CrfFgtsFonte)->pronta())->toBeFalse();
});

it('no ramo InfoSimples o bloco não ganha arquivo_rpa fantasma', function () {
    config()->set('consultas.crf_fgts_provider', 'infosimples');

    $bloco = (new CrfFgtsFonte)->normalizar(['data' => [[
        'situacao' => 'Regular',
        'numero_certificado' => '123',
    ]]])['crf_fgts'];

    expect($bloco)->not->toHaveKey('arquivo_rpa');
});
