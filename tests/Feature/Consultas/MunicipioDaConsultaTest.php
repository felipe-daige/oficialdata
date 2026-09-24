<?php

use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Lote 748 (2026-09-24): o "Município da consulta" era texto livre. Em branco, a CEAT de SP e a
 * CND Municipal saíram "não se aplica"; com grafia que a origem não conhece, o par UF + cidade vira
 * INDISPONÍVEL. A tela passou a oferecer a lista do IBGE, e o servidor recusa o que não está nela.
 */
beforeEach(function () {
    Bus::fake();
    Http::preventStrayRequests();

    [, $this->participanteId, $userId] = montarLoteParticipante();
    $this->user = User::findOrFail($userId);

    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
});

it('serve os municípios da UF na grafia do IBGE', function () {
    $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/municipios?uf=sp')
        ->assertOk()
        ->assertJsonPath('uf', 'SP')
        ->assertJsonFragment(['São Paulo'])
        ->assertJsonCount(645, 'municipios');
});

it('recusa UF inexistente na lista de municípios', function () {
    $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/municipios?uf=XX')
        ->assertStatus(422);
});

it('recusa município escolhido que não existe na UF, antes de cobrar', function () {
    $saldoAntes = DB::table('users')->where('id', $this->user->id)->value('credits');

    $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/executar', [
        // CEAT, não CND Municipal: a CND já cai fora pela cobertura da prefeitura, e o teste
        // passaria sem a validação. Na CEAT, cidade desconhecida em SP viraria "interior" (TRT15)
        // e a certidão sairia da regional errada.
        'fontes' => ['ceat_trt'],
        'participante_ids' => [$this->participanteId],
        'tab_id' => 'tab-municipio',
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $this->participanteId,
            'uf' => 'SP', 'municipio' => 'Cidade Inventada',
        ]],
    ])->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJson(fn ($json) => $json->where('error', fn ($erro) => str_contains($erro, 'Cidade Inventada')
            && str_contains($erro, 'não existe em SP'))->etc());

    expect(DB::table('users')->where('id', $this->user->id)->value('credits'))->toBe($saldoAntes);
    expect(DB::table('consulta_lotes')->where('tab_id', 'tab-municipio')->exists())->toBeFalse();
});

it('aceita o município do cadastro mesmo fora da grafia do IBGE', function () {
    // A Receita grava nomes antigos ("MOJI MIRIM"); a tela pré-preenche o campo com eles. Recusar
    // aqui travaria a consulta de quem nem tocou no campo.
    DB::table('participantes')->where('id', $this->participanteId)
        ->update(['uf' => 'SP', 'municipio' => 'MOJI MIRIM']);

    $resposta = $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/executar', [
        'fontes' => ['ceat_trt'],
        'participante_ids' => [$this->participanteId],
        'tab_id' => 'tab-municipio-cadastro',
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $this->participanteId,
            'uf' => 'SP', 'municipio' => 'MOJI MIRIM',
        ]],
    ]);

    expect((string) $resposta->json('error'))->not->toContain('não existe em');
});

/**
 * O CPF do lote 748 tinha o cadastro sem município: escolhido uma vez na consulta, ele passa a
 * morar no cadastro e a próxima consulta já vem preenchida. Só preenche lacuna — nunca troca o
 * que o cadastro (ou a Receita) já tem.
 */
it('grava no cadastro o município escolhido quando o cadastro não tinha', function () {
    $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/executar', [
        'fontes' => ['ceat_trt'],
        'participante_ids' => [$this->participanteId],
        'tab_id' => 'tab-municipio-grava',
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $this->participanteId,
            'uf' => 'sp', 'municipio' => 'sao paulo',
        ]],
    ]);

    $p = DB::table('participantes')->where('id', $this->participanteId)->first();
    expect($p->municipio)->toBe('São Paulo')
        ->and($p->uf)->toBe('SP');
});

it('não sobrescreve o município que o cadastro já tem', function () {
    DB::table('participantes')->where('id', $this->participanteId)
        ->update(['uf' => 'SP', 'municipio' => 'Campinas']);

    $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/executar', [
        'fontes' => ['ceat_trt'],
        'participante_ids' => [$this->participanteId],
        'tab_id' => 'tab-municipio-mantem',
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $this->participanteId,
            'uf' => 'SP', 'municipio' => 'Santos',
        ]],
    ]);

    expect(DB::table('participantes')->where('id', $this->participanteId)->value('municipio'))->toBe('Campinas');
});

it('não grava município de outra UF sobre um cadastro com UF diferente', function () {
    DB::table('participantes')->where('id', $this->participanteId)->update(['uf' => 'RJ', 'municipio' => null]);

    $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/executar', [
        'fontes' => ['ceat_trt'],
        'participante_ids' => [$this->participanteId],
        'tab_id' => 'tab-municipio-outra-uf',
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $this->participanteId,
            'uf' => 'SP', 'municipio' => 'Santos',
        ]],
    ]);

    $p = DB::table('participantes')->where('id', $this->participanteId)->first();
    expect($p->municipio)->toBeNull()->and($p->uf)->toBe('RJ');
});
