<?php

use App\Jobs\VerificarFonteManualJob;
use App\Services\Consultas\Saude\VerificacaoManual;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Botão "Verificar agora" da aba "Todas as fontes": roda à mão um teste que JÁ existe, sem navegador.
 * Pago só aqui, nunca sozinho, com teto (docs/plataforma/camada-consultas/monitor-fontes-proprias.md).
 */
beforeEach(function () {
    Cache::flush();
    // O SPU sai pelo caminho próprio (canário público) como em produção; o phpunit força a revenda.
    config(['consultas.providers.esaj.portais.tjms.custo_captcha' => 0.01,
        'consultas.spu_dados_imoveis_provider' => 'spu_cadastro']);
});

it('fonte do canário de site simples verifica de graça pelo alvo dela', function () {
    expect(app(VerificacaoManual::class)->opcao('spu_dados_imoveis'))->toMatchArray([
        'comando' => 'rpa:canario-publico', 'argumentos' => ['--alvo=http_spu', '--forcar'], 'custo' => 0.0, 'motivo' => null,
    ]);
});

it('tribunal com captcha mostra o custo máximo da corrida', function () {
    // 2 fontes TJMS × 3 alvos × R$ 0,01: o pior caso, quando nenhum alvo devolve acervo.
    expect(app(VerificacaoManual::class)->opcao('tjms_esaj_primeiro_grau'))->toMatchArray([
        'comando' => 'consulta:canario-tribunal', 'argumentos' => ['--tribunal=tjms'], 'custo' => 0.06, 'motivo' => null,
    ]);
    expect(app(VerificacaoManual::class)->opcao('tjsp_esaj_segundo_grau')['custo'])->toBe(0.0);
});

it('acima do teto não roda', function () {
    config(['consultas.providers.esaj.portais.tjms.custo_captcha' => 0.05]);

    $opcao = app(VerificacaoManual::class)->opcao('tjms_esaj_primeiro_grau');

    expect($opcao['comando'])->toBeNull()->and($opcao['motivo'])->toContain('R$ 0,10');
});

it('canário que abre navegador aguarda a infraestrutura comum', function () {
    $opcao = app(VerificacaoManual::class)->opcao('cndt');

    expect($opcao['comando'])->toBeNull()->and($opcao['motivo'])->toContain('navegador');
});

it('fonte sem teste diz que ainda não tem', function () {
    $opcao = app(VerificacaoManual::class)->opcao('cetesb_licenciamento');

    expect($opcao['comando'])->toBeNull()->and($opcao['motivo'])->toBe('Ainda sem teste de porta.');
});

it('sem botão, o motivo diz a razão; a PJe ganhou o teste de porta manual', function () {
    $verificacao = app(VerificacaoManual::class);

    expect($verificacao->opcao('certidao_trf_direta')['motivo'])->toContain('navegador')
        ->and($verificacao->opcao('trt1_pje_consulta_api_primeiro_grau'))->toMatchArray(['comando' => 'saude:porta-pje', 'tipo' => 'porta']);
});

it('pedir enfileira uma vez e trava a mesma corrida por 5 minutos', function () {
    Queue::fake();
    $this->travelTo('2026-10-20 12:00:00');
    $verificacao = app(VerificacaoManual::class);

    expect($verificacao->pedir('spu_dados_imoveis'))->toBeNull()
        ->and($verificacao->pedir('spu_dados_imoveis'))->toContain('5 minutos')
        ->and($verificacao->emAndamento('spu_dados_imoveis'))->toBe('2026-10-20T12:00:00+00:00');
    Queue::assertPushed(VerificarFonteManualJob::class, 1);

    $this->travel(6)->minutes();
    expect($verificacao->pedir('spu_dados_imoveis'))->toBeNull();
    Queue::assertPushed(VerificarFonteManualJob::class, 2);
});

it('as duas fontes do mesmo tribunal dividem a trava — é a mesma corrida', function () {
    Queue::fake();
    $verificacao = app(VerificacaoManual::class);

    expect($verificacao->pedir('tjms_esaj_primeiro_grau'))->toBeNull()
        ->and($verificacao->pedir('tjms_esaj_segundo_grau'))->not->toBeNull();
    Queue::assertPushed(VerificarFonteManualJob::class, 1);
});

it('fonte sem teste não enfileira nada', function () {
    Queue::fake();

    expect(app(VerificacaoManual::class)->pedir('cndt'))->toContain('navegador');
    Queue::assertNothingPushed();
});

it('o job roda o canário em processo próprio, nunca dentro do worker', function () {
    Process::fake();

    (new VerificarFonteManualJob('consulta:canario-tribunal', ['--tribunal=tjms']))->handle();

    Process::assertRan(fn ($processo) => $processo->command === ['php', 'artisan', 'consulta:canario-tribunal', '--tribunal=tjms']);
});
