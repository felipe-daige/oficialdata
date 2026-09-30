<?php

use App\Models\OabMonitorada;
use App\Models\User;
use App\Services\Djen\DjenIndisponivel;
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

function queryDe($req): array
{
    parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $q);

    return $q;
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

it('OAB com count saturado fatia por ano a partir de 2021', function () {
    Http::fake(function ($req) {
        $q = queryDe($req);

        return Http::response(isset($q['dataDisponibilizacaoInicio'])
            ? ['count' => 1, 'items' => [itemV((int) substr($q['dataDisponibilizacaoInicio'], 0, 4), '10007440420268260022')]]
            : ['count' => 10000, 'items' => []]);
    });

    app(VarreduraOab::class)->backfill($this->oab);

    Http::assertSent(fn ($req) => (queryDe($req)['dataDisponibilizacaoInicio'] ?? null) === '2021-01-01');
    Http::assertNotSent(fn ($req) => (queryDe($req)['dataDisponibilizacaoInicio'] ?? null) === '2020-01-01');
    expect($this->oab->comunicacoes()->count())->toBeGreaterThan(1);
});

it('ano que também satura é fatiado em meses, em vez de perder o que passa de 10 mil', function () {
    Http::fake(function ($req) {
        $q = queryDe($req);
        $inicio = $q['dataDisponibilizacaoInicio'] ?? null;
        $fim = $q['dataDisponibilizacaoFim'] ?? null;
        $mes = $inicio !== null && substr($inicio, 0, 7) === substr((string) $fim, 0, 7);

        return Http::response($mes
            ? ['count' => 1, 'items' => [itemV((int) str_replace('-', '', substr($inicio, 0, 7)), '10007440420268260022')]]
            : ['count' => 10000, 'items' => []]);
    });

    app(VarreduraOab::class)->backfill($this->oab);

    Http::assertSent(fn ($req) => (queryDe($req)['dataDisponibilizacaoInicio'] ?? null) === '2021-01-01'
        && (queryDe($req)['dataDisponibilizacaoFim'] ?? null) === '2021-01-31');
    expect($this->oab->comunicacoes()->count())->toBeGreaterThan(12);
});

it('DJEN fora do ar não marca o histórico como carregado', function () {
    Http::fakeSequence('comunicaapi.pje.jus.br/*')
        ->push(['count' => 120, 'items' => array_map(fn ($i) => itemV($i, '1000744042026826'.sprintf('%04d', $i)), range(1, 50))])
        ->whenEmpty(Http::response(['status' => 'error', 'message' => 'O sistema está muito ocupado.'], 500));

    expect(fn () => app(VarreduraOab::class)->backfill($this->oab))->toThrow(DjenIndisponivel::class);
    expect($this->oab->fresh()->backfill_concluido_em)->toBeNull();
});

it('o passo para no limite e o seguinte retoma do cursor', function () {
    Http::fakeSequence('comunicaapi.pje.jus.br/*')
        ->push(['count' => 51, 'items' => array_map(fn ($i) => itemV($i, '1000744042026826'.sprintf('%04d', $i)), range(1, 50))])
        ->push(['count' => 51, 'items' => [itemV(99, '10000000020258260024')]]);
    $v = app(VarreduraOab::class);

    $cursor = $v->passo($this->oab, null, maxPaginas: 1);

    expect($cursor)->toBe(['janelas' => [[null, null]], 'pagina' => 2])
        ->and($this->oab->fresh()->backfill_concluido_em)->toBeNull()
        ->and($v->passo($this->oab, $cursor, maxPaginas: 1))->toBeNull()
        ->and($this->oab->fresh()->backfill_concluido_em)->not->toBeNull()
        ->and($this->oab->processos()->count())->toBe(51);
});

it('janela devolve só as novas', function () {
    Http::fake(['comunicaapi.pje.jus.br/*' => Http::response(['count' => 1, 'items' => [itemV(7, '10007440420268260022')]])]);

    expect(app(VarreduraOab::class)->janela($this->oab, '2026-09-28', '2026-09-29'))->toHaveCount(1)
        ->and(app(VarreduraOab::class)->janela($this->oab, '2026-09-28', '2026-09-29'))->toHaveCount(0);
});

it('falha no meio da janela ainda entrega o que já foi gravado e não carimba a varredura', function () {
    Http::fakeSequence('comunicaapi.pje.jus.br/*')
        ->push(['count' => 60, 'items' => array_map(fn ($i) => itemV($i, '1000744042026826'.sprintf('%04d', $i)), range(1, 50))])
        ->whenEmpty(Http::response(['status' => 'error'], 500));
    $entregues = [];
    $aoGravar = function (array $novas) use (&$entregues) {
        $entregues = array_merge($entregues, $novas);
    };

    try {
        app(VarreduraOab::class)->janela($this->oab, '2026-09-28', '2026-09-29', $aoGravar);
        $this->fail('esperava DjenIndisponivel');
    } catch (DjenIndisponivel) {
    }

    expect($entregues)->toHaveCount(50)
        ->and($this->oab->fresh()->ultima_varredura_em)->toBeNull();
});
