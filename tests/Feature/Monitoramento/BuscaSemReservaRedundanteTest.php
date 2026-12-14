<?php

use App\Http\Controllers\Dashboard\ProcessosController;
use App\Models\User;
use App\Services\Consultas\Pdpj\PdpjTransporte;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * O PDPJ de reserva não tem card: entra só onde nenhuma fonte própria cobre o tribunal (decisão de
 * 18/11/2026), como na busca nacional. O modal "Buscar processos" o oferecia AO LADO da própria, com a
 * combinada e as duas por grau, tudo marcado: o lote 1175 (25/11/2026) pagou TJMG próprio e três PDPJ.
 */
beforeEach(function () {
    config(['consultas.providers.pdpj.habilitado' => true]);
    app()->instance(PdpjTransporte::class, Mockery::mock(PdpjTransporte::class, ['sessaoValida' => true, 'disponivel' => true]));
    $this->actingAs(User::factory()->create());
});

function chavesDoModal(): array
{
    return array_column((new ReflectionMethod(ProcessosController::class, 'fontesDeBusca'))->invoke(app(ProcessosController::class)), 'chave');
}

it('tribunal com fonte própria nos dois graus não recebe reserva', function () {
    config(['advocacia.fontes_publicas_liberadas' => [...(array) config('advocacia.fontes_publicas_liberadas'),
        'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']]);

    expect(chavesDoModal())->toContain('tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau')
        ->not->toContain('pdpj_processos_tjsp', 'pdpj_processos_tjsp_g1', 'pdpj_processos_tjsp_g2');
});

it('nenhum tribunal recebe reserva no grau que uma fonte própria cobre, nem reserva inteira e por grau juntas', function () {
    $registro = app(App\Services\Consultas\FonteRegistry::class);
    $fontes = array_map(fn ($c) => $registro->get($c), chavesDoModal());
    $proprios = [];
    foreach ($fontes as $f) {
        if (! ($f instanceof App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte && $f->reserva())) {
            foreach ($f->tribunaisAtendidos() as $seg) {
                $proprios[$seg] = array_merge($proprios[$seg] ?? [], $f->grausAtendidos());
            }
        }
    }
    $reservas = array_filter($fontes, fn ($f) => $f instanceof App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte && $f->reserva());

    expect($reservas)->not->toBeEmpty();
    foreach ($reservas as $r) {
        // A própria por documento não lê todo o acervo destes, e a combinada entra ao lado dela.
        if (in_array($r->chave(), ['pdpj_processos_tjmg', 'pdpj_processos_tjrj', 'pdpj_processos_tjce', 'pdpj_processos_tjal'], true)) {
            continue;
        }
        $cobertos = $proprios[$r->segmento()] ?? [];
        $grau = $r->grauReserva();
        expect($grau === null ? $cobertos : array_intersect([$grau], $cobertos))->toBe([], $r->chave());
        if ($grau !== null) {
            expect(chavesDoModal())->not->toContain(App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::PREFIXO.substr($r->chave(), 15, -3));
        }
    }
});

it('com a própria em um grau só, a reserva entra só no grau que falta', function () {
    config(['advocacia.fontes_publicas_liberadas' => [...array_diff((array) config('advocacia.fontes_publicas_liberadas'),
        ['tjsp_esaj_segundo_grau', 'tjsp_segundo_grau', 'tjsp_eproc_segundo_grau', 'tjsp_eproc_distribuicao_segundo_grau']), 'tjsp_esaj_primeiro_grau']]);

    expect(chavesDoModal())->toContain('tjsp_esaj_primeiro_grau', 'pdpj_processos_tjsp_g2')
        ->not->toContain('pdpj_processos_tjsp', 'pdpj_processos_tjsp_g1');
});

it('no TJMG a reserva combinada entra ao lado do eproc, sem as variantes por grau', function () {
    // Lote 1175 (25/11/2026): a PDPJ achou 2 processos do PJe ainda não migrado; o eproc, nos dois graus, nenhum.
    expect(chavesDoModal())->toContain('tjmg_eproc_primeiro_grau', 'tjmg_eproc_segundo_grau', 'pdpj_processos_tjmg')
        ->not->toContain('pdpj_processos_tjmg_g1', 'pdpj_processos_tjmg_g2');
});

it('a combinada entra ao lado da própria onde ela não lê todo o acervo, sem as variantes por grau', function (string $sigla, string $propria) {
    // Medido em 03/12/2026: TJRJ 13 processos só na PDPJ (DCP/PJe), TJCE 4 agravos do PJe 2º grau, TJAL juizados no eproc.
    expect(chavesDoModal())->toContain($propria, "pdpj_processos_{$sigla}")
        ->not->toContain("pdpj_processos_{$sigla}_g1", "pdpj_processos_{$sigla}_g2");
})->with([
    'TJRJ' => ['tjrj', 'tjrj_eproc_primeiro_grau'],
    'TJCE' => ['tjce', 'tjce_esaj_primeiro_grau'],
    'TJAL' => ['tjal', 'tjal_esaj_primeiro_grau'],
]);

it('no TJMG com um grau próprio fora, a combinada segue sozinha e a do grau não entra junto', function () {
    config(['advocacia.fontes_publicas_liberadas' => array_values(array_diff((array) config('advocacia.fontes_publicas_liberadas'), ['tjmg_eproc_segundo_grau']))]);

    expect(chavesDoModal())->toContain('tjmg_eproc_primeiro_grau', 'pdpj_processos_tjmg')
        ->not->toContain('tjmg_eproc_segundo_grau', 'pdpj_processos_tjmg_g1', 'pdpj_processos_tjmg_g2');
});
