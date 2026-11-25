<?php

use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Support\Facades\Http;

/**
 * `cposgcr` do TJSP — Colégio Recursal / Turma de Uniformização, a SEGUNDA porta do 2º grau.
 *
 * ## Por que existe
 *
 * `cposg` (Câmaras) e `cposgcr` (Colégio Recursal) são dois acervos SEPARADOS do mesmo tribunal,
 * ambos indexados por documento — e não um superconjunto do outro. Medido em 2026-09-19, via
 * DOCPARTE direto (produção mudou para São Paulo em 2026-09-06, sem proxy):
 *
 * | CNPJ | `cposg` | `cposgcr` | interseção pg.1 |
 * |---|---|---|---|
 * | INSS `29979036000140` | 495 | 2 | 0 |
 * | Itaú `60701190000104` | — | 499 | — |
 * | USP `63025530000104` | 193 | 90 | — |
 * | Metrô SP `62070362000106` | 355 | 8 | — |
 * | Bradesco `02558157000162` | 0 (vazio) | 0 (vazio) | — |
 *
 * Todo alvo com volume tem os dois não-vazios — **não é o padrão do eproc** (que só é consultado
 * quando a porta principal diz "não existe"): aqui a segunda porta precisa ser consultada SEMPRE,
 * porque a origem esconde recurso vivo mesmo quando a Câmara já respondeu com fartura (INSS: 2
 * processos no Colégio Recursal que o `cposg` nunca mostraria).
 *
 * `TribunalRouter` devolve UMA fonte por tribunal+grau — `cposgcr` não pode ser uma fonte solta.
 * Por isso ele mora como SEGUNDA CHAMADA dentro do mesmo `porDocumento()` que já atende
 * `tjsp_esaj_segundo_grau`, mesclando os processos na página 1.
 *
 * As fixtures são HTML real dos dois cadernos, mesmo CNPJ (INSS): `tjsp_cposg_relacao_documento`
 * (493 processos, 25 âncoras — já usada por `EsajCoberturaTjspTest`) e a nova
 * `tjsp_cposgcr_relacao_documento` (2 processos, zero em comum com a primeira).
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_segundo_grau']);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
    config()->set('consultas.providers.esaj.max_fichas', 25);
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'colegio_recursal' => 'cposgcr',
    ]);
});

function esajCrFixture(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Esaj/{$nome}.html"));
}

it('consulta também o cposgcr na página 1 e mescla os processos com o cposg', function () {
    Http::fake([
        '*/cposg/search.do*' => Http::response(esajCrFixture('tjsp_cposg_relacao_documento')),
        // Fichas individuais da relação do cposg: resposta tolerada (não reconhecida como ficha,
        // `abrirRelacao` mantém o item da lista sem derrubar a relação).
        '*/cposg/show.do*' => Http::response('<html>indisponível</html>'),
        '*/cposgcr/search.do*' => Http::response(esajCrFixture('tjsp_cposgcr_relacao_documento')),
        '*/cposgcr/show.do*' => Http::response('<html>indisponível</html>'),
    ]);

    $r = app(EsajProvider::class)->consultar('esaj/tjsp/segundo-grau', ['documento' => '29979036000140']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(493 + 2)
        ->and($r->raw['data'][0]['processos'])->toHaveCount(25 + 2);

    Http::assertSent(fn ($req) => str_contains($req->url(), '/cposg/search.do'));
    Http::assertSent(fn ($req) => str_contains($req->url(), '/cposgcr/search.do'));
});

it('não repete a consulta ao Colégio Recursal a partir da segunda página', function () {
    Http::fake([
        '*/cposg/search.do*' => Http::response(esajCrFixture('tjsp_cposg_relacao_documento')),
        '*/cposg/show.do*' => Http::response('<html>indisponível</html>'),
        '*/cposgcr/*' => Http::response('NÃO DEVERIA SER CHAMADO'),
    ]);

    app(EsajProvider::class)->consultar('esaj/tjsp/segundo-grau', [
        'documento' => '29979036000140',
        'pagina' => 2,
    ]);

    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/cposgcr/'));
});

it('o Colégio Recursal preenche sozinho quando o cposg não acha nada', function () {
    Http::fake([
        '*/cposg/search.do*' => Http::response(esajCrFixture('tjsp_cposg_sem_resultado')),
        '*/cposgcr/search.do*' => Http::response(esajCrFixture('tjsp_cposgcr_relacao_documento')),
        '*/cposgcr/show.do*' => Http::response('<html>indisponível</html>'),
    ]);

    $r = app(EsajProvider::class)->consultar('esaj/tjsp/segundo-grau', ['documento' => '29979036000140']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(2)
        ->and($r->raw['data'][0]['processos'])->toHaveCount(2);
});

it('não consulta o cposgcr quando o portal não declara colegio_recursal', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test']);

    Http::fake([
        '*/cposg/search.do*' => Http::response(esajCrFixture('tjsp_cposg_relacao_documento')),
        '*/cposg/show.do*' => Http::response('<html>indisponível</html>'),
        '*/cposgcr/*' => Http::response('NÃO DEVERIA SER CHAMADO'),
    ]);

    app(EsajProvider::class)->consultar('esaj/tjsp/segundo-grau', ['documento' => '29979036000140']);

    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/cposgcr/'));
});

/*
 * 🔴 Regressão de 23/11/2026: o Colégio Recursal é porta do 2º GRAU, mas `colegio_recursal` mora no
 * portal e entrava também na busca do 1º grau, com os campos do 1º grau (`dadosConsulta.*`). O
 * `cposgcr` devolve o formulário a esses campos, a resposta virava `retry` e, desde a mescla por
 * acervo de 17/10, todo CNPJ sem processo no TJSP 1º grau saía INDETERMINADO, na tela e na API.
 */
it('a busca do 1º grau não consulta o Colégio Recursal', function () {
    Http::fake([
        '*/cpopg/search.do*' => Http::response(esajCrFixture('tjsp_cpopg_sem_resultado')),
        '*/cposgcr/*' => Http::response('NÃO DEVERIA SER CHAMADO'),
    ]);

    $r = app(EsajProvider::class)->consultar('esaj/tjsp/primeiro-grau', ['documento' => '29979036000140']);

    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/cposgcr/'));
    expect($r->status)->toBe('nao_encontrado');
});
