<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\DesfechoLoteResolver;
use App\Support\Api\PrecoBuscaNacional;
use Illuminate\Http\Request;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/** Vários CNPJs na busca nacional: uma busca de cada vez por conta. docs/produtos/consulta-cnpj/filiais.md */
function seqJob(ConsultaLote $lote, ?ConsultaLote $aguarda, int $posicao = 1): ProcessarConsultaJob
{
    $job = new ProcessarConsultaJob(
        loteId: $lote->id, alvoTipo: 'participante', alvoId: 1, userId: $lote->user_id, tabId: 't',
        consultasIncluidas: [], alvo: [], etapas: [], somenteFontes: ['trt1'], fatia: 0,
    );
    $job->aguardaLote = $aguarda?->id;
    $job->posicaoFila = $posicao;

    return $job->withFakeQueueInteractions();
}

function seqLote(User $dono, string $status, array $busca = []): ConsultaLote
{
    return ConsultaLote::create(['user_id' => $dono->id, 'status' => $status, 'total_participantes' => 1,
        'resultado_resumo' => ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => $busca + ['fontes' => ['trt1'], 'fatias' => 1]]]);
}

it('a busca volta para a fila enquanto a anterior está aberta, sem rodar nada', function (string $status, bool $espera) {
    $dono = User::factory()->create();
    $anterior = seqLote($dono, $status);
    $job = seqJob(seqLote($dono, 'processando'), $anterior);
    $rodou = false;

    $job->middleware()[0]($job, function () use (&$rodou) {
        $rodou = true;
    });

    expect($rodou)->toBe(! $espera);
    $espera ? $job->assertReleased(60) : $job->assertNotReleased();
})->with([['processando', true], ['pendente', true], ['concluido', false], ['erro', false]]);

it('sem anterior, ou com a anterior apagada, roda direto', function () {
    $dono = User::factory()->create();
    $apagado = seqLote($dono, 'processando');
    $job = seqJob(seqLote($dono, 'processando'), $apagado);
    $apagado->delete();

    foreach ([$job, seqJob(seqLote($dono, 'processando'), null)] as $j) {
        $rodou = false;
        $j->middleware()[0]($j, function () use (&$rodou) {
            $rodou = true;
        });
        expect($rodou)->toBeTrue();
    }
});

it('🔴 quem espera a vez ganha prazo: nem a fila nem o expirador matam a busca parada', function () {
    config(['api.busca_nacional.janela_lote_minutos' => 90]);
    $dono = User::factory()->create();
    $primeira = seqLote($dono, 'processando', ['posicao_fila' => 0]);
    $quarta = seqLote($dono, 'processando', ['posicao_fila' => 3]);
    $r = app(DesfechoLoteResolver::class);

    expect($r->janelaMinutosDe($quarta))->toBe($r->janelaMinutosDe($primeira) * 4)
        ->and(seqJob($quarta, $primeira, 3)->retryUntil()->getTimestamp())->toBeGreaterThan(now()->addMinutes(350)->getTimestamp())
        ->and(seqJob($primeira, null, 0)->retryUntil()->getTimestamp())->toBeLessThan(now()->addMinutes(95)->getTimestamp());
});

it('job antigo, serializado antes desta versão, continua rodando', function () {
    $dono = User::factory()->create();
    $job = seqJob(seqLote($dono, 'processando'), null);
    $serial = serialize($job);
    $sem = preg_replace('/s:11:"aguardaLote";N;|s:11:"posicaoFila";i:\d+;/', '', $serial, -1, $n);
    $sem = preg_replace_callback('/^(O:\d+:"[^"]+":)(\d+)/', fn ($m) => $m[1].((int) $m[2] - $n), $sem);
    $velho = unserialize($sem);

    expect($velho->retryUntil())->not->toBeNull();
});

it('o disparo da tela amarra a busca à última aberta da conta', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $aberta = seqLote($admin, 'processando', ['posicao_fila' => 1]);
    seqLote($admin, 'concluido');
    seqLote(User::factory()->create(), 'processando');
    $cap = [];
    $svc = seqDisparador($cap, $admin);

    $svc->disparar($admin, Request::create('/', 'POST'), '11144477735', 'PF', null, 'Diligência de localização.');

    expect($cap['aguarda_lote'])->toBe($aberta->id)->and($cap['posicao_fila'])->toBe(2);
});

function seqDisparador(array &$cap, User $dono): App\Services\Investigacao\DispararBuscaNacionalWeb
{
    $spec = Mockery::mock(App\Services\Api\EspecificacaoBuscaProcessualNacional::class);
    $spec->shouldReceive('slug')->andReturn('busca-processual-nacional');
    $spec->shouldReceive('fontesPara')->andReturn(['trt1']);
    $catalogo = Mockery::mock(App\Services\Api\CatalogoApisProprias::class);
    $catalogo->shouldReceive('porSlug')->andReturn($spec);
    $alvo = ['tipo' => 'participante', 'id' => 7, 'documento' => '11144477735', 'tipo_pessoa' => 'PF'];
    $resolvedor = Mockery::mock(App\Services\Api\ResolvedorAlvoApi::class);
    $resolvedor->shouldReceive('clienteDoAlvo')->andReturn(10);
    $resolvedor->shouldReceive('alvoExistente', 'resolverAlvo')->andReturn(['tipo' => 'participante', 'id' => 7, 'nome' => 'Alvo']);
    $resolvedor->shouldReceive('montarAlvo')->andReturn($alvo);
    $resolvedor->shouldReceive('comNomeDoCadastro')->andReturnUsing(fn ($a) => $a);
    $chave = App\Services\Consultas\Aplicabilidade\Matriz::chaveDe($alvo);
    $matriz = Mockery::mock(App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz::class);
    $matriz->shouldReceive('montar')->andReturn(new App\Services\Consultas\Aplicabilidade\Matriz(['trt1'], [$chave => ['alvo' => $alvo, 'aplicaveis' => ['trt1'], 'exclusoes' => []]], [$chave]));
    $lote = new ConsultaLote(['user_id' => $dono->id, 'status' => 'processando', 'total_participantes' => 1]);
    $executor = Mockery::mock(App\Services\Consultas\ExecutarLoteAvulsoService::class);
    $executor->shouldReceive('executar')->andReturnUsing(function ($u, $m, $opcoes) use (&$cap, $lote) {
        $cap = $opcoes;

        return ['lote' => $lote, 'custo_total' => 0.0];
    });

    return new App\Services\Investigacao\DispararBuscaNacionalWeb($catalogo, $matriz, $executor, $resolvedor);
}

it('🔴 o total de vários CNPJs é o que será debitado: cortesia, depois cota, depois preço', function () {
    User::factory()->create();
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = Account::create(['owner_user_id' => $dono->id, 'nome' => 'Piloto']);
    config(['api.busca_nacional.cortesia' => $conta->id.':2', 'api.busca_nacional.preco_avulso' => 3.90]);
    $franquia = Mockery::mock(App\Services\Consultas\FranquiaCota::class)->makePartial();
    $franquia->shouldReceive('restante')->andReturn(1);
    // Cota MENSAL: na diária a busca não gasta cota desde 09/12/2026.
    $franquia->shouldReceive('buscaUsaCota')->andReturn(true);
    app()->instance(App\Services\Consultas\FranquiaCota::class, $franquia);

    expect(PrecoBuscaNacional::totalPara($dono, 1))->toBe(0.0)
        ->and(PrecoBuscaNacional::totalPara($dono, 3))->toBe(0.0)
        ->and(PrecoBuscaNacional::totalPara($dono, 5))->toBe(7.80)
        // A cota que o resto do pedido já levou não paga a busca.
        ->and(PrecoBuscaNacional::totalPara($dono, 5, 1))->toBe(11.70);
});

it('🔴 todas as contas somadas: duas rodam por vez e a terceira espera a fila mais curta', function () {
    config(['api.busca_nacional.em_voo.global' => 2]);
    [$a, $b, $c, $d] = User::factory()->count(4)->create();
    $pedir = function (User $dono) {
        $cap = [];
        seqDisparador($cap, $dono)->disparar($dono, Request::create('/', 'POST'), '11144477735', 'PF', null, 'Diligência de localização.');

        return $cap['aguarda_lote'];
    };

    expect($pedir($a))->toBeNull();
    $a1 = seqLote($a, 'processando');
    expect($pedir($b))->toBeNull();
    // A mesma conta não ocupa a segunda vaga.
    expect($pedir($a))->toBe($a1->id);
    $a2 = seqLote($a, 'processando', ['aguarda_lote' => $a1->id, 'posicao_fila' => 1]);
    $b1 = seqLote($b, 'processando');

    // Duas correntes abertas (a1 ← a2, b1): a terceira conta entra atrás da mais curta.
    expect($pedir($c))->toBe($b1->id);
    $c1 = seqLote($c, 'processando', ['aguarda_lote' => $b1->id, 'posicao_fila' => 1]);
    // A conta B volta para o fim da corrente dela, que agora termina em C.
    expect($pedir($b))->toBe($c1->id);

    // A1 fechou: a corrente de A ficou com uma só e é a mais curta.
    $a1->update(['status' => 'concluido']);
    expect($pedir($d))->toBe($a2->id);
});

it('pedido acima de 50 documentos é recusado na cotação e no envio, sem cobrar', function () {
    $dono = User::factory()->create();
    Account::create(['owner_user_id' => $dono->id, 'nome' => 'Conta']);
    $cliente = App\Models\Cliente::create(['user_id' => $dono->id, 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191', 'razao_social' => 'X', 'nome' => 'X', 'ativo' => true]);
    $ids = collect(range(1, 51))->map(fn ($o) => Participante::create(['user_id' => $dono->id, 'cliente_id' => $cliente->id, 'documento' => App\Support\Cnpj::daOrdem('33000167', $o), 'razao_social' => 'EMPRESA TESTE SA'])->id)->all();
    $cotar = fn (int $n) => $this->actingAs($dono)->postJson(route('app.consulta.nova.fontes.calcular-custo'), ['fontes' => ['busca_processual_nacional'], 'quantidade' => $n]);

    $cotar(50)->assertOk();
    $cotar(51)->assertStatus(422)->assertJsonPath('success', false);
    $this->postJson(route('app.consulta.nova.fontes.executar'), [
        'fontes' => ['busca_processual_nacional'], 'participante_ids' => $ids, 'finalidade_sensivel' => 'Diligência de localização de bens.', 'tab_id' => 'x',
    ])->assertStatus(422)->assertSee('50 documentos por pedido');

    expect(ConsultaLote::count())->toBe(0);
});
