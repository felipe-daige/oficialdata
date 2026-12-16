<?php

use App\Jobs\CompletarPeriodosJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\ComplementoPeriodosService;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Fontes\Advocacia\TjbaPjePrimeiroGrauFonte;
use App\Services\Consultas\Providers\PjeConsultaPublicaProvider;
use App\Services\SaldoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Botão "Completar" (Felipe, 24/11/2026): lista do tribunal incompleta por período de autuação, o
 * cliente paga para buscar só os períodos que faltaram e o resultado entra no MESMO card.
 */
function resultadoIncompleto(?array $pendentes = null): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $pendentes ??= [
        ['de' => '2021-06-12', 'ate' => '2021-09-30', 'declarados' => null, 'entregues' => 0, 'motivo' => 'nao_pesquisado'],
        ['de' => '2024-01-01', 'ate' => '2024-11-07', 'declarados' => null, 'entregues' => 0, 'motivo' => 'nao_pesquisado'],
    ];
    $bloco = (new TjbaPjePrimeiroGrauFonte)->normalizar(['data' => [[
        'processos' => [['processo' => '8000001-11.2020.8.05.0001', 'identidade_confirmada' => true, 'movimentacoes_nao_servidas' => true]],
        'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 1, 'fichas_truncadas' => 1,
        'relacao_truncada' => $pendentes !== [], 'periodos_pendentes' => $pendentes, 'relacao_raiz' => null,
    ]]])['tjba_pje_primeiro_grau'];
    $id = DB::table('consulta_resultados')->insertGetId([
        'consulta_lote_id' => $loteId, 'participante_id' => $participanteId, 'status' => 'sucesso',
        'resultado_dados' => json_encode(['tjba_pje_primeiro_grau' => $bloco, '_alvo_contexto' => ['documento' => '19131243000197', 'tipo_pessoa' => 'PJ']]),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return [ConsultaResultado::find($id), User::find($userId)];
}

beforeEach(function () {
    config([
        'consultas.complemento_periodos.fontes' => ['tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau'],
        'consultas.orcamento_custo.fontes' => ['tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau'],
        'advocacia.custo_maximo.tjba_pje_primeiro_grau' => 1.60, 'advocacia.busca_processual.margem_busca' => 0.10,
        'advocacia.custo_impostos_taxas_pct' => 15,
        'consultas.providers.tjba_pje.habilitado' => true, 'consultas.providers.tjba_pje.busca_partes_habilitada' => true,
        'consultas.providers.tjba_pje.custo_captcha' => 0.04, 'services.twocaptcha.key' => 'teste',
        'advocacia.fontes_publicas_liberadas' => ['tjba_pje_primeiro_grau'],
    ]);
});

it('orça só as janelas pendentes, mais recentes primeiro, pelo custo máximo com margem e impostos', function () {
    [$resultado] = resultadoIncompleto();

    $orcamento = app(ComplementoPeriodosService::class)->orcamento($resultado, 'tjba_pje_primeiro_grau');

    // (1,60 + 0,10) ÷ 0,85 = 2,00.
    expect($orcamento['preco'])->toBe(2.0)
        ->and($orcamento['janelas'])->toBe([['de' => '2024-01-01', 'ate' => '2024-11-07'], ['de' => '2021-06-12', 'ate' => '2021-09-30']])
        ->and($orcamento['total_janelas'])->toBe(2);
});

// Lote 1170 (24/11/2026): sobraram 5 dias com mais de 30 processos. Um dia não se divide: o cliente pagaria à toa.
it('não vende o dia isolado que o tribunal já contou e não mostra inteiro', function () {
    $dia = ['de' => '2024-10-18', 'ate' => '2024-10-18', 'declarados' => 34, 'entregues' => 30, 'limitada' => false, 'motivo' => 'contado'];
    [$soDias] = resultadoIncompleto([$dia]);
    [$misto] = resultadoIncompleto([$dia, ['de' => '2024-10-04', 'ate' => '2024-10-04', 'declarados' => null, 'entregues' => 0, 'motivo' => 'falhou'],
        ['de' => '2021-06-12', 'ate' => '2021-09-30', 'declarados' => null, 'entregues' => 0, 'motivo' => 'nao_pesquisado']]);
    $servico = app(ComplementoPeriodosService::class);

    expect($servico->orcamento($soDias, 'tjba_pje_primeiro_grau'))->toBeNull()
        ->and($servico->oferta($soDias, 'tjba_pje_primeiro_grau'))->toBeNull()
        ->and($servico->orcamento($misto, 'tjba_pje_primeiro_grau')['janelas'])->toBe([['de' => '2024-10-04', 'ate' => '2024-10-04'], ['de' => '2021-06-12', 'ate' => '2021-09-30']]);
});

it('não oferece nada para lista completa, fonte fora da lista ou bloco antigo sem janelas', function () {
    [$completo] = resultadoIncompleto([]);
    [$incompleto] = resultadoIncompleto();
    $servico = app(ComplementoPeriodosService::class);

    expect($servico->orcamento($completo, 'tjba_pje_primeiro_grau'))->toBeNull()
        ->and($servico->orcamento($incompleto, 'tjsp_primeiro_grau'))->toBeNull();

    config(['consultas.complemento_periodos.fontes' => []]);
    expect($servico->orcamento($incompleto, 'tjba_pje_primeiro_grau'))->toBeNull();
});

it('debita o preço exato, cria o lote e enfileira; clique duplo não cobra de novo', function () {
    Queue::fake();
    [$resultado, $user] = resultadoIncompleto();
    app(SaldoService::class)->add($user, 10.0, type: 'manual_add', description: 'teste');

    $lote = app(ComplementoPeriodosService::class)->iniciar($user, $resultado, 'tjba_pje_primeiro_grau');

    expect((float) $lote->creditos_cobrados)->toBe(2.0)
        ->and($lote->resultado_resumo['modo'])->toBe('complemento_periodos')
        ->and((float) app(SaldoService::class)->getBalance($user->fresh()))->toBe(8.0);
    Queue::assertPushed(CompletarPeriodosJob::class, fn ($job) => $job->loteId === $lote->id && count($job->janelas) === 2);

    expect(fn () => app(ComplementoPeriodosService::class)->iniciar($user, $resultado, 'tjba_pje_primeiro_grau'))
        ->toThrow(RuntimeException::class);
    expect((float) app(SaldoService::class)->getBalance($user->fresh()))->toBe(8.0);
});

it('sem saldo não cobra nem enfileira', function () {
    Queue::fake();
    [$resultado, $user] = resultadoIncompleto();

    expect(fn () => app(ComplementoPeriodosService::class)->iniciar($user, $resultado, 'tjba_pje_primeiro_grau'))
        ->toThrow(RuntimeException::class, 'Saldo insuficiente');
    Queue::assertNothingPushed();
});

it('o job busca só as janelas, dentro do que foi pago, e junta no card', function () {
    [$resultado, $user] = resultadoIncompleto();
    app(SaldoService::class)->add($user, 10.0, type: 'manual_add', description: 'teste');
    Queue::fake();
    $lote = app(ComplementoPeriodosService::class)->iniciar($user, $resultado, 'tjba_pje_primeiro_grau');
    $job = Queue::pushed(CompletarPeriodosJob::class)->first();

    $pedido = null;
    \Pest\Laravel\partialMock(PjeConsultaPublicaProvider::class)->shouldReceive('consultar')->once()
        ->andReturnUsing(function (string $slug, array $params) use (&$pedido) {
            $pedido = $params;

            return new RespostaProvider('sucesso', 200, ['data' => [[
                'processos' => [['processo' => '8000009-99.2024.8.05.0001', 'identidade_confirmada' => true, 'movimentacoes_nao_servidas' => true]],
                'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 1, 'relacao_truncada' => false, 'periodos_pendentes' => [],
            ]]], null, false, 0.40);
        });

    app()->call([$job, 'handle']);

    // R$ 2,00 × 0,85 = 1,70 → 42 buscas (o provider ainda corta em 40).
    expect($pedido['periodos'])->toBe($job->janelas)->and($pedido['max_buscas'])->toBe(42);
    $bloco = ConsultaResultado::find($resultado->id)->resultado_dados['tjba_pje_primeiro_grau'];
    expect(array_column($bloco['registros'], 'processo'))->toBe(['8000001-11.2020.8.05.0001', '8000009-99.2024.8.05.0001'])
        ->and($bloco['periodos_pendentes'])->toBe([])
        ->and($bloco['relacao_limitada'])->toBeFalse()
        ->and(ConsultaLote::find($lote->id)->status)->toBe('concluido')
        ->and((float) app(SaldoService::class)->getBalance($user->fresh()))->toBe(8.0);
});

it('origem que não responde devolve o valor e não mexe no card', function () {
    [$resultado, $user] = resultadoIncompleto();
    app(SaldoService::class)->add($user, 10.0, type: 'manual_add', description: 'teste');
    Queue::fake();
    $lote = app(ComplementoPeriodosService::class)->iniciar($user, $resultado, 'tjba_pje_primeiro_grau');
    $job = Queue::pushed(CompletarPeriodosJob::class)->first();
    $antes = ConsultaResultado::find($resultado->id)->resultado_dados;

    \Pest\Laravel\partialMock(PjeConsultaPublicaProvider::class)->shouldReceive('consultar')->once()
        ->andReturn(new RespostaProvider('retry', 200, [], 'O PJe TJBA não confirmou uma pesquisa completa.', false, 0.20));

    app()->call([$job, 'handle']);

    expect(ConsultaResultado::find($resultado->id)->resultado_dados)->toBe($antes)
        ->and(ConsultaLote::find($lote->id)->status)->toBe('erro')
        ->and((float) app(SaldoService::class)->getBalance($user->fresh()))->toBe(10.0);
});

it('resposta que não pesquisou nenhuma janela também devolve', function () {
    [$resultado, $user] = resultadoIncompleto();
    app(SaldoService::class)->add($user, 10.0, type: 'manual_add', description: 'teste');
    Queue::fake();
    app(ComplementoPeriodosService::class)->iniciar($user, $resultado, 'tjba_pje_primeiro_grau');
    $job = Queue::pushed(CompletarPeriodosJob::class)->first();

    \Pest\Laravel\partialMock(PjeConsultaPublicaProvider::class)->shouldReceive('consultar')->once()
        ->andReturn(new RespostaProvider('nao_encontrado', 200, ['data' => [[
            'processos' => [], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 0, 'relacao_truncada' => true,
            'periodos_pendentes' => array_map(fn ($j) => $j + ['declarados' => null, 'entregues' => 0, 'motivo' => 'nao_pesquisado'], $job->janelas),
        ]]], null, false, 0.0));

    app()->call([$job, 'handle']);

    expect((float) app(SaldoService::class)->getBalance($user->fresh()))->toBe(10.0);
});

it('o dono do resultado vê o botão no card e outra conta não completa', function () {
    [$resultado, $user] = resultadoIncompleto();
    $oferta = app(ComplementoPeriodosService::class)->oferta($resultado, 'tjba_pje_primeiro_grau');

    expect($oferta['preco_label'])->toBe('R$ 2,00')->and($oferta['janelas'])->toBe(2);

    $this->actingAs(User::factory()->create())
        ->postJson(route('app.consulta.complemento.iniciar', ['resultado' => $resultado->id, 'fonte' => 'tjba_pje_primeiro_grau']))
        ->assertNotFound();
});

it('o card do tribunal na visão completa mostra o botão com o preço', function () {
    [$resultado, $user] = resultadoIncompleto();
    DB::table('consulta_lotes')->where('id', $resultado->consulta_lote_id)->update([
        'status' => 'concluido', 'fontes_selecionadas' => json_encode(['tjba_pje_primeiro_grau']), 'processado_em' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('app.consulta.lote.show', ['id' => $resultado->consulta_lote_id, 'visao' => 'completa']))
        ->assertOk()
        ->assertSee('Completar a lista')
        ->assertSee('Completar por R$ 2,00')
        ->assertSee(route('app.consulta.complemento.iniciar', ['resultado' => $resultado->id, 'fonte' => 'tjba_pje_primeiro_grau']), false);
});

it('o painel da busca nacional mostra o mesmo botão no tribunal incompleto', function () {
    [$resultado, $user] = resultadoIncompleto();
    DB::table('consulta_lotes')->where('id', $resultado->consulta_lote_id)->update([
        'status' => 'concluido', 'fontes_selecionadas' => json_encode(['tjba_pje_primeiro_grau']), 'processado_em' => now(),
        'resultado_resumo' => json_encode(['api_slug' => \App\Services\Api\EspecificacaoBuscaProcessualNacional::SLUG, 'busca_nacional' => [
            'documento' => '19131243000197', 'fontes' => ['tjba_pje_primeiro_grau'], 'precos' => ['tjba_pje_primeiro_grau' => 0.0], 'fatias' => 1,
        ]]),
    ]);

    $this->actingAs($user)
        ->get(route('app.consulta.lote.show', ['id' => $resultado->consulta_lote_id]))
        ->assertOk()
        ->assertSee('Completar por R$ 2,00');
});

it('o job retoma a faixa da API 2.x com os limites de data e atualiza o mesmo card', function () {
    config(['consultas.providers.tjba_pje.max_fichas' => 0, 'services.twocaptcha.intervalo_segundos' => 1]);
    $janelas = [['de' => '2024-01-01', 'ate' => '2024-11-07', 'motivo' => 'nao_pesquisado']];
    [$resultado, $user] = resultadoIncompleto($janelas);
    app(SaldoService::class)->add($user, 10.0, type: 'manual_add', description: 'teste');
    Queue::fake();
    $lote = app(ComplementoPeriodosService::class)->iniciar($user, $resultado, 'tjba_pje_primeiro_grau');
    $job = Queue::pushed(CompletarPeriodosJob::class)->first();
    Http::preventStrayRequests();
    Http::fake([
        'pje1g-consulta-api.tjba.jus.br/v1/captcha/configuracao' => Http::response([
            'result' => ['provedor' => 'TENCENT', 'chave' => '123456789'],
        ]),
        '2captcha.com/in.php' => Http::response(['status' => 1, 'request' => 'tarefa-1']),
        '2captcha.com/res.php*' => Http::response(['status' => 1, 'request' => [
            'ret' => 0, 'appid' => '123456789', 'ticket' => 'teste', 'randstr' => '@teste',
        ]]),
        'pje1g-consulta-api.tjba.jus.br/v1/processos?*' => function ($request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            expect($query)->toMatchArray(['dataAutuacaoInicio' => '2024-01-01', 'dataAutuacaoFim' => '2024-11-07',
                'documento' => '19131243000197', 'tencentTicket' => 'teste']);

            return Http::response(['result' => [['numeroProcesso' => '8000009-99.2024.8.05.0001']],
                'pageInfo' => ['current' => 1, 'last' => 1, 'count' => 1], 'messages' => []]);
        },
    ]);

    app()->call([$job, 'handle']);

    Http::assertSentCount(4);
    $bloco = $resultado->refresh()->resultado_dados['tjba_pje_primeiro_grau'];
    expect($lote->refresh()->status)->toBe('concluido')
        ->and(array_column($bloco['registros'], 'processo'))->toBe(['8000001-11.2020.8.05.0001', '8000009-99.2024.8.05.0001'])
        ->and($bloco['periodos_pendentes'])->toBe([])
        ->and($bloco['relacao_limitada'])->toBeFalse();
});
