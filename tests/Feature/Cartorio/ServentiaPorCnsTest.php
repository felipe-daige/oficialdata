<?php

use App\Models\CartorioServentia;
use App\Services\Consultas\Cartorio\ServentiaPorCns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/** Respostas da API pública do Justiça Aberta, como medidas em 25/12/2026 para o CNS 00.756-7. */
function cnjServentiaFake(string $cns, string $nome, string $cidade, string $uf, string $atribuicoes = 'Registro de Imóveis | Notas'): void
{
    Http::fake([
        "justicaabertaapi.cnj.jus.br/v1/api/serventias/{$cns}/localizacao" => Http::response(['uf' => $uf, 'cidade' => ['uf' => $uf, 'nome' => $cidade]]),
        "justicaabertaapi.cnj.jus.br/v1/api/serventias/{$cns}" => Http::response(['denominacao_fantasia' => $nome, 'cns' => $cns, 'atribuicoes' => $atribuicoes]),
        'justicaabertaapi.cnj.jus.br/*' => Http::response(['message' => 'Nenhum dado do cartório encontrado!'], 404),
    ]);
}

function serventiaCatalogo(string $uf, string $cidade, int $ordinal): void
{
    $slug = Illuminate\Support\Str::slug($cidade);
    CartorioServentia::create(['servico' => 'matricula', 'uf' => $uf, 'municipio' => mb_strtoupper($cidade), 'municipio_slug' => $slug,
        'opcao_cidade' => mb_strtoupper($cidade), 'cidade_base_slug' => $slug, 'ordinal' => $ordinal, 'nome' => sprintf('%02dº RI - %s - %s', $ordinal, mb_strtoupper($cidade), $uf),
        'enderecavel' => true, 'id_cidade_portal' => 1, 'id_portal' => $ordinal, 'atende' => true, 'medido_em' => '2026-10-29']);
}

beforeEach(fn () => Cache::flush());

it('acha a cidade do cartório pela CNJ e o número pelo catálogo, e guarda a resposta', function () {
    cnjServentiaFake('007567', 'SERVENTIA EXTRAJUDICIAL DE OFICIO ÚNICO', 'Coribe', 'BA');
    serventiaCatalogo('BA', 'Coribe', 1);

    expect(app(ServentiaPorCns::class)->resolver('00.756-7'))
        ->toBe(['cns' => '00.756-7', 'nome' => 'Ofício único de Coribe', 'cidade' => 'Coribe', 'uf' => 'BA', 'cartorio' => 1]);
    app(ServentiaPorCns::class)->resolver('007567');
    Http::assertSentCount(2);
});

it('com dois cartórios na cidade, só o número escrito no nome fecha; sem ele, vai sem número', function () {
    serventiaCatalogo('MS', 'Dourados', 1);
    serventiaCatalogo('MS', 'Dourados', 2);
    cnjServentiaFake('111111', '2º Ofício de Registro de Imóveis de Dourados', 'Dourados', 'MS');
    expect(app(ServentiaPorCns::class)->resolver('111111')['cartorio'])->toBe(2);
});

it('dois números diferentes no nome não fecham o cartório: errar aqui compra a matrícula errada', function () {
    serventiaCatalogo('MS', 'Dourados', 1);
    serventiaCatalogo('MS', 'Dourados', 2);
    cnjServentiaFake('164368', '1º serviço notarial e de registro de imóveis da 2ª circunscrição', 'Dourados', 'MS');
    expect(app(ServentiaPorCns::class)->resolver('164368')['cartorio'])->toBeNull()
        ->and(ServentiaPorCns::ordinalDoNome('DOURADOS - REGISTRO DE IMÓVEIS DA 2° CIRCUNSCRIÇÃO'))->toBe(2);
});

it('com dois cartórios na cidade e nenhum número no nome, vai a cidade sem número', function () {
    serventiaCatalogo('MS', 'Dourados', 1);
    serventiaCatalogo('MS', 'Dourados', 2);
    cnjServentiaFake('111111', 'Registro de Imóveis de Dourados', 'Dourados', 'MS');
    expect(app(ServentiaPorCns::class)->resolver('111111'))->toMatchArray(['cidade' => 'Dourados', 'cartorio' => null]);
});

it('CNS sem registro de imóveis, desconhecido, inválido ou com a CNJ fora não vira cartório', function () {
    cnjServentiaFake('222222', 'Cartório de Notas', 'Coribe', 'BA', 'Notas | Protesto de Títulos');
    expect(app(ServentiaPorCns::class)->resolver('222222'))->toBeNull()
        ->and(app(ServentiaPorCns::class)->resolver('333333'))->toBeNull()
        ->and(app(ServentiaPorCns::class)->resolver('12'))->toBeNull();
});

it('CNJ fora do ar devolve nulo e não guarda nada', function () {
    Http::fake(['justicaabertaapi.cnj.jus.br/*' => Http::response('', 503)]);
    expect(app(ServentiaPorCns::class)->resolver('007567'))->toBeNull()->and(Cache::has('serventia-cnj:007567'))->toBeFalse();
});
