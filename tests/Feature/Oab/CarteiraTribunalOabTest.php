<?php

use App\Models\OabMonitorada;
use App\Models\User;
use App\Services\Djen\CarteiraTribunalOab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test', 'cadernos' => ['segundo-grau' => 'cposg']]);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
});

it('busca a OAB nos tribunais dos estados marcados e põe na carteira com origem tribunal', function () {
    Http::fake(['esaj.test/*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cpopg_relacao.html')))]);
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '117177', 'uf' => 'SP', 'estados' => ['SP']]);

    $r = app(CarteiraTribunalOab::class)->buscar($oab);

    expect($r['processos'])->toBeGreaterThan(0)
        ->and($oab->processos()->wherePivot('origem', 'tribunal')->count())->toBe($r['processos'])
        ->and($oab->fresh()->carteira_buscada_em)->not->toBeNull();
    Http::assertSent(fn ($req) => ($req->data()['cbPesquisa'] ?? null) === 'NUMOAB');
});

it('estado sem busca por OAB não consulta nada e aparece como "só intimações"', function () {
    Http::fake();
    $oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '1', 'uf' => 'BA', 'estados' => ['BA']]);

    expect(app(CarteiraTribunalOab::class)->buscar($oab)['fontes'])->toBe(0)
        ->and(app(CarteiraTribunalOab::class)->cobertura(['SP', 'BA']))->toBe(['SP' => 'completa', 'BA' => 'intimacoes']);
    Http::assertNothingSent();
});
