<?php

use App\Services\Consultas\Providers\PortalTransparenciaProvider;
use Illuminate\Support\Facades\Http;

/**
 * `PortalTransparenciaProvider` — caminho NATIVO das 4 fontes de sanção da CGU (CEIS, CNEP, CEPIM,
 * leniência), no lugar da revenda InfoSimples.
 *
 * 🔴 O que se prende aqui:
 *  1. Varredura da relação inteira, página a página, até vir uma página incompleta / `[]`.
 *  2. Teto `max_registros` → `sucesso` truncado (`_relacao_completa=false`), nunca `retry`.
 *     Todo desfecho sai `billable:false`/`price:0.0` — a CGU é gratuita e `price` é custo de provedor.
 *  3. `[]` na página 1 → `nao_encontrado`, não billable.
 *  4. Documento sem 11/14 díg, ou 11 díg num endpoint CNPJ-only → `fatal` 422 billable:false.
 *  5. Registro que não bate com o alvo (API ignorou o param) → `fatal` 422, NUNCA Positiva.
 *  6. `401` / `403` (após 1 backoff) / falha numa página > 1 → `retry` billable:false, sem lista parcial.
 *  7. Param exato por endpoint (`cnpjSancionado` no CEPIM) + header `chave-api-dados`.
 */
beforeEach(function () {
    config([
        'consultas.providers.portal_transparencia.base_url' => 'https://api.portaldatransparencia.gov.br/api-de-dados',
        'consultas.providers.portal_transparencia.api_key' => 'chave-de-teste',
        'consultas.providers.portal_transparencia.timeout' => 30,
        'consultas.providers.portal_transparencia.pausa_ms' => 0,
        'consultas.providers.portal_transparencia.max_registros' => 2000,
        'consultas.fontes.ceis' => 1.00,
        'consultas.fontes.cepim' => 1.00,
    ]);
});

/** Item CEIS mínimo cujo pessoa.cnpjFormatado bate com $doc. */
function itemCeis(string $doc, string $proc): array
{
    return [
        'dataInicioSancao' => '08/10/2025',
        'tipoSancao' => ['descricaoPortal' => 'Suspensão'],
        'orgaoSancionador' => ['nome' => 'ÓRGÃO X', 'siglaUf' => 'SP'],
        'sancionado' => ['nome' => 'ALVO LTDA'],
        'pessoa' => ['cnpjFormatado' => substr($doc, 0, 2).'.'.substr($doc, 2, 3).'.'.substr($doc, 5, 3).'/'.substr($doc, 8, 4).'-'.substr($doc, 12), 'razaoSocialReceita' => 'ALVO LTDA'],
        'numeroProcesso' => $proc,
        'fundamentacao' => [],
    ];
}

it('varre páginas até vir uma incompleta e traduz o envelope', function () {
    $doc = '26427482000154';
    $pag1 = array_map(fn ($i) => itemCeis($doc, "p1-$i"), range(1, 15));
    $pag2 = array_map(fn ($i) => itemCeis($doc, "p2-$i"), range(1, 15));
    $pag3 = array_map(fn ($i) => itemCeis($doc, "p3-$i"), range(1, 7)); // < 15 → para

    Http::fake([
        '*pagina=1*' => Http::response($pag1, 200),
        '*pagina=2*' => Http::response($pag2, 200),
        '*pagina=3*' => Http::response($pag3, 200),
    ]);

    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => $doc]);

    expect($r->status)->toBe('sucesso');
    expect($r->httpCode)->toBe(200);
    // Origem GRATUITA: `billable`/`price` são o custo do provedor, e a CGU não fatura. Declarar
    // `true`/1.00 aqui inventaria gasto em `provedor_custos` (ver o docblock do `sucesso`).
    expect($r->billable)->toBeFalse();
    expect($r->price)->toBe(0.0);
    expect($r->raw['data_count'])->toBe(37);
    expect($r->raw['_relacao_completa'])->toBeTrue();
});

it('para quando a página vem []', function () {
    $doc = '26427482000154';
    Http::fake([
        '*pagina=1*' => Http::response(array_map(fn ($i) => itemCeis($doc, "p1-$i"), range(1, 15)), 200),
        '*pagina=2*' => Http::response([], 200),
    ]);

    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => $doc]);
    expect($r->status)->toBe('sucesso');
    expect($r->raw['data_count'])->toBe(15);
});

it('nada consta na página 1 → nao_encontrado, não billable', function () {
    Http::fake(['*' => Http::response([], 200)]);
    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => '26427482000154']);

    expect($r->status)->toBe('nao_encontrado');
    expect($r->billable)->toBeFalse();
    expect($r->raw['data'])->toBe([]);
});

it('teto max_registros → sucesso com _relacao_completa=false', function () {
    config(['consultas.providers.portal_transparencia.max_registros' => 30]);
    $doc = '26427482000154';
    // Cada página com processos DISTINTOS: o guard de duplicata (páginas idênticas) não pode
    // mascarar o teto real que este teste exercita.
    $pag = 0;
    Http::fake(['*' => function () use ($doc, &$pag) {
        $pag++;

        return Http::response(array_map(fn ($i) => itemCeis($doc, "x-$pag-$i"), range(1, 15)), 200);
    }]);

    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => $doc]);
    expect($r->status)->toBe('sucesso');
    expect($r->raw['data_count'])->toBe(30);
    expect($r->raw['_relacao_completa'])->toBeFalse();
});

it('documento inválido → fatal 422 billable:false', function () {
    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => '123']);
    expect($r->status)->toBe('fatal');
    expect($r->httpCode)->toBe(422);
    expect($r->billable)->toBeFalse();
    expect($r->price)->toBe(0.0);
});

it('CPF (11 díg) num endpoint CNPJ-only (cepim) → fatal 422', function () {
    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/cepim', ['cpf' => '52998224725']);
    expect($r->status)->toBe('fatal');
});

it('registro com CNPJ divergente → fatal 422, nunca Positiva', function () {
    // param foi ignorado pela API e veio página global — item de OUTRO documento
    Http::fake(['*' => Http::response([itemCeis('99999999999999', 'z-1')], 200)]);
    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => '26427482000154']);

    expect($r->status)->toBe('fatal');
    expect($r->httpCode)->toBe(422);
    expect($r->billable)->toBeFalse();
});

it('401 → retry billable:false', function () {
    Http::fake(['*' => Http::response(['message' => 'unauthorized'], 401)]);
    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => '26427482000154']);
    expect($r->status)->toBe('retry');
    expect($r->billable)->toBeFalse();
});

it('403 (rate-limit) → retry após 1 backoff', function () {
    Http::fake(['*' => Http::response('', 403)]);
    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => '26427482000154']);
    expect($r->status)->toBe('retry');
});

it('falha na página 2 → retry, nunca lista parcial', function () {
    $doc = '26427482000154';
    Http::fake([
        '*pagina=1*' => Http::response(array_map(fn ($i) => itemCeis($doc, "p1-$i"), range(1, 15)), 200),
        '*pagina=2*' => Http::response('', 500),
    ]);

    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => $doc]);
    expect($r->status)->toBe('retry');
    expect($r->billable)->toBeFalse();
    expect($r->raw)->not->toHaveKey('data'); // nada de 15 registros "meio caminho"
});

it('usa o param cnpjSancionado no endpoint cepim', function () {
    Http::fake(['*' => Http::response([], 200)]);
    (new PortalTransparenciaProvider)->consultar('portal-transparencia/cepim', ['cnpj' => '01002877000184']);

    Http::assertSent(fn ($req) => str_contains($req->url(), 'cnpjSancionado=01002877000184')
        && str_contains($req->url(), '/cepim')
        && ! str_contains($req->url(), 'codigoSancionado'));
});

it('envia a chave no header chave-api-dados', function () {
    Http::fake(['*' => Http::response([], 200)]);
    (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => '26427482000154']);
    Http::assertSent(fn ($req) => $req->hasHeader('chave-api-dados', 'chave-de-teste'));
});

it('o ProviderResolver resolve portal_transparencia embrulhado em ProviderObservado', function () {
    $p = app(\App\Services\Consultas\ProviderResolver::class)->resolver('portal_transparencia');
    expect($p)->toBeInstanceOf(\App\Services\Consultas\Providers\ProviderObservado::class);
    expect($p->nome())->toBe('portal_transparencia');
});

it('chave ausente → retry billable:false, sem HTTP', function () {
    config(['consultas.providers.portal_transparencia.api_key' => '']);
    Http::fake();
    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => '26427482000154']);
    expect($r->status)->toBe('retry');
    expect($r->billable)->toBeFalse();
    expect($r->price)->toBe(0.0);
    Http::assertNothingSent();
});

it('endpoint que pagina em <15: page 1 de 10 sem page 2 → para, relação completa', function () {
    $doc = '26427482000154';
    Http::fake([
        '*pagina=1*' => Http::response(array_map(fn ($i) => itemCeis($doc, "p1-$i"), range(1, 10)), 200),
        '*' => Http::response([], 200), // page 2 vazia = fim da relação
    ]);
    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => $doc]);
    expect($r->status)->toBe('sucesso');
    expect($r->raw['data_count'])->toBe(10);
    expect($r->raw['_relacao_completa'])->toBeTrue();
});

it('origem que ignora pagina (page 2 == page 1) → para, NÃO devolve 2000 duplicatas', function () {
    $doc = '26427482000154';
    $pag = array_map(fn ($i) => itemCeis($doc, "x-$i"), range(1, 15));
    Http::fake(['*' => Http::response($pag, 200)]); // toda página idêntica
    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => $doc]);
    expect($r->status)->toBe('sucesso');
    expect($r->raw['data_count'])->toBe(15); // page 1 only; page 2 detected as repeat and dropped
    expect($r->raw['_relacao_completa'])->toBeTrue();
});

/**
 * Procedência das páginas da CGU.
 *
 * A origem não emite documento nenhum — o comprovante é NOSSO, e sem estes campos ele seria a nossa
 * palavra sobre o que a API respondeu. Pior: o código de conferência do PDF deriva do SHA-256 da
 * origem (`ComprovanteArquivador::assinaturaDaOrigem`), então com `paginas` vazio ele regride para
 * identificadores fixos e sai IGUAL em duas consultas do mesmo alvo no mesmo dia. Foi o que
 * aconteceu no lote 565 (2026-09-04): as 4 fontes saíram com `origem_paginas: 0`.
 */
it('emite procedência de cada página varrida, com sha256 do corpo', function () {
    $doc = '26427482000154';
    $p1 = array_map(fn ($i) => itemCeis($doc, "P{$i}"), range(1, 15));
    $p2 = [itemCeis($doc, 'P16')];

    Http::fake([
        '*pagina=1*' => Http::response($p1, 200),
        '*pagina=2*' => Http::response($p2, 200),
    ]);

    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['documento' => $doc]);

    expect($r->status)->toBe('sucesso')
        ->and($r->paginas)->toHaveCount(2);

    foreach ($r->paginas as $i => $pagina) {
        expect($pagina['url'])->toContain('/ceis')
            ->and($pagina['metodo'])->toBe('GET')
            ->and($pagina['http'])->toBe(200)
            ->and($pagina['formato'])->toBe('json')
            ->and($pagina['params'])->toBe(['codigoSancionado' => $doc, 'pagina' => $i + 1])
            ->and($pagina['sha256'])->toMatch('/^[0-9a-f]{64}$/')
            ->and($pagina['bytes'])->toBeGreaterThan(0)
            // O hash tem de ser DOS BYTES que chegaram: é o que amarra o comprovante àquela
            // consulta, e não a um identificador que se repete.
            ->and($pagina['sha256'])->toBe(hash('sha256', $pagina['corpo']));
    }

    expect($r->paginas[0]['sha256'])->not->toBe($r->paginas[1]['sha256']);
});

/**
 * A Negativa precisa da procedência TANTO QUANTO a Positiva — é o desfecho em que não há registro
 * nenhum para tabelar, então a página da origem é a única evidência de que a pergunta foi feita.
 */
it('nada consta também sai com a procedência da página 1', function () {
    Http::fake(['*' => Http::response([], 200)]);

    $r = (new PortalTransparenciaProvider)->consultar(
        'portal-transparencia/cepim', ['documento' => '33000167000101'],
    );

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->paginas)->toHaveCount(1)
        ->and($r->paginas[0]['params'])->toBe(['cnpjSancionado' => '33000167000101', 'pagina' => 1])
        ->and($r->paginas[0]['sha256'])->toMatch('/^[0-9a-f]{64}$/');
});

/**
 * 🔴 `chave-api-dados` é credencial NOSSA e vai por header. O comprovante é um documento que o
 * cliente arquiva, anexa a parecer e encaminha a terceiro — a chave não pode viajar dentro dele.
 */
it('nunca leva a chave da API para dentro da procedência', function () {
    config(['consultas.providers.portal_transparencia.api_key' => 'chave-secreta-xyz']);
    Http::fake(['*' => Http::response([], 200)]);

    $r = (new PortalTransparenciaProvider)->consultar(
        'portal-transparencia/ceis', ['documento' => '33000167000101'],
    );

    expect(json_encode($r->paginas))->not->toContain('chave-secreta-xyz');
});

/** Falha na página 2 descarta a varredura inteira — inclusive a procedência da página 1. */
it('retry não vaza procedência de varredura descartada', function () {
    $doc = '26427482000154';
    Http::fake([
        '*pagina=1*' => Http::response(array_map(fn ($i) => itemCeis($doc, "P{$i}"), range(1, 15)), 200),
        '*pagina=2*' => Http::response('erro', 500),
    ]);

    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['documento' => $doc]);

    expect($r->status)->toBe('retry')->and($r->paginas)->toBe([]);
});

it('objeto JSON não é lista vazia da CGU nem encerra relação parcial', function (string $corpo) {
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response($corpo, 200)]);
    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => '26427482000154']);
    expect($r->status)->toBe('retry')->and($r->billable)->toBeFalse()->and($r->paginas)->toBe([]);
})->with(['{}', '{"0": {}}', 'null', '<html>acesso recusado</html>']);

it('objeto vazio após página positiva da CGU descarta a relação incompleta', function () {
    Http::preventStrayRequests();
    Http::fakeSequence()->push([itemCeis('26427482000154', 'p1')])->push('{}', 200);
    $r = (new PortalTransparenciaProvider)->consultar('portal-transparencia/ceis', ['cnpj' => '26427482000154']);
    expect($r->status)->toBe('retry')->and($r->paginas)->toBe([]);
});

it('CGU volta a aceitar lista vazia explícita após contrato desconhecido', function () {
    Http::preventStrayRequests();
    Http::fakeSequence()->push('{}')->push([]);
    $p = new PortalTransparenciaProvider;
    expect($p->consultar('portal-transparencia/ceis', ['cnpj' => '26427482000154'])->status)->toBe('retry')
        ->and($p->consultar('portal-transparencia/ceis', ['cnpj' => '26427482000154'])->status)->toBe('nao_encontrado');
});
