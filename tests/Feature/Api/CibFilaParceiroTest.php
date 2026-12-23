<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\DocumentosApi;
use App\Services\Consultas\Cib\CibConsultaService;
use App\Services\Consultas\DesfechoLoteResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

// Fila database do banco de teste. Cada fire desserializa o payload de verdade e aciona o batch.
beforeEach(function () {
    $this->freezeTime();
    Http::preventStrayRequests();
    Storage::fake('local');
    config(['queue.default' => 'database', 'api.relatorios.fila' => 'parceiro', 'consultas.lote.stale_minutos' => 20]);
    app()->instance(CibConsultaService::class, new class extends CibConsultaService
    {
        public int $esperas = 0;

        protected function aguardar(): void
        {
            $this->esperas++;
            Carbon::setTestNow(now()->addSecond());
        }
    });
    $owner = User::factory()->create(['cpf' => null, 'cnpj' => null]);
    $this->conta = app(AccountService::class)->ensureForOwner($owner)->account;
    $this->api = app(DocumentosApi::class);
    $this->lote = $this->api->pedir($this->conta, 'cib', ['imovel' => ['cib' => 'VQ9GCFQ1']], 'ficha-cib', 0);
    $this->disco = Storage::disk('local');
    $this->bater = fn () => $this->disco->put('rpa/cib/status.json', json_encode(['ts' => now()->toIso8601String()]));
});

function executarCibParceiro(): void
{
    $job = Queue::connection('database')->pop('parceiro');
    expect($job)->not->toBeNull()
        ->and($job->payload()['maxExceptions'])->toBe(3)
        ->and($job->payload()['retryUntil'])->toBeGreaterThan(now()->getTimestamp());
    $job->fire();
}

it('libera o job após a espera inicial e mantém o pedido sem resposta no diretório', function (?int $segundos) {
    if ($segundos !== null) {
        config(['consultas.cib.espera_inicial_segundos' => $segundos]);
    }
    ($this->bater)();
    $inicio = now()->timestamp;
    executarCibParceiro();

    expect(now()->timestamp - $inicio)->toBe($segundos ?? 20)
        ->and($this->disco->files('rpa/cib/pedidos'))->toHaveCount(1)
        ->and($this->lote->fresh()->status)->toBe(ConsultaLote::STATUS_PROCESSANDO)
        ->and(DB::table('jobs')->where('queue', 'parceiro')->sole()->available_at)->toBe(now()->addSeconds(30)->timestamp);
})->with([null, 7]);

it('mantém os 150 segundos da chamada avulsa sem pedido_id', function () {
    ($this->bater)();
    $inicio = now()->timestamp;
    $resultado = app(CibConsultaService::class)->consultar(['cib' => 'VQ9GCFQ1']);

    expect(now()->timestamp - $inicio)->toBe(150)
        ->and($resultado['status'])->toBe('erro')
        ->and($this->disco->files('rpa/cib/pedidos'))->toBe([]);
});

it('preserva o pedido do CIB e consome a resposta atrasada sem consultar de novo', function () {
    ($this->bater)();
    executarCibParceiro();
    expect($this->lote->fresh()->status)->toBe(ConsultaLote::STATUS_PROCESSANDO)
        ->and(DB::table('jobs')->where('queue', 'parceiro')->value('available_at'))->toBe(now()->addSeconds(30)->timestamp);
    [$arquivo] = $this->disco->files('rpa/cib/pedidos');
    $pedido = $this->disco->json($arquivo);
    expect($pedido['cib'])->toBe('VQ9GCFQ1');
    $this->disco->move($arquivo, $arquivo.'.atendendo');
    // Mesmo passando de três reservas, não duplica o pedido já aberto pelo atendente.
    foreach (range(1, 3) as $_) {
        $this->travel(30)->seconds();
        ($this->bater)();
        executarCibParceiro();
        $this->disco->assertMissing($arquivo);
        $this->disco->assertExists($arquivo.'.atendendo');
    }
    $resposta = 'rpa/cib/respostas/'.$pedido['id'].'.json';
    $this->disco->put($resposta, json_encode(['id' => $pedido['id'], 'status' => 'sucesso',
        'imovel' => ['cib' => 'VQ9GCFQ1', 'situacaoCadastral' => 'Ativa', 'municipio' => 'Rio de Janeiro']]));
    $this->disco->delete($arquivo.'.atendendo');
    $this->travel(30)->seconds();
    executarCibParceiro();
    $this->disco->assertMissing($resposta);
    expect($this->disco->files('rpa/cib/pedidos'))->toBe([])
        ->and(app(CibConsultaService::class)->esperas)->toBe(20)
        ->and($this->api->situacao($this->lote->fresh())['status'])->toBe('pronto')
        ->and(DB::table('jobs')->where('queue', 'parceiro')->count())->toBe(0);
});

it('conta 30 minutos desde o pedido ao atendente e devolve tudo sem criar um novo pedido', function () {
    $this->travel(5)->minutes();
    ($this->bater)();
    executarCibParceiro();
    [$arquivo] = $this->disco->files('rpa/cib/pedidos');
    $primeiro = $this->disco->get($arquivo);
    $this->travel(29 * 60 + 10)->seconds();
    ($this->bater)();
    executarCibParceiro();
    expect(app(DesfechoLoteResolver::class)->expirado($this->lote->fresh()))->toBeFalse()
        ->and($this->disco->get($arquivo))->toBe($primeiro)
        ->and($this->api->situacao($this->lote->fresh())['status'])->toBe('processando');
    $this->travel(30)->seconds();
    executarCibParceiro();
    expect($this->disco->files('rpa/cib/pedidos'))->toBe([])
        ->and($this->api->situacao($this->lote->fresh()))->toMatchArray(['status' => 'falhou', 'devolvido' => 4.9])
        ->and(DB::table('jobs')->where('queue', 'parceiro')->count())->toBe(0);
});

it('espera o religador por dez minutos antes de devolver o CIB por atendente parado', function () {
    executarCibParceiro();
    $this->travel(9)->minutes();
    executarCibParceiro();
    expect($this->api->situacao($this->lote->fresh())['status'])->toBe('processando');
    $this->travel(1)->minutes();
    executarCibParceiro();
    expect($this->api->situacao($this->lote->fresh()))->toMatchArray(['status' => 'falhou', 'devolvido' => 4.9])
        ->and($this->disco->files('rpa/cib/pedidos'))->toBe([]);
});

it('o atendente volta a tempo e cada lote do mesmo imóvel mantém seu próprio pedido', function () {
    executarCibParceiro();
    $this->travel(3)->minutes();
    ($this->bater)();
    executarCibParceiro();
    $outro = $this->api->pedir($this->conta, 'cib', ['imovel' => ['cib' => 'VQ9GCFQ1']], 'ficha-cib-2', 0);
    ($this->bater)();
    executarCibParceiro();
    expect($this->disco->files('rpa/cib/pedidos'))->toHaveCount(2)
        ->and($this->lote->fresh()->status)->toBe(ConsultaLote::STATUS_PROCESSANDO)
        ->and($outro->fresh()->status)->toBe(ConsultaLote::STATUS_PROCESSANDO);
});

it('um erro explícito admite repetição limitada sem trocar ID ou prazo', function () {
    config(['consultas.retry.auto.por_fonte.cib_imovel' => 1]);
    ($this->bater)();
    executarCibParceiro();
    [$arquivo] = $this->disco->files('rpa/cib/pedidos');
    $primeiro = $this->disco->json($arquivo);

    foreach ([1, 2] as $rodada) {
        $this->disco->delete($arquivo);
        $this->disco->put('rpa/cib/respostas/'.$primeiro['id'].'.json', json_encode(['id' => $primeiro['id'], 'status' => 'erro']));
        $this->travel(30)->seconds();
        ($this->bater)();
        executarCibParceiro();
        if ($rodada === 1) {
            $this->travel(30)->seconds();
            executarCibParceiro();
            expect($this->disco->json($arquivo))->toMatchArray(['id' => $primeiro['id'], 'expira_em' => $primeiro['expira_em']]);
        }
    }
    expect($this->api->situacao($this->lote->fresh()))->toMatchArray(['status' => 'falhou', 'devolvido' => 4.9])
        ->and(DB::table('jobs')->where('queue', 'parceiro')->count())->toBe(0);
});
