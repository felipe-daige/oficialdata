<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Api\BuscaNacional\FatiasBuscaNacional;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\PjeConsultaPublicaProvider;
use App\Support\Consultas\TravaReentrega;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Lote 1170 (23/11/2026): sem `pcntl` o `timeout` do job não vale; a fatia do TJBA passou dos 1000 s
 * do `retry_after`, rodou em dois workers ao mesmo tempo (R$ 8,96 em captcha) e a reentrega seguinte
 * estourou as tentativas e CANCELOU o batch — 33 das 103 fontes nunca rodaram.
 */
function jobDaReentrega(int $loteId, int $participanteId, int $userId, ?int $fatia): ProcessarConsultaJob
{
    $job = new ProcessarConsultaJob(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId, tabId: 'tab-test',
        consultasIncluidas: ['situacao_cadastral'], alvo: ['cnpj' => '19131243000197'], etapas: ['Preparando', 'Cadastro'],
        somenteFontes: ['cadastro'], fatia: $fatia,
    );
    $job->maxExceptions = $fatia !== null ? 3 : null;

    return $job;
}

function trabalharUmaVez(): void
{
    test()->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0, '--tries' => 3]);
}

/** Outra conexão segura a trava: é o worker que ainda está rodando o mesmo job. */
function segurarTrava(string $uuid): void
{
    config(['database.connections.outro_worker' => config('database.connections.'.config('database.default'))]);
    expect(DB::connection('outro_worker')->selectOne('SELECT pg_try_advisory_lock(hashtextextended(?, 0)) AS ok', [TravaReentrega::chave($uuid)])->ok)->toBeTrue();
}

beforeEach(function () {
    [$this->loteId, $this->participanteId, $this->userId] = montarLoteParticipante();
    // Lote fechado: a fatia que roda sai no guard de entrada, sem chamar origem nenhuma.
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['status' => 'concluido']);
    DB::table('jobs')->delete();

    $this->despachar = function (?int $fatia = 0): \Illuminate\Bus\Batch {
        $novo = fn () => jobDaReentrega($this->loteId, $this->participanteId, $this->userId, $fatia);

        return Bus::batch([[$novo(), $novo()]])->onConnection('database')->onQueue('default')->dispatch();
    };
    $this->linha = fn () => DB::table('jobs')->orderBy('id')->first();
    $this->uuid = fn () => json_decode(($this->linha)()->payload)->uuid;
});

afterEach(fn () => DB::purge('outro_worker'));

it('reentrega com a execução original viva espera, sem rodar, sem encadear e sem contar no batch', function () {
    $batch = ($this->despachar)();
    $uuid = ($this->uuid)();
    segurarTrava($uuid);

    trabalharUmaVez();

    expect(DB::table('jobs')->count())->toBe(1)
        ->and(json_decode(($this->linha)()->payload)->uuid)->toBe($uuid)
        ->and(($this->linha)()->available_at)->toBeGreaterThan(now()->addSeconds(30)->timestamp)
        ->and($batch->fresh()->pendingJobs)->toBe(2)
        ->and($batch->fresh()->cancelled())->toBeFalse();
});

it('a fatia reentregue muitas vezes não estoura as tentativas nem cancela o batch', function () {
    $batch = ($this->despachar)();
    segurarTrava(($this->uuid)());

    foreach (range(1, 6) as $_) {
        trabalharUmaVez();
        $this->travel(61)->seconds();
    }

    expect(DB::table('jobs')->count())->toBe(1)
        ->and(($this->linha)()->attempts)->toBe(6)
        ->and($batch->fresh()->failedJobs)->toBe(0)
        ->and($batch->fresh()->cancelled())->toBeFalse();
});

it('worker morto solta a trava sozinho e a reentrega assume', function () {
    $batch = ($this->despachar)();
    segurarTrava(($this->uuid)());
    trabalharUmaVez();
    expect($batch->fresh()->pendingJobs)->toBe(2);

    $pid = DB::connection('outro_worker')->selectOne('SELECT pg_backend_pid() AS pid')->pid;
    DB::purge('outro_worker'); // a conexão cai com o processo
    // O servidor leva alguns milissegundos para encerrar a sessão da conexão que caiu.
    for ($i = 0; $i < 100 && DB::selectOne("SELECT count(*) AS n FROM pg_locks WHERE locktype = 'advisory' AND pid = ?", [$pid])->n > 0; $i++) {
        usleep(50_000);
    }
    $this->travel(61)->seconds();
    trabalharUmaVez();

    // Rodou: o primeiro elo contou e o segundo entrou na fila.
    expect($batch->fresh()->pendingJobs)->toBe(1)->and(DB::table('jobs')->count())->toBe(1);
});

it('reentrega de job que já terminou é descartada: não roda, não encadeia de novo, não conta de novo', function () {
    $batch = ($this->despachar)();
    $original = (array) ($this->linha)();
    trabalharUmaVez();
    expect($batch->fresh()->pendingJobs)->toBe(1)->and(DB::table('jobs')->count())->toBe(1);

    $proximo = ($this->linha)();
    // A linha reentregue do MESMO job, na frente da fila.
    DB::table('jobs')->insert(['id' => $original['id'], 'queue' => 'default', 'payload' => $original['payload'], 'attempts' => 1, 'reserved_at' => null, 'available_at' => 0, 'created_at' => 0]);
    trabalharUmaVez();

    // Em 23/11 as duplicatas contavam: o batch do lote 1170 fechou com -9 pendentes.
    expect($batch->fresh()->pendingJobs)->toBe(1)
        ->and(DB::table('jobs')->pluck('id')->all())->toBe([$proximo->id]);
});

it('fora da busca nacional, a última tentativa com a original viva é descartada em vez de falhar o batch', function () {
    $batch = ($this->despachar)(null);
    segurarTrava(($this->uuid)());
    DB::table('jobs')->update(['attempts' => 2]);

    trabalharUmaVez();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and($batch->fresh()->pendingJobs)->toBe(2)
        ->and($batch->fresh()->failedJobs)->toBe(0)
        ->and($batch->fresh()->cancelled())->toBeFalse();
});

it('job que se devolve à fila não é dado como concluído', function () {
    $batch = ($this->despachar)();
    $uuid = ($this->uuid)();
    // Devolução de dentro do próprio job (ex.: guarda de cadência da conta).
    $trava = new TravaReentrega($uuid);
    expect($trava->adquirir())->toBeTrue()->and($trava->concluida())->toBeFalse();
    $trava->soltar();

    trabalharUmaVez();
    expect((new TravaReentrega($uuid))->concluida())->toBeTrue()->and($batch->fresh()->pendingJobs)->toBe(1);
});

it('exceção no job solta a trava e não marca conclusão', function () {
    $uuid = (string) Illuminate\Support\Str::uuid();
    $job = jobDaReentrega($this->loteId, $this->participanteId, $this->userId, null);
    $job->setJob(new Illuminate\Queue\Jobs\SyncJob(app(), json_encode(['uuid' => $uuid, 'job' => 'x', 'data' => []]), 'sync', 'default'));

    expect(fn () => ($job->middleware()[0])($job, fn () => throw new RuntimeException('falhou')))->toThrow(RuntimeException::class)
        ->and((new TravaReentrega($uuid))->concluida())->toBeFalse();

    segurarTrava($uuid); // outra conexão consegue: ficou livre
});

it('a fatia vale pela janela da busca, e o job comum segue com três tentativas', function () {
    config(['api.busca_nacional.janela_lote_minutos' => 90]);
    $this->freezeTime();

    expect(jobDaReentrega(1, 1, 1, 3)->retryUntil()->getTimestamp())->toBe(now()->addMinutes(90)->getTimestamp())
        ->and(jobDaReentrega(1, 1, 1, null)->retryUntil())->toBeNull()
        ->and(jobDaReentrega(1, 1, 1, null)->tries)->toBe(3);
});

it('os dois graus do PJe do TJBA vão em fatias separadas', function () {
    expect(FatiasBuscaNacional::de(['tjsc_eproc_primeiro_grau', 'tjba_pje_primeiro_grau', 'tjsc_eproc_segundo_grau', 'tjba_pje_segundo_grau']))
        ->toBe([['tjsc_eproc_primeiro_grau', 'tjsc_eproc_segundo_grau'], ['tjba_pje_primeiro_grau'], ['tjba_pje_segundo_grau']]);
});

it('falha que o provider diz não adiantar repetir não é retentada nem pendurada; as outras seguem', function (bool $semRetentativa, int $chamadas) {
    // O teto de gasto e o orçamento da consulta barrariam a repetição a R$ 1,56: aqui só a marca
    // `semRetentativa` está em teste.
    config(['consultas.retry.auto.teto_gasto_reais' => 0, 'consultas.orcamento_custo.fontes' => []]);
    config([
        'consultas.providers.tjba_pje.habilitado' => true, 'consultas.providers.tjba_pje.busca_partes_habilitada' => true,
        'services.twocaptcha.key' => 'teste', 'consultas.retry.auto.max_tentativas' => 2, 'consultas.retry.auto.cooldown_segundos' => 0,
        'advocacia.fontes_publicas_liberadas' => ['tjba_pje_segundo_grau'],
    ]);
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['status' => 'processando']);
    $this->partialMock(PjeConsultaPublicaProvider::class)->shouldReceive('consultar')->times($chamadas)
        ->andReturn(new RespostaProvider('retry', 200, [], 'As fatias de data não fecharam o total da origem.', false, 1.56, semRetentativa: $semRetentativa));

    ProcessarConsultaJob::dispatchSync(
        loteId: $this->loteId, alvoTipo: 'participante', alvoId: $this->participanteId, userId: $this->userId, tabId: 'tab-test',
        consultasIncluidas: ['tjba_pje_segundo_grau'], alvo: ['cnpj' => '19131243000197', 'documento' => '19131243000197'],
        etapas: ['Preparando', 'Processos'], precosVenda: ['tjba_pje_segundo_grau' => 1.0],
    );

    $erro = ConsultaResultado::where('consulta_lote_id', $this->loteId)->first()->resultado_dados['_fontes_erro']['tjba_pje_segundo_grau'];
    expect($erro['status'])->toBe('retry')
        ->and(DB::table('consulta_pendencias')->where('referencia_id', $this->loteId)->count())->toBe($semRetentativa ? 0 : 1)
        // Sem reteste automático, o valor volta ao cliente na hora.
        ->and((float) Cache::get("consulta_estorno:{$this->loteId}:participante:{$this->participanteId}"))->toBe($semRetentativa ? 1.0 : 0.0);
})->with([
    'não adianta repetir' => [true, 1],
    'falha passageira' => [false, 3],
]);
