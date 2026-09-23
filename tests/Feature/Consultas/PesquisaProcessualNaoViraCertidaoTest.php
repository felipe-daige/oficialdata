<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * 🔴 Achado no lote 739 (TJGO, 2026-09-23): o `match` do `ResultadoDetalhePresenter::blocos()`
 * listava À MÃO as pesquisas processuais que vão para `blocoConsultaPublica()`, e ~22 fontes
 * processuais (TJGO, TJMG, TJRJ, TJRS, TJSC, TJPR, TJMS, TJDFT…) caíam no `default` —
 * `blocoCertidao()`. Efeito: a pesquisa saía com selo "Irregular" de certidão e SEM a oferta de
 * páginas — o cliente via "15 processos" numa relação de 7.989 páginas e não tinha como pedir o resto.
 */
function resultadoProcessualPaginado(string $chave, int $totalPaginas): ConsultaResultado
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 1.5, 'fontes_selecionadas' => [$chave],
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '01409580000138', 'tipo_pessoa' => 'PJ'],
            $chave => [
                'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 15,
                'registros' => [['processo' => '7007850-55.2010.8.09.0051', 'classe' => 'Cumprimento de sentença']],
                'pagina_atual' => 1, 'total_paginas' => $totalPaginas, 'tem_mais_paginas' => true,
                'mensagem' => '15 processo(s) nesta página.',
            ],
        ],
    ]);
}

it('pesquisa processual fora da lista manual vira bloco de PESQUISA, com oferta de páginas', function (string $chave) {
    $resultado = resultadoProcessualPaginado($chave, 7989);

    $bloco = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))->firstWhere('chave', $chave);

    expect($bloco)->not->toBeNull()
        ->and($bloco)->toHaveKey('expansao_paginas')
        ->and($bloco['expansao_paginas']['total_paginas_origem'])->toBe(7989)
        // Selo de certidão ("Irregular") numa relação de processos é afirmar o que ela não diz.
        ->and($bloco['badge']['label'] ?? null)->not->toBe('Irregular');
})->with(['tjgo_projudi_processos', 'tjmg_eproc_primeiro_grau']);

it('o preço da oferta no card é o MESMO que o serviço cobra — nunca o fixo de R$ 1,00/página', function () {
    // Achado no lote 739: o card dizia "20 páginas — R$ 20,00" (fixo `preco_pagina_adicional`) e a
    // tela da busca, para o mesmo usuário, "R$ 0,00" (preço da fonte no plano, o que `iniciar()`
    // debita). A oferta do card tinha montagem própria; agora é a do `ExpansaoPaginasService`.
    // Fixo propositalmente diferente do preço da fonte: se o card usar o fixo, o teste pega.
    config()->set('advocacia.paginacao.preco_pagina_adicional', 7.77);
    $resultado = resultadoProcessualPaginado('tjgo_projudi_processos', 7989);

    $bloco = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))->firstWhere('chave', 'tjgo_projudi_processos');
    $cobrado = app(App\Services\Consultas\ExpansaoPaginasService::class)->orcamento($resultado, 'tjgo_projudi_processos');

    expect($cobrado['preco_pagina'])->not->toBe(7.77)
        ->and($bloco['expansao_paginas']['preco_pagina'])->toBe($cobrado['preco_pagina'])
        ->and($bloco['expansao_paginas']['preco_label'])->toBe('R$ '.number_format($cobrado['preco'], 2, ',', '.'));
});

it('acima do teto o card explica até onde a tela vai e oferece o SUPORTE; no teto, só o aviso', function () {
    config()->set('advocacia.paginacao.teto_paginas_por_consulta', 200);
    $resultado = resultadoProcessualPaginado('tjgo_projudi_processos', 7989);
    $user = App\Models\User::find($resultado->lote->user_id);

    $this->actingAs($user)->get('/app/consulta/lote/'.$resultado->consulta_lote_id)
        ->assertOk()
        ->assertSee('Carregar mais resultados')
        ->assertSee('até 200 páginas por consulta')
        ->assertSee('7.989 páginas')
        ->assertSee('/app/suporte?contexto=relacao_completa', false);

    // Teto atingido: 200 páginas já em mãos — nada a vender, só o caminho do suporte.
    $dados = $resultado->resultado_dados;
    $dados['tjgo_projudi_processos']['paginas_coletadas'] = range(1, 200);
    $resultado->update(['resultado_dados' => $dados]);

    $this->actingAs($user)->get('/app/consulta/lote/'.$resultado->consulta_lote_id)
        ->assertOk()
        ->assertDontSee('Quantidade de páginas')
        ->assertSee('Falar com o suporte')
        ->assertSee('7.989 páginas');
});
