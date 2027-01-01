<?php

use App\Models\User;
use App\Support\Mapas\Coordenada;
use App\Support\Mapas\Geocodificador;
use App\Support\Mapas\PreviaLocalizacao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// 🔴 Estes testes não tocavam banco até o contador de gasto entrar: cada chamada ao Google agora
// grava uma linha em `provedor_custos`. Sem rollback elas ficam COMMITADAS e vazam para o arquivo
// seguinte — 33 linhas herdadas estouravam a franquia do `AdminMapasTest` e o faziam falhar por
// um motivo que nada tinha a ver com ele. Falha assim só aparece na suíte inteira, some no arquivo
// isolado, e é fácil de culpar o ambiente.
uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();

    config([
        'mapas.ativo' => true,
        'mapas.fachada_ativa' => true,
        'mapas.chave_web' => 'CHAVE_WEB_FALSA',
        'mapas.chave_servidor' => 'CHAVE_SERVIDOR_FALSA',
        'mapas.segredo_assinatura' => base64_encode('segredo-de-teste'),
        'mapas.miniatura' => ['largura' => 272, 'altura' => 128],
        'mapas.preview' => ['largura' => 640, 'altura' => 320],
        'mapas.zoom_satelite' => 18,
        'mapas.raio_fachada_metros' => 50,
        'mapas.cache_dias' => 30,
    ]);
});

/** Endereço com número, do jeito que a ficha da RFB entrega. */
function enderecoCompleto(): array
{
    return [
        'tipo_logradouro' => 'AVENIDA',
        'logradouro' => 'BRIGADEIRO FARIA LIMA',
        'numero' => '3477',
        'bairro' => 'ITAIM BIBI',
        'municipio' => 'SAO PAULO',
        'uf' => 'SP',
        'cep' => '04538133',
    ];
}

function respostaGeocode(string $tipo = 'ROOFTOP'): array
{
    return [
        'status' => 'OK',
        'results' => [[
            'geometry' => [
                'location' => ['lat' => -23.586173, 'lng' => -46.682137],
                'location_type' => $tipo,
            ],
        ]],
    ];
}

function respostaPanorama(): array
{
    return [
        'status' => 'OK',
        'pano_id' => 'PANO_TESTE',
        'date' => '2025-05',
        // Câmera na via, alguns metros ao norte do imóvel.
        'location' => ['lat' => -23.586000, 'lng' => -46.682137],
    ];
}

it('não vai à rede ao preparar: o grafo só recebe o token', function () {
    Http::fake();

    $previa = app(PreviaLocalizacao::class)->preparar(enderecoCompleto());

    expect($previa['token'])->toBeString()
        ->and($previa['dados'])->toBeNull();

    // 🔴 A garantia que sustenta o desenho: uma rede de vinte empresas não pode disparar quarenta
    // chamadas antes do primeiro pixel, para prévias que ninguém vai abrir.
    Http::assertNothingSent();
});

it('monta satélite e fachada com a data da captura ao resolver o token', function () {
    Http::fake([
        'maps.googleapis.com/maps/api/geocode/*' => Http::response(respostaGeocode()),
        'maps.googleapis.com/maps/api/streetview/metadata*' => Http::response(respostaPanorama()),
    ]);

    $servico = app(PreviaLocalizacao::class);
    $token = $servico->preparar(enderecoCompleto())['token'];
    $previa = $servico->resolverPorToken($token);

    expect($previa['satelite']['miniatura'])->toContain('maptype=satellite')
        ->and($previa['fachada'])->not->toBeNull()
        // 🔴 Sem o carimbo, uma foto de 2025 se apresenta como o imóvel de hoje dentro de um
        // dossiê. A data vem no mesmo array da URL justamente para a view não poder omiti-la.
        ->and($previa['fachada']['capturada_em_rotulo'])->toBe('05/2025')
        ->and($previa['fachada_ausente'])->toBeNull();
});

it('aponta a câmera para o imóvel, não para a via', function () {
    Http::fake([
        'maps.googleapis.com/maps/api/geocode/*' => Http::response(respostaGeocode()),
        'maps.googleapis.com/maps/api/streetview/metadata*' => Http::response(respostaPanorama()),
    ]);

    $servico = app(PreviaLocalizacao::class);
    $previa = $servico->resolverPorToken($servico->preparar(enderecoCompleto())['token']);

    parse_str(parse_url($previa['fachada']['preview'], PHP_URL_QUERY), $parametros);

    // A câmera está ao NORTE do imóvel, então ela precisa olhar para o sul (~180°). Sem `heading`
    // a Street View aponta para onde o carro seguia — foi assim que um panorama da Paulista
    // devolveu o interior de um túnel como se fosse a fachada da empresa.
    expect((float) $parametros['heading'])->toBeGreaterThan(170.0)
        ->and((float) $parametros['heading'])->toBeLessThan(190.0);
});

it('não mostra fachada quando a coordenada é só o centro do CEP', function () {
    Http::fake([
        // Sem número, o CEP responde primeiro e a precisão é do centro da região.
        'brasilapi.com.br/*' => Http::response([
            'location' => ['coordinates' => ['latitude' => '-23.5475', 'longitude' => '-46.63611']],
        ]),
        'maps.googleapis.com/*' => Http::response(['status' => 'ZERO_RESULTS']),
    ]);

    $endereco = enderecoCompleto();
    $endereco['numero'] = '';

    $servico = app(PreviaLocalizacao::class);
    $previa = $servico->resolverPorToken($servico->preparar($endereco)['token']);

    // O satélite continua útil (o telhado situa a quadra), mas a fachada seria a casa errada.
    expect($previa['satelite'])->not->toBeNull()
        ->and($previa['fachada'])->toBeNull()
        ->and($previa['fachada_ausente'])->toBe('endereco_impreciso');

    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/streetview'));
});

it('distingue rua sem cobertura de prévia ainda não carregada', function () {
    Http::fake([
        'maps.googleapis.com/maps/api/geocode/*' => Http::response(respostaGeocode()),
        'maps.googleapis.com/maps/api/streetview/metadata*' => Http::response(['status' => 'ZERO_RESULTS']),
    ]);

    $servico = app(PreviaLocalizacao::class);
    $previa = $servico->resolverPorToken($servico->preparar(enderecoCompleto())['token']);

    // Marcar "sem cobertura" numa passagem que nem chegou a perguntar congelaria na tela um
    // veredito que nunca foi verificado.
    expect($previa['fachada_ausente'])->toBe('sem_cobertura');
});

it('assina a URL para quem copiar a chave do HTML não conseguir montar outra requisição', function () {
    Http::fake([
        'maps.googleapis.com/maps/api/geocode/*' => Http::response(respostaGeocode()),
        'maps.googleapis.com/maps/api/streetview/metadata*' => Http::response(respostaPanorama()),
    ]);

    $servico = app(PreviaLocalizacao::class);
    $previa = $servico->resolverPorToken($servico->preparar(enderecoCompleto())['token']);

    expect($previa['satelite']['preview'])->toContain('signature=')
        ->and($previa['fachada']['preview'])->toContain('signature=')
        // O Embed API recusa o parâmetro de assinatura; a trava dele é só o referrer.
        ->and($previa['fachada']['incorporavel'])->not->toContain('signature=');
});

it('devolve nulo quando o recurso está desligado', function () {
    config(['mapas.ativo' => false]);
    Http::fake();

    expect(app(PreviaLocalizacao::class)->preparar(enderecoCompleto()))->toBeNull();

    Http::assertNothingSent();
});

it('não geocodifica endereço que só tem município e UF', function () {
    Http::fake();

    $coordenada = app(Geocodificador::class)->resolver(['municipio' => 'SAO PAULO', 'uf' => 'SP']);

    // O centro da cidade apresentado como "o endereço da empresa" é pior que imagem nenhuma.
    expect($coordenada)->toBeNull();
    Http::assertNothingSent();
});

it('ignora o objeto location vazio da BrasilAPI em vez de cair no golfo da Guiné', function () {
    Http::fake([
        'brasilapi.com.br/*' => Http::response(['location' => ['type' => 'Point', 'coordinates' => []]]),
    ]);

    $coordenada = app(Geocodificador::class)->resolver(['cep' => '69900024']);

    expect($coordenada)->toBeNull();
});

it('classifica a precisão do Google pelo location_type', function () {
    Http::fake([
        'maps.googleapis.com/maps/api/geocode/*' => Http::response(respostaGeocode('GEOMETRIC_CENTER')),
    ]);

    $coordenada = app(Geocodificador::class)->resolver(enderecoCompleto());

    expect($coordenada->precisao)->toBe(Coordenada::PRECISAO_APROXIMADA)
        ->and($coordenada->ehPrecisaParaFachada())->toBeFalse();
});

it('não manda o CEP na linha quando o endereço tem número', function () {
    Http::fake(['maps.googleapis.com/maps/api/geocode/*' => Http::response(respostaGeocode())]);

    app(Geocodificador::class)->resolver(enderecoCompleto());

    // 🔴 Medido na origem em 2026-08-25: "Av. Brig. Faria Lima, 3477, Itaim Bibi, São Paulo, SP"
    // devolve ROOFTOP, e a MESMA linha com o CEP no fim cai para GEOMETRIC_CENTER — o Google passa
    // a casar a região postal em vez da casa, e GEOMETRIC_CENTER é a precisão que barra a fachada.
    Http::assertSent(function ($request) {
        return ! str_contains($request['address'], '04538133')
            && str_contains($request['address'], '3477');
    });
});

it('mantém o CEP na linha quando não há número, porque aí é ele que estreita a região', function () {
    Http::fake([
        'brasilapi.com.br/*' => Http::response(['location' => ['coordinates' => []]]),
        'maps.googleapis.com/maps/api/geocode/*' => Http::response(respostaGeocode()),
    ]);

    $endereco = enderecoCompleto();
    $endereco['numero'] = '';

    app(Geocodificador::class)->resolver($endereco);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/geocode/')
        && str_contains($request['address'], '04538133'));
});

it('pede o metadado do Street View com a chave web, não com a de servidor', function () {
    Http::fake([
        'maps.googleapis.com/maps/api/geocode/*' => Http::response(respostaGeocode()),
        'maps.googleapis.com/maps/api/streetview/metadata*' => Http::response(respostaPanorama()),
    ]);

    $servico = app(PreviaLocalizacao::class);
    $servico->resolverPorToken($servico->preparar(enderecoCompleto())['token']);

    // ⚠️ A chave de servidor é restrita ao Geocoding — a única API que exige chave sem referrer.
    // Pedir Street View com ela devolve "This API key is not authorized to use this service or
    // API", e a fachada sumia com a mensagem errada `sem_cobertura`. A chave web responde a
    // chamada de servidor porque o referrer só é cobrado nos endpoints de IMAGEM.
    Http::assertSent(fn ($request) => str_contains($request->url(), '/streetview/metadata')
        && $request['key'] === 'CHAVE_WEB_FALSA');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/geocode/')
        && $request['key'] === 'CHAVE_SERVIDOR_FALSA');
});

it('não reconsulta endereço que a origem já disse não conhecer', function () {
    Http::fake(['maps.googleapis.com/maps/api/geocode/*' => Http::response(['status' => 'ZERO_RESULTS'])]);

    $endereco = ['logradouro' => 'RUA INEXISTENTE', 'numero' => '1', 'municipio' => 'X', 'uf' => 'SP'];

    app(Geocodificador::class)->resolver($endereco);
    app(Geocodificador::class)->resolver($endereco);
    app(Geocodificador::class)->resolver($endereco);

    // 🔴 `Cache::remember` NÃO guarda `null`: relê, acha nulo e roda o callback de novo. Medido em
    // 2026-08-25, o mesmo endereço irresolúvel gerava 3 chamadas — cota do Google queimada para
    // sempre justamente onde ela nunca vai produzir resultado. A ausência é cacheável.
    $chamadas = 0;
    Http::assertSent(function () use (&$chamadas) {
        $chamadas++;

        return true;
    });

    expect($chamadas)->toBe(1);
});

it('não reconsulta rua que já se sabe sem panorama', function () {
    Http::fake([
        'maps.googleapis.com/maps/api/geocode/*' => Http::response(respostaGeocode()),
        'maps.googleapis.com/maps/api/streetview/metadata*' => Http::response(['status' => 'ZERO_RESULTS']),
    ]);

    $servico = app(PreviaLocalizacao::class);
    $token = $servico->preparar(enderecoCompleto())['token'];

    $servico->resolverPorToken($token);
    $servico->resolverPorToken($token);

    $metadados = 0;
    Http::assertSent(function ($request) use (&$metadados) {
        if (str_contains($request->url(), '/streetview/metadata')) {
            $metadados++;
        }

        return true;
    });

    expect($metadados)->toBe(1);
});

it('sobrevive a metadado antigo em cache, sem a posição da câmera', function () {
    Http::fake(['maps.googleapis.com/maps/api/geocode/*' => Http::response(respostaGeocode())]);

    // Formato anterior à correção do `heading`: só pano_id e data, sem lat/lng. Uma linha assim
    // fica viva no cache por até 30 dias depois de um deploy — acessar `$meta['lat']` direto
    // derrubaria a prévia com "Undefined array key".
    Cache::put(
        'mapas:streetview:'.sha1('-23.586173,-46.682137'),
        ['pano_id' => 'PANO_ANTIGO', 'data' => '2020-01'],
        now()->addDay(),
    );

    $servico = app(PreviaLocalizacao::class);
    $previa = $servico->resolverPorToken($servico->preparar(enderecoCompleto())['token']);

    expect($previa['fachada']['capturada_em_rotulo'])->toBe('01/2020');
});

it('só abre a localização de uma ficha da conta e só busca a fachada mediante pedido', function () {
    Http::preventStrayRequests();
    Http::fake([
        'maps.googleapis.com/maps/api/geocode/*' => Http::response(respostaGeocode()),
        'maps.googleapis.com/maps/api/streetview/metadata*' => Http::response(respostaPanorama()),
    ]);

    $titular = User::factory()->create(['perfil' => User::PERFIL_ESTUDIO]);
    $outraConta = User::factory()->create(['perfil' => User::PERFIL_ESTUDIO]);
    $id = DB::table('pessoas')->insertGetId([
        'user_id' => $titular->id, 'documento' => '52998224725', 'nome' => 'Marina Prado',
    ]);
    $token = app(PreviaLocalizacao::class)->preparar(enderecoCompleto())['token'];
    $url = '/app/investigacao/estudio/perfil/'.$id.'/localizacao/'.$token;

    $this->actingAs($outraConta)->getJson($url.'?fachada=1')->assertNotFound();
    Http::assertNothingSent();

    $this->actingAs($titular)->getJson($url)->assertOk()
        ->assertJsonPath('fachada', null)->assertJsonPath('fachada_ausente', null)
        ->assertJsonStructure(['satelite' => ['preview']]);
    Http::assertNotSent(fn ($pedido) => str_contains($pedido->url(), '/streetview/'));

    $this->getJson($url.'?fachada=1')->assertOk()
        ->assertJsonPath('fachada.capturada_em_rotulo', '05/2025')
        ->assertJsonStructure(['fachada' => ['preview']]);
    Http::assertSent(fn ($pedido) => str_contains($pedido->url(), '/streetview/metadata'));

    $this->getJson($url)->assertOk()->assertJsonPath('fachada', null);
});
