<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjpbPjePrimeiroGrauFonte;
use App\Services\Consultas\PjeLegado\PonteNavegadorPje;
use App\Services\Consultas\Providers\PjeLegadoPortaisProvider;
use App\Services\Monitoramento\ElegibilidadeVarreduraJudicial;
use Illuminate\Support\Facades\Http;

/*
 * TJPB 1º grau pelo PJe 1.x (16/11/2026): a tela do TJCE, atrás do desafio do Cloudflare. Sai pela ponte
 * do navegador, que devolve o desafio ao Laravel para resolver (autorizado pelo Felipe). Só CNPJ: a ficha
 * imprime CPF de advogado, não das partes. Medição em docs/provedores/tjpb/smokes.md.
 */

beforeEach(function () {
    config(['consultas.providers.pje_legado.portais.tjpb.intervalo_minimo_s' => 0,
        'consultas.providers.pje_legado.portais.tjpb.pausa_entre_requisicoes_ms' => 0,
        'consultas.providers.pje_legado.portais.tjpb.pausa_retentativa_ms' => 0,
        'consultas.providers.pje_legado.portais.tjpb.max_fichas' => 0]);
    Http::preventStrayRequests();
});

it('a busca por CNPJ do 1º grau vai ao consultapublica.tjpb pela ponte, nunca por HTTP direto', function () {
    $urls = [];
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldReceive('requisitar')->andReturnUsing(function (string $s, string $url, ?string $corpo) use (&$urls) {
        $urls[] = $url;
        $html = file_get_contents(base_path('tests/Fixtures/TjcePje/'.($corpo === null ? 'formulario-1g.html' : 'relacao-documento-1g.html')));

        return ['http' => 200, 'corpo' => str_replace(['/pje1grau', '.8.06.'], ['/pje', '.8.15.'], $html)];
    });
    $ponte->shouldReceive('fechar');
    $ponte->shouldReceive('desafiosResolvidos')->andReturn(0);
    app()->instance(PonteNavegadorPje::class, $ponte);

    $r = app(PjeLegadoPortaisProvider::class)->consultar('tjpb-pje/primeiro-grau', ['documento' => '00000000000191']);

    expect($r->status)->toBe('sucesso')
        ->and($urls[0])->toBe('https://consultapublica.tjpb.jus.br/pje/ConsultaPublica/listView.seam')
        ->and($r->raw['data'][0]['processos'][0]['processo'])->toContain('.8.15.');
    Http::assertNothingSent();
});

it('a fonte do TJPB é estadual, busca por CNPJ e entra na vitrine e na varredura de PJ', function () {
    $fonte = new TjpbPjePrimeiroGrauFonte;
    $regra = new ElegibilidadeVarreduraJudicial;

    expect($fonte->chave())->toBe('tjpb_pje_primeiro_grau')
        ->and($fonte->tribunaisAtendidos())->toBe(['8.15'])
        ->and($fonte->grausAtendidos())->toBe([1])
        ->and($fonte->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($regra->evidencia($fonte, 'PJ'))->not->toBeNull()
        ->and($regra->evidencia($fonte, 'PF'))->toBeNull()
        ->and(config('consultas.providers.pje_legado.portais.tjpb.via_navegador'))->toBeTrue()
        ->and(config('advocacia.esferas.tjpb_pje_primeiro_grau'))->toBe('estadual')
        ->and(config('advocacia.catalogo_fontes.tjpb_pje_primeiro_grau.tipos_pessoa'))->toBe(['PJ'])
        ->and(config('advocacia.grupos.processual.fontes'))->toContain('tjpb_pje_primeiro_grau')
        ->and(array_map(fn ($f) => $f->chave(), app(FonteRegistry::class)->todas()))->toContain('tjpb_pje_primeiro_grau');
});

// O token do desafio sai do NOSSO caixa (2Captcha): a consulta que o resolveu declara o gasto em `price`
// (com `billable: false`), e o `RegistroCustoProvedor` grava como gasto nosso. Sem desafio, R$ 0.
it('consulta que resolveu desafio declara o custo do token; sem desafio o preço segue zero', function () {
    config(['consultas.providers.pje_legado.custo_desafio' => 0.04]);
    $desafios = 2;
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldReceive('requisitar')->andReturnUsing(function (string $s, string $url, ?string $corpo) {
        $html = file_get_contents(base_path('tests/Fixtures/TjcePje/'.($corpo === null ? 'formulario-1g.html' : 'relacao-documento-1g.html')));

        return ['http' => 200, 'corpo' => str_replace(['/pje1grau', '.8.06.'], ['/pje', '.8.15.'], $html)];
    });
    $ponte->shouldReceive('desafiosResolvidos')->andReturnUsing(function () use (&$desafios) {
        return $desafios;
    });
    $ponte->shouldReceive('fechar');
    app()->instance(PonteNavegadorPje::class, $ponte);
    $p = app(PjeLegadoPortaisProvider::class);

    $r = $p->consultar('tjpb-pje/primeiro-grau', ['documento' => '00000000000191']);
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.08)->and($r->billable)->toBeFalse();

    $desafios = 0;
    expect($p->consultar('tjpb-pje/primeiro-grau', ['documento' => '00000000000191'])->price)->toBe(0.0);
});

it('usa um prazo único na ponte do TJPB e conserva a relação se a ficha falhar sem reabrir a sessão', function () {
    config(['consultas.providers.pje_legado.portais.tjpb.max_fichas' => 1]);
    $chamadas = [];
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldReceive('requisitar')->andReturnUsing(function (string $s, string $url, ?string $corpo, int $espera, ?float $prazo = null) use (&$chamadas) {
        $chamadas[] = compact('s', 'espera', 'prazo');
        if (str_contains($url, '/DetalheProcessoConsultaPublica/')) {
            return null;
        }
        $html = file_get_contents(base_path('tests/Fixtures/TjcePje/'.($corpo === null ? 'formulario-1g.html' : 'relacao-documento-1g.html')));

        return ['http' => 200, 'corpo' => str_replace(['/pje1grau', '.8.06.'], ['/pje', '.8.15.'], $html)];
    });
    $ponte->shouldReceive('desafiosResolvidos')->once()->andReturn(1);
    $ponte->shouldReceive('fechar')->once();
    app()->instance(PonteNavegadorPje::class, $ponte);
    $inicio = microtime(true);

    $r = app(PjeLegadoPortaisProvider::class)->consultar('tjpb-pje/primeiro-grau', ['documento' => '00000000000191']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['processos'][0]['movimentacoes_nao_servidas'])->toBeTrue()
        ->and($chamadas)->toHaveCount(3)
        ->and(array_unique(array_column($chamadas, 's')))->toHaveCount(1)
        ->and(array_unique(array_column($chamadas, 'espera')))->toBe([115])
        ->and(array_unique(array_column($chamadas, 'prazo')))->toHaveCount(1)
        ->and($chamadas[0]['prazo'])->toBeGreaterThanOrEqual($inicio + 450)
        ->and($chamadas[0]['prazo'])->toBeLessThanOrEqual(microtime(true) + 450);
    Http::assertNothingSent();
});

it('uma entrada incompleta do TJPB não autoriza o POST nem vira ausência de processos', function (?array $entrada) {
    $ponte = Mockery::mock(PonteNavegadorPje::class);
    $ponte->shouldReceive('requisitar')->once()->andReturn($entrada);
    $ponte->shouldReceive('desafiosResolvidos')->once()->andReturn(1);
    $ponte->shouldReceive('fechar')->once();
    app()->instance(PonteNavegadorPje::class, $ponte);

    $r = app(PjeLegadoPortaisProvider::class)->consultar('tjpb-pje/primeiro-grau', ['documento' => '00000000000191']);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.04)->and($r->billable)->toBeFalse();
    Http::assertNothingSent();
})->with([
    'timeout' => [null],
    'sem formulário' => [['http' => 200, 'corpo' => '<html><title>Consulta pública</title><script>var A4J={};</script></html>']],
    'recusa' => [['http' => 403, 'corpo' => '']],
]);
