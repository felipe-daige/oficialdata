<?php

use App\Services\Consultas\Providers\TjmtConsultaProcessualProvider;
use Illuminate\Support\Facades\Http;

/**
 * Provider da Consulta Processual unificada do TJMT — contrato medido em 2026-10-15 (sem login,
 * sem captcha). Fixtures reais anonimizadas. Contrato: docs/provedores/tjmt/consulta-processual.md.
 */
beforeEach(function () {
    config()->set('consultas.providers.tjmt_consulta', [
        'habilitado' => true,
        'url' => 'https://tjmt.test/consultaprocessual',
        'origem' => 'https://consultaprocessual.tjmt.test',
        'timeout' => 5,
        'max_fichas' => 60,
        'paginas_maximas' => 166,
        'pausa_ms' => 0,
        'busca_por_oab' => false,
    ]);
});

if (! function_exists('tjmtFixture')) {
    function tjmtFixture(string $nome): array
    {
        return json_decode(file_get_contents(base_path("tests/Fixtures/Tjmt/{$nome}.json")), true);
    }
}

if (! function_exists('tjmtTrocarOab')) {
    function tjmtTrocarOab(array $item, string $de, string $para): array
    {
        $item['partes'] = array_map(function (array $parte) use ($de, $para) {
            $parte['advogados'] = array_map(function (array $adv) use ($de, $para) {
                $adv['documentos'] = array_map(
                    fn (array $d) => ($d['descricaoTipo'] ?? '') === 'OAB' && ($d['numero'] ?? '') === $de ? ['numero' => $para] + $d : $d,
                    $adv['documentos'] ?? [],
                );

                return $adv;
            }, $parte['advogados'] ?? []);

            return $parte;
        }, $item['partes']);

        return $item;
    }
}

if (! function_exists('tjmtFakeOrigem')) {
    /** Busca → `$busca`; detalhe `/{numero}/{codigo}` → `$detalhe($numero, $codigo)` (ou 404). */
    function tjmtFakeOrigem(array $busca, ?Closure $detalhe = null): void
    {
        Http::fake(function ($request) use ($busca, $detalhe) {
            $caminho = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_ends_with($caminho, '/ProcessosJudiciais/v2')) {
                return Http::response($busca, 200);
            }

            if (preg_match('#/ProcessosJudiciais/(\d{20})/(\d+)$#', $caminho, $m)) {
                return $detalhe === null ? Http::response('', 404) : $detalhe($m[1], $m[2]);
            }

            return Http::response('', 404);
        });
    }
}

if (! function_exists('tjmtDetalheDe')) {
    function tjmtDetalheDe(string $numero)
    {
        return Http::response(['numeroUnico' => $numero] + tjmtFixture('detalhe_agravo'), 200);
    }
}

if (! function_exists('tjmtConsultar')) {
    function tjmtConsultar(array $params)
    {
        return (new TjmtConsultaProcessualProvider)->consultar('tjmt/consulta-processual', $params);
    }
}

it('por CNPJ: Skip/Take da página 1, abre a ficha de cada item e declara o total da origem', function () {
    tjmtFakeOrigem(tjmtFixture('busca_documento_bb'), fn (string $numero) => tjmtDetalheDe($numero));

    $r = tjmtConsultar(['documento' => '00.000.000/0001-91', 'pagina' => 1]);
    $d = $r->raw['data'][0];

    Http::assertSent(fn ($req) => str_contains($req->url(), '/ProcessosJudiciais/v2')
        && str_contains($req->url(), 'Skip=0') && str_contains($req->url(), 'Take=60')
        && str_contains($req->url(), 'parteCpfCnpj=00000000000191'));
    Http::assertSent(fn ($req) => $req->hasHeader('Origin', 'https://consultaprocessual.tjmt.test'));

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.0)
        ->and($r->billable)->toBeFalse()
        ->and($d['total_encontrado'])->toBe(113258)
        ->and($d['paginas'])->toBe(1888)
        ->and($d['pagina_atual'])->toBe(1)
        ->and($d['processos'])->toHaveCount(3)
        ->and($d['fichas_truncadas'])->toBe(0)
        ->and($d['resultados_restritos'])->toBe(0)
        ->and($d['processos'][0]['ultimas_movimentacoes'])->toHaveCount(32)
        ->and($d['processos'][0]['parte_consultada'])->toBe('BANCO DO BRASIL SA');
});

it('a página N vira deslocamento (N-1) × 60', function () {
    tjmtFakeOrigem(tjmtFixture('busca_documento_bb'));

    tjmtConsultar(['documento' => '00000000000191', 'pagina' => 3, 'somente_relacao' => true]);

    Http::assertSent(fn ($req) => str_contains($req->url(), 'Skip=120') && str_contains($req->url(), 'Take=60'));
});

it('somente_relacao (carteira) não abre fichas e marca a trilha como não servida', function () {
    tjmtFakeOrigem(tjmtFixture('busca_documento_bb'), fn (string $numero) => tjmtDetalheDe($numero));

    $d = tjmtConsultar(['documento' => '00000000000191', 'somente_relacao' => true])->raw['data'][0];

    Http::assertSentCount(1);
    expect($d['processos'][0]['leitura_rasa'])->toBeTrue()
        ->and($d['processos'][0]['movimentacoes_nao_servidas'])->toBeTrue()
        ->and($d['fichas_truncadas'])->toBe(3);
});

it('max_fichas limita quantas fichas a página abre', function () {
    config()->set('consultas.providers.tjmt_consulta.max_fichas', 1);
    tjmtFakeOrigem(tjmtFixture('busca_documento_bb'), fn (string $numero) => tjmtDetalheDe($numero));

    $d = tjmtConsultar(['documento' => '00000000000191'])->raw['data'][0];

    Http::assertSentCount(2);
    expect($d['fichas_truncadas'])->toBe(2)
        ->and($d['processos'][0])->not->toHaveKey('leitura_rasa')
        ->and($d['processos'][1]['leitura_rasa'])->toBeTrue();
});

it('ficha que falha não derruba a página: o item sai raso e conta como não aberto', function () {
    $falha = '10004510920268110036';
    tjmtFakeOrigem(tjmtFixture('busca_documento_bb'),
        fn (string $numero) => $numero === $falha ? Http::response('erro', 500) : tjmtDetalheDe($numero));

    $r = tjmtConsultar(['documento' => '00000000000191']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and($d['processos'][0])->not->toHaveKey('leitura_rasa')
        ->and($d['processos'][1]['leitura_rasa'])->toBeTrue()
        ->and($d['processos'][2])->not->toHaveKey('leitura_rasa')
        ->and($d['fichas_truncadas'])->toBe(1);
});

it('busca vazia (`itens: null`) é nada consta, nunca erro', function () {
    tjmtFakeOrigem(tjmtFixture('busca_vazia'));

    $r = tjmtConsultar(['documento' => '11222333000181']);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->raw['data'][0]['processos'])->toBe([])
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(0);
});

it('422 da origem é fatal: parâmetro nosso errado, não cobra e não insiste', function () {
    Http::fake(['*' => Http::response(tjmtFixture('take_invalido'), 422)]);

    $r = tjmtConsultar(['documento' => '00000000000191']);

    expect($r->status)->toBe('fatal')->and($r->httpCode)->toBe(422)->and($r->mensagem)->toContain('take');
});

it('origem fora do ar, HTML ou JSON sem total é retry — nunca nada consta', function ($resposta) {
    // O Pest resolve closure de dataset antes do teste: aceita a resposta pronta ou a closure.
    Http::fake(['*' => $resposta instanceof Closure ? $resposta() : $resposta]);

    expect(tjmtConsultar(['documento' => '00000000000191'])->status)->toBe('retry');
})->with([
    'http 500' => [fn () => Http::response('erro', 500)],
    'html 200' => [fn () => Http::response('<html>Making sure you are not a bot</html>', 200, ['Content-Type' => 'text/html'])],
    'json sem total' => [fn () => Http::response(['itens' => []], 200)],
]);

it('por número: acha o item, abre a ficha e devolve a trilha inteira', function () {
    tjmtFakeOrigem(tjmtFixture('busca_numero_agravo'),
        fn (string $numero, string $codigo) => $codigo === '14906483' ? Http::response(tjmtFixture('detalhe_agravo'), 200) : Http::response('', 404));

    $r = tjmtConsultar(['processo' => '1034124-04.2026.8.11.0000']);
    $p = $r->raw['data'][0]['processos'][0];

    Http::assertSent(fn ($req) => str_contains($req->url(), 'numeroUnico=10341240420268110000'));
    expect($r->status)->toBe('sucesso')
        ->and($p['processo'])->toBe('1034124-04.2026.8.11.0000')
        ->and($p['grau'])->toBe(2)
        ->and($p['ultimas_movimentacoes'])->toHaveCount(32);
});

it('mesmo número em três instâncias: todas voltam, e a de movimentação mais recente fica por último', function () {
    // Medido em 2026-10-15: 0007620-10.2019.8.11.0004 = PJe 2º grau, PJe 1º grau e Apolo arquivado.
    // A persistência grava UMA linha por número e o último registro vence — logo, o último é o vivo.
    $base = tjmtFixture('busca_numero_agravo')['itens'][0];
    $instancia = fn (int $codigo, int $grau, string $data) => ['codigoProcesso' => $codigo, 'idGrauJurisdicao' => $grau,
        'ultimoEvento' => ['data' => "{$data}T10:00:00-04:00", 'descricao' => 'Evento'] + $base['ultimoEvento']] + $base;
    $busca = ['pagina' => 0, 'totalPaginas' => 1, 'totalRegistros' => 3, 'itens' => [
        $instancia(111, 2, '2026-10-15'), $instancia(222, 1, '2024-01-10'), $instancia(333, 1, '2025-05-05'),
    ]];
    $datas = ['111' => '2026-10-15', '222' => '2024-01-10', '333' => '2025-05-05'];
    tjmtFakeOrigem($busca, fn (string $numero, string $codigo) => Http::response(['numeroUnico' => $numero, 'codigoProcesso' => (int) $codigo,
        'eventos' => [['data' => "{$datas[$codigo]}T10:00:00-04:00", 'descricao' => "Evento {$codigo}"]]] + tjmtFixture('detalhe_agravo'), 200));

    $processos = tjmtConsultar(['processo' => '10341240420268110000'])->raw['data'][0]['processos'];

    expect(array_column($processos, 'codigo_processo'))->toBe(['222', '333', '111'])
        ->and(end($processos)['grau'])->toBe(2);
});

it('números diferentes mantêm a ordem da origem', function () {
    tjmtFakeOrigem(tjmtFixture('busca_documento_bb'));

    $processos = tjmtConsultar(['documento' => '00000000000191', 'somente_relacao' => true])->raw['data'][0]['processos'];

    expect(array_column($processos, 'processo'))->toBe([
        '1043342-56.2026.8.11.0000', '1000451-09.2026.8.11.0036', '1032579-93.2026.8.11.0000',
    ]);
});

it('por número sem ficha é retry — o monitoramento precisa da trilha', function () {
    tjmtFakeOrigem(tjmtFixture('busca_numero_agravo'), fn () => Http::response('erro', 500));

    expect(tjmtConsultar(['processo' => '10341240420268110000'])->status)->toBe('retry');
});

it('número inexistente é nao_encontrado', function () {
    tjmtFakeOrigem(tjmtFixture('busca_vazia'));

    expect(tjmtConsultar(['processo' => '10341240420268110000'])->status)->toBe('nao_encontrado');
});

it('número fora do padrão CNJ e OAB sem UF não chamam a origem', function (array $params) {
    Http::fake();

    expect(tjmtConsultar($params)->status)->toBe('retry');
    Http::assertNothingSent();
})->with([
    'numero curto' => [['processo' => '123']],
    'oab sem uf' => [['oab' => '20607']],
    'sem alvo' => [[]],
]);

if (! function_exists('tjmtFakeOab')) {
    /**
     * A origem casa a OAB pela grafia GRAVADA em cada sistema (medido em 2026-10-15, OAB 20607/MT):
     * `MT20607` → 282 no PJe; `20607` → 16 no Apolo (`20.607`); `20607MT` → 1 no Apolo (`20607/MT`).
     *
     * @param  array<string, array>  $porGrafia  valor de `advogadoOAB` → corpo da busca
     */
    function tjmtFakeOab(array $porGrafia): void
    {
        Http::fake(function ($request) use ($porGrafia) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);

            return Http::response($porGrafia[$q['advogadoOAB'] ?? ''] ?? tjmtFixture('busca_vazia'), 200);
        });
    }
}

it('por OAB: consulta as três grafias da origem, junta PJe e Apolo e confirma pelo CPF do advogado', function () {
    tjmtFakeOab(['MT20607' => tjmtFixture('busca_numero_agravo'), '20607' => tjmtFixture('busca_oab_apolo')]);

    $r = tjmtConsultar(['oab' => 'MT20607', 'somente_relacao' => true]);
    $d = $r->raw['data'][0];

    foreach (['MT20607', '20607', '20607MT'] as $grafia) {
        Http::assertSent(fn ($req) => str_contains($req->url(), "advogadoOAB={$grafia}&") || str_ends_with($req->url(), "advogadoOAB={$grafia}"));
    }
    expect($r->status)->toBe('sucesso')
        ->and(array_column($d['processos'], 'sistema_origem'))->toBe(['PJe', 'Apolo', 'Apolo', 'Apolo'])
        ->and($d['total_encontrado'])->toBe(17)
        ->and($d['paginas'])->toBe(1)
        ->and($d['oab_cpfs_distintos'])->toBe(1)
        ->and($d['oab_nao_confirmadas'])->toBe(0)
        ->and($d['oab_descartados_outra_uf'])->toBe(0);
});

it('por OAB: descarta o item cujo advogado de mesmo número é de outra UF', function () {
    $apolo = tjmtFixture('busca_oab_apolo');
    $apolo['itens'][2] = tjmtTrocarOab($apolo['itens'][2], '20.607', 'GO 20.607');
    tjmtFakeOab(['20607' => $apolo]);

    $d = tjmtConsultar(['oab' => 'MT20607', 'somente_relacao' => true])->raw['data'][0];

    expect($d['processos'])->toHaveCount(2)
        ->and($d['oab_descartados_outra_uf'])->toBe(1)
        ->and($d['total_encontrado'])->toBe(16);
});

it('por OAB: o mesmo processo achado por duas grafias entra uma vez só', function () {
    tjmtFakeOab(['MT20607' => tjmtFixture('busca_oab_apolo'), '20607' => tjmtFixture('busca_oab_apolo')]);

    $d = tjmtConsultar(['oab' => 'MT20607', 'somente_relacao' => true])->raw['data'][0];

    expect($d['processos'])->toHaveCount(3);
});

it('por OAB: a página N pede o deslocamento (N-1) × 60 em todas as grafias', function () {
    tjmtFakeOab([]);

    tjmtConsultar(['oab' => 'MT20607', 'pagina' => 2, 'somente_relacao' => true]);

    Http::assertSentCount(3);
    Http::assertSent(fn ($req) => str_contains($req->url(), 'Skip=60') && str_contains($req->url(), 'advogadoOAB=20607MT'));
});

it('item em segredo de justiça sai da relação e é contado', function () {
    $busca = tjmtFixture('busca_documento_bb');
    $busca['itens'][0]['segredo'] = true;
    tjmtFakeOrigem($busca);

    $d = tjmtConsultar(['documento' => '00000000000191', 'somente_relacao' => true])->raw['data'][0];

    expect($d['processos'])->toHaveCount(2)->and($d['resultados_restritos'])->toBe(1);
});

it('desligada não chama a origem', function () {
    config()->set('consultas.providers.tjmt_consulta.habilitado', false);
    Http::fake();

    expect(tjmtConsultar(['documento' => '00000000000191'])->status)->toBe('retry');
    Http::assertNothingSent();
});

it('página além do alcance da origem (166) é fatal e não chama a origem', function () {
    Http::fake();

    expect(tjmtConsultar(['documento' => '00000000000191', 'pagina' => 167])->status)->toBe('fatal');
    Http::assertNothingSent();
});
