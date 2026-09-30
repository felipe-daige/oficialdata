<?php

use App\Models\OabMonitorada;
use App\Models\User;
use App\Services\Djen\VarreduraOab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function itemV(int $id, string $numero, string $sigla = 'TJSP'): array
{
    return ['id' => $id, 'data_disponibilizacao' => '2026-09-01', 'siglaTribunal' => $sigla, 'tipoComunicacao' => 'Intimação',
        'nomeOrgao' => 'Vara', 'texto' => 't', 'numero_processo' => $numero, 'numeroprocessocommascara' => $numero, 'status' => 'P',
        'destinatarioadvogados' => [['advogado' => ['nome' => 'FULANO', 'numero_oab' => '117177', 'uf_oab' => 'SP']]]];
}

beforeEach(function () {
    config()->set('djen.pausa_ms', 0);
    $this->oab = OabMonitorada::create(['user_id' => User::factory()->create()->id, 'numero' => '117177', 'uf' => 'SP']);
});

it('backfill pagina até o fim, sugere estados dos TJs e marca concluído', function () {
    Http::fakeSequence('comunicaapi.pje.jus.br/*')
        ->push(['count' => 51, 'items' => array_map(fn ($i) => itemV($i, '1000744042026826'.sprintf('%04d', $i)), range(1, 50))])
        ->push(['count' => 51, 'items' => [itemV(99, '10000000020258130024', 'TJMG')]]);

    app(VarreduraOab::class)->backfill($this->oab);

    $o = $this->oab->fresh();
    expect($o->processos()->count())->toBe(51)
        ->and($o->estados_sugeridos)->toBe(['MG', 'SP'])
        ->and($o->titular_nome)->toBe('FULANO')
        ->and($o->backfill_concluido_em)->not->toBeNull();
});

it('OAB com count saturado fatia por ano em vez de parar', function () {
    Http::fake(function ($req) {
        parse_str(parse_url($req->url(), PHP_URL_QUERY), $q);

        return Http::response(isset($q['dataDisponibilizacaoInicio'])
            ? ['count' => 1, 'items' => [itemV((int) substr($q['dataDisponibilizacaoInicio'], 0, 4), '10007440420268260022')]]
            : ['count' => 10000, 'items' => []]);
    });

    app(VarreduraOab::class)->backfill($this->oab);

    Http::assertSent(fn ($req) => str_contains($req->url(), 'dataDisponibilizacaoInicio=2020-01-01'));
    expect($this->oab->comunicacoes()->count())->toBeGreaterThan(1);
});

it('janela devolve só as novas', function () {
    Http::fake(['comunicaapi.pje.jus.br/*' => Http::response(['count' => 1, 'items' => [itemV(7, '10007440420268260022')]])]);

    expect(app(VarreduraOab::class)->janela($this->oab, '2026-09-28', '2026-09-29'))->toHaveCount(1)
        ->and(app(VarreduraOab::class)->janela($this->oab, '2026-09-28', '2026-09-29'))->toHaveCount(0);
});
