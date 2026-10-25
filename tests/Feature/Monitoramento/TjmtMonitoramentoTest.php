<?php

use App\Jobs\RetomarVigilanciaTjmtJob;
use App\Models\Alerta;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\VigilanciaParte;
use App\Notifications\AlertaImediatoNotification;
use App\Notifications\MonitoramentoDigestNotification;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjmtProcessosFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\VarreduraProcessos;
use App\Services\Monitoramento\VigilanciaPartes;
use App\Services\Monitoramento\VigilanciaTjmt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bus::fake();
    Notification::fake();
    Http::preventStrayRequests();
    config(['consultas.providers.tjmt_consulta.habilitado' => true,
        'consultas.providers.tjmt_consulta.pausa_ms' => 0,
        'advocacia.fontes_publicas_liberadas' => ['tjmt_processos'],
        'advocacia.fontes_janela_admin' => [], 'monitoramento_processos.vigilancia_parte.habilitada' => true]);
    app()->instance(FonteRegistry::class, new FonteRegistry([new TjmtProcessosFonte]));
    $this->user = usuarioNoPlano('essencial');
    $this->user->update(['alertas_monitoramento' => true, 'alertas_monitoramento_cadencia' => 'diario']);
    $this->cliente = Cliente::create(['user_id' => $this->user->id, 'tipo_pessoa' => 'PJ',
        'documento' => '00000000000191', 'nome' => 'Parte de controle']);
    $this->v = VigilanciaParte::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id,
        'tribunal' => '8.11', 'grau' => 1, 'status' => 'ativa', 'frequencia_dias' => 7,
        'preco_mensal' => 1, 'cobranca_por_verificacao' => true, 'proxima_varredura_em' => now()]);
});

function paginaVigilanciaTjmt(int $pagina, int $paginas = 5, array $extras = []): RespostaProvider
{
    return new RespostaProvider('sucesso', 200, ['data' => [['processos' => [
        $extras + ['processo' => sprintf('%07d1120268110001', $pagina), 'codigo_processo' => (string) $pagina,
            'grau' => 1, 'identidade_confirmada' => true, 'leitura_rasa' => true, 'movimentacoes_nao_servidas' => true],
    ], 'pagina_atual' => $pagina, 'paginas' => $paginas, 'total_encontrado' => $paginas,
        'fichas_truncadas' => 1, 'resultados_restritos' => 0]]]);
}

function providerVigilanciaTjmt(Closure $resposta): void
{
    $p = Mockery::mock(ConsultaProvider::class);
    $p->shouldReceive('nome')->andReturn('tjmt_consulta');
    $p->shouldReceive('consultar')->andReturnUsing($resposta);
    app()->instance(ConsultaProvider::class, $p);
    test()->mock(ProviderResolver::class)->shouldReceive('resolver')->with('tjmt_consulta')->andReturn($p);
}

test('descoberta percorre todas as páginas com continuação, sem voltar ao rodízio de uma página', function () {
    $paginas = [];
    providerVigilanciaTjmt(function ($s, $p) use (&$paginas) {
        expect($p['somente_relacao'])->toBeTrue();
        $paginas[] = $p['pagina'];

        return paginaVigilanciaTjmt($p['pagina']);
    });
    $r = app(VigilanciaPartes::class)->executar(collect([$this->v]));
    expect($r['novos'])->toBe(4)->and($r['pendentes'])->toBe(1)
        ->and($this->v->fresh()->ultima_varredura_em)->toBeNull()
        ->and($this->v->fresh()->tjmt_coleta['proxima_pagina'])->toBe(5);
    Bus::assertDispatched(RetomarVigilanciaTjmtJob::class);
    $v = $this->v->fresh();
    (new RetomarVigilanciaTjmtJob($v->id, $v->documento(), $v->tjmt_coleta['id']))->handle(app(VigilanciaPartes::class));
    expect($paginas)->toBe(range(1, 5))->and(Processo::count())->toBe(5)
        ->and($v->fresh()->tjmt_coleta['concluida'])->toBeTrue()
        ->and($v->fresh()->varreduras_total)->toBe(1)
        ->and($v->fresh()->ultima_varredura_em)->not->toBeNull();
    Notification::assertNothingSent();
});

test('falha retoma a página pendente e não transforma silêncio em verificação concluída', function () {
    $falha = true;
    providerVigilanciaTjmt(function ($s, $p) use (&$falha) {
        return $falha && $p['pagina'] === 2 ? new RespostaProvider('retry', 500, []) : paginaVigilanciaTjmt($p['pagina'], 2);
    });
    $r = app(VigilanciaTjmt::class)->executar($this->v);
    expect($r['sem_resposta'])->toBe(1)->and($this->v->fresh()->tjmt_coleta['proxima_pagina'])->toBe(2)
        ->and($this->v->fresh()->ultima_varredura_em)->toBeNull();
    $falha = false;
    app(VigilanciaTjmt::class)->executar($this->v->fresh());
    expect(Processo::count())->toBe(2)->and($this->v->fresh()->varreduras_total)->toBe(1);
});

test('continuação não cobra outra verificação nem consome mais saldo', function () {
    $this->user->update(['credits' => 100]);
    providerVigilanciaTjmt(fn ($s, $p) => paginaVigilanciaTjmt($p['pagina']));
    $cobranca = app(CobrancaMonitoramento::class);
    expect($cobranca->cobrarVigilancia($this->v, true))->toBe(CobrancaMonitoramento::COBRADO);
    app(VigilanciaTjmt::class)->executar($this->v->fresh());
    $saldo = $this->user->fresh()->credits;
    $this->v->refresh()->update(['proxima_varredura_em' => now()->subSecond()]);
    expect($cobranca->cobrarVigilancia($this->v, true))->toBe(CobrancaMonitoramento::COBRADO)
        ->and($this->user->fresh()->credits)->toBe($saldo);
    $ultima = Cache::get('monitoramento:cobranca:parte:'.$this->v->id);
    expect($ultima['base'])->toBe('continuacao');
});

test('cancelamento durante resposta impede gravação e um job antigo não ressuscita a coleta', function () {
    providerVigilanciaTjmt(function () {
        app(VigilanciaPartes::class)->cancelar($this->v->fresh());

        return paginaVigilanciaTjmt(1);
    });
    $r = app(VigilanciaTjmt::class)->executar($this->v);
    expect($r['canceladas'])->toBe(1)->and(Processo::count())->toBe(0)->and(Alerta::count())->toBe(0)
        ->and($this->v->fresh()->tjmt_coleta)->toBeNull();
});

test('documento não confirmado nunca vincula processo e consta no alcance parcial', function () {
    providerVigilanciaTjmt(fn () => paginaVigilanciaTjmt(1, 1, ['identidade_confirmada' => false]));
    $r = app(VigilanciaTjmt::class)->executar($this->v);
    expect($r['novos'])->toBe(0)->and(Processo::count())->toBe(0)
        ->and($this->v->fresh()->tjmt_coleta['nao_confirmados'])->toBe(1);
});

test('número não localizado de um cliente não herda o sucesso do processo irmão', function () {
    $p = Processo::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id,
        'numero_cnj' => '10341240420268110000', 'tribunal' => '8.11', 'monitorado' => true]);
    $ausente = Processo::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id,
        'numero_cnj' => '10094738120238110041', 'tribunal' => '8.11', 'monitorado' => true]);
    providerVigilanciaTjmt(fn ($s, $params) => isset($params['processo']) && $params['processo'] === $p->numero_cnj
        ? new RespostaProvider('sucesso', 200, ['data' => [['processos' => [['processo' => $p->numero_cnj, 'grau' => 2,
            'ultimas_movimentacoes' => [['data' => '01/10/2026', 'movimento' => 'Distribuído']]]]]]])
        : new RespostaProvider('nao_encontrado', 200, ['data' => [['processos' => []]]]));
    app(VarreduraProcessos::class)->executar(collect([$p, $ausente]));
    expect(DB::table('monitoramento_execucoes')->where('alvo_id', $p->id)->value('desfecho'))->toBe('sem_novidade')
        ->and(DB::table('monitoramento_execucoes')->where('alvo_id', $ausente->id)->value('desfecho'))->toBe('nao_localizado');
});

test('HTTP TJMT até o alerta respeita linha de base, cadência e duas novidades distintas', function (string $cadencia) {
    $this->user->update(['alertas_monitoramento_cadencia' => $cadencia]);
    $busca = json_decode(file_get_contents(base_path('tests/Fixtures/Tjmt/busca_numero_agravo.json')), true);
    $detalhe = json_decode(file_get_contents(base_path('tests/Fixtures/Tjmt/detalhe_agravo.json')), true);
    $fase = 0;
    Http::fake(function ($request) use ($busca, $detalhe, &$fase) {
        if (str_contains($request->url(), '/ProcessosJudiciais/v2')) {
            return Http::response($busca);
        }
        $d = $detalhe;
        foreach (range(1, max(1, $fase)) as $i) {
            if ($fase > 0) {
                $d['eventos'][] = ['idProcessoEvento' => 999000 + $i, 'data' => now()->format('Y-m-d').'T12:00:00',
                    'descricao' => 'Decisão proferida sobre o pedido '.$i];
            }
        }

        return Http::response($d);
    });
    $p = Processo::create(['user_id' => $this->user->id, 'numero_cnj' => '10341240420268110000',
        'tribunal' => '8.11', 'grau' => 2, 'monitorado' => true, 'monitorado_desde' => now()]);
    $motor = app(VarreduraProcessos::class);
    $motor->executar(collect([$p]));
    Notification::assertNothingSent();
    expect(Alerta::count())->toBe(0);
    $fase = 1;
    $motor->executar(collect([$p->fresh()]));
    expect(Alerta::count())->toBe(1);
    if ($cadencia === 'diario') {
        Notification::assertNothingSent();
        $this->artisan('monitoramento:digest', ['--user' => $this->user->id])->assertSuccessful();
        Notification::assertSentTo($this->user, MonitoramentoDigestNotification::class);
    } else {
        Notification::assertSentTo($this->user, AlertaImediatoNotification::class);
    }
    $fase = 2;
    $motor->executar(collect([$p->fresh()]));
    expect(Alerta::count())->toBe(2);
    if ($cadencia === 'diario') {
        $this->artisan('monitoramento:digest', ['--user' => $this->user->id])->assertSuccessful();
        Notification::assertSentToTimes($this->user, MonitoramentoDigestNotification::class, 2);
    } else {
        Notification::assertSentToTimes($this->user, AlertaImediatoNotification::class, 2);
    }
    $motor->executar(collect([$p->fresh()]));
    expect(Alerta::count())->toBe(2);
})->with(['imediato', 'diario']);

test('retomada conclui a espera da mesma execução sem duplicar etapas', function () {
    providerVigilanciaTjmt(fn ($s, $p) => paginaVigilanciaTjmt($p['pagina']));
    app(VigilanciaTjmt::class)->executar($this->v);
    $v = $this->v->fresh();
    Cache::put('vigilancia:espera:tjmt:'.$v->id, ['user' => $v->user_id, 'tab' => 'tjmt', 'execucao' => $v->tjmt_coleta['id']]);
    Cache::put('progresso:'.$v->user_id.':tjmt', ['status' => 'processando', 'total_vigilancias' => 1,
        'vigilancias_feitas' => 0, 'pendentes_tjmt' => [$v->id], 'achados' => 4]);
    $job = new RetomarVigilanciaTjmtJob($v->id, $v->documento(), $v->tjmt_coleta['id']);
    $job->handle(app(VigilanciaPartes::class));
    $job->handle(app(VigilanciaPartes::class));
    expect(Cache::get('progresso:'.$v->user_id.':tjmt'))->toMatchArray([
        'status' => 'concluido', 'progresso' => 100, 'vigilancias_feitas' => 1, 'achados' => 5, 'pendentes_tjmt' => [],
    ]);
});
