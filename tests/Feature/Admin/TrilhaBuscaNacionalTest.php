<?php

use App\Models\User;
use App\Services\Admin\TrilhaConsultasService;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Support\Trilha\CodigoDesfecho;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** Fontes pedidas no cenário: 9 com nada consta, 1 com processo, 1 que falha e 2 que nunca rodam. */
const TRILHA_NACIONAL_VAZIAS = [
    'tjto_eproc_primeiro_grau', 'tjto_eproc_segundo_grau', 'trf6_eproc_processos', 'trf6_eproc_segundo_grau',
    'tjsc_eproc_primeiro_grau', 'tjsc_eproc_segundo_grau', 'tjrj_eproc_primeiro_grau', 'tjrj_eproc_segundo_grau',
    'tjac_eproc_primeiro_grau',
];

function chamadaTrilhaNacional(int $loteId, string $fonte, float $reais, string $status, int $code = 200): void
{
    DB::table('provedor_custos')->insert([
        'provedor' => 'tjba_pje', 'slug' => 'x/'.$fonte, 'fonte_chave' => $fonte,
        'custo_reais' => $reais, 'billable' => false, 'code' => $code, 'status' => $status,
        'consulta_lote_id' => $loteId, 'origem' => 'consulta', 'created_at' => now(),
    ]);
}

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
    [$this->loteId, $participanteId] = montarLoteParticipante();

    $pedidas = [...TRILHA_NACIONAL_VAZIAS, 'tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau', 'trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau'];
    DB::table('consulta_lotes')->where('id', $this->loteId)->update([
        'status' => 'concluido', 'processado_em' => now(), 'origem' => 'consultas',
        'resultado_resumo' => json_encode([
            'modo' => 'avulsa_fontes', 'api_slug' => 'busca-processual-nacional',
            'busca_nacional' => ['fontes' => $pedidas, 'entregues' => 10],
        ]),
    ]);

    $p = new PersistenciaCnpj;
    foreach (TRILHA_NACIONAL_VAZIAS as $fonte) {
        $p->gravar($this->loteId, 'participante', $participanteId, new ResultadoFonte(
            chave: $fonte, dados: [$fonte => ['status' => 'Negativa'], 'consultas_realizadas' => [$fonte]],
            status: 'nao_encontrado', billable: false, codigo: 200,
        ));
    }
    $p->gravar($this->loteId, 'participante', $participanteId, new ResultadoFonte(
        chave: 'tjba_pje_primeiro_grau', dados: ['tjba_pje_primeiro_grau' => ['status' => 'Positiva'], 'consultas_realizadas' => ['tjba_pje_primeiro_grau']],
        status: 'sucesso', billable: false, codigo: 200,
    ));
    $p->marcarErroFonte($this->loteId, 'participante', $participanteId, 'tjba_pje_segundo_grau', 'integracao', 'retry', 200, mensagem: 'As fatias de data não fecharam o total da origem.');

    chamadaTrilhaNacional($this->loteId, 'tjba_pje_primeiro_grau', 1.32, 'sucesso');
    foreach ([1.56, 1.52, 1.52] as $custo) {
        chamadaTrilhaNacional($this->loteId, 'tjba_pje_segundo_grau', $custo, 'retry');
    }

    $this->lote = fn (array $filtros = []) => collect(app(TrilhaConsultasService::class)->lotes($filtros)->items())->firstWhere('id', $this->loteId);
});

it('diz o nome do produto e quantas fontes pedidas não rodaram', function () {
    $lote = ($this->lote)();

    expect($lote->produto)->toBe('Busca processual nacional')
        ->and($lote->fontes)->toBe(11)
        ->and($lote->nacional->total)->toBe(13)
        ->and($lote->nacional->responderam)->toBe(10)
        ->and($lote->nacional->faltando)->toHaveCount(2)
        ->and($lote->nacional->interrompida)->toBeFalse();

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()
        ->assertSee('Busca processual nacional')
        ->assertSee('10 de 13 responderam')
        ->assertSee('2 não consultadas')
        ->assertSee('11 de 13 fontes');
});

it('acusa a busca interrompida quando o batch foi cancelado na fila', function () {
    DB::table('job_batches')->insert([
        'id' => 'b-1', 'name' => 'consulta-avulsa-'.$this->loteId, 'total_jobs' => 3, 'pending_jobs' => 0,
        'failed_jobs' => 1, 'failed_job_ids' => '[]', 'options' => null,
        'cancelled_at' => now()->timestamp, 'created_at' => now()->timestamp, 'finished_at' => null,
    ]);

    expect(($this->lote)()->nacional->interrompida)->toBeTrue();
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)->assertOk()
        ->assertSee('busca interrompida');
});

it('fonte ainda na fila não vira "não consultada" enquanto o pedido está aberto', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['status' => 'processando', 'processado_em' => null]);

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()
        ->assertSee('2 na fila')
        ->assertDontSee('não consultadas');
});

it('separa o custo do que falhou e diz qual fonte concentrou o gasto', function () {
    $lote = ($this->lote)();

    expect($lote->custo)->toBe(5.92)
        ->and($lote->custo_falha)->toBe(4.6)
        ->and($lote->maior_custo->pct)->toBe(78)
        ->and($lote->maior_custo->nome)->toContain('TJBA');

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()
        ->assertSee(\App\Support\Dinheiro::brl(4.6).' em falha')
        ->assertSee('78% em');
});

it('chamada que falhou com HTTP 200 aparece como falha, não como 200', function () {
    $linha = app(TrilhaConsultasService::class)->linhasDosLotes([], [$this->loteId])->firstWhere('fonte_chave', 'tjba_pje_segundo_grau');

    expect($linha->codigo)->toBe(200)
        ->and($linha->codigo_rotulo)->toBe('falha')
        ->and($linha->chamadas_rotulos)->toBe(['falha ×3']);

    $html = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)->assertOk()->getContent();
    expect($html)->not->toContain('200 → 200')
        ->and($html)->toContain('falha ×3')
        ->and($html)->toContain('HTTP 200');
});

it('agrupa o pedido grande por desfecho, com a falha primeiro e aberta', function () {
    $html = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&lote='.$this->loteId)->assertOk()->getContent();
    preg_match_all('/<details[^>]*data-trilha-grupo="([a-z_]+)"([^>]*)>/', $html, $grupos);

    expect($grupos[1])->toBe(['falhou', 'nao_consultada', 'sucesso', 'nada_consta'])
        ->and($grupos[2][0])->toContain('open')
        ->and($grupos[2][1])->toContain('open')
        ->and($grupos[2][2])->not->toContain('open')
        ->and($grupos[2][3])->not->toContain('open');
});

it('o filtro de linha não faz fonte filtrada passar por não consultada', function () {
    $lote = ($this->lote)(['status' => 'retry']);

    expect($lote->fontes)->toBe(1)->and($lote->nacional->recortado)->toBeTrue();
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&status=retry')->assertOk()
        ->assertSee('1 de 13 fontes')
        ->assertDontSee('responderam')
        ->assertDontSee('não consultadas');
});

it('a faixa de pedidos em andamento diz que é a busca nacional', function () {
    DB::table('consulta_lotes')->where('id', $this->loteId)->update(['status' => 'processando']);

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()
        ->assertSeeInOrder(['data-em-andamento="'.$this->loteId.'"', 'Busca processual nacional'], false);
});

it('pedido de fonte única leva o nome da fonte; o de várias, não inventa nome', function () {
    [$outro, $participanteId] = montarLoteParticipante();
    $p = new PersistenciaCnpj;
    $p->gravar($outro, 'participante', $participanteId, new ResultadoFonte(
        chave: 'cnd_federal', dados: ['cnd_federal' => ['status' => 'REGULAR'], 'consultas_realizadas' => ['cnd_federal']],
        status: 'sucesso', billable: true, codigo: 200,
    ));
    $lote = fn (array $f = []) => collect(app(TrilhaConsultasService::class)->lotes($f)->items())->firstWhere('id', $outro);

    expect($lote()->produto)->toBe('CND Federal (Receita/PGFN)')->and($lote()->nacional)->toBeNull();

    $p->marcarErroFonte($outro, 'participante', $participanteId, 'cnd_estadual', 'integracao', 'erro_participante', 620);
    expect($lote()->produto)->toBeNull()
        // Sob filtro sobra uma fonte na linha, mas o pedido não era só dela.
        ->and($lote(['fonte' => 'cnd_federal'])->produto)->toBeNull();
});

it('rotula o código pelo desfecho e soma repetições em sequência', function () {
    expect(CodigoDesfecho::de(200, 'sucesso'))->toBe('200')
        ->and(CodigoDesfecho::de(200, 'nao_encontrado'))->toBe('200')
        ->and(CodigoDesfecho::de(200, 'retry'))->toBe('falha')
        ->and(CodigoDesfecho::de(200, 'erro_participante'))->toBe('recusa')
        ->and(CodigoDesfecho::de(503, 'retry'))->toBe('503')
        ->and(CodigoDesfecho::de(0, 'retry'))->toBe('sem resposta')
        ->and(CodigoDesfecho::de(null, 'nao_aplicavel'))->toBe('-')
        ->and(CodigoDesfecho::escondeHttp(200, 'retry'))->toBeTrue()
        ->and(CodigoDesfecho::escondeHttp(503, 'retry'))->toBeFalse()
        ->and(CodigoDesfecho::sequencia([
            ['code' => 607, 'status' => 'fatal'], ['code' => 200, 'status' => 'retry'],
            ['code' => 200, 'status' => 'retry'], ['code' => 200, 'status' => 'sucesso'],
        ]))->toBe(['607', 'falha ×2', '200']);
});
