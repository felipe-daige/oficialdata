<?php

use App\Services\Consultas\Dto\SigefParcelasResultadoV1;
use App\Services\Consultas\Providers\RpaSigefParcelasProvider;
use App\Services\Rpa\RpaClient;

function sigefNegativaComprovada(): array
{
    return ['estado' => 'VAZIO', 'documento_consultado' => '52998224725', 'pagina_atual' => 1,
        'total_registros' => 0, 'total_paginas' => 1, 'parcelas' => [], 'arquivo' => 'rpa/sigef/teste.pdf'];
}

it('exige alvo, página, ausência e comprovante consistentes para aceitar negativa', function () {
    $base = sigefNegativaComprovada();
    expect(SigefParcelasResultadoV1::deRpa($base, '52998224725', 1))->not->toBeNull();
    foreach ([['estado' => 'FALHA'], ['documento_consultado' => '00000000000'],
        ['pagina_atual' => 2], ['total_registros' => 1], ['arquivo' => '../segredo.pdf'],
        ['total_paginas' => 2], ['parcelas' => [['nome' => 'inconsistente']]]] as $mudanca) {
        expect(SigefParcelasResultadoV1::deRpa(array_replace($base, $mudanca), '52998224725', 1))->toBeNull();
    }
});

it('recusa F5 e login sem transformar em nada consta nem acionar revenda', function () {
    config(['sigef.habilitado' => true]);
    $client = Mockery::mock(RpaClient::class);
    $client->shouldReceive('sigefParcelasConsultar')->once()->with('52998224725', 1)
        ->andReturn(['estado' => 'FALHA', 'codigo' => 'F5_REJEITOU']);
    $r = (new RpaSigefParcelasProvider($client))->consultar('incra/sigef/parcelas', ['cpf' => '52998224725']);
    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)->and($r->origemRespondeu)->toBeFalse();
});

it('gate desligado não faz qualquer chamada RPA', function () {
    config(['sigef.habilitado' => false]);
    $client = Mockery::mock(RpaClient::class);
    $client->shouldNotReceive('sigefParcelasConsultar');
    $r = (new RpaSigefParcelasProvider($client))->consultar('incra/sigef/parcelas', ['cpf' => '52998224725']);
    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse()->and($r->price)->toBe(0.0);
});

it('relação própria válida preserva o envelope sem custo de revenda', function () {
    config(['sigef.habilitado' => true]);
    $client = Mockery::mock(RpaClient::class);
    $client->shouldReceive('sigefParcelasConsultar')->once()->andReturn(sigefNegativaComprovada());
    $r = (new RpaSigefParcelasProvider($client))->consultar('incra/sigef/parcelas', ['cpf' => '52998224725']);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['resultados'])->toBe(0)
        ->and($r->raw['data'][0]['arquivo_rpa'])->toBe('rpa/sigef/teste.pdf')
        ->and($r->billable)->toBeFalse()->and($r->price)->toBe(0.0);
});

it('mesma chave própria não lê nem envia credenciais govbr do solicitante', function () {
    config(['sigef.provider' => 'rpa_sigef_parcelas', 'sigef.habilitado' => false,
        'consultas.govbr.cpf' => 'segredo', 'consultas.govbr.senha' => 'segredo']);
    $fonte = new App\Services\Consultas\Fontes\Advocacia\SigefParcelasFonte;
    expect($fonte->chave())->toBe('sigef_parcelas')->and($fonte->provider())->toBe('rpa_sigef_parcelas')
        ->and($fonte->paginasPorChamada())->toBe(10)
        ->and($fonte->pronta())->toBeFalse()
        ->and($fonte->params(['tipo_pessoa' => 'PF', 'cpf' => '529.982.247-25', 'pagina' => 2]))
        ->toBe(['cpf' => '52998224725', 'pagina' => 2]);
});

it('preserva o comprovante próprio na normalização para o job adotar', function () {
    $fonte = new App\Services\Consultas\Fontes\Advocacia\SigefParcelasFonte;
    $dto = SigefParcelasResultadoV1::deRpa(sigefNegativaComprovada(), '52998224725', 1);
    $bloco = $fonte->normalizar(['code' => 200, 'data' => [$dto->paraProvider()]])['sigef_parcelas'];
    expect($bloco['nada_consta'])->toBeTrue()->and($fonte->arquivoDoRpa($bloco))->toBe('rpa/sigef/teste.pdf');
});

it('atendente indisponível encerra a tentativa sem repetição e sem cobrança', function () {
    config(['sigef.habilitado' => true]);
    $client = Mockery::mock(RpaClient::class);
    $client->shouldReceive('sigefParcelasConsultar')->once()->andReturn([
        'estado' => 'FALHA', 'codigo' => 'ATENDENTE_INDISPONIVEL',
    ]);
    $r = (new RpaSigefParcelasProvider($client))->consultar('incra/sigef/parcelas', ['cpf' => '52998224725']);
    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)->and($r->origemRespondeu)->toBeFalse()
        ->and($r->mensagem)->toContain('atendente do navegador');
});

it('falha própria termina na consulta atual sem pendência para entrega posterior', function (string $codigo, string $status) {
    config(['sigef.habilitado' => true]);
    $client = Mockery::mock(RpaClient::class);
    $client->shouldReceive('sigefParcelasConsultar')->once()->andReturn([
        'estado' => 'FALHA', 'codigo' => $codigo,
    ]);
    $r = (new RpaSigefParcelasProvider($client))->consultar('incra/sigef/parcelas', ['cpf' => '52998224725']);
    $resultado = new App\Services\Consultas\Dto\ResultadoFonte(
        chave: 'sigef_parcelas', dados: [], status: $r->status,
        billable: $r->billable, codigo: $r->httpCode,
    );
    expect($resultado->ehPenduravel())->toBeFalse()
        ->and($resultado->ehFalhaEstornavel())->toBeTrue()
        ->and($r->status)->toBe($status)->and($r->price)->toBe(0.0);
})->with([
    // 15/12/2026: sessão vencida e captcha são aleatórios (16 de 39 consultas terminaram bem). Viram
    // `retry` para o auto-retry do job, mas o SIGEF fica fora da pendência, que gastaria captcha por dias.
    ['CAPTCHA_NAO_RESOLVIDO', 'retry'], ['TIMEOUT', 'retry'], ['SESSAO_EXPIRADA', 'retry'],
    ['CLASSIFICADOR_SEM_SOLUCAO', 'retry'], ['DESAFIO_NAO_SUPORTADO', 'retry'],
    ['F5_REJEITOU', 'fatal'], ['ATENDENTE_INDISPONIVEL', 'fatal'], ['CLASSIFICADOR_RECUSOU', 'fatal'],
]);

it('SIGEF repete no job pelo teto global de duas vezes e fica fora da pendência', function () {
    // Três tentativas entregam cerca de 78% a 16 de 39; a nova já encontra a sessão relogada.
    expect(config('consultas.retry.auto.por_fonte'))->not->toHaveKeys(['sigef_parcelas', 'sigef_detalhes_parcela'])
        ->and(config('consultas.retry.auto.max_tentativas'))->toBe(2)
        ->and(config('consultas.saude.sem_pendencia'))->toContain('sigef_parcelas', 'sigef_detalhes_parcela');
});
