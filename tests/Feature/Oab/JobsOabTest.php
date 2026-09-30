<?php

use App\Jobs\BackfillOabDjenJob;
use App\Jobs\BuscarCarteiraOabJob;
use App\Jobs\VarrerOabDjenJob;
use App\Models\OabMonitorada;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\ProviderResolver;
use App\Services\Djen\CarteiraTribunalOab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('djen.pausa_ms', 0);
    $this->oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '117177', 'uf' => 'SP']);
});

function itemJ(int $id): array
{
    return ['id' => $id, 'data_disponibilizacao' => '2026-09-01', 'siglaTribunal' => 'TJSP', 'tipoComunicacao' => 'Intimação',
        'nomeOrgao' => 'Vara', 'texto' => 't', 'numero_processo' => '1000744042026826'.sprintf('%04d', $id), 'status' => 'P'];
}

it('histórico com o DJEN fora do ar se reagenda em vez de terminar', function () {
    Http::fake(['comunicaapi.pje.jus.br/*' => Http::response(['status' => 'error'], 500)]);

    $job = (new BackfillOabDjenJob($this->oab->id))->withFakeQueueInteractions();
    $job->handle(app(App\Services\Djen\VarreduraOab::class));

    $job->assertReleased();
    expect($this->oab->fresh()->backfill_concluido_em)->toBeNull();
});

it('passo que não terminou agenda o próximo com o cursor', function () {
    Queue::fake();
    config()->set('djen.paginas_por_passo', 1);
    Http::fake(['comunicaapi.pje.jus.br/*' => Http::response(['count' => 120, 'items' => array_map('itemJ', range(1, 50))])]);

    (new BackfillOabDjenJob($this->oab->id))->handle(app(App\Services\Djen\VarreduraOab::class));

    Queue::assertPushed(BackfillOabDjenJob::class, fn ($j) => $j->oabId === $this->oab->id && $j->cursor['pagina'] === 2);
});

it('cabe no timeout do worker (600 s)', function () {
    expect((new BackfillOabDjenJob(1))->timeout)->toBeLessThan(600)
        ->and((new VarrerOabDjenJob(1, 1))->timeout)->toBeLessThan(600)
        ->and((new BuscarCarteiraOabJob(1))->timeout)->toBeLessThan(600);
});

it('a varredura agenda um job por OAB e retoma histórico travado', function () {
    Queue::fake();
    $pronta = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '2', 'uf' => 'SP', 'backfill_concluido_em' => now()]);
    $travada = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '3', 'uf' => 'SP']);
    OabMonitorada::whereKey($travada->id)->update(['updated_at' => now()->subHours(2)]);
    // $this->oab: histórico recém-pedido, ainda andando — não pode ganhar uma segunda cópia.

    $this->artisan('oab:varrer-djen')->assertSuccessful();

    Queue::assertPushed(VarrerOabDjenJob::class, fn ($j) => $j->oabId === $pronta->id);
    Queue::assertPushed(VarrerOabDjenJob::class, 1);
    Queue::assertPushed(BackfillOabDjenJob::class, fn ($j) => $j->oabId === $travada->id);
    Queue::assertPushed(BackfillOabDjenJob::class, 1);
});

it('varredura com o DJEN fora do ar se reagenda e não carimba a OAB', function () {
    Http::fake(['comunicaapi.pje.jus.br/*' => Http::response(['status' => 'error'], 500)]);
    $this->oab->update(['backfill_concluido_em' => now()]);

    $job = (new VarrerOabDjenJob($this->oab->id, 1))->withFakeQueueInteractions();
    $job->handle(app(App\Services\Djen\VarreduraOab::class), app(App\Services\Djen\NotificadorIntimacoesOab::class));

    $job->assertReleased();
    expect($this->oab->fresh()->ultima_varredura_em)->toBeNull();
});

it('a busca da carteira é única por OAB — cliques repetidos não empilham varreduras', function () {
    Queue::fake();

    BuscarCarteiraOabJob::dispatch($this->oab->id);
    BuscarCarteiraOabJob::dispatch($this->oab->id);

    Queue::assertPushed(BuscarCarteiraOabJob::class, 1);
});

it('um tribunal que explode não derruba a busca nos outros', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test', 'cadernos' => ['segundo-grau' => 'cposg']]);
    $provider = new class implements ConsultaProvider
    {
        public function nome(): string
        {
            return 'esaj';
        }

        public function consultar(string $slug, array $params): RespostaProvider
        {
            if (str_contains($slug, 'primeiro-grau')) {
                throw new RuntimeException('portal caiu');
            }

            return new RespostaProvider('sucesso', 200, ['data' => [['paginas' => 1, 'processos' => [['processo' => '1000744-04.2026.8.26.0022']]]]]);
        }
    };
    $resolver = Mockery::mock(ProviderResolver::class);
    $resolver->shouldReceive('resolver')->andReturn($provider);
    app()->instance(ProviderResolver::class, $resolver);
    $this->oab->update(['estados' => ['SP']]);

    $r = app(CarteiraTribunalOab::class)->buscar($this->oab);

    expect($r['processos'])->toBe(1);
});

it('salvar estados enquanto a busca da carteira RODA entra na fila depois dela', function () {
    // Trava só enquanto espera na fila: cliques repetidos não empilham, mas a escolha feita durante
    // a execução não pode ser descartada (a trava de `ShouldBeUnique` durava até o fim do job).
    expect(new BuscarCarteiraOabJob(1))->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing::class);
});
