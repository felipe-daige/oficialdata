<?php

use App\Models\User;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoMultiFonte;
use App\Services\Api\EspecificacaoBuscaProcessualNacional;
use App\Services\Api\GeradorOpenApi;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Busca processual nacional (Fase B do preço único): a primeira spec com VÁRIAS fontes.
 * Spec: docs/plataforma/api/busca-processual-nacional.md.
 */
it('a busca nacional está no catálogo, sem fonte única e só para admin', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('busca-processual-nacional');

    expect($spec)->toBeInstanceOf(EspecificacaoMultiFonte::class)
        ->and($spec->chaveFonte())->toBeNull()
        ->and($spec->integravel())->toBeFalse()
        ->and($spec->somenteAdmin())->toBeTrue()
        ->and($spec->caminho())->toBe('/v1/consultas/busca-processual-nacional');
});

it('as fontes saem do ComposicaoVarreduraJudicial', function () {
    config(['api.busca_nacional.fontes_fora' => []]);
    $dono = User::factory()->create();

    foreach (['PJ', 'PF'] as $tipo) {
        $esperado = app(ComposicaoVarreduraJudicial::class)->paraPessoa($tipo, $dono->id)['fontes'];

        expect(app(EspecificacaoBuscaProcessualNacional::class)->fontesPara($tipo, $dono->id))->toBe($esperado);
    }
});

// Felipe, 11/11/2026: "tira esses projudi que estão falhando por hora até arrumarmos". Nas
// amostras #1128–#1130 o TJPR entregou 1 de 6 graus e o TJBA 0 de 3, com 45–67% do tempo.
// O TJBA voltou em 16/11/2026 (ticket Tencent pela mesma residencial); o TJPR segue fora, e o
// PDPJ do TJPR (18/11/2026) cobre o tribunal na busca.
it('o Projudi do TJPR fica fora da busca por padrão', function () {
    expect(config('api.busca_nacional.fontes_fora'))->toEqualCanonicalizing([
        'tjpr_projudi_primeiro_grau', 'tjpr_projudi_segundo_grau',
    ]);
});

it('fonte fora da busca não entra no plano, e o resto mantém a ordem da composição', function () {
    config(['api.busca_nacional.fontes_fora' => ['tjpr_projudi_primeiro_grau', 'tjba_projudi_primeiro_grau']]);
    $composicao = Mockery::mock(ComposicaoVarreduraJudicial::class);
    $composicao->shouldReceive('paraPessoa')->with('PJ', 7, Mockery::any(), false)->andReturn(['fontes' => [
        'tjsp_esaj_primeiro_grau', 'tjpr_projudi_primeiro_grau', 'tjmg_eproc_primeiro_grau', 'tjba_projudi_primeiro_grau',
    ], 'pendencias' => []]);
    app()->instance(ComposicaoVarreduraJudicial::class, $composicao);

    expect(app(EspecificacaoBuscaProcessualNacional::class)->fontesPara('PJ', 7))
        ->toBe(['tjsp_esaj_primeiro_grau', 'tjmg_eproc_primeiro_grau']);
});

it('publica intervalo de 60 s e não inventa latência nem teto', function () {
    $limites = app(EspecificacaoBuscaProcessualNacional::class)->limites();

    expect($limites['intervalo_consulta_segundos'])->toBe(60)
        ->and($limites['latencia_p50_s'])->toBeNull()
        ->and($limites['latencia_p95_s'])->toBeNull()
        ->and($limites['teto_hora'])->toBeNull();
});

it('não publica preço enquanto não é integrável', function () {
    expect(app(EspecificacaoBuscaProcessualNacional::class)->precos())->toBe(['BR' => null]);
});

it('integrável, publica o preço avulso da BUSCA, não o de uma fonte', function () {
    config()->set('api.busca_nacional.preco_avulso', 3.90);
    $spec = new class(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)) extends EspecificacaoBuscaProcessualNacional
    {
        public function integravel(): bool
        {
            return true;
        }
    };

    expect($spec->precos())->toBe(['BR' => 3.90]);
});

it('não entra em canonicas() e o OpenAPI continua sendo gerado', function () {
    $catalogo = app(CatalogoApisProprias::class);

    expect(array_map(fn ($s) => $s->slug(), $catalogo->canonicas()))->not->toContain('busca-processual-nacional');

    $doc = app(GeradorOpenApi::class)->documento();
    expect($doc)->toBeArray()->toHaveKey('paths');
});

it('config da busca nacional tem os valores fixados (Felipe, 12/11/2026)', function () {
    expect(config('api.busca_nacional'))->toMatchArray([
        'preco_avulso' => 3.90,
        'preco_assinante' => 2.90,
        'preco_reaproveitado' => 0.30,
        'janela_reaproveitamento_h' => 24,
        'fila' => 'api-busca',
        'intervalo_consulta_segundos' => 60,
        'janela_lote_minutos' => 90,
    ])->and(config('api.busca_nacional.em_voo'))->toMatchArray(['por_conta' => 1, 'global' => 2]);
});
