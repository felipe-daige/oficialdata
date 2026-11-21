<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjrnPjePrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrnPjeSegundoGrauFonte;
use App\Services\Consultas\PjeLegado\PonteNavegadorPje;
use App\Services\Consultas\Providers\PjeConsultaPublicaProvider;
use App\Services\Monitoramento\ElegibilidadeVarreduraJudicial;
use Illuminate\Support\Facades\Http;

/*
 * TJRN pela consulta pública PJe 2.x (16/11/2026): `pje1g`/`pje2g.tjrn.jus.br` redirecionam para a SPA
 * `pje{1,2}gconsulta.tjrn.jus.br`, cuja API (`pje{1,2}gconsulta-api`) fica atrás do Akamai — `curl` leva
 * "Access Denied", o Chrome honesto passa. Captcha desligado no `env.js`. Teto 2.000 por busca (BB nos
 * dois graus). Documentos das partes mascarados: só CNPJ. Medição em docs/provedores/tjrn/smokes.md.
 */

beforeEach(function () {
    foreach (['primeiro-grau', 'segundo-grau'] as $g) {
        config()->set("consultas.providers.pje_consulta_publica.portais.tjrn.{$g}.intervalo_minimo_s", 0);
        config()->set("consultas.providers.pje_consulta_publica.portais.tjrn.{$g}.pausa_entre_requisicoes_ms", 0);
    }
    Http::preventStrayRequests();
});

it('a busca por CNPJ do 1º grau vai à API do RN pela ponte, nunca por HTTP direto', function () {
    $urls = [];
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldReceive('requisitar')->andReturnUsing(function (string $s, string $url) use (&$urls) {
        $urls[] = $url;

        return ['http' => 200, 'corpo' => json_encode(['status' => 'ok', 'code' => '200', 'messages' => [], 'result' => [],
            'pageInfo' => ['current' => 1, 'last' => 0, 'size' => 2000, 'count' => 0]])];
    });
    $ponte->shouldReceive('fechar');
    app()->instance(PonteNavegadorPje::class, $ponte);

    $r = app(PjeConsultaPublicaProvider::class)->consultar('pje-consulta-publica/tjrn/primeiro-grau', ['documento' => '63112970000107']);

    expect($r->status)->toBe('nao_encontrado')
        ->and($urls)->toHaveCount(1)
        ->and($urls[0])->toStartWith('https://pje1gconsulta-api.tjrn.jus.br/v1/processos?')->toContain('size=2000');
    Http::assertNothingSent();
});

it('as duas fontes do TJRN são estaduais, buscam por CNPJ e entram na vitrine e na varredura de PJ', function () {
    $regra = new ElegibilidadeVarreduraJudicial;

    foreach ([[new TjrnPjePrimeiroGrauFonte, 'tjrn_pje_primeiro_grau', [1]], [new TjrnPjeSegundoGrauFonte, 'tjrn_pje_segundo_grau', [2]]] as [$fonte, $chave, $graus]) {
        expect($fonte->chave())->toBe($chave)
            ->and($fonte->provider())->toBe('pje_consulta_publica')
            ->and($fonte->tribunaisAtendidos())->toBe(['8.20'])
            ->and($fonte->grausAtendidos())->toBe($graus)
            ->and($fonte->aceitaBuscaPorDocumento())->toBeTrue()
            ->and($regra->evidencia($fonte, 'PJ'))->not->toBeNull()
            ->and($regra->evidencia($fonte, 'PF'))->toBeNull()
            ->and(config("advocacia.esferas.{$chave}"))->toBe('estadual')
            ->and(config("advocacia.catalogo_fontes.{$chave}.tipos_pessoa"))->toBe(['PJ'])
            ->and(config('advocacia.fontes_publicas_liberadas'))->toContain($chave)
            ->and(config('advocacia.grupos.processual.fontes'))->toContain($chave)
            ->and(config('consultas.providers.pje_consulta_publica.portais.tjrn.'.($graus === [1] ? 'primeiro' : 'segundo').'-grau.via_navegador'))->toBeTrue()
            ->and(array_map(fn ($f) => $f->chave(), app(FonteRegistry::class)->todas()))->toContain($chave);
    }
});
