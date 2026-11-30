<?php

use App\Models\Processo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->user = User::factory()->create();
});

it('oferece o portal oficial sem vender acompanhamento ainda desabilitado', function () {
    config()->set('consultas.providers.tjpr_scmpp.habilitado', false);
    // Desde a busca nacional o Projudi do TJPR também lê este número; o assunto aqui é o TJPR sem
    // nenhuma porta aberta, então as outras fontes do tribunal saem da liberação.
    config()->set('advocacia.fontes_publicas_liberadas', array_values(array_filter(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        fn (string $chave) => ! str_starts_with($chave, 'tjpr_'),
    )));
    $this->actingAs($this->user)->postJson('/app/processos/verificar-cobertura', [
        'numero' => '00000481320078160027',
    ])->assertOk()->assertJson([
        'coberto' => false,
        'portal_oficial_url' => 'https://consulta.tjpr.jus.br/projudi_consulta/',
        'preco_verificacao' => null,
    ]);
    Http::assertNothingSent();
});

it('a ficha preserva ressalva SCMPP e acesso ao portal em nova aba', function () {
    $p = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => '00000481320078160027',
        'numero_formatado' => '0000048-13.2007.8.16.0027', 'tribunal' => '8.16',
        'grau' => 1, 'fonte_chave' => 'tjpr_scmpp_primeiro_grau',
        'extras' => ['ressalva_origem' => 'Movimentações públicas; peças restritas não incluídas.'],
    ]);
    $html = $this->actingAs($this->user)->get('/app/processos/'.$p->id)->assertOk()->getContent();
    expect($html)->toContain('Movimentações públicas; peças restritas não incluídas.')
        ->and($html)->toContain('href="https://consulta.tjpr.jus.br/projudi_consulta/" target="_blank" rel="noopener noreferrer"');
});

it('a chave eproc de outra conta não pode ser alterada', function () {
    $dono = User::factory()->create();
    $p = Processo::create([
        'user_id' => $dono->id, 'numero_cnj' => '50000000120258210001', 'tribunal' => '8.21',
        'grau' => 1, 'fonte_chave' => 'tjrs_eproc_primeiro_grau', 'eproc_chave' => 'segredo-do-dono',
    ]);
    $this->actingAs($this->user)->postJson('/app/processos/'.$p->id.'/chave-eproc', [
        'chave' => 'invasor',
    ])->assertNotFound();
    expect($p->fresh()->eproc_chave)->toBe('segredo-do-dono');
    Http::assertNothingSent();
});

it('testa a chave usando o provider eproc e não expõe a credencial na resposta', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsc_eproc_primeiro_grau']);
    config()->set('consultas.providers.eproc.portais.tjsc.primeiro-grau', [
        'url' => 'https://eproc.test', 'app' => 'eproc', 'habilitado' => true,
    ]);
    $p = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => '50000000120258240001',
        'tribunal' => '8.24', 'grau' => 1, 'fonte_chave' => 'tjsc_eproc_primeiro_grau',
    ]);
    $provider = Mockery::mock(\App\Services\Consultas\Providers\EprocProvider::class);
    $provider->shouldReceive('nome')->andReturn('eproc');
    $provider->shouldReceive('nome')->andReturn('eproc');
    $provider->shouldReceive('consultar')->once()
        ->with('eproc/tjsc/primeiro-grau', Mockery::on(fn ($params) => ($params['eproc_chave'] ?? '') === 'segredo-teste'))
        ->andReturn(new \App\Services\Consultas\Dto\RespostaProvider('sucesso', 200, ['data' => [[
            'chave_ampliou_historico' => true, 'processos' => [['processo' => $p->numero_cnj]],
        ]]], billable: false, price: 0.015));
    app()->instance(\App\Services\Consultas\Providers\EprocProvider::class, $provider);

    $r = $this->actingAs($this->user)->postJson('/app/processos/'.$p->id.'/chave-eproc', ['chave' => 'segredo-teste']);
    $r->assertOk()->assertJson(['abriu' => true, 'tem_chave' => true]);
    expect($r->getContent())->not->toContain('segredo-teste')
        ->and($p->fresh()->eproc_chave)->toBe('segredo-teste');
});
