<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\FranquiaConsumoRegistro;
use App\Models\SaldoTransacao;
use App\Services\Consultas\DesfechoLoteResolver;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\FecharLoteService;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Support\Api\PrecoBuscaNacional;
use App\Support\Consultas\ChavesEstornoLote;
use App\Support\Consultas\EixoFranquia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Fechamento da busca nacional (docs/plataforma/api/busca-processual-nacional.md §5): a busca roda
 * em CADEIA de fatias no mesmo lote e alvo, então o estorno é por fatia; tribunal que nunca rodou
 * é devolvido; a unidade de cota só volta se nada entregou; e a janela de "travado" é a da busca.
 */
const FONTES_FECHAMENTO_BUSCA = ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'tjsc_eproc_primeiro_grau', 'trf4_processos_primeiro_grau'];

/** @return array{0: ConsultaLote, 1: int, 2: int} lote, participante, user */
function loteBuscaNacionalFechamento(float $cobrado = 3.90, bool $comCota = false): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    $precos = PrecoBuscaNacional::ratear($cobrado, FONTES_FECHAMENTO_BUSCA);
    $cotaId = null;

    if ($comCota) {
        $conta = Account::firstOrCreate(['owner_user_id' => $userId], ['nome' => 'Conta '.$userId]);
        $cotaId = FranquiaConsumoRegistro::create([
            'account_id' => $conta->id, 'eixo' => EixoFranquia::CONSULTAS, 'unidades' => 1,
            'fonte_chave' => PrecoBuscaNacional::CHAVE_COTA, 'alvo_chave' => "participante:{$participanteId}",
            'consulta_lote_id' => $loteId, 'created_at' => now(),
        ])->id;
        $precos = array_fill_keys(FONTES_FECHAMENTO_BUSCA, 0.0);
        $cobrado = 0.0;
    }

    ConsultaLote::whereKey($loteId)->update([
        'origem' => ConsultaLote::ORIGEM_API,
        'creditos_cobrados' => $cobrado,
        'fontes_selecionadas' => json_encode(FONTES_FECHAMENTO_BUSCA),
        'resultado_resumo' => json_encode([
            'api_slug' => 'busca-processual-nacional',
            'busca_nacional' => ['fontes' => FONTES_FECHAMENTO_BUSCA, 'precos' => $precos, 'cota_registro_id' => $cotaId, 'fatias' => 3,
                'composicao_fatias' => [['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'], ['tjsc_eproc_primeiro_grau'], ['trf4_processos_primeiro_grau']]],
        ]),
    ]);

    return [ConsultaLote::find($loteId), $participanteId, $userId];
}

function entregarTribunal(ConsultaLote $lote, int $participanteId, string $fonte, string $status = 'sucesso'): void
{
    app(PersistenciaCnpj::class)->gravar($lote->id, 'participante', $participanteId,
        new ResultadoFonte($fonte, [$fonte => ['status' => 'Negativa', 'registros' => []]], $status, 0));
}

function estornadoNoLote(ConsultaLote $lote): float
{
    return round((float) SaldoTransacao::where('source_type', ConsultaLote::class)->where('source_id', $lote->id)
        ->where('type', 'consulta_refund')->sum('amount'), 2);
}

it('a chave de estorno ganha a fatia, e sem fatia continua a de sempre', function () {
    expect(ChavesEstornoLote::valor(7, 'participante', 9))->toBe('consulta_estorno:7:participante:9')
        ->and(ChavesEstornoLote::valor(7, 'participante', 9, 2))->toBe('consulta_estorno:7:participante:9:f2')
        ->and(ChavesEstornoLote::fontes(7, 'participante', 9))->toBe('consulta_estorno_fontes:7:participante:9')
        ->and(ChavesEstornoLote::fontes(7, 'participante', 9, 0))->toBe('consulta_estorno_fontes:7:participante:9:f0');
});

it('duas fatias do mesmo alvo não apagam o estorno uma da outra', function () {
    [$lote, $p] = loteBuscaNacionalFechamento();
    $precos = $lote->resultado_resumo['busca_nacional']['precos'];
    foreach (FONTES_FECHAMENTO_BUSCA as $f) {
        entregarTribunal($lote, $p, $f, in_array($f, ['tjsp_esaj_primeiro_grau', 'tjsc_eproc_primeiro_grau'], true) ? 'nao_aplicavel' : 'sucesso');
    }
    Cache::put(ChavesEstornoLote::valor($lote->id, 'participante', $p, 0), $precos['tjsp_esaj_primeiro_grau'], 3600);
    Cache::put(ChavesEstornoLote::fontes($lote->id, 'participante', $p, 0), ['tjsp_esaj_primeiro_grau'], 3600);
    Cache::put(ChavesEstornoLote::valor($lote->id, 'participante', $p, 1), $precos['tjsc_eproc_primeiro_grau'], 3600);
    Cache::put(ChavesEstornoLote::fontes($lote->id, 'participante', $p, 1), ['tjsc_eproc_primeiro_grau'], 3600);

    app(FecharLoteService::class)->fechar($lote->id);

    expect(estornadoNoLote($lote))->toBe(round($precos['tjsp_esaj_primeiro_grau'] + $precos['tjsc_eproc_primeiro_grau'], 2));
});

it('tribunal que nunca rodou (fatia morta) é estornado no fechamento', function () {
    [$lote, $p] = loteBuscaNacionalFechamento();
    $precos = $lote->resultado_resumo['busca_nacional']['precos'];
    entregarTribunal($lote, $p, 'tjsp_esaj_primeiro_grau');
    entregarTribunal($lote, $p, 'tjsp_esaj_segundo_grau');

    app(FecharLoteService::class)->fechar($lote->id);

    expect(estornadoNoLote($lote))->toBe(round($precos['tjsc_eproc_primeiro_grau'] + $precos['trf4_processos_primeiro_grau'], 2));
});

it('tribunal com pendência aberta não é estornado como "não rodou" — a pendência é dona do valor', function () {
    [$lote, $p, $userId] = loteBuscaNacionalFechamento();
    $precos = $lote->resultado_resumo['busca_nacional']['precos'];
    entregarTribunal($lote, $p, 'tjsp_esaj_primeiro_grau');
    entregarTribunal($lote, $p, 'tjsp_esaj_segundo_grau');
    ConsultaPendencia::create([
        'user_id' => $userId, 'tipo' => ConsultaPendencia::TIPO_CONSULTA_CNPJ, 'referencia_id' => $lote->id,
        'fonte' => 'tjsc_eproc_primeiro_grau', 'alvo_tipo' => 'participante', 'alvo_id' => $p,
        'status' => ConsultaPendencia::STATUS_AGUARDANDO, 'valor_retido' => $precos['tjsc_eproc_primeiro_grau'],
    ]);

    app(FecharLoteService::class)->fechar($lote->id);

    expect(estornadoNoLote($lote))->toBe($precos['trf4_processos_primeiro_grau']);
});

it('fechar duas vezes não estorna duas vezes', function () {
    [$lote, $p] = loteBuscaNacionalFechamento();
    entregarTribunal($lote, $p, 'tjsp_esaj_primeiro_grau');

    app(FecharLoteService::class)->fechar($lote->id);
    $primeiro = estornadoNoLote($lote);
    app(FecharLoteService::class)->fechar($lote->id);

    expect(estornadoNoLote($lote))->toBe($primeiro)->and($primeiro)->toBeGreaterThan(0.0);
});

it('com cota: todos falham → a unidade volta', function () {
    [$lote, $p] = loteBuscaNacionalFechamento(comCota: true);
    foreach (FONTES_FECHAMENTO_BUSCA as $i => $f) {
        entregarTribunal($lote, $p, $f, 'nao_aplicavel');
    }
    Cache::put(ChavesEstornoLote::fontes($lote->id, 'participante', $p, 0), ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'], 3600);
    Cache::put(ChavesEstornoLote::fontes($lote->id, 'participante', $p, 1), ['tjsc_eproc_primeiro_grau'], 3600);
    Cache::put(ChavesEstornoLote::fontes($lote->id, 'participante', $p, 2), ['trf4_processos_primeiro_grau'], 3600);

    app(FecharLoteService::class)->fechar($lote->id);

    expect(FranquiaConsumoRegistro::where('consulta_lote_id', $lote->id)->value('estornado_em'))->not->toBeNull();
});

it('com cota: um tribunal entrega → a unidade fica', function () {
    [$lote, $p] = loteBuscaNacionalFechamento(comCota: true);
    entregarTribunal($lote, $p, 'tjsp_esaj_primeiro_grau');
    foreach (['tjsp_esaj_segundo_grau', 'tjsc_eproc_primeiro_grau', 'trf4_processos_primeiro_grau'] as $f) {
        entregarTribunal($lote, $p, $f, 'nao_aplicavel');
    }
    Cache::put(ChavesEstornoLote::fontes($lote->id, 'participante', $p, 0), ['tjsp_esaj_segundo_grau'], 3600);
    Cache::put(ChavesEstornoLote::fontes($lote->id, 'participante', $p, 1), ['tjsc_eproc_primeiro_grau'], 3600);
    Cache::put(ChavesEstornoLote::fontes($lote->id, 'participante', $p, 2), ['trf4_processos_primeiro_grau'], 3600);

    app(FecharLoteService::class)->fechar($lote->id);

    expect(FranquiaConsumoRegistro::where('consulta_lote_id', $lote->id)->value('estornado_em'))->toBeNull();
});

it('o fechamento preserva api_slug e o plano da busca no resumo', function () {
    [$lote, $p] = loteBuscaNacionalFechamento();
    entregarTribunal($lote, $p, 'tjsp_esaj_primeiro_grau');

    app(FecharLoteService::class)->fechar($lote->id, resumo: ['engine' => 'laravel']);
    $resumo = $lote->fresh()->resultado_resumo;

    expect($resumo['api_slug'])->toBe('busca-processual-nacional')
        ->and($resumo['busca_nacional']['fontes'])->toBe(FONTES_FECHAMENTO_BUSCA)
        ->and($resumo['engine'])->toBe('laravel');
});

it('a janela de travado da busca nacional é a dela; lote comum segue a padrão', function () {
    [$lote] = loteBuscaNacionalFechamento();
    [$comumId] = montarLoteParticipante();
    $desfecho = app(DesfechoLoteResolver::class);

    expect($desfecho->janelaMinutosDe($lote))->toBe(90)
        ->and($desfecho->janelaMinutosDe(ConsultaLote::find($comumId)))->toBe($desfecho->janelaMinutos());
});

it('expirar-travados não fecha a busca nacional aos 30 min, e fecha o lote comum', function () {
    [$lote] = loteBuscaNacionalFechamento();
    [$comumId] = montarLoteParticipante();
    ConsultaLote::whereIn('id', [$lote->id, $comumId])->update(['created_at' => now()->subMinutes(30)]);

    $this->artisan('consultas:expirar-travados')->assertSuccessful();

    expect($lote->fresh()->status)->toBe(ConsultaLote::STATUS_PROCESSANDO)
        ->and(ConsultaLote::find($comumId)->status)->toBe(ConsultaLote::STATUS_ERRO);

    ConsultaLote::whereKey($lote->id)->update(['created_at' => now()->subMinutes(95)]);
    $this->artisan('consultas:expirar-travados')->assertSuccessful();

    expect($lote->fresh()->status)->toBe(ConsultaLote::STATUS_ERRO);
});

describe('motor de verdade', function () {
    beforeEach(function () {
        Storage::fake('local');
        config()->set('consultas.infosimples_ativo', true);
        config()->set('consultas.providers.infosimples.token', 'tok');
        config()->set('consultas.providers.stj_certidoes.pausa_ms', 0);
        config()->set('consultas.retry.auto.max_tentativas', 0);
        config()->set('consultas.retry.auto.por_fonte', []);
        config()->set('advocacia.fontes_pf_liberadas', ['certidao_stj']);
        config()->set('advocacia.fontes_publicas_liberadas', ['certidao_stj_direta']);
    });

    it('o job de uma fatia grava o estorno na chave DA FATIA', function () {
        [$loteId, $participanteId, $userId] = montarLoteParticipante();
        Http::fake([
            'processo.stj.jus.br/*' => Http::sequence()
                ->push('<html>form</html>')
                ->push('<html><input type="hidden" id="idMensagem_1" value="CPF/CNPJ inexistente"></html>'),
            'api.infosimples.com/*' => Http::response(['code' => 500], 500),
        ]);

        ProcessarConsultaJob::dispatchSync(
            loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
            tabId: 'tab-test', consultasIncluidas: ['certidao_stj'],
            alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107'],
            etapas: ['Preparando consulta', 'Certidões'],
            precosVenda: ['certidao_stj' => 0.97],
            fatia: 1,
        );

        expect(Cache::get(ChavesEstornoLote::fontes($loteId, 'participante', $participanteId, 1)))->toBe(['certidao_stj'])
            ->and((float) Cache::get(ChavesEstornoLote::valor($loteId, 'participante', $participanteId, 1)))->toBe(0.97)
            ->and(Cache::has(ChavesEstornoLote::valor($loteId, 'participante', $participanteId)))->toBeFalse();
    });

    // Felipe, 11/11/2026: "corrija o tribunal que fica esperando nova tentativa". Na busca, o
    // tribunal pendurado saía `falhou` + `estornado: true` com o valor RETIDO, e o resultado mudava
    // depois do `200` quando a pendência entregava. A busca é uma fotografia: falhou, estorna já.
    it('falha pendurável numa fatia da busca estorna na hora e não abre pendência', function () {
        [$loteId, $participanteId, $userId] = montarLoteParticipante();
        config()->set('advocacia.fontes_publicas_liberadas', []);
        Http::fake([
            'api.infosimples.com/*' => Http::response([
                'code' => 600, 'code_message' => 'Erro inesperado',
                'header' => ['billable' => false, 'price' => '0.00'],
                'errors' => ['instável'], 'data' => [],
            ], 200),
        ]);

        ProcessarConsultaJob::dispatchSync(
            loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
            tabId: 'tab-test', consultasIncluidas: ['certidao_stj'],
            alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107'],
            etapas: ['Preparando consulta', 'Certidões'],
            precosVenda: ['certidao_stj' => 0.97],
            fatia: 1,
        );

        expect(ConsultaPendencia::where('referencia_id', $loteId)->count())->toBe(0)
            ->and(Cache::get(ChavesEstornoLote::fontes($loteId, 'participante', $participanteId, 1)))->toBe(['certidao_stj'])
            ->and((float) Cache::get(ChavesEstornoLote::valor($loteId, 'participante', $participanteId, 1)))->toBe(0.97);
    });
});

// ---------------------------------------------------------------- revisão final (11/11/2026)

it('fatia não liquidada: tribunal com erro gravado e sem a chave da fatia é estornado', function () {
    [$lote, $p] = loteBuscaNacionalFechamento();
    $precos = $lote->resultado_resumo['busca_nacional']['precos'];
    // Fatia 0 liquidou: esaj 1º grau entregou, esaj 2º falhou e foi estornado pela chave dela.
    entregarTribunal($lote, $p, 'tjsp_esaj_primeiro_grau');
    entregarTribunal($lote, $p, 'tjsp_esaj_segundo_grau', 'nao_aplicavel');
    Cache::put(ChavesEstornoLote::valor($lote->id, 'participante', $p, 0), $precos['tjsp_esaj_segundo_grau'], 3600);
    Cache::put(ChavesEstornoLote::fontes($lote->id, 'participante', $p, 0), ['tjsp_esaj_segundo_grau'], 3600);
    // Fatia 1 morreu: o erro foi gravado na hora (`marcarErroFonte`), a chave de estorno nunca.
    app(PersistenciaCnpj::class)->marcarErroFonte($lote->id, 'participante', $p, 'tjsc_eproc_primeiro_grau', 'origem',
        status: 'retry', codigo: 0, mensagem: 'timeout');
    // Fatia 2 nem começou.

    app(FecharLoteService::class)->fechar($lote->id);

    expect(estornadoNoLote($lote))->toBe(round($precos['tjsp_esaj_segundo_grau'] + $precos['tjsc_eproc_primeiro_grau'] + $precos['trf4_processos_primeiro_grau'], 2));
});

it('fatia não liquidada com tribunal entregue não estorna esse tribunal', function () {
    [$lote, $p] = loteBuscaNacionalFechamento();
    $precos = $lote->resultado_resumo['busca_nacional']['precos'];
    entregarTribunal($lote, $p, 'tjsp_esaj_primeiro_grau');
    entregarTribunal($lote, $p, 'tjsp_esaj_segundo_grau');
    entregarTribunal($lote, $p, 'tjsc_eproc_primeiro_grau');

    app(FecharLoteService::class)->fechar($lote->id);

    expect(estornadoNoLote($lote))->toBe($precos['trf4_processos_primeiro_grau']);
});

it('o fechamento grava quantos tribunais entregaram', function () {
    [$lote, $p] = loteBuscaNacionalFechamento();
    entregarTribunal($lote, $p, 'tjsp_esaj_primeiro_grau');

    app(FecharLoteService::class)->fechar($lote->id);

    expect($lote->fresh()->resultado_resumo['busca_nacional']['entregues'])->toBe(1);
});

it('busca expirada diz a janela DELA na mensagem, não a de 20 min do lote comum', function () {
    [$lote] = loteBuscaNacionalFechamento();
    ConsultaLote::whereKey($lote->id)->update(['created_at' => now()->subMinutes(95)]);

    $this->artisan('consultas:expirar-travados')->assertSuccessful();

    expect($lote->fresh()->error_message)->toContain((string) config('api.busca_nacional.janela_lote_minutos'))
        ->not->toContain(' 20 minutos');
});

it('a janela da busca cobre o pior caso das fatias em cadeia', function () {
    [$lote] = loteBuscaNacionalFechamento();
    $resumo = $lote->resultado_resumo;
    $resumo['busca_nacional']['fatias'] = 10;
    $lote->resultado_resumo = $resumo;
    $porFatia = (int) ceil((int) config('queue.connections.database.retry_after', 90) / 60);

    expect(app(DesfechoLoteResolver::class)->janelaMinutosDe($lote))
        ->toBeGreaterThanOrEqual(10 * $porFatia + 10)
        ->toBeGreaterThanOrEqual(90);
});

it('fatia que volta depois de o lote fechar não roda nada', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    ConsultaLote::whereKey($loteId)->update(['status' => ConsultaLote::STATUS_CONCLUIDO]);
    Http::fake();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['certidao_stj'],
        alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107'],
        etapas: ['Preparando consulta', 'Certidões'],
        somenteFontes: ['certidao_stj'],
        precosVenda: ['certidao_stj' => 0.97],
        fatia: 2,
    );

    Http::assertNothingSent();
    expect(Cache::has(ChavesEstornoLote::valor($loteId, 'participante', $participanteId, 2)))->toBeFalse();
});

it('fatia não carimba INDISPONÍVEL em tribunal de outra fatia', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    config()->set('consultas.fontes_pausadas', ['cndt']);
    Http::fake();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['certidao_stj', 'cndt'],
        alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107'],
        etapas: ['Preparando consulta', 'Certidões'],
        somenteFontes: ['certidao_stj'],
        precosVenda: ['certidao_stj' => 0.0, 'cndt' => 0.0],
        fatia: 0,
    );

    $dados = (array) \App\Models\ConsultaResultado::where('consulta_lote_id', $loteId)->value('resultado_dados');
    expect($dados)->not->toHaveKey('cndt');
});

it('job de payload antigo, sem a propriedade fatia, não quebra', function () {
    $job = new ProcessarConsultaJob(
        loteId: 1, alvoTipo: 'participante', alvoId: 1, userId: 1, tabId: 't',
        consultasIncluidas: [], alvo: [], etapas: [],
    );
    unset($job->fatia);
    $restaurado = unserialize(serialize($job));

    expect((fn () => $this->fatiaDoJob())->call($restaurado))->toBeNull();
});
