<?php

use App\Jobs\AvisarPortaAdminJob;
use App\Models\IntegracaoStatus;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Services\Consultas\Saude\PortaDeVenda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * Teste de porta que falha duas vezes seguidas tira a fonte da venda; o primeiro VIVO a devolve.
 * Decisão do Felipe em 20/10/2026 (docs/plataforma/camada-consultas/monitor-fontes-proprias.md).
 */
beforeEach(function () {
    Cache::flush();
    Queue::fake();
    $this->travelTo('2026-10-20 12:00:00');
    IntegracaoStatus::create(['chave' => 'spu_dados_imoveis', 'nome' => 'SPU', 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_OPERACIONAL, 'origem' => IntegracaoStatus::ORIGEM_AUTO]);
});

function statusDaPorta(string $fonte = 'spu_dados_imoveis'): IntegracaoStatus
{
    return IntegracaoStatus::where('chave', $fonte)->sole();
}

function rodadaDaPorta(string $estado, ?Closure $antes = null): PortaDeVenda
{
    $porta = app(PortaDeVenda::class);
    $porta->registrar('http_spu', 'SPU · entrada pública', ['spu_dados_imoveis'], $estado);
    $porta->avisar();

    return $porta;
}

it('a primeira falha só põe em confirmação', function () {
    rodadaDaPorta('ERRO_REDE');

    expect(statusDaPorta()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL)
        ->and(app(PortaDeVenda::class)->emConfirmacao('http_spu'))->toBe('2026-10-20T12:00:00+00:00');
    Queue::assertNotPushed(AvisarPortaAdminJob::class);
});

it('a segunda falha 10 minutos depois tira da venda e avisa uma vez', function () {
    rodadaDaPorta('ERRO_REDE');
    $this->travel(11)->minutes();
    rodadaDaPorta('CONTRATO_ALTERADO');

    expect(statusDaPorta()->status)->toBe(IntegracaoStatus::STATUS_FORA)
        ->and(statusDaPorta()->motivo_auto)->toStartWith(FonteSaudeService::MOTIVO_CANARIO)
        ->and(statusDaPorta()->motivo_auto)->toContain('SPU · entrada pública');
    Queue::assertPushed(AvisarPortaAdminJob::class, fn ($job) => str_contains($job->texto, 'spu_dados_imoveis')
        && str_contains($job->texto, 'saiu da venda'));
    Queue::assertPushed(AvisarPortaAdminJob::class, 1);
});

it('duas falhas em menos de 10 minutos não confirmam', function () {
    rodadaDaPorta('ERRO_REDE');
    $this->travel(2)->minutes();
    rodadaDaPorta('ERRO_REDE');

    expect(statusDaPorta()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
    Queue::assertNotPushed(AvisarPortaAdminJob::class);
});

it('falha isolada seguida de VIVO não derruba nem avisa', function () {
    rodadaDaPorta('ERRO_REDE');
    $this->travel(11)->minutes();
    rodadaDaPorta('VIVO');

    expect(statusDaPorta()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL)
        ->and(app(PortaDeVenda::class)->emConfirmacao('http_spu'))->toBeNull();
    Queue::assertNotPushed(AvisarPortaAdminJob::class);
});

it('VIVO depois da queda devolve à venda e avisa o retorno', function () {
    rodadaDaPorta('ERRO_REDE');
    $this->travel(11)->minutes();
    rodadaDaPorta('ERRO_REDE');
    $this->travel(30)->minutes();
    rodadaDaPorta('VIVO');

    expect(statusDaPorta()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
    Queue::assertPushed(AvisarPortaAdminJob::class, fn ($job) => str_contains($job->texto, 'voltou à venda'));
    Queue::assertPushed(AvisarPortaAdminJob::class, 2);
});

it('VIVO não devolve fonte que saiu por falha paga real', function () {
    statusDaPorta()->update(['status' => IntegracaoStatus::STATUS_FORA,
        'motivo_auto' => '3 alvos distintos sem resposta em 10 min.']);

    rodadaDaPorta('VIVO');

    expect(statusDaPorta()->status)->toBe(IntegracaoStatus::STATUS_FORA);
    Queue::assertNotPushed(AvisarPortaAdminJob::class);
});

it('várias quedas da mesma rodada saem numa mensagem só', function () {
    IntegracaoStatus::create(['chave' => 'siam_processos', 'nome' => 'SIAM', 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_OPERACIONAL, 'origem' => IntegracaoStatus::ORIGEM_AUTO]);
    $rodada = function (string $estado) {
        $porta = app(PortaDeVenda::class);
        $porta->registrar('http_spu', 'SPU', ['spu_dados_imoveis'], $estado);
        $porta->registrar('http_siam', 'SIAM', ['siam_processos'], $estado);
        $porta->avisar();
    };

    $rodada('ERRO_REDE');
    $this->travel(11)->minutes();
    $rodada('ERRO_REDE');

    Queue::assertPushed(AvisarPortaAdminJob::class, 1);
    Queue::assertPushed(AvisarPortaAdminJob::class, fn ($job) => str_contains($job->texto, 'spu_dados_imoveis')
        && str_contains($job->texto, 'siam_processos'));
});

it('porta que nunca passou não tira da venda — é configuração nossa até prova em contrário', function () {
    $rodada = function (string $estado) {
        $porta = app(PortaDeVenda::class);
        $porta->registrar('http_spu', 'SPU', ['spu_dados_imoveis'], $estado, jaPassou: false);
        $porta->avisar();
    };

    $rodada('CONTRATO_ALTERADO');
    $this->travel(11)->minutes();
    $rodada('CONTRATO_ALTERADO');

    expect(statusDaPorta()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL)
        ->and(app(PortaDeVenda::class)->emConfirmacao('http_spu'))->not->toBeNull();
    Queue::assertNotPushed(AvisarPortaAdminJob::class);
});

it('VIVO de outro alvo não devolve fonte que este alvo não derrubou', function () {
    // GeoSampa: o alvo do lote compartilhado cobre os 9 slugs e passa a cada 6 h; o alvo da camada
    // falha a cada 10 min. Sem este corte a fonte oscilou 16×/dia entre 29/10 e 11/11/2026.
    $camada = function (string $estado) {
        $porta = app(PortaDeVenda::class);
        $porta->registrar('http_gs_camada', 'GeoSampa · Processo SIGAC', ['spu_dados_imoveis'], $estado);
        $porta->avisar();
    };
    $lote = function (string $estado) {
        $porta = app(PortaDeVenda::class);
        $porta->registrar('http_gs_lote', 'GeoSampa · lote compartilhado', ['spu_dados_imoveis'], $estado);
        $porta->avisar();
    };

    $camada('CONTRATO_ALTERADO');
    $this->travel(11)->minutes();
    $camada('CONTRATO_ALTERADO');
    expect(statusDaPorta()->status)->toBe(IntegracaoStatus::STATUS_FORA);

    $lote('VIVO');
    expect(statusDaPorta()->status)->toBe(IntegracaoStatus::STATUS_FORA);
    Queue::assertNotPushed(AvisarPortaAdminJob::class, fn ($job) => str_contains($job->texto, 'voltou à venda'));

    $camada('VIVO');
    expect(statusDaPorta()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
    Queue::assertPushed(AvisarPortaAdminJob::class, fn ($job) => str_contains($job->texto, 'voltou à venda'));
});

it('fonte derrubada por um alvo que deixou de cobri-la volta com o VIVO de quem a cobre', function () {
    // TRF1, 03/12/2026: o canário do 2º grau cobria as duas fontes por grau e derrubou o 1º grau, que
    // funcionava. Depois que o alvo passou a cobrir só o seu grau, nenhum VIVO devolvia o 1º grau.
    IntegracaoStatus::create(['chave' => 'trf1_pje_primeiro_grau', 'nome' => 'TRF1 1º', 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_OPERACIONAL, 'origem' => IntegracaoStatus::ORIGEM_AUTO]);
    $porta = app(PortaDeVenda::class);
    $porta->registrar('http_trf1_2g', 'TRF1 2º', ['trf1_pje_primeiro_grau'], 'BLOQUEADO');
    $this->travel(11)->minutes();
    $porta->registrar('http_trf1_2g', 'TRF1 2º', ['trf1_pje_primeiro_grau'], 'BLOQUEADO');
    expect(statusDaPorta('trf1_pje_primeiro_grau')->status)->toBe(IntegracaoStatus::STATUS_FORA);

    $cobertura = ['http_trf1_1g' => ['trf1_pje_primeiro_grau'], 'http_trf1_2g' => ['trf1_pje_segundo_grau']];
    app(PortaDeVenda::class)->registrar('http_trf1_1g', 'TRF1 1º', ['trf1_pje_primeiro_grau'], 'VIVO', cobertura: $cobertura);

    expect(statusDaPorta('trf1_pje_primeiro_grau')->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('com a cobertura informada, alvo que ainda cobre a fonte continua sendo o único que a devolve', function () {
    IntegracaoStatus::create(['chave' => 'geo_camada', 'nome' => 'Camada', 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_OPERACIONAL, 'origem' => IntegracaoStatus::ORIGEM_AUTO]);
    $porta = app(PortaDeVenda::class);
    $porta->registrar('http_camada', 'Camada', ['geo_camada'], 'ERRO_REDE');
    $this->travel(11)->minutes();
    $porta->registrar('http_camada', 'Camada', ['geo_camada'], 'ERRO_REDE');

    app(PortaDeVenda::class)->registrar('http_lote', 'Lote', ['geo_camada'], 'VIVO',
        cobertura: ['http_camada' => ['geo_camada'], 'http_lote' => ['geo_camada']]);

    expect(statusDaPorta('geo_camada')->status)->toBe(IntegracaoStatus::STATUS_FORA);
});
