<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Cliente;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\User;
use App\Services\Monitoramento\AcervoAgrupado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * Processos sem cliente vindos da carteira da OAB: grupo próprio no acervo e vínculo em lote.
 *
 * Medido em 2026-10-20 na conta 1: 760 processos sem pasta, 702 de uma OAB só, sem CPF/CNPJ das
 * partes para casar automaticamente. Spec: docs/produtos/monitoramento-processos/acervo-por-cliente.md
 */
beforeEach(function () {
    gratuitoPorVerificacao();
    Bus::fake([VarrerProcessosJob::class]);

    $this->user = User::factory()->create();
    $this->oab = OabMonitorada::create(['user_id' => $this->user->id, 'numero' => '9117', 'uf' => 'MS']);
    $this->cliente = Cliente::create(['user_id' => $this->user->id, 'tipo_pessoa' => 'PJ', 'nome' => 'ACME LTDA',
        'razao_social' => 'ACME LTDA', 'documento' => '11222333000181']);
});

function orfaoOab(User $user, string $numero, array $attrs = []): Processo
{
    return Processo::create(array_merge([
        'user_id' => $user->id,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => Processo::tribunalDoNumero($numero),
        'monitorado' => false,
    ], $attrs));
}

it('órfão da OAB vira grupo próprio; o resto fica em "Sem cliente vinculado"', function () {
    $this->oab->vincular(orfaoOab($this->user, '08000011220248120001')->id, 'djen');
    $this->oab->vincular(orfaoOab($this->user, '08000022220248120001')->id, 'djen');
    orfaoOab($this->user, '08000033220248120001');
    // Processo da OAB que JÁ tem cliente fica no cliente: o grupo da OAB é só o que falta classificar.
    $this->oab->vincular(orfaoOab($this->user, '08000044220248120001', ['cliente_id' => $this->cliente->id])->id, 'djen');

    $grupos = collect(app(AcervoAgrupado::class)->paginar(Processo::where('user_id', $this->user->id), $this->user->id)['grupos'])
        ->keyBy('chave');

    expect($grupos->get('oab:'.$this->oab->id))->toMatchArray(['tipo' => 'oab', 'nome' => 'OAB MS 9.117', 'total' => 2])
        ->and($grupos->get(''))->toMatchArray(['nome' => 'Sem cliente vinculado', 'total' => 1])
        ->and($grupos->get('cliente:'.$this->cliente->id)['total'])->toBe(1);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=clientes')
        ->assertOk()
        ->assertSee('OAB MS 9.117')
        ->assertSee('data-abrir-grupo="oab:'.$this->oab->id.'"', false)
        // O grupo da OAB não é parte: não oferece "Monitorar parte" e abre pelo próprio sentinela.
        ->assertDontSee('data-monitorar-parte="oab:', false)
        ->assertSee('name="grupo" value="oab:'.$this->oab->id.'"', false);
});

it('processo em duas OABs da conta aparece num grupo só', function () {
    $outra = OabMonitorada::create(['user_id' => $this->user->id, 'numero' => '11555', 'uf' => 'SP']);
    $p = orfaoOab($this->user, '08000011220248120001');
    $this->oab->vincular($p->id, 'djen');
    $outra->vincular($p->id, 'djen');

    $grupos = app(AcervoAgrupado::class)->paginar(Processo::where('user_id', $this->user->id), $this->user->id)['grupos'];

    expect($grupos)->toHaveCount(1)->and($grupos[0]['total'])->toBe(1);

    $menor = min($this->oab->id, $outra->id);
    $maior = max($this->oab->id, $outra->id);
    $this->actingAs($this->user)->get('/app/processos/grupo?grupo=oab:'.$menor)->assertOk()->assertSee('0800001-12.2024.8.12.0001');
    $this->actingAs($this->user)->get('/app/processos/grupo?grupo=oab:'.$maior)->assertOk()->assertDontSee('0800001-12.2024.8.12.0001');
});

it('grupo da OAB abre só os órfãos daquela OAB, e "sem-vinculo" só os de fora dela', function () {
    $this->oab->vincular(orfaoOab($this->user, '08000011220248120001')->id, 'djen');
    orfaoOab($this->user, '08000033220248120001');
    $this->oab->vincular(orfaoOab($this->user, '08000044220248120001', ['cliente_id' => $this->cliente->id])->id, 'djen');

    $this->actingAs($this->user)->get('/app/processos/grupo?grupo=oab:'.$this->oab->id)
        ->assertOk()
        ->assertSee('0800001-12.2024.8.12.0001')
        ->assertDontSee('0800003-32.2024.8.12.0001')
        ->assertDontSee('0800004-42.2024.8.12.0001')
        ->assertSee('data-vincular-recorte', false);

    $this->actingAs($this->user)->get('/app/processos/grupo?grupo=sem-vinculo')
        ->assertOk()
        ->assertSee('0800003-32.2024.8.12.0001')
        ->assertDontSee('0800001-12.2024.8.12.0001');
});

it('grupo de OAB de outra conta é 404', function () {
    $alheia = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '1', 'uf' => 'SP']);

    $this->actingAs($this->user)->get('/app/processos/grupo?grupo=oab:'.$alheia->id)->assertNotFound();
});

it('vincular em lote põe os órfãos escolhidos no cliente e não mexe em quem já tem pasta', function () {
    $outro = Cliente::create(['user_id' => $this->user->id, 'tipo_pessoa' => 'PJ', 'nome' => 'OUTRO', 'razao_social' => 'OUTRO', 'documento' => '11444777000161']);
    $a = orfaoOab($this->user, '08000011220248120001');
    $b = orfaoOab($this->user, '08000022220248120001');
    $comPasta = orfaoOab($this->user, '08000033220248120001', ['cliente_id' => $outro->id]);
    $alheio = orfaoOab(User::factory()->create(), '08000044220248120001');

    $this->actingAs($this->user)->postJson('/app/processos/vincular-parte', [
        'ids' => [$a->id, $b->id, $comPasta->id, $alheio->id],
        'cliente_id' => $this->cliente->id,
    ])->assertOk()->assertJson(['ok' => true, 'vinculados' => 2, 'ignorados' => 2]);

    expect($a->fresh()->cliente_id)->toBe($this->cliente->id)
        ->and($b->fresh()->cliente_id)->toBe($this->cliente->id)
        ->and($comPasta->fresh()->cliente_id)->toBe($outro->id)
        ->and(Processo::withoutGlobalScopes()->find($alheio->id)->cliente_id)->toBeNull();
});

it('vincular o recorte aplica a mesma busca do grupo', function () {
    $azul = orfaoOab($this->user, '08000011220248120001', ['polos' => ['reqdo' => 'Azul Linhas Aéreas Brasileiras S.A.']]);
    $outro = orfaoOab($this->user, '08000022220248120001', ['polos' => ['reqdo' => 'Banco Qualquer S.A.']]);
    $foraDaOab = orfaoOab($this->user, '08000033220248120001', ['polos' => ['reqdo' => 'Azul Linhas Aéreas Brasileiras S.A.']]);
    $this->oab->vincular($azul->id, 'djen');
    $this->oab->vincular($outro->id, 'djen');

    $this->actingAs($this->user)->postJson('/app/processos/vincular-parte', [
        'recorte' => ['grupo' => 'oab:'.$this->oab->id, 'busca' => 'Azul'],
        'cliente_id' => $this->cliente->id,
    ])->assertOk()->assertJson(['ok' => true, 'vinculados' => 1]);

    expect($azul->fresh()->cliente_id)->toBe($this->cliente->id)
        ->and($outro->fresh()->cliente_id)->toBeNull()
        ->and($foraDaOab->fresh()->cliente_id)->toBeNull();
});

it('lote recusa cliente de outra conta, pasta ausente e recorte que não é grupo sem cliente', function () {
    $a = orfaoOab($this->user, '08000011220248120001');
    $alheio = Cliente::create(['user_id' => User::factory()->create()->id, 'tipo_pessoa' => 'PJ', 'nome' => 'X', 'razao_social' => 'X', 'documento' => '11444777000161']);

    $this->actingAs($this->user)->postJson('/app/processos/vincular-parte', ['ids' => [$a->id], 'cliente_id' => $alheio->id])
        ->assertStatus(422)->assertJson(['codigo' => 'parte_de_outra_conta']);
    $this->actingAs($this->user)->postJson('/app/processos/vincular-parte', ['ids' => [$a->id]])
        ->assertStatus(422)->assertJson(['codigo' => 'sem_parte']);
    // O recorte só existe para grupo sem cliente: "todos de um cliente" moveria processo de dono.
    $this->actingAs($this->user)->postJson('/app/processos/vincular-parte', ['recorte' => ['grupo' => 'cliente:1'], 'cliente_id' => $this->cliente->id])
        ->assertStatus(422);

    expect($a->fresh()->cliente_id)->toBeNull();
});

it('lote cria o cliente na hora e vincula todos a ele', function () {
    $a = orfaoOab($this->user, '08000011220248120001');
    $b = orfaoOab($this->user, '08000022220248120001');

    $this->actingAs($this->user)->postJson('/app/processos/vincular-parte', [
        'ids' => [$a->id, $b->id], 'criar_nome' => 'NOVO CLIENTE LTDA', 'criar_documento' => '11.444.777/0001-61',
    ])->assertOk()->assertJson(['ok' => true, 'vinculados' => 2]);

    $novo = Cliente::where('user_id', $this->user->id)->where('documento', '11444777000161')->firstOrFail();
    expect($a->fresh()->cliente_id)->toBe($novo->id)->and($b->fresh()->cliente_id)->toBe($novo->id);
});

it('opções do lote listam os clientes da conta', function () {
    $this->actingAs($this->user)->getJson('/app/processos/vincular-parte')
        ->assertOk()
        ->assertJsonPath('clientes.0.nome', 'ACME LTDA');
});

it('busca do acervo acha processo pelo texto da publicação do DJEN, que é onde estão as partes', function () {
    // Processo nascido do DJEN não tem polos ("Partes não informadas pela fonte"): o nome das
    // partes só existe no teor publicado. Medido em 2026-10-20: 2 de 760 órfãos tinham polos.
    $sicredi = orfaoOab($this->user, '08000011220248120001');
    $outro = orfaoOab($this->user, '08000022220248120001');
    foreach ([[$sicredi, 1, 'Cumprimento de sentença - Sigeyuki Ishii - Sicredi Pantanal Ms - Banco Bradesco S.A.'], [$outro, 2, 'Intimação genérica']] as [$p, $djenId, $texto]) {
        $this->oab->vincular($p->id, 'djen');
        App\Models\DjenComunicacao::create(['oab_monitorada_id' => $this->oab->id, 'processo_id' => $p->id, 'djen_id' => $djenId,
            'data_disponibilizacao' => '2026-10-01', 'texto' => $texto, 'status' => 'P']);
    }

    $this->actingAs($this->user)->get('/app/processos/grupo?grupo=oab:'.$this->oab->id.'&busca=sicredi')
        ->assertOk()
        ->assertSee('0800001-12.2024.8.12.0001')
        ->assertDontSee('0800002-22.2024.8.12.0001');

    $this->actingAs($this->user)->postJson('/app/processos/vincular-parte', [
        'recorte' => ['grupo' => 'oab:'.$this->oab->id, 'busca' => 'Sicredi'],
        'cliente_id' => $this->cliente->id,
    ])->assertOk()->assertJson(['vinculados' => 1]);

    expect($sicredi->fresh()->cliente_id)->toBe($this->cliente->id)->and($outro->fresh()->cliente_id)->toBeNull();
});
