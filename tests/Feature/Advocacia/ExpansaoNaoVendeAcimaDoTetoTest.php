<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\ExpansaoPaginasService;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * 🔴 Relação truncada pela ORIGEM não vende as páginas seguintes — auditoria de 2026-09-12.
 *
 * O `total_registros` do 1º grau do e-SAJ é TETO, não contagem: dois litigantes sem relação entre
 * si devolvem o mesmo número redondo (TJAL 2.000, TJCE 3.000, TJMS 500, TJSP 1.000 — medidos com
 * Itaú e INSS). Como `EsajProcessosFonteBase` implementa `FontePaginada`, a tela oferecia as
 * páginas 2..N a R$ 1,00 — 79 no TJAL, 119 no TJCE — de um conjunto que a origem já cortou.
 *
 * ⚠️ Ninguém pagou: zero lote de expansão em produção. Esta trava é preventiva, e é por isso que
 * ela cabia agora — depois do primeiro cliente, seria estorno.
 *
 * Abaixo do teto a expansão continua válida: medido em 2026-09-11, 20 páginas do 2º grau do TJSP
 * numa sessão deram 496 processos, disjuntos, somando o total declarado.
 */
function resultadoComRelacao(string $chaveFonte, int $total, int $totalPaginas): ConsultaResultado
{
    // Sem factory de propósito: `consulta_lotes`/`consulta_resultados` não têm uma, e o que este
    // teste precisa é só do bloco normalizado — o resto do lote não entra na conta do orçamento.
    $lote = ConsultaLote::create([
        'user_id' => User::factory()->create()->id,
        'status' => 'concluido',
        'total_participantes' => 1,
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => 'sucesso',
        'alvo_tipo' => 'participante',
        'alvo_documento' => '60701190000104',
        'resultado_dados' => [
            $chaveFonte => [
                'status' => 'Positiva',
                'total_registros' => $total,
                'total_paginas' => $totalPaginas,
                'pagina_atual' => 1,
                'tem_mais_paginas' => true,
                'registros' => [],
            ],
        ],
    ]);
}

it('nao orca expansao quando a relacao bateu no TETO da origem', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjal_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjal', [
        'url' => 'https://tjal.test',
        'cadernos' => ['primeiro-grau' => 'cpopg5'],
        'teto_relacao' => ['primeiro-grau' => 2000],
    ]);

    // 2.000 é exatamente o teto medido: a relação é o CORTE, não o acervo.
    $resultado = resultadoComRelacao('tjal_esaj_primeiro_grau', 2000, 80);

    expect(app(ExpansaoPaginasService::class)->orcamento($resultado, 'tjal_esaj_primeiro_grau'))
        ->toBeNull();
});

it('orca normalmente ABAIXO do teto — a soma fecha e a pagina paga vale', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjal_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjal', [
        'url' => 'https://tjal.test',
        'cadernos' => ['primeiro-grau' => 'cpopg5'],
        'teto_relacao' => ['primeiro-grau' => 2000],
    ]);

    $resultado = resultadoComRelacao('tjal_esaj_primeiro_grau', 365, 15);

    $orcamento = app(ExpansaoPaginasService::class)->orcamento($resultado, 'tjal_esaj_primeiro_grau');

    expect($orcamento)->not->toBeNull()
        ->and($orcamento['total_paginas'])->toBe(15);
});

it('sem teto MEDIDO no portal, nada trava — teto nao se herda por parentesco', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjce_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjce', [
        'url' => 'https://tjce.test',
        'cadernos' => ['primeiro-grau' => 'cpopg5'],
        // Sem `teto_relacao`: este acervo não foi medido.
    ]);

    $resultado = resultadoComRelacao('tjce_esaj_primeiro_grau', 3000, 120);

    expect(app(ExpansaoPaginasService::class)->orcamento($resultado, 'tjce_esaj_primeiro_grau'))
        ->not->toBeNull();
});

it('o teto e POR CADERNO: o 2o grau do TJSP nao herda o do 1o', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_segundo_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'cadernos' => ['primeiro-grau' => 'cpopg', 'segundo-grau' => 'cposg'],
        // Só o 1º grau tem teto medido; o 2º oscila (441 · 475 · 483 · 493) e não é redondo.
        'teto_relacao' => ['primeiro-grau' => 1000],
    ]);

    $resultado = resultadoComRelacao('tjsp_esaj_segundo_grau', 441, 18);

    expect(app(ExpansaoPaginasService::class)->orcamento($resultado, 'tjsp_esaj_segundo_grau'))
        ->not->toBeNull();
});
