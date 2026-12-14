<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaLote;
use App\Models\FranquiaConsumoRegistro;
use App\Models\Participante;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\BuscaNacional\FatiasBuscaNacional;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\Consultas\FonteRegistry;
use App\Services\SaldoService;
use App\Support\Api\PrecoBuscaNacional;
use App\Support\Consultas\EixoFranquia;
use Illuminate\Bus\PendingBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Executor da busca nacional (docs/plataforma/api/busca-processual-nacional.md §3 e §5): mesmo
 * `ExecutarLoteAvulsoService` (único caminho de débito), preço fixo da busca rateado como
 * `precosVenda`, uma unidade de cota, cadeia de jobs por sistema na fila própria.
 */
const FONTES_EXECUTOR_BUSCA = ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau', 'tjsc_eproc_primeiro_grau', 'trf4_processos_primeiro_grau'];

function donoExecutorBusca(?string $plano = null, float $saldo = 50.0): User
{
    $dono = $plano === null ? User::factory()->create() : usuarioNoPlano($plano);
    app(AccountService::class)->ensureForOwner($dono);
    app(SaldoService::class)->add($dono, $saldo, type: 'purchase', description: 'Teste');

    return $dono->refresh();
}

/** @return array{0: \App\Services\Consultas\Aplicabilidade\Matriz, 1: array<string, mixed>} */
function matrizExecutorBusca(User $dono): array
{
    $p = Participante::create([
        'user_id' => $dono->id, 'cliente_id' => donoTeste($dono->id),
        'documento' => '19131243000197', 'tipo_documento' => 'PJ', 'razao_social' => 'ALVO BUSCA',
    ]);
    $alvo = [
        'tipo' => 'participante', 'id' => $p->id, 'tipo_pessoa' => 'PJ', 'documento' => '19131243000197',
        'razao_social' => 'ALVO BUSCA', 'nome' => 'ALVO BUSCA', 'user_id' => $dono->id,
        'canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API,
    ];

    return [app(AplicabilidadeMatriz::class)->montar(FONTES_EXECUTOR_BUSCA, [$alvo], Modo::EXECUCAO), $alvo];
}

function executarBuscaNacional(User $dono, $matriz): array
{
    $fontes = $matriz->fontesAplicaveis();

    return app(ExecutarLoteAvulsoService::class)->executar($dono, $matriz, [
        'tab_id' => (string) Str::uuid(),
        'modo' => 'api',
        'rotulo' => 'Consulta por API · Busca processual nacional',
        'api_slug' => 'busca-processual-nacional',
        'busca_nacional' => true,
        'fatias' => FatiasBuscaNacional::de($fontes),
        'fila' => 'api-busca',
    ]);
}

/** @return list<ProcessarConsultaJob> os jobs da cadeia, na ordem */
function jobsDaCadeia(PendingBatch $batch): array
{
    $jobs = [];
    foreach ($batch->jobs as $item) {
        foreach (is_array($item) ? $item : [$item] as $job) {
            $jobs[] = $job;
        }
    }

    return $jobs;
}

beforeEach(function () {
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'token-de-teste');
    config()->set('api.fila', 'api');
    // TJSC e TRF4 só ficam prontos com flag que, fora daqui, vem do `.env` de produção (o
    // app-test o herda, o CI não): sem estas duas, o cenário perdia metade das fontes no CI.
    config()->set('consultas.providers.eproc.portais.tjsc.primeiro-grau.habilitado', true);
    config()->set('consultas.providers.trf4_consulta.habilitado', true);
    Bus::fake();
});

it('o cenário de teste tem as quatro fontes aplicáveis', function () {
    [$matriz, $alvo] = matrizExecutorBusca(donoExecutorBusca());

    expect($matriz->fontesDe($alvo))->toEqualCanonicalizing(FONTES_EXECUTOR_BUSCA);
});

it('fatias agrupam por sistema, na ordem da primeira ocorrência', function () {
    $registry = app(FonteRegistry::class);
    $fatias = FatiasBuscaNacional::de(FONTES_EXECUTOR_BUSCA);

    expect($fatias)->toHaveCount(3)
        ->and($fatias[0])->toBe(['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'])
        ->and($fatias[1])->toBe(['tjsc_eproc_primeiro_grau'])
        ->and($fatias[2])->toBe(['trf4_processos_primeiro_grau']);

    foreach ($fatias as $fatia) {
        expect(array_unique(array_map(fn ($f) => $registry->get($f)->provider(), $fatia)))->toHaveCount(1);
    }
});

it('lote da busca leva api_slug e o plano da busca no resumo', function () {
    $dono = donoExecutorBusca();
    [$matriz] = matrizExecutorBusca($dono);

    $lote = executarBuscaNacional($dono, $matriz)['lote']->refresh();

    expect($lote->origem)->toBe(ConsultaLote::ORIGEM_API)
        ->and($lote->resultado_resumo['api_slug'])->toBe('busca-processual-nacional')
        ->and($lote->resultado_resumo['busca_nacional']['fontes'])->toEqualCanonicalizing(FONTES_EXECUTOR_BUSCA)
        ->and($lote->resultado_resumo['busca_nacional']['fatias'])->toBe(3)
        ->and($lote->resultado_resumo['busca_nacional']['cota_registro_id'])->toBeNull()
        ->and(round(array_sum($lote->resultado_resumo['busca_nacional']['precos']), 2))->toBe(3.90);
});

it('debita UMA vez o total da busca e congela o rateio como precosVenda', function () {
    $dono = donoExecutorBusca();
    [$matriz] = matrizExecutorBusca($dono);

    $execucao = executarBuscaNacional($dono, $matriz);

    expect($execucao['custo_total'])->toBe(3.90)
        ->and(SaldoTransacao::where('user_id', $dono->id)->where('type', 'consulta_lote')->count())->toBe(1)
        ->and((float) $execucao['lote']->creditos_cobrados)->toBe(3.90);

    Bus::assertBatched(function (PendingBatch $batch) {
        $soma = 0.0;
        foreach (jobsDaCadeia($batch) as $job) {
            $soma += array_sum($job->precosVenda);
        }

        return round($soma, 2) === 3.90;
    });
});

it('monta UMA cadeia de jobs por sistema, na fila api-busca', function () {
    $dono = donoExecutorBusca();
    [$matriz] = matrizExecutorBusca($dono);

    executarBuscaNacional($dono, $matriz);

    Bus::assertBatchCount(1);
    Bus::assertBatched(function (PendingBatch $batch) {
        $jobs = jobsDaCadeia($batch);

        return $batch->queue() === 'api-busca'
            && count($batch->jobs) === 1 && is_array($batch->jobs[0])
            && count($jobs) === 3
            && $jobs[0]->fatia === 0 && $jobs[0]->somenteFontes === ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']
            && $jobs[1]->fatia === 1 && $jobs[1]->somenteFontes === ['tjsc_eproc_primeiro_grau']
            && $jobs[2]->fatia === 2 && array_keys($jobs[2]->precosVenda) === ['trf4_processos_primeiro_grau'];
    });
});

it('assinante com cota (mensal): R$ 0 e uma linha de franquia de 1 unidade', function () {
    $dono = cotaMensalNoPlano(donoExecutorBusca('escritorio'));
    [$matriz] = matrizExecutorBusca($dono);

    $lote = executarBuscaNacional($dono, $matriz)['lote']->refresh();
    $linhas = FranquiaConsumoRegistro::where('consulta_lote_id', $lote->id)->get();

    expect((float) $lote->creditos_cobrados)->toBe(0.0)
        ->and($linhas)->toHaveCount(1)
        ->and($linhas[0]->unidades)->toBe(1)
        ->and($linhas[0]->eixo)->toBe(EixoFranquia::CONSULTAS)
        ->and($linhas[0]->fonte_chave)->toBe(PrecoBuscaNacional::CHAVE_COTA)
        ->and($lote->resultado_resumo['busca_nacional']['cota_registro_id'])->toBe($linhas[0]->id);
});

it('cota que já acabou: cobra o preço, nunca R$ 0 sem unidade gravada', function () {
    $dono = cotaMensalNoPlano(donoExecutorBusca('escritorio'));
    $limite = app(\App\Services\Consultas\FranquiaCota::class)->limite($dono, EixoFranquia::CONSULTAS);
    FranquiaConsumoRegistro::create([
        'account_id' => $dono->ownedAccount->id, 'eixo' => EixoFranquia::CONSULTAS, 'unidades' => $limite,
        'fonte_chave' => 'cnd_federal', 'alvo_chave' => 'participante:1', 'created_at' => now(),
    ]);
    [$matriz] = matrizExecutorBusca($dono);

    $lote = executarBuscaNacional($dono, $matriz)['lote']->refresh();

    expect((float) $lote->creditos_cobrados)->toBeGreaterThan(0.0)
        ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $lote->id)->count())->toBe(0);
});

it('lote comum (sem as opções novas) não ganha marca nem cadeia', function () {
    $dono = donoExecutorBusca();
    [$matriz] = matrizExecutorBusca($dono);

    $lote = app(ExecutarLoteAvulsoService::class)->executar($dono, $matriz, ['tab_id' => (string) Str::uuid(), 'modo' => 'api'])['lote']->refresh();

    expect($lote->resultado_resumo['api_slug'] ?? null)->toBeNull();
    Bus::assertBatched(fn (PendingBatch $batch) => $batch->queue() === 'api' && ! is_array($batch->jobs[0]));
});

it('a busca fecha o lote também quando a cadeia falha (catch), o lote comum não ganha catch', function () {
    $dono = donoExecutorBusca();
    [$matriz] = matrizExecutorBusca($dono);

    executarBuscaNacional($dono, $matriz);
    app(ExecutarLoteAvulsoService::class)->executar($dono, $matriz, ['tab_id' => (string) Str::uuid(), 'modo' => 'api']);

    Bus::assertBatched(fn (PendingBatch $b) => $b->queue() === 'api-busca' && count($b->catchCallbacks()) === 1);
    Bus::assertBatched(fn (PendingBatch $b) => $b->queue() === 'api' && count($b->catchCallbacks()) === 0);
});

it('o plano da busca guarda a composição das fatias', function () {
    $dono = donoExecutorBusca();
    [$matriz] = matrizExecutorBusca($dono);

    $lote = executarBuscaNacional($dono, $matriz)['lote']->refresh();

    expect($lote->resultado_resumo['busca_nacional']['composicao_fatias'])->toBe([
        ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau'], ['tjsc_eproc_primeiro_grau'], ['trf4_processos_primeiro_grau'],
    ]);
});
