<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\MapaPropriedadeFonte;
use App\Services\Consultas\Providers\GeoPublicoProvider;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Support\Cnpj;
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
            ($r['typeName'] ?? null) === 'ICMBio:embargos_icmbio' => $camadas['icmbio'] ?? $vazio,
            ($r['typeName'] ?? null) === 'prodes-cerrado-nb:yearly_deforestation' => $camadas['prodes'] ?? $vazio,
            str_contains($r->url(), 'geoserver.funai.gov.br') => $camadas['funai'] ?? $vazio,
            str_contains($r->url(), '/CAR_NACIONAL/') => $camadas['copia_car'] ?? $vazio,
            str_contains($r->url(), 'geoportal.incra.gov.br') => $camadas['sigef'] ?? $vazio,
            ($r['typeName'] ?? null) === 'MMA:cnuc_26_07_31' => $camadas['cnuc'] ?? $vazio,
            ($r['typeName'] ?? null) === 'ICMBio:limiteucsfederais_a' => $camadas['icmbio_ucs'] ?? $vazio,
            str_contains($r->url(), '/lim_assentamentos_incra_a/') => $camadas['assentamentos'] ?? $vazio,
            str_contains($r->url(), '/lim_quilombos_incra_a/') => $camadas['quilombolas'] ?? $vazio,
            str_contains($r->url(), 'geoservicos.ibge.gov.br') => $camadas['ibge'] ?? $vazio,
            str_contains($r->url(), '/sinaflor_proj_externo_merge_a/') => $camadas['supressao'] ?? $vazio,
            str_contains($r->url(), 'creditorural.mapbiomas.org/geoserver') => $camadas['credito_wfs'] ?? $vazio,
            str_contains($r->url(), 'creditorural.mapbiomas.org/api/v1/operations/') => $camadas['credito_operacao'] ?? Http::response([], 404),
            str_contains($r->url(), 'creditorural.mapbiomas.org/api/v1/parcels') => $camadas['credito_parcelas'] ?? Http::response([]),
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
        ->and($resultado['imovel']['municipio'])->toBeNull()
        ->and($resultado['parcial'])->toBeFalse()
        ->and($resultado['medicao']['chamadas'])->toBe(41);
    Http::assertSentCount(41);
    Http::assertSent(fn ($r) => $r->method() === 'GET' && str_contains(urldecode($r->url()), "cod_imovel='BA-2917359-"));
    Http::assertSent(fn ($r) => $r->method() === 'POST' && ($r['typeName'] ?? '') === 'ICMBio:embargos_icmbio'
        && str_contains($r['FILTER'] ?? '', '<ogc:Intersects>'));
    Http::assertNotSent(fn ($r) => str_contains((string) ($r['typeName'] ?? ''), 'prodes-pampa'));
    // A seção de pessoas pede nome e documento nas três bases de embargo e auto.
    Http::assertSent(fn ($r) => str_contains($r->url(), '/adm_embargos_ibama_a/')
        && str_contains((string) ($r['outFields'] ?? ''), 'nome_embargado,cpf_cnpj_embargado'));
    Http::assertSent(fn ($r) => str_contains($r->url(), '/adm_auto_infracao_p/')
        && str_contains((string) ($r['outFields'] ?? ''), 'nome_infrator,cpf_cnpj_infrator'));
    Http::assertSent(fn ($r) => ($r['typeName'] ?? '') === 'ICMBio:embargos_icmbio'
        && str_contains((string) ($r['propertyName'] ?? ''), 'autuado,cpf_cnpj'));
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
        ->and($ficha[2]['listas'][0]['linhas'][0])->toContain($texto)->not->toContain('0,00%');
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

it('não segue para as camadas quando o SICAR está em manutenção e a cópia do Ibama também falha', function () {
    $resultado = consultarMapaRural('indeterminado', [
        'car' => Http::response('', 302, ['Location' => '/geoserver/sicar/manutencao']),
        'copia_car' => Http::response('erro', 500),
    ]);
    expect($resultado['status_consulta'])->toBe('INDETERMINADO')
        ->and($resultado['mensagem'])->toBe('O SICAR não respondeu; tente de novo mais tarde')
        ->and($resultado)->not->toHaveKey('imovel');
    Http::assertSentCount(2);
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

it('registra a fonte aberta após a prova real e entrega uma ficha para cada tema', function () {
    $fonte = app(FonteRegistry::class)->get('mapa_propriedade');
    expect($fonte)->toBeInstanceOf(MapaPropriedadeFonte::class)
        ->and($fonte->pronta())->toBeTrue()
        ->and(config('advocacia.fontes_publicas_liberadas'))->toContain('mapa_propriedade')
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($fonte->aplicavelPara([]))->toBeFalse()
        ->and(config('advocacia.requisitos_alvo.mapa_propriedade'))->toBe(['car'])
        ->and(config('advocacia.custo_provedor.mapa_propriedade'))->toBe(0.0)
        ->and(config('advocacia.grupos.imoveis_rural.fontes'))->toContain('mapa_propriedade')
        ->and(config('consultas.fonte_etapa.mapa_propriedade'))->toBe('imoveis');
    $resultado = consultarMapaRural('sucesso', ['embargos' => Http::response(fixtureMapaRural('ibama-espacial'))]);
    $fichas = $fonte->fichasComprovante($resultado);
    expect($fichas)->toHaveCount(13)
        ->and($fichas[0]['titulo'])->toBe('Resumo do imóvel')
        ->and($fichas[1]['titulo'])->toBe('Pessoas com embargo ou auto dentro do imóvel')
        ->and($fichas[2]['listas'][0]['linhas'][0])->toContain('Ibama', 'Embargado: SLC AGRICOLA S.A., 89.096.457/0025-22', '8FLSO6L2')
        ->and($fichas[7]['titulo'])->toBe('Terra indígena');
    // Bloco gravado antes da seção de pessoas continua com a ficha de antes.
    unset($resultado['pessoas']);
    expect($fonte->fichasComprovante($resultado))->toHaveCount(12);
    // E o gravado antes dos temas do SIGEF, assentamentos, quilombolas e supressão também.
    unset($resultado['temas']['sigef'], $resultado['temas']['assentamentos'], $resultado['temas']['quilombolas'], $resultado['temas']['supressao'], $resultado['temas']['credito']);
    expect($fonte->fichasComprovante($resultado))->toHaveCount(7);
});

/** Auto do Ibama com ponto dentro do CAR sintético. */
function autoNoImovel(array $atributos, float $x = -45.765): array
{
    return ['attributes' => $atributos + ['objectid' => crc32(json_encode($atributos))], 'geometry' => ['x' => $x, 'y' => -13.89]];
}

/** Embargo do ICMBio com polígono dentro do CAR sintético. */
function embargoIcmbio(array $propriedades): array
{
    static $n = 0;
    $n++;

    return ['type' => 'Feature', 'id' => "embargos_icmbio.$n", 'properties' => $propriedades + ['numero_emb' => (string) $n, 'data' => '2020-05-1'.($n % 10).'Z'],
        'geometry' => ['type' => 'Polygon', 'coordinates' => [[[-45.769, -13.899], [-45.761, -13.899], [-45.761, -13.881], [-45.769, -13.881], [-45.769, -13.899]]]]];
}

function colecaoWfs(array $features): array
{
    return ['type' => 'FeatureCollection', 'features' => $features, 'totalFeatures' => count($features), 'numberMatched' => count($features), 'numberReturned' => count($features)];
}

it('agrupa o CNPJ pela raiz e lista os dois estabelecimentos com embargo e autos no imóvel', function () {
    // Autos reais da SLC (Jaborandi e Correntina/BA), com o ponto trazido para dentro do CAR sintético.
    $autos = fixtureMapaRural('ibama-autos');
    foreach ($autos['features'] as $i => $auto) {
        $autos['features'][$i]['geometry'] = ['x' => -45.765 + $i * 0.001, 'y' => -13.89];
    }
    $resultado = consultarMapaRural('sucesso', [
        'embargos' => Http::response(fixtureMapaRural('ibama-espacial')),
        'autos' => Http::response($autos),
    ]);
    $pessoas = $resultado['pessoas'];

    expect($resultado['temas']['embargos']['feicoes'][0]['pessoa'])->toBe(['nome' => 'SLC AGRICOLA S.A.', 'documento' => '89.096.457/0025-22', 'tipo' => 'PJ'])
        ->and($resultado['temas']['autos']['feicoes'][1]['pessoa']['documento'])->toBe('89.096.457/0022-80')
        ->and($pessoas['total'])->toBe(1)
        ->and($pessoas['omitidas'])->toBe(0)
        ->and($pessoas['lista'][0])->toBe([
            'nome' => 'SLC AGRICOLA SA', 'tipo' => 'PJ', 'documento' => '89.096.457',
            'estabelecimentos' => ['89.096.457/0022-80', '89.096.457/0025-22'],
            'embargos' => 1, 'autos' => 2, 'mais_recente' => '2026-11-25', 'valor_autos' => 43500.0,
        ])
        ->and($resultado['resumo']['Pessoas com embargo ou auto no imóvel'])->toBe('1')
        ->and(array_keys($resultado['resumo']))->toContain('Auto de infração', 'Pessoas com embargo ou auto no imóvel');

    $linha = 'Nome: SLC AGRICOLA SA · CNPJ raiz: 89.096.457 · Estabelecimentos: 89.096.457/0022-80 (filial), 89.096.457/0025-22 (filial)'
        .' · Embargos: 1 · Autos: 2 · Mais recente: 25/11/2026 · Valor dos autos: R$ 43.500,00';
    $fichas = (new MapaPropriedadeFonte)->fichasComprovante($resultado);
    expect($fichas[1]['listas'][0]['linhas'])->toBe([$linha]);

    $consulta = new ConsultaResultado;
    $consulta->status = ConsultaResultado::STATUS_SUCESSO;
    $consulta->resultado_dados = ['mapa_propriedade' => $resultado];
    $card = collect((new ResultadoDetalhePresenter)->blocos($consulta, ['mapa_propriedade']))->firstWhere('chave', 'mapa_propriedade');
    $lista = collect($card['listas'])->firstWhere('titulo', 'Pessoas com embargo ou auto dentro do imóvel');
    expect($lista['linhas'])->toBe([$linha])
        ->and(collect($card['itens'])->firstWhere('label', 'Pessoas com embargo ou auto no imóvel')['valor'])->toBe('1');
});

it('mascara o CPF de terceiro e nunca grava o número inteiro', function () {
    $cpf = '98765432100';
    $resultado = consultarMapaRural('sucesso', [
        'icmbio' => Http::response(colecaoWfs([embargoIcmbio(['cpf_cnpj' => $cpf, 'autuado' => 'Pessoa Fictícia de Teste'])])),
        'autos' => Http::response(['features' => [autoNoImovel([
            'num_auto_infracao' => '77', 'val_auto_infracao' => 1500, 'sit_cancelado' => 'N', 'dat_hora_auto_infracao' => 1700000000000,
            'nome_infrator' => 'PESSOA FICTICIA DE TESTE', 'cpf_cnpj_infrator' => '987.654.321-00',
        ])]]),
    ]);
    $pessoa = $resultado['pessoas']['lista'][0];
    $fichas = (new MapaPropriedadeFonte)->fichasComprovante($resultado);
    $consulta = new ConsultaResultado;
    $consulta->status = ConsultaResultado::STATUS_SUCESSO;
    $consulta->resultado_dados = ['mapa_propriedade' => $resultado];
    $card = collect((new ResultadoDetalhePresenter)->blocos($consulta, ['mapa_propriedade']))->firstWhere('chave', 'mapa_propriedade');

    expect($resultado['pessoas']['total'])->toBe(1)
        ->and($pessoa['tipo'])->toBe('PF')
        ->and($pessoa['documento'])->toBe('***.654.321-**')
        ->and($pessoa['estabelecimentos'])->toBe([])
        ->and([$pessoa['embargos'], $pessoa['autos']])->toBe([1, 1])
        ->and($resultado['temas']['embargos']['feicoes'][0]['pessoa']['documento'])->toBe('***.654.321-**')
        ->and($resultado['temas']['autos']['feicoes'][0]['pessoa']['documento'])->toBe('***.654.321-**')
        ->and($fichas[1]['listas'][0]['linhas'][0])->toContain('CPF: ***.654.321-**')
        ->and($fichas[1]['listas'][0]['linhas'])->toContain('O CPF aparece só com os seis dígitos do meio, para proteger o dado de terceiros.');
    foreach ([$resultado, $fichas, $card] as $saida) {
        $texto = json_encode($saida, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        expect($texto)->not->toContain($cpf)->not->toContain('987.654.321');
    }
});

it('mostra o nome sem documento quando o número vem nulo, curto ou inválido', function () {
    $resultado = consultarMapaRural('sucesso', [
        'icmbio' => Http::response(colecaoWfs([
            embargoIcmbio(['cpf_cnpj' => null, 'autuado' => 'Fulano Sem Documento']),
            embargoIcmbio(['cpf_cnpj' => '12345', 'autuado' => 'Beltrano Número Curto']),
            embargoIcmbio(['cpf_cnpj' => '11111111111', 'autuado' => null]),
            embargoIcmbio(['cpf_cnpj' => null, 'autuado' => '  ']),
        ])),
    ]);
    $feicoes = $resultado['temas']['embargos']['feicoes'];
    $pessoas = $resultado['pessoas'];

    expect($feicoes[0]['pessoa'])->toBe(['nome' => 'Fulano Sem Documento', 'documento' => null, 'tipo' => null])
        ->and($feicoes[1]['pessoa']['documento'])->toBeNull()
        ->and($feicoes[2]['pessoa'])->toBeNull()
        ->and($feicoes[3]['pessoa'])->toBeNull()
        ->and($pessoas['total'])->toBe(2)
        ->and($pessoas['sem_identificacao'])->toBe(2)
        ->and(array_column($pessoas['lista'], 'documento'))->toBe([null, null])
        ->and($resultado['resumo']['Pessoas com embargo ou auto no imóvel'])->toBe('2 (mais 2 registro(s) sem nome nem documento)');
    $linhas = (new MapaPropriedadeFonte)->fichasComprovante($resultado)[1]['listas'][0]['linhas'];
    expect($linhas[0])->toContain('Documento: não publicado ou inválido')
        ->and($linhas)->toContain('2 registro(s) sem nome nem documento publicado pelo órgão.');
});

it('nunca diz nenhuma pessoa com base de embargo ou auto faltando', function (array $falhas, string $status, string $inicio) {
    $fora = Http::response('Indisponível', 503);
    $resultado = consultarMapaRural($status, array_fill_keys($falhas, $fora));
    $linha = $resultado['resumo']['Pessoas com embargo ou auto no imóvel'];

    expect($linha)->toStartWith($inicio)
        ->and($resultado['pessoas']['faltantes'])->toHaveCount(count($falhas));
    if ($falhas !== []) {
        expect($linha)->not->toContain('nenhuma');
    }
})->with([
    'todas as bases de embargo e auto fora' => [['embargos', 'icmbio', 'autos'], 'indeterminado', 'não consultado: Ibama fora do ar (Embargos do Ibama)'],
    'só o ICMBio fora' => [['icmbio'], 'indeterminado', 'não consultado: ICMBio fora do ar'],
    'todas responderam' => [[], 'sucesso', 'nenhuma'],
]);

it('lista no máximo trinta pessoas, a de mais registros primeiro, e conta o resto', function () {
    $autos = [];
    foreach (range(1, 35) as $i) {
        $cnpj = Cnpj::daRaiz(str_pad((string) (10000000 + $i), 8, '0', STR_PAD_LEFT));
        foreach (range(1, $i === 35 ? 3 : 1) as $vez) {
            $autos[] = autoNoImovel(['num_auto_infracao' => "$i-$vez", 'nome_infrator' => "EMPRESA $i", 'cpf_cnpj_infrator' => $cnpj, 'dat_hora_auto_infracao' => 1600000000000 + $i]);
        }
    }
    $resultado = consultarMapaRural('sucesso', ['autos' => Http::response(['features' => $autos])]);
    $pessoas = $resultado['pessoas'];

    expect($pessoas['total'])->toBe(35)
        ->and($pessoas['lista'])->toHaveCount(30)
        ->and($pessoas['omitidas'])->toBe(5)
        ->and($pessoas['lista'][0]['nome'])->toBe('EMPRESA 35')
        ->and($pessoas['lista'][0]['autos'])->toBe(3)
        ->and($resultado['resumo']['Pessoas com embargo ou auto no imóvel'])->toBe('35')
        ->and((new MapaPropriedadeFonte)->fichasComprovante($resultado)[1]['listas'][0]['linhas'])
        ->toHaveCount(31)->toContain('5 pessoa(s) adicional(is) contada(s) no resumo.');
});

/** Quadrado dentro do CAR sintético (-45.77..-45.76, -13.90..-13.88). */
function anelMapaRural(): array
{
    return [[-45.768, -13.898], [-45.768, -13.882], [-45.762, -13.882], [-45.762, -13.898], [-45.768, -13.898]];
}

function arcgisMapaRural(array ...$atributos): array
{
    return ['features' => array_map(fn ($a) => ['attributes' => $a + ['objectid' => crc32(json_encode($a))], 'geometry' => ['rings' => [anelMapaRural()]]], $atributos)];
}

function wfsMapaRural(array ...$propriedades): array
{
    return ['type' => 'FeatureCollection', 'features' => array_map(fn ($p, $i) => ['type' => 'Feature', 'id' => 'f.'.$i,
        'geometry' => ['type' => 'Polygon', 'coordinates' => [anelMapaRural()]], 'properties' => $p], $propriedades, array_keys($propriedades))];
}

function copiaCarMapaRural(): array
{
    $sicar = fixtureMapaRural('sicar-sintetico')['features'][0];

    return ['features' => [['attributes' => ['objectid' => 14120043, 'cod_imovel' => $sicar['properties']['cod_imovel'], 'ind_status_imovel' => 'AT',
        'nom_municipio' => 'JABORANDI', 'num_area_imovel' => 240.0, 'flg_ativo' => 't', 'ultimo_valido' => 1, 'dt_carga' => 1781071212290],
        'geometry' => ['rings' => [array_reverse($sicar['geometry']['coordinates'][0])]]]]];
}

it('lê o polígono da cópia do CAR no Ibama, só a versão vigente, quando o SICAR está em manutenção', function () {
    $resultado = consultarMapaRural('sucesso', [
        'car' => Http::response('', 302, ['Location' => '/geoserver/sicar/manutencao']),
        'copia_car' => Http::response(copiaCarMapaRural()),
    ]);
    expect($resultado['imovel']['fonte_poligono'])->toBe('Ibama, cópia do CAR de 06/2026 (SICAR fora do ar)')
        ->and($resultado['imovel']['area_sicar_ha'])->toEqual(240.0)
        // O nome do município vem na grafia do IBGE, mesmo que a cópia publique em maiúsculas.
        ->and($resultado['imovel']['municipio'])->toBe('Jaborandi')
        ->and($resultado['resumo']['CAR sobreposto'])->toBe('0')
        ->and((new MapaPropriedadeFonte)->fichasComprovante($resultado)[0]['itens'])->toContain(
            ['rotulo' => 'Polígono lido de', 'valor' => 'Ibama, cópia do CAR de 06/2026 (SICAR fora do ar)']);
    Http::assertSent(fn ($r) => str_contains($r->url(), '/CAR_NACIONAL/') && str_contains((string) ($r['where'] ?? ''),
        "(cod_imovel='BA-2917359-00000000000000000000000000000001') AND (flg_ativo='t' AND CAST(ultimo_valido AS INTEGER)=1)"));
    // Os CARs vizinhos também saem da cópia, filtrados pela versão vigente.
    Http::assertSent(fn ($r) => str_contains($r->url(), '/CAR_NACIONAL/') && ($r['geometryType'] ?? null) === 'esriGeometryPolygon'
        && ($r['where'] ?? null) === "flg_ativo='t' AND CAST(ultimo_valido AS INTEGER)=1");
});

it('não dá não encontrado quando o SICAR está fora e a cópia do Ibama, mais antiga, não tem o CAR', function () {
    $resultado = consultarMapaRural('indeterminado', [
        'car' => Http::response('', 302, ['Location' => '/geoserver/sicar/manutencao']),
        'copia_car' => Http::response(['features' => []]),
    ]);
    expect($resultado['mensagem'])->toBe('O SICAR está fora do ar e a cópia do CAR no Ibama não tem este código; tente de novo mais tarde');
    Http::assertSentCount(2);
});

it('lista as parcelas do SIGEF com matrícula e cartório', function () {
    $resultado = consultarMapaRural('sucesso', ['sigef' => Http::response(wfsMapaRural(
        ['parcela_codigo' => 'ca3d073b', 'status' => 'CERTIFICADA', 'registro_matricula' => '5187', 'registro_cns' => '00.756-7', 'nome_area' => 'Fazenda Piratini I', 'area_hectares' => 13424.2354, 'data_registro' => '2019-03-01'],
        ['parcela_codigo' => '2df64d4d', 'status' => 'REGISTRADA', 'registro_matricula' => '7599', 'registro_cns' => '00.756-7', 'nome_area' => 'Fazenda Jatobá VII'],
    ))]);
    $linhas = collect((new MapaPropriedadeFonte)->fichasComprovante($resultado))->firstWhere('titulo', 'Parcela certificada no SIGEF')['listas'][0]['linhas'];
    expect($resultado['resumo']['Parcela certificada no SIGEF'])->toBe('sim (2 parcela(s); matrículas 5187 e 7599; CNS 00.756-7)')
        ->and($linhas[0])->toContain('Matrícula: 5187', 'CNS do cartório: 00.756-7', 'Status: CERTIFICADA', 'Registro: 2019-03-01');
});

it('diz nenhuma parcela só com o SIGEF respondendo', function () {
    expect(consultarMapaRural('sucesso')['resumo']['Parcela certificada no SIGEF'])->toBe('nenhuma parcela certificada tocando o imóvel');
});

it('diz não consultado quando o SIGEF cai, nunca nenhuma parcela', function () {
    $fora = consultarMapaRural('indeterminado', ['sigef' => Http::response('erro', 500)]);
    expect($fora['resumo']['Parcela certificada no SIGEF'])->toStartWith('não consultado: Incra (SIGEF) fora do ar');
});

it('conta a UC do CNUC uma vez só, com a esfera e a proteção integral', function () {
    $uc = ['cd_cnuc' => '0000.00.1234', 'nome_uc' => 'Parque Estadual de Teste', 'esfera' => 'Estadual', 'grupo' => 'Proteção Integral', 'categoria' => 'Parque'];
    $resultado = consultarMapaRural('sucesso', [
        'cnuc' => Http::response(wfsMapaRural($uc)),
        'icmbio_ucs' => Http::response(wfsMapaRural($uc)),
    ]);
    expect($resultado['temas']['ucs']['total'])->toBe(1)
        ->and($resultado['resumo']['Unidade de conservação'])->toStartWith('sim (1, ')->toContain('; estadual; proteção integral)');
});

it('acha assentamento e território quilombola, com o IBGE como reserva do Incra', function () {
    $resultado = consultarMapaRural('sucesso', [
        'assentamentos' => Http::response(arcgisMapaRural(['cd_sipra' => 'BA0001', 'nome_proje' => 'PA Teste', 'fase' => 'Consolidado', 'num_famili' => 40])),
        'quilombolas' => Http::response('erro', 500),
        'ibge' => Http::response(wfsMapaRural(['cd_tq' => '29001', 'nm_tq' => 'Comunidade Teste', 'status' => 'Delimitado'])),
    ]);
    expect($resultado['resumo']['Assentamento do Incra'])->toStartWith('sim (1, ')
        ->and($resultado['resumo']['Território quilombola'])->toStartWith('sim (1, ')
        ->and($resultado['temas']['quilombolas']['reserva'])->toContain('IBGE')
        ->and($resultado['temas']['quilombolas']['feicoes'][0]['nome'])->toBe('Comunidade Teste')
        ->and($resultado['parcial'])->toBeFalse();
});

it('marca a autorização de supressão do próprio CAR e avisa no desmatamento', function () {
    $car = fixtureMapaRural('sicar-sintetico')['features'][0]['properties']['cod_imovel'];
    $resultado = consultarMapaRural('sucesso', [
        'prodes' => Http::response(fixtureMapaRural('prodes-cerrado')),
        'supressao' => Http::response(arcgisMapaRural(['nu_autorizacao' => 'ASV-1', 'nm_orgao' => 'INEMA', 'nu_car_imovel' => $car, 'status_autorizacao' => 'Vigente', 'dt_valid_fim' => 1893456000000])),
    ]);
    expect($resultado['resumo']['Autorização de supressão de vegetação'])->toBe('sim (1; 1 do próprio CAR)')
        ->and($resultado['resumo']['Desmatamento após 22/07/2008 (PRODES 2009 em diante)'])->toContain('há autorização de supressão registrada no imóvel')
        ->and($resultado['temas']['supressao']['feicoes'][0]['validade_fim'])->toBe('2030-01-01');
});

/** Gleba quadrada, em graus, para o Monitor do Crédito Rural. */
function glebaCredito(float $x, float $y, float $lado = 0.003): array
{
    return ['type' => 'Polygon', 'coordinates' => [[[$x, $y], [$x + $lado, $y], [$x + $lado, $y + $lado], [$x, $y + $lado], [$x, $y]]]];
}

function parcelaCredito(int $id, string $ref, string $emissao, array $geometria): array
{
    return ['id' => $id, 'refBacen' => $ref, 'orderNumber' => 1, 'year' => (int) substr($emissao, 0, 4), 'dtEmissao' => $emissao, 'geometry' => $geometria];
}

function operacaoCredito(string $ref, string $banco, float $valor, string $vencimento): array
{
    return ['refBacen' => $ref, 'orderNumber' => 1, 'dtVencimento' => $vencimento, 'vlParcCredito' => $valor,
        'vlAreaFinanc' => 4286.77, 'vlJuros' => 9.59, 'numCedulaIf' => '1144C200202903001',
        'financialInstitutions' => ['cnpj' => '07237373', 'name' => $banco, 'segment' => 'BANCO PÚBLICO'],
        'resourceSource' => ['code' => '0502', 'description' => 'FNE'],
        'properties' => [['cdCar' => 'BA291735900000000000000000000000000000001', 'cdSncr' => '0000359402406', 'cdCib' => '061261483']],
        'creditParcelAlerts' => [['isPropertyIntersection' => true], ['isPropertyIntersection' => false]]];
}

/** Monitor simulado: `$porCar` responde a busca pelo CAR; cada ponto devolve as glebas que o contêm. */
function monitorCredito(array $wfs, array $porCar, array $parcelas, array $operacoes): array
{
    return [
        'credito_wfs' => Http::response(['type' => 'FeatureCollection', 'totalFeatures' => count($wfs),
            'features' => array_map(fn ($g) => ['type' => 'Feature', 'id' => 'credit_parcels.fid-x', 'geometry' => $g, 'properties' => []], $wfs)]),
        'credito_parcelas' => function (Request $r) use ($porCar, $parcelas) {
            if (isset($r['car'])) {
                return Http::response($porCar);
            }
            [$x, $y] = array_map('floatval', explode(',', $r['coordinates']));

            return Http::response(array_values(array_filter($parcelas, fn ($p) => (new \App\Services\Consultas\Geo\Poligono($p['geometry']))->contem($x, $y))));
        },
        'credito_operacao' => function (Request $r) use ($operacoes) {
            preg_match('#/operations/(\d+)/1$#', $r->url(), $m);

            return isset($operacoes[$m[1] ?? '']) ? Http::response($operacoes[$m[1]]) : Http::response([], 404);
        },
    ];
}

it('liga as glebas do imóvel às operações do Sicor, com banco, valor e vencimento', function () {
    \Illuminate\Support\Carbon::setTestNow('2025-01-10 12:00:00');
    $car = fixtureMapaRural('sicar-sintetico')['features'][0]['properties']['cod_imovel'];
    // A gleba 2 atravessa a borda leste do CAR (-45,76), com o centro fora dele; a do vizinho só
    // encosta na divisa e não pede ponto.
    [$g1, $g2, $longe] = [glebaCredito(-45.769, -13.899), glebaCredito(-45.762, -13.890, 0.006), glebaCredito(-45.70, -13.80)];
    $divisa = glebaCredito(-45.76, -13.895, 0.004);
    $a = parcelaCredito(1, '510709349', '2020-08-26', $g1);
    $b = parcelaCredito(2, '518168106', '2024-06-25', $g2);
    // Outra operação cuja gleba contém esse ponto, mas não toca o imóvel: fica de fora.
    $vizinha = parcelaCredito(3, '599999999', '2023-01-01', glebaCredito(-45.7595, -13.8875, 0.0075));
    expect((new \App\Services\Consultas\Geo\Poligono($vizinha['geometry']))->contem(-45.759, -13.887))->toBeTrue();
    $resultado = consultarMapaRural('sucesso', monitorCredito([$g1, $divisa, $g2, $longe], [$a], [$a, $b, $vizinha], [
        '510709349' => operacaoCredito('510709349', 'BANCO DO BRASIL S.A.', 1750000.0, '2021-06-30'),
        '518168106' => operacaoCredito('518168106', 'BCO DO NORDESTE DO BRASIL S.A.', 19290546.0, '2025-06-29'),
        '599999999' => operacaoCredito('599999999', 'BANCO DO BRASIL S.A.', 9.0, '2030-01-01'),
    ]), $car);
    $credito = $resultado['temas']['credito'];
    $linhas = collect((new MapaPropriedadeFonte)->fichasComprovante($resultado))->firstWhere('titulo', 'Crédito rural com recurso público')['listas'][0]['linhas'];
    expect($credito['total'])->toBe(2)
        ->and($credito['glebas_no_imovel'])->toBe(2)
        ->and($credito['feicoes'][0]['referencia_bacen'])->toBe('518168106/1')
        ->and($credito['feicoes'][0]['situacao_credito'])->toBe('a vencer')
        ->and($credito['feicoes'][0]['ligada_ao_car'])->toBeFalse()
        ->and($credito['feicoes'][1]['ligada_ao_car'])->toBeTrue()
        ->and($credito['feicoes'][1]['situacao_credito'])->toBe('vencimento passado; o Sicor não informa quitação')
        ->and($resultado['resumo']['Crédito rural com recurso público'])
        ->toBe('sim (2 operação(ões); 1 a vencer; R$ 21.040.546,00; BCO DO NORDESTE DO BRASIL S.A. e BANCO DO BRASIL S.A.)')
        ->and($linhas[0])->toStartWith('Fonte: Sicor, do Banco Central')
        ->and($linhas[1])->toStartWith('Sicor (Banco Central) · Referência Bacen: 518168106/1 · Emissão: 2024-06-25 · Vencimento: 2025-06-29 · Situação: a vencer')
        ->and($linhas[1])->toContain('Referência Bacen: 518168106/1', 'Banco: BCO DO NORDESTE DO BRASIL S.A.', 'Vencimento: 2025-06-29',
            'Juros (% a.a.): 9,59', 'CIB: 061261483', 'CARs declarados: BA-2917359-00000000000000000000000000000001',
            'Alertas de desmatamento na gleba no período: 1', 'Valor: R$ 19.290.546,00');
    // Um ponto (a gleba já ligada pelo CAR, a da divisa e a longe não pedem) e dois detalhes.
    Http::assertSentCount(41 + 3);
    $imovel = new \App\Services\Consultas\Geo\Poligono(fixtureMapaRural('sicar-sintetico')['features'][0]['geometry']);
    Http::assertSent(function ($r) use ($g2, $imovel) {
        $ponto = isset($r['coordinates']) ? array_map('floatval', explode(',', $r['coordinates'])) : null;

        return $ponto !== null && (new \App\Services\Consultas\Geo\Poligono($g2))->contem(...$ponto) && $imovel->contem(...$ponto);
    });
    // Sem startIndex: a camada não tem chave primária e o GeoServer recusa a paginação.
    Http::assertSent(fn ($r) => str_contains((string) ($r['CQL_FILTER'] ?? ''), 'BBOX(geometry,') && str_ends_with($r['CQL_FILTER'], ",'EPSG:4326')")
        && ! isset($r['startIndex']) && (int) $r['maxFeatures'] === 1000);
    \Illuminate\Support\Carbon::setTestNow();
});

it('mantém a operação ligada ao CAR com a gleba fora do polígono, marcada', function () {
    $car = fixtureMapaRural('sicar-sintetico')['features'][0]['properties']['cod_imovel'];
    $fora = parcelaCredito(9, '520000001', '2022-03-01', glebaCredito(-45.60, -13.70));
    $resultado = consultarMapaRural('sucesso', monitorCredito([], [$fora], [], ['520000001' => operacaoCredito('520000001', 'BANCO DO BRASIL S.A.', 500000.0, '2023-03-01')]), $car);
    $linhas = collect((new MapaPropriedadeFonte)->fichasComprovante($resultado))->firstWhere('titulo', 'Crédito rural com recurso público')['listas'][0]['linhas'];
    expect($resultado['temas']['credito']['total'])->toBe(1)
        ->and($resultado['temas']['credito']['glebas_no_imovel'])->toBe(0)
        ->and($resultado['temas']['credito']['abaixo_resolucao'])->toBeFalse()
        ->and($resultado['temas']['credito']['feicoes'][0])->not->toHaveKey('area_estimativa_ha')
        ->and($linhas[1])->toContain('Gleba fora do polígono deste CAR; o Monitor liga a operação a este CAR');
});

it('nunca diz nenhuma operação com o Monitor do Crédito Rural fora do ar', function () {
    $resultado = consultarMapaRural('indeterminado', ['credito_parcelas' => Http::response('erro', 500)]);
    expect($resultado['resumo']['Crédito rural com recurso público'])->toStartWith('não consultado: MapBiomas fora do ar');
});

it('diz nenhuma operação só com o Monitor do Crédito Rural respondendo', function () {
    expect(consultarMapaRural('sucesso')['resumo']['Crédito rural com recurso público'])->toBe('nenhuma operação com recurso público publicada desde 2019');
});

it('detalha só as dez operações mais recentes e conta o resto', function () {
    $car = fixtureMapaRural('sicar-sintetico')['features'][0]['properties']['cod_imovel'];
    $parcelas = $operacoes = [];
    foreach (range(1, 12) as $i) {
        $ref = (string) (530000000 + $i);
        $parcelas[] = parcelaCredito($i, $ref, sprintf('2020-%02d-01', $i), glebaCredito(-45.769 + $i * 0.0005, -13.899));
        $operacoes[$ref] = operacaoCredito($ref, 'BANCO DO BRASIL S.A.', 1000.0, '2030-01-01');
    }
    $resultado = consultarMapaRural('sucesso', monitorCredito([], $parcelas, [], $operacoes), $car);
    $credito = $resultado['temas']['credito'];
    expect($credito['total'])->toBe(12)
        ->and($credito['operacoes_sem_detalhe'])->toBe(2)
        ->and($credito['feicoes'][0]['data_emissao'])->toBe('2020-12-01')
        ->and($credito['feicoes'][11]['detalhado'])->toBeFalse()
        ->and($credito['valor_total'])->toEqual(10000.0)
        ->and($resultado['resumo']['Crédito rural com recurso público'])->toContain('R$ 10.000,00 nas detalhadas');
    Http::assertSentCount(41 + 10);
});

it('avisa lista parcial quando o retângulo bate no teto de glebas do WFS', function () {
    $glebas = array_fill(0, \App\Services\Consultas\Geo\LeitorCreditoRural::MAX_GLEBAS, glebaCredito(-45.60, -13.70));
    $resultado = consultarMapaRural('indeterminado', monitorCredito($glebas, [], [], []));
    expect($resultado['temas']['credito']['faltantes'])->toBe(['lista parcial: mais de 1000 glebas financiadas no retângulo do imóvel'])
        ->and($resultado['resumo']['Crédito rural com recurso público'])->not->toStartWith('nenhuma');
});

it('não diz nenhuma operação quando sobra gleba no imóvel sem operação ligada', function () {
    $resultado = consultarMapaRural('sucesso', monitorCredito([glebaCredito(-45.769, -13.899)], [], [], []));
    expect($resultado['temas']['credito']['glebas_sem_detalhe'])->toBe(1)
        ->and($resultado['resumo']['Crédito rural com recurso público'])->toBe('1 gleba(s) financiada(s) no imóvel sem operação ligada');
});
