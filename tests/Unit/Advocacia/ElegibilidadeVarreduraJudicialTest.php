<?php

use App\Services\Consultas\Fontes\Advocacia\TjscEprocPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEprocDistribuicaoFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TrtProcessosFonte;
use App\Services\Monitoramento\ElegibilidadeVarreduraJudicial;

test('prova PJ nao autoriza PF nem fonte nominal sem prova', function () {
    config()->set('varredura_judicial.pessoas_lancamento', ['PF', 'PJ']);
    config()->set('varredura_judicial.fontes', [
        'tjsp_esaj_primeiro_grau' => [
            'pessoas' => ['PJ'], 'evidencia' => 'prova-de-teste', 'limite' => 'Recorte de teste',
        ],
    ]);
    $regra = new ElegibilidadeVarreduraJudicial;
    $fonte = new TjspEsajPrimeiroGrauFonte;
    expect($regra->evidencia($fonte, 'PJ'))->not->toBeNull()
        ->and($regra->evidencia($fonte, 'PF'))->toBeNull()
        ->and($regra->evidencia(new TjspEprocDistribuicaoFonte, 'PJ'))->toBeNull();
});

test('lancamento CNPJ adia CPF mesmo quando existe prova PF', function () {
    config()->set('varredura_judicial.pessoas_lancamento', ['PJ']);
    config()->set('varredura_judicial.fontes.tjsp_esaj_primeiro_grau', [
        'pessoas' => ['PF', 'PJ'], 'evidencia' => 'prova-teste', 'limite' => 'Recorte de teste',
    ]);
    $regra = new ElegibilidadeVarreduraJudicial;
    $fonte = new TjspEsajPrimeiroGrauFonte;
    expect($regra->evidencia($fonte, 'PF'))->toBeNull()
        ->and($regra->evidencia($fonte, 'PJ'))->not->toBeNull();
});

test('configuracao nao promove fonte por numero a descoberta documental', function () {
    config()->set('varredura_judicial.fontes.trt_processos', [
        'pessoas' => ['PJ'], 'evidencia' => 'prova-de-teste', 'limite' => 'Recorte de teste',
    ]);
    expect((new ElegibilidadeVarreduraJudicial)->evidencia(new TrtProcessosFonte, 'PJ'))->toBeNull();
});

test('prova CPF vale por grau medido e nunca por herança do outro grau', function () {
    config()->set('varredura_judicial.pessoas_lancamento', ['PF', 'PJ']);
    $regra = new ElegibilidadeVarreduraJudicial;

    // SC ganhou CPF em 02/11/2026 com positivo PRÓPRIO em cada grau; MG provou só o 1º grau, e o
    // 2º continua fora exatamente por isso — é a regra que este teste existe para travar.
    expect($regra->evidencia(new TjspEsajPrimeiroGrauFonte, 'PF'))->not->toBeNull()
        ->and($regra->evidencia(new TjspEsajSegundoGrauFonte, 'PF'))->not->toBeNull()
        ->and($regra->evidencia(new TjscEprocPrimeiroGrauFonte, 'PF'))->not->toBeNull()
        ->and($regra->evidencia(new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte, 'PF'))->not->toBeNull()
        ->and($regra->evidencia(new \App\Services\Consultas\Fontes\Advocacia\TjmgEprocSegundoGrauFonte, 'PF'))->toBeNull()
        // 02/11/2026: AC/DF/RJ liberaram o 1º grau e os respectivos 2º graus deram VAZIO com o mesmo
        // CPF. Vazio não promove grau, nem quando o grau vizinho tem positivo.
        ->and($regra->evidencia(new \App\Services\Consultas\Fontes\Advocacia\TjacEsajSegundoGrauFonte, 'PF'))->toBeNull()
        ->and($regra->evidencia(new \App\Services\Consultas\Fontes\Advocacia\TjrjEprocSegundoGrauFonte, 'PF'))->toBeNull()
        // TRF4: 1º grau provado por CPF, 2º grau vazio na mesma medição.
        ->and($regra->evidencia(new \App\Services\Consultas\Fontes\Advocacia\Trf4ProcessosSegundoGrauFonte, 'PF'))->toBeNull();

    // 🔴 O 1º grau do e-SAJ do TJMS é o caso inverso: tem prova de CPF e NÃO tem de CNPJ. A lista por
    // tipo de pessoa é por fonte, e uma não arrasta a outra.
    expect($regra->evidencia(new \App\Services\Consultas\Fontes\Advocacia\TjmsEsajPrimeiroGrauFonte, 'PF'))->not->toBeNull()
        ->and($regra->evidencia(new \App\Services\Consultas\Fontes\Advocacia\TjmsEsajPrimeiroGrauFonte, 'PJ'))->toBeNull();
    config()->set('varredura_judicial.pessoas_lancamento', ['PJ']);
    expect($regra->evidencia(new TjspEsajPrimeiroGrauFonte, 'PF'))->toBeNull()
        ->and($regra->evidencia(new TjspEsajSegundoGrauFonte, 'PF'))->toBeNull();
});
