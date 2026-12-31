<?php

use App\Services\Consultas\Geo\LeitorArcGis;
use App\Services\Consultas\Geo\LeitorWfs;
use App\Services\Consultas\Geo\LeitorWmsPonto;
use App\Services\Consultas\Geo\OrcamentoGeo;
use App\Services\Consultas\Geo\OrigemIndisponivel;
use App\Services\Consultas\Geo\Poligono;
use Illuminate\Support\Facades\Http;

uses(Tests\TestCase::class);

function amostraGeo(string $arquivo): array
{
    return json_decode(file_get_contents(base_path("tests/Fixtures/GeoPublico/$arquivo.json")), true, flags: JSON_THROW_ON_ERROR);
}

beforeEach(function () {
    $this->poligono = new Poligono(['type' => 'Polygon', 'coordinates' => [[[0, 0], [1, 0], [1, 1], [0, 1], [0, 0]]]]);
    $this->camada = ['url' => 'https://geo.test/query', 'rotulo' => 'Teste', 'camada' => 'teste:mapa',
        'geometria' => 'the_geom', 'campos' => ['numero'], 'documento' => 'cpf_cnpj'];
});

it('preserva as ilhas e exclui buracos em todas as representações', function () {
    $p = new Poligono(['type' => 'MultiPolygon', 'coordinates' => [
        [[[0, 0], [4, 0], [4, 4], [0, 4], [0, 0]], [[1, 1], [2, 1], [2, 2], [1, 2], [1, 1]]],
        [[[5, 5], [6, 5], [6, 6], [5, 6], [5, 5]]],
    ]]);
    expect($p->bbox())->toEqual([0, 0, 6, 6])
        ->and($p->contem(3, 3))->toBeTrue()->and($p->contem(5.5, 5.5))->toBeTrue()
        ->and($p->contem(1.5, 1.5))->toBeFalse()->and($p->contem(7, 7))->toBeFalse()
        ->and($p->wkt())->toStartWith('MULTIPOLYGON')
        ->and(json_decode($p->arcGis(), true)['rings'])->toHaveCount(3)
        ->and($p->filtroGml('the_geom'))->toContain('ogc:Intersects', 'gml:innerBoundaryIs', 'the_geom');
    foreach ($p->amostras() as $ponto) {
        expect($p->contem(...$ponto))->toBeTrue();
    }
});

it('limita vértices e preserva extremos', function () {
    $anel = [];
    for ($i = 0; $i < 1000; $i++) {
        $angulo = 2 * M_PI * $i / 1000;
        $anel[] = [cos($angulo), sin($angulo)];
    }
    $anel[] = $anel[0];
    $p = new Poligono(['type' => 'Polygon', 'coordinates' => [$anel]]);
    $simples = $p->simplificado();
    expect($simples->bbox())->toEqual($p->bbox())
        ->and(count(json_decode($simples->arcGis(), true)['rings'][0]))->toBeLessThanOrEqual(500)
        ->and($simples->wkt())->toStartWith('POLYGON');
});

it('pagina o ArcGIS e só usa query inclusive no POST espacial', function () {
    Http::fakeSequence()->push(['features' => amostraGeo('slc')['features'], 'exceededTransferLimit' => true])
        ->push(['features' => []])->push(['features' => amostraGeo('auto')['features']]);
    $leitor = new LeitorArcGis($this->camada + ['tipo' => 'arcgis']);
    expect($leitor->porDocumento('89.096.457/0001-55'))->toHaveCount(2)
        ->and($leitor->porPoligono($this->poligono))->toHaveCount(1);
    $ultimo = max(array_column(array_column(amostraGeo('slc')['features'], 'attributes'), 'objectid'));
    Http::assertSent(fn ($r) => str_ends_with($r['where'] ?? '', "AND (objectid>$ultimo)") && $r['orderByFields'] === 'objectid'
        && str_contains($r['where'], '89096457000155') && str_contains($r['where'], '89.096.457/0001-55') && ! isset($r['resultOffset']));
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === 'https://geo.test/query' && ($r['geometryType'] ?? null) === 'esriGeometryPolygon' && $r['spatialRel'] === 'esriSpatialRelIntersects');
});

it('consulta documento, ponto e polígono no WFS', function () {
    Http::fakeSequence()->push(amostraGeo('ic'))->push(amostraGeo('inpe'))->push(amostraGeo('ic'));
    $leitor = new LeitorWfs($this->camada + ['tipo' => 'wfs']);
    expect($leitor->porDocumento('012.345.678-90'))->toHaveCount(1)
        ->and($leitor->porPonto(-50, -12))->toHaveCount(1)
        ->and($leitor->porPoligono($this->poligono))->toHaveCount(1);
    Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), 'POINT(-50 -12)'));
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_contains(urldecode($r->body()), 'Intersects'));
});

it('amostra até 25 pontos WMS e une pelo id', function () {
    Http::fake(['*' => Http::response(amostraGeo('funai'))]);
    $leitor = new LeitorWmsPonto($this->camada + ['tipo' => 'wms_ponto']);
    expect($leitor->porPoligono($this->poligono))->toHaveCount(1);
    Http::assertSentCount(25);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'GetFeatureInfo'));
});

it('distingue vazio de indisponibilidade em cada protocolo', function ($classe, $tipo) {
    Http::fakeSequence()->push(['features' => []])->push('<ServiceExceptionReport/>')
        ->push(['error' => ['code' => 400]])->push('<html>Manutenção</html>')->pushStatus(503)
        ->pushFailedConnection();
    $leitor = new $classe($this->camada + ['tipo' => $tipo]);
    $consultar = $tipo === 'wms_ponto' ? fn () => $leitor->porPonto(-53, -12) : fn () => $leitor->porPoligono($this->poligono);
    expect($consultar())->toBe([]);
    for ($i = 0; $i < 5; $i++) {
        expect($consultar)->toThrow(OrigemIndisponivel::class);
    }
})->with([[LeitorArcGis::class, 'arcgis'], [LeitorWfs::class, 'wfs'], [LeitorWmsPonto::class, 'wms_ponto']]);

it('interrompe uma paginação travada para não duplicar o total', function () {
    $pagina = ['features' => amostraGeo('slc')['features'], 'exceededTransferLimit' => true];
    Http::fakeSequence()->push($pagina)->push($pagina);
    $leitor = new LeitorArcGis($this->camada + ['tipo' => 'arcgis']);
    expect(fn () => $leitor->porDocumento('12345678901'))->toThrow(OrigemIndisponivel::class);
    Http::assertSentCount(2);
});

it('não repete feição quando o servidor devolve menos que a página e avisa que há mais', function () {
    // PAMGIA, 24/12/2026: 94 de 100 na primeira página; a segunda começa no objectid seguinte.
    $feicao = fn (int $id) => ['attributes' => ['objectid' => $id], 'geometry' => ['rings' => [[[0, 0], [0, 1], [1, 1], [0, 0]]]]];
    Http::fakeSequence()
        ->push(['features' => array_map($feicao, range(1, 94)), 'exceededTransferLimit' => true])
        ->push(['features' => array_map($feicao, range(101, 178))]);
    $leitor = new LeitorArcGis($this->camada + ['tipo' => 'arcgis', 'filtro' => "flg_ativo='t'"], new OrcamentoGeo(5, 60));
    $ids = array_map(fn ($f) => $f['attributes']['objectid'], $leitor->porPoligono($this->poligono));
    expect($ids)->toHaveCount(172)->and(array_unique($ids))->toHaveCount(172);
    Http::assertSent(fn ($r) => ($r['where'] ?? null) === "flg_ativo='t'");
    Http::assertSent(fn ($r) => ($r['where'] ?? null) === "(flg_ativo='t') AND (objectid>94)");
});

it('verifica o ponto dentro da área em EPSG:4326 e rejeita injeção no documento', function () {
    $leitor = new LeitorWfs($this->camada + ['tipo' => 'wfs']);
    Http::fake();
    expect(fn () => $leitor->porPonto(202, 6))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $leitor->porDocumento("00000000%' OR 1=1"))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
});

it('busca a raiz sem LIKE no WFS, que o firewall do INDE recusa, e com LIKE no ArcGIS', function () {
    Http::fake(['*' => Http::response(['type' => 'FeatureCollection', 'features' => []])]);
    (new LeitorWfs($this->camada + ['tipo' => 'wfs']))->porDocumento('89096457002522', true);
    Http::assertSent(fn ($r) => str_contains($r['CQL_FILTER'] ?? '', "strStartsWith(cpf_cnpj,'89096457')=true")
        && str_contains($r['CQL_FILTER'], "strStartsWith(cpf_cnpj,'89.096.457')=true")
        && ! str_contains($r['CQL_FILTER'], 'LIKE') && ! str_contains($r['CQL_FILTER'], '%'));

    Http::fake(['*' => Http::response(['features' => []])]);
    (new LeitorArcGis($this->camada + ['tipo' => 'arcgis']))->porDocumento('89096457002522', true);
    Http::assertSent(fn ($r) => str_contains($r['where'] ?? '', "cpf_cnpj LIKE '89096457%'"));
});
