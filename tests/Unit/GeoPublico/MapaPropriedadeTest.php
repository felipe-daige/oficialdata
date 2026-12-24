<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\MapaPropriedadeFonte;
use App\Services\Consultas\Providers\GeoPublicoProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(Tests\TestCase::class);

function fixtureMapaRural(string $nome): array
{
    return json_decode(file_get_contents(base_path("tests/Fixtures/GeoPublico/mapa-$nome.json")), true, flags: JSON_THROW_ON_ERROR);
}

function consultarMapaRural(string $esperado, array $camadas = [], string $car = 'BA-2917359-00000000000000000000000000000001'): array
{
    $vazio = Http::response(fixtureMapaRural('inde-vazio'));
    Http::preventStrayRequests();
    Http::fake(function (Request $r) use ($camadas, $vazio) {
        $resposta = match (true) {
            str_contains($r->url(), 'geoserver.car.gov.br') => $r->method() === 'GET'
                ? ($camadas['car'] ?? Http::response(fixtureMapaRural('sicar-sintetico')))
                : ($camadas['cars'] ?? Http::response(fixtureMapaRural('sicar-sintetico'))),
            str_contains($r->url(), '/adm_embargos_ibama_a/') => $camadas['embargos'] ?? $vazio,
            str_contains($r->url(), '/adm_auto_infracao_p/') => $camadas['autos'] ?? $vazio,
            ($r['typeName'] ?? null) === 'prodes-cerrado-nb:yearly_deforestation' => $camadas['prodes'] ?? $vazio,
            str_contains($r->url(), 'geoserver.funai.gov.br') => $camadas['funai'] ?? $vazio,
            default => $vazio,
        };

        return is_callable($resposta) ? $resposta($r) : $resposta;
    });

    $fonte = new MapaPropriedadeFonte;
    $r = (new GeoPublicoProvider)->consultar($fonte->slug(), $fonte->params(['car' => $car]));
    expect($r->status)->toBe($esperado)->and($r->billable)->toBeFalse()->and($r->price)->toBe(0.0);

    return $fonte->normalizar($r->raw, $r->status)[$fonte->chave()] ?? [];
}

it('encontra o embargo real em Jaborandi e mede desmatamento PRODES publicado após 2008', function () {
    $resultado = consultarMapaRural('sucesso', [
        'embargos' => Http::response(fixtureMapaRural('ibama-espacial')),
        'prodes' => Http::response(fixtureMapaRural('prodes-cerrado')),
    ]);
    expect($resultado['status_consulta'])->toBe('SUCESSO')
        ->and($resultado['resumo']['Embargo'])->toStartWith('sim (1')
        ->and($resultado['temas']['embargos']['feicoes'][0]['numero'])->toBe('8FLSO6L2')
        ->and($resultado['temas']['prodes']['anos'][2012]['area_estimativa_ha'])->toBeGreaterThan(0)
        ->and($resultado['resumo']['Desmatamento após 22/07/2008 (PRODES 2009 em diante)'])->toContain('ha (estimativa)')
        ->and($resultado['resumo']['Desmatamento após 31/12/2020 (PRODES 2021 em diante)'])->toBe('não')
        ->and($resultado['imovel']['aviso_area'])->toContain('5%')
        ->and($resultado['parcial'])->toBeFalse()
        ->and($resultado['medicao']['chamadas'])->toBe(34);
    Http::assertSentCount(34);
    Http::assertSent(fn ($r) => $r->method() === 'GET' && str_contains(urldecode($r->url()), "cod_imovel='BA-2917359-"));
    Http::assertSent(fn ($r) => $r->method() === 'POST' && ($r['typeName'] ?? '') === 'ICMBio:embargos_icmbio'
        && str_contains($r['FILTER'] ?? '', '<ogc:Intersects>'));
    Http::assertNotSent(fn ($r) => str_contains((string) ($r['typeName'] ?? ''), 'prodes-pampa'));
    Http::assertNotSent(fn ($r) => str_contains((string) ($r['outFields'] ?? ''), 'cpf_cnpj'));
});

it('identifica feição pequena e total do tema abaixo da resolução da grade', function () {
    $embargo = fixtureMapaRural('ibama-espacial');
    // Polígono horário de cerca de 11 m de lado dentro do CAR sintético de 240 ha.
    $anel = [[-45.76999, -13.89999], [-45.76999, -13.89989], [-45.76989, -13.89989], [-45.76989, -13.89999], [-45.76999, -13.89999]];
    $embargo['features'][0]['geometry']['rings'] = [$anel];

    $resultado = consultarMapaRural('sucesso', ['embargos' => Http::response($embargo)]);
    $tema = $resultado['temas']['embargos'];
    $feicao = $tema['feicoes'][0];
    $resolucao = $resultado['imovel']['resolucao_estimativa_ha'];
    $hectaresPorPonto = $resultado['imovel']['area_calculada_ha'] / (24 * 24);
    $texto = 'abaixo da resolução da estimativa (cerca de '.number_format($hectaresPorPonto, 4, ',', '.').' ha)';
    $ficha = (new MapaPropriedadeFonte)->fichasComprovante($resultado);

    expect($tema['total'])->toBe(1)
        ->and(abs($resolucao - $hectaresPorPonto))->toBeLessThan(0.000001)
        ->and($tema['abaixo_resolucao'])->toBeTrue()
        ->and($tema['area_estimativa_ha'])->toBeNull()
        ->and($tema['percentual_estimativa'])->toBeNull()
        ->and($feicao['abaixo_resolucao'])->toBeTrue()
        ->and($feicao['area_estimativa_ha'])->toBeNull()
        ->and($feicao['percentual_estimativa'])->toBeNull()
        ->and($resultado['resumo']['Embargo'])->toContain($texto)
        ->and($ficha[1]['listas'][0]['linhas'][0])->toContain($texto)->not->toContain('0,00%');
});

it('conclui o imóvel sem achados, excluindo o próprio CAR das sobreposições', function () {
    $resultado = consultarMapaRural('sucesso');
    expect($resultado['resumo']['Embargo'])->toBe('não')
        ->and($resultado['resumo']['Terra indígena'])->toBe('não')
        ->and($resultado['resumo']['CAR sobreposto'])->toBe('0')
        ->and($resultado['temas']['embargos']['abaixo_resolucao'])->toBeFalse()
        ->and($resultado['temas']['embargos']['area_estimativa_ha'])->toEqual(0)
        ->and($resultado['parcial'])->toBeFalse();
});

it('para na primeira chamada quando o SICAR não encontra o CAR', function () {
    $resultado = consultarMapaRural('nao_encontrado', ['car' => Http::response(['features' => []])]);
    expect($resultado['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($resultado['mensagem'])->toBe('O SICAR não encontrou este CAR');
    Http::assertSentCount(1);
});

it('não segue para as camadas quando o SICAR redireciona para manutenção', function () {
    $resultado = consultarMapaRural('indeterminado', ['car' => Http::response('', 302, ['Location' => '/geoserver/sicar/manutencao'])]);
    expect($resultado['status_consulta'])->toBe('INDETERMINADO')
        ->and($resultado['mensagem'])->toBe('O SICAR não respondeu; tente de novo mais tarde')
        ->and($resultado)->not->toHaveKey('imovel');
    Http::assertSentCount(1);
});

it('declara Funai fora do ar e decide entre sucesso parcial e indeterminado', function (bool $comAchado) {
    $resultado = consultarMapaRural($comAchado ? 'sucesso' : 'indeterminado', [
        'funai' => Http::response('Indisponível', 503),
        ...($comAchado ? ['embargos' => Http::response(fixtureMapaRural('ibama-espacial'))] : []),
    ]);
    expect($resultado['status_consulta'])->toBe($comAchado ? 'SUCESSO' : 'INDETERMINADO')
        ->and($resultado['parcial'])->toBeTrue()
        ->and($resultado['resumo']['Terra indígena'])->toStartWith('não consultado: Funai fora do ar')
        ->and($resultado['imovel']['geometria']['type'])->toBe('Polygon');
})->with([true, false]);

it('limita as chamadas, inclusive páginas do ArcGIS', function () {
    config(['consultas.providers.geo_publico.mapa_max_chamadas' => 3]);
    $pagina = fixtureMapaRural('ibama-espacial');
    $pagina['exceededTransferLimit'] = true;
    $segunda = $pagina;
    $segunda['features'][0]['attributes']['objectid']++;
    $segunda['exceededTransferLimit'] = false;
    $resultado = consultarMapaRural('sucesso', [
        'embargos' => Http::sequence()->push($pagina)->push($segunda),
    ]);
    expect($resultado['medicao']['chamadas'])->toBe(3)
        ->and($resultado['parcial'])->toBeTrue()
        ->and($resultado['temas']['embargos']['total'])->toBe(2)
        ->and($resultado['resumo']['Terra indígena'])->toContain('limite de chamadas atingido');
    Http::assertSentCount(3);
});

it('respeita um prazo expirado antes de qualquer chamada', function () {
    config(['consultas.providers.geo_publico.mapa_max_segundos' => 0]);
    $resultado = consultarMapaRural('indeterminado');
    expect($resultado['medicao']['chamadas'])->toBe(0);
    Http::assertNothingSent();
});

it('usa o retângulo para baixar autos e guarda somente pontos que caem no CAR', function () {
    $dentro = ['attributes' => ['objectid' => 1, 'num_auto_infracao' => '1', 'val_auto_infracao' => 33], 'geometry' => ['x' => -45.765, 'y' => -13.89]];
    $fora = ['attributes' => ['objectid' => 2, 'num_auto_infracao' => '2'], 'geometry' => ['x' => -45.755, 'y' => -13.89]];
    $resultado = consultarMapaRural('sucesso', ['autos' => Http::response(['features' => [$dentro, $fora]])]);
    expect($resultado['temas']['autos']['total'])->toBe(1)
        ->and($resultado['temas']['autos']['feicoes'][0]['valor'])->toBe(33);
    Http::assertSent(fn ($r) => ($r['geometryType'] ?? '') === 'esriGeometryEnvelope' && str_contains($r->url(), '/adm_auto_infracao_p/'));
});

it('estima outros CARs e guarda só cinquenta feições, com contagem das omitidas', function () {
    $sicar = fixtureMapaRural('sicar-sintetico');
    $sobreposto = $sicar['features'][0];
    $sobreposto['geometry']['coordinates'][0][1][0] = -45.765;
    $sobreposto['geometry']['coordinates'][0][2][0] = -45.765;
    for ($i = 2; $i <= 54; $i++) {
        $sobreposto['id'] = "sicar_imoveis_ba.$i";
        $sobreposto['properties']['cod_imovel'] = 'BA-2917359-'.str_pad((string) $i, 32, '0', STR_PAD_LEFT);
        $sicar['features'][] = $sobreposto;
    }

    $resultado = consultarMapaRural('sucesso', ['cars' => Http::response($sicar)]);
    expect($resultado['resumo']['CAR sobreposto'])->toBe('53')
        ->and($resultado['temas']['cars']['feicoes'])->toHaveCount(50)
        ->and($resultado['temas']['cars']['omitidas'])->toBe(3)
        ->and($resultado['temas']['cars']['feicoes'][0]['percentual_estimativa'])->toBe(50.0)
        ->and($resultado['temas']['cars']['percentual_estimativa'])->toBe(50.0);
});

it('usa o ano do incremento PRODES nos dois recortes', function (int $ano, string $dataImagem, array $recortes) {
    $prodes = fixtureMapaRural('prodes-cerrado');
    $prodes['features'][0]['properties']['year'] = $ano;
    $prodes['features'][0]['properties']['class_name'] = "d$ano";
    $prodes['features'][0]['properties']['image_date'] = $dataImagem;

    $resultado = consultarMapaRural('sucesso', ['prodes' => Http::response($prodes)]);
    $tema = $resultado['temas']['prodes'];

    expect(array_keys($tema['anos']))->toBe([$ano])
        ->and(array_keys($tema['recortes']))->toBe($recortes)
        ->and($tema['feicoes'][0])->not->toHaveKey('data_imagem');
})->with([
    'd2008 com imagem após 22/07' => [2008, '2008-07-24', []],
    'd2009 entra no recorte de 2008' => [2009, '2009-07-24', [2008]],
    'd2020 com imagem em 2021' => [2020, '2021-01-01', [2008]],
    'd2021 com imagem no fim de 2020' => [2021, '2020-12-31', [2008, 2020]],
]);

it('não duplica áreas iguais nos totais dos recortes PRODES', function () {
    $prodes = fixtureMapaRural('prodes-cerrado');
    $modelo = $prodes['features'][0];
    $prodes['features'] = [];
    foreach ([2008, 2020, 2021, 2022] as $i => $ano) {
        $feicao = $modelo;
        $feicao['id'] = "yearly_deforestation.$i";
        $feicao['properties']['year'] = $ano;
        $prodes['features'][] = $feicao;
    }
    $prodes['totalFeatures'] = $prodes['numberMatched'] = $prodes['numberReturned'] = count($prodes['features']);
    $resultado = consultarMapaRural('sucesso', ['prodes' => Http::response($prodes)]);
    $tema = $resultado['temas']['prodes'];
    expect($tema['total'])->toBe(4)
        ->and($tema['recortes'][2008]['area_estimativa_ha'])->toBeGreaterThan(0)
        ->and($tema['recortes'][2020]['area_estimativa_ha'])->toBe($tema['anos'][2021]['area_estimativa_ha'])
        ->and($tema['recortes'][2008]['area_estimativa_ha'])->toBe($tema['recortes'][2020]['area_estimativa_ha']);
});

it('registra a fonte fechada e entrega uma ficha para cada tema', function () {
    $fonte = app(FonteRegistry::class)->get('mapa_propriedade');
    expect($fonte)->toBeInstanceOf(MapaPropriedadeFonte::class)
        ->and($fonte->pronta())->toBeFalse()
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($fonte->aplicavelPara([]))->toBeFalse()
        ->and(config('advocacia.requisitos_alvo.mapa_propriedade'))->toBe(['car'])
        ->and(config('advocacia.custo_provedor.mapa_propriedade'))->toBe(0.0)
        ->and(config('advocacia.grupos.imoveis_rural.fontes'))->toContain('mapa_propriedade')
        ->and(config('consultas.fonte_etapa.mapa_propriedade'))->toBe('imoveis');
    $resultado = consultarMapaRural('sucesso', ['embargos' => Http::response(fixtureMapaRural('ibama-espacial'))]);
    $fichas = $fonte->fichasComprovante($resultado);
    expect($fichas)->toHaveCount(7)
        ->and($fichas[0]['titulo'])->toBe('Resumo do imóvel')
        ->and($fichas[1]['listas'][0]['linhas'][0])->toContain('Ibama', '8FLSO6L2')
        ->and($fichas[4]['titulo'])->toBe('Terra indígena');
});
