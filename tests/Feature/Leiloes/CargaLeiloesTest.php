<?php

use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Leiloes\ColetaRecusada;
use App\Services\Leiloes\FonteLeiloes;
use App\Services\Leiloes\LeiloesAbertos;
use App\Services\Leiloes\NavegadorLeiloes;
use App\Services\Leiloes\PosicaoGeoSampa;
use App\Services\Leiloes\ReferenciaLeilao;
use App\Services\Leiloes\SincronizacaoLeiloes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(now()->setDate(2027, 1, 1)->setTime(12, 0));
    $banco = config('database.connections.pgsql.database');
    if (! preg_match('/(^|_)test(_|$)/', $banco)) {
        throw new RuntimeException('Banco de teste obrigatório.');
    }
    $schema = 'leiloes_t'.bin2hex(random_bytes(5));
    config([
        'database.connections.rfb' => ['search_path' => $schema, 'url' => null] + config('database.connections.pgsql'),
        'leiloes.fontes.mega.minimo' => 1, 'leiloes.fontes.zuk.minimo' => 1,
        'leiloes.queda_maxima' => 0.5, 'leiloes.geosampa.url' => 'https://geo.test/wfs',
        'leiloes.rua.minimo' => 5, 'leiloes.rua.faixa' => [0.75, 1.33], 'cache.default' => 'array',
        'vendas_itbi.minimo_vendas' => 3, 'vendas_itbi.meses' => 12,
    ]);
    DB::purge('rfb');
    $db = DB::connection('rfb');
    expect($db->selectOne('select current_database() as banco')->banco)->toBe($banco);
    $db->statement("create schema {$schema}");
    $this->schemaLeiloes = $schema;
    (require base_path('database/migrations-rfb/2026_08_18_190000_criar_base_rfb.php'))->upListasPublicas();
});

afterEach(function () {
    if (isset($this->schemaLeiloes)) {
        DB::connection('rfb')->statement("drop schema {$this->schemaLeiloes} cascade");
        DB::purge('rfb');
    }
});

function anuncioLeilao(string $codigo = 'J1'): array
{
    return [
        'codigo' => $codigo, 'url' => 'https://www.megaleiloes.com.br/imovel/'.$codigo,
        'titulo' => 'Apartamento em Bairro Azul', 'tipo' => 'apartamento', 'modalidade' => 'judicial',
        'logradouro' => 'Avenida Céu Azul', 'numero' => '76', 'complemento' => 'apto 51',
        'bairro' => 'Bairro Azul', 'cep' => '01234000', 'contribuinte' => '00200300456',
        'area_privativa' => 70.0, 'area_total' => 100.0, 'area_terreno' => null,
        'datas' => [
            ['ordem' => 1, 'data' => '2026-12-30T14:00:00-03:00', 'valor' => 510000.0],
            ['ordem' => 2, 'data' => '2027-01-02T14:00:00-03:00', 'valor' => 350000.0, 'email' => 'teste@example.test'],
        ],
        'avaliacao' => 520000.0, 'ocupacao' => null, 'alertas' => [],
        'autor' => 'Pessoa Fictícia', 'cpf' => '00000000000', 'html' => '<p>reservado</p>',
    ];
}

class FonteFicticiaLeiloes implements FonteLeiloes
{
    public function __construct(public array $registros, private string $fonte = 'mega') {}

    public function chave(): string
    {
        return $this->fonte;
    }

    public function nome(): string
    {
        return 'Leiloeiro de teste';
    }

    public function listar(NavegadorLeiloes $nav): array
    {
        return array_map(fn ($id) => 'https://www.megaleiloes.com.br/imovel/'.$id, array_keys($this->registros));
    }

    public function ler(string $html, string $url): ?array
    {
        $registro = $this->registros[basename($url)];

        return $registro instanceof Throwable ? throw $registro : $registro;
    }
}

function loteLeilao(array $propriedades = [], float $lon = -46.6, float $lat = -23.5, bool $multi = false): array
{
    $poligono = [[[$lon, $lat], [$lon + 0.002, $lat], [$lon + 0.002, $lat + 0.002], [$lon, $lat]]];

    return [
        'properties' => $propriedades + ['cd_setor_fiscal' => '002', 'cd_quadra_fiscal' => '003',
            'cd_lote' => '0045', 'nm_logradouro_completo' => 'AV CEU AZUL', 'cd_numero_porta' => '76'],
        'geometry' => ['type' => $multi ? 'MultiPolygon' : 'Polygon', 'coordinates' => $multi ? [$poligono] : $poligono],
    ];
}

function camadaLeiloes(array $lotes): array
{
    return ['type' => 'FeatureCollection', 'features' => $lotes];
}

it('procura o lote exato pelo SQL com ou sem dígito e respeita a ordem longitude, latitude', function (string $sql) {
    Http::fake(['geo.test/*' => Http::response(camadaLeiloes([loteLeilao(multi: true)]))]);
    $p = app(PosicaoGeoSampa::class)->localizar(['contribuinte' => $sql] + anuncioLeilao());
    expect($p['posicao'])->toBe('lote')->and($p['lat'])->toEqualWithDelta(-23.499, 0.00001)
        ->and($p['lon'])->toEqualWithDelta(-46.599, 0.00001);
    Http::assertSent(function ($request) {
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $q);

        return $request->method() === 'GET' && $q['typeNames'] === 'geoportal:lote_cidadao'
            && $q['srsName'] === 'EPSG:4326' && $q['version'] === '2.0.0'
            && $q['cql_filter'] === "cd_setor_fiscal='002' AND cd_quadra_fiscal='003' AND cd_lote='0045'";
    });
})->with(['00200300456', '0020030045']);

it('na quadra prefere a porta da mesma rua e senão calcula o centro', function (string $numero, string $precisao, float $lon) {
    Http::fakeSequence()->push(camadaLeiloes([]))->push(camadaLeiloes([
        loteLeilao(['nm_logradouro_completo' => 'R OUTRA'], -46.8), loteLeilao(),
    ]));
    $p = app(PosicaoGeoSampa::class)->localizar(['numero' => $numero] + anuncioLeilao());
    expect($p['posicao'])->toBe($precisao)->and($p['lon'])->toEqualWithDelta($lon, 0.00001);
    Http::assertSentCount(2);
})->with([['76', 'lote', -46.599], ['12', 'quadra', -46.699]]);

it('sem SQL escapa o literal e recusa portas em quadras distintas', function (bool $ambigua) {
    Http::fake(['*' => Http::response(camadaLeiloes([loteLeilao(['nm_logradouro_completo' => "R D'AGUA"]), loteLeilao(['nm_logradouro_completo' => "R D'AGUA", 'cd_quadra_fiscal' => $ambigua ? '009' : '003'])]))]);
    $p = app(PosicaoGeoSampa::class)->localizar(['contribuinte' => null, 'logradouro' => "Rua D'Água"] + anuncioLeilao());
    expect($p['posicao'] ?? null)->toBe($ambigua ? null : 'lote');
    Http::assertSent(fn ($request) => str_contains(urldecode($request->url()), "nm_logradouro_completo LIKE '%D''AGUA'"));
})->with([true, false]);

it('descarta coordenada fora da capital e erro em HTTP 200', function () {
    Http::fakeSequence()->push(camadaLeiloes([loteLeilao(lat: -22.5)]))->push('<ows:ExceptionReport/>');
    $geo = app(PosicaoGeoSampa::class);
    expect($geo->localizar(anuncioLeilao()))->toBeNull()->and($geo->localizar(anuncioLeilao()))->toBeNull();
    Http::assertSentCount(2);
});

it('estima pelo prédio com CEP único e pela rua com cinco vendas comparáveis', function () {
    $db = DB::connection('rfb');
    $db->statement('create table lista_itbi_sao_paulo (id serial, data date, valor numeric, area numeric, cep text, numero text, logradouro text, bairro text)');
    $db->table('lista_publica_carga')->insert(['lista' => 'itbi_sao_paulo', 'tabela' => 'vendas', 'iniciada_em' => now(),
        'terminada_em' => now(), 'versao' => '2026-12-21']);
    $venda = ['data' => '2026-12-20', 'area' => 100, 'cep' => '01234000', 'numero' => '76', 'logradouro' => 'AV CEU AZUL', 'bairro' => 'AZUL'];
    foreach ([480000, 500000, 520000] as $valor) {
        $db->table('lista_itbi_sao_paulo')->insert(['valor' => $valor] + $venda);
    }
    $ref = app(ReferenciaLeilao::class);
    $ap = anuncioLeilao();
    expect($ref->calcular(['cep' => null] + $ap))->toMatchArray(['nivel' => 'predio', 'valor' => 500000.0, 'vendas' => 3])
        ->and($ref->calcular(['numero' => '77'] + $ap))->toBeNull();
    foreach ([['valor' => 550000], ['valor' => 600000], ['valor' => 900000, 'area' => 80], ['valor' => 100000, 'data' => '2025-12-28']] as $outra) {
        $db->table('lista_itbi_sao_paulo')->insert($outra + ['numero' => '99'] + $venda);
    }
    expect($ref->calcular(['numero' => '77'] + $ap))->toMatchArray(['nivel' => 'rua', 'valor_m2' => 5200.0,
        'valor' => 520000.0, 'minimo' => 390000.0, 'maximo' => 692000.0, 'vendas' => 5, 'dados_ate' => '2026-12-21']);
    $db->table('lista_itbi_sao_paulo')->insert(['cep' => '01234001', 'valor' => 450000] + $venda);
    expect($ref->calcular(['cep' => null] + $ap))->toBeNull()
        ->and($ref->calcular(['area_total' => null, 'area_privativa' => null] + $ap))->toBeNull()
        ->and($ref->calcular(['tipo' => 'casa'] + $ap))->toBeNull();
    foreach (['parte_ideal', 'nua_propriedade', 'usufruto', 'direitos'] as $alerta) {
        expect($ref->calcular(['alertas' => [$alerta]] + $ap))->toBeNull();
    }
});

it('só com a área privativa, estima pelos apartamentos do prédio de tamanho compatível', function () {
    $db = DB::connection('rfb');
    $db->statement('create table lista_itbi_sao_paulo (id serial, data date, valor numeric, area numeric, cep text, numero text, logradouro text, bairro text)');
    $db->table('lista_publica_carga')->insert(['lista' => 'itbi_sao_paulo', 'tabela' => 'vendas', 'iniciada_em' => now(), 'terminada_em' => now(), 'versao' => '2026-12-21']);
    $venda = ['data' => '2026-12-20', 'cep' => '01234000', 'numero' => '76', 'logradouro' => 'AV CEU AZUL', 'bairro' => 'AZUL'];
    // Privativa de 50 m²: o esperado é perto de 80. Os de 102 m² cabem no limite, mas são outro tamanho.
    foreach ([[78, 400000], [80, 420000], [102, 700000], [102, 710000], [102, 720000], [200, 90000]] as [$area, $valor]) {
        $db->table('lista_itbi_sao_paulo')->insert(compact('area', 'valor') + $venda);
    }
    $ref = app(ReferenciaLeilao::class);
    $ap = ['area_total' => null, 'area_privativa' => 50.0] + anuncioLeilao();
    expect($ref->calcular($ap))->toBeNull();

    $db->table('lista_itbi_sao_paulo')->insert(['area' => 82, 'valor' => 440000, 'data' => '2025-06-20'] + $venda);
    $esperado = ['nivel' => 'predio_area_estimada', 'valor' => 420000.0, 'minimo' => 315000.0, 'maximo' => 559000.0, 'vendas' => 3, 'dados_ate' => '2026-12-21'];
    expect($ref->calcular($ap))->toMatchArray($esperado)
        ->and($ref->calcular(['cep' => '01234999'] + $ap))->toMatchArray($esperado)
        ->and($ref->calcular(['area_total' => 50.0] + $ap))->toMatchArray($esperado)
        ->and($ref->calcular(['area_privativa' => 29.0] + $ap))->toBeNull()
        ->and($ref->calcular(['area_privativa' => 121.0] + $ap))->toBeNull()
        ->and($ref->calcular(['tipo' => 'casa'] + $ap))->toBeNull()
        ->and($ref->calcular(['alertas' => ['direitos']] + $ap))->toBeNull()
        ->and($ref->calcular(['area_total' => 300.0] + $ap))->toBeNull();
});

it('usa 24 meses do prédio antes de recorrer à rua', function () {
    $db = DB::connection('rfb');
    $db->statement('create table lista_itbi_sao_paulo (id serial, data date, valor numeric, area numeric, cep text, numero text, logradouro text, bairro text)');
    $db->table('lista_publica_carga')->insert(['lista' => 'itbi_sao_paulo', 'tabela' => 'vendas', 'iniciada_em' => now(), 'terminada_em' => now(), 'versao' => '2026-12-21']);
    $venda = ['area' => 100, 'cep' => '01234000', 'logradouro' => 'AV CEU AZUL', 'bairro' => 'AZUL'];
    foreach (range(1, 5) as $i) {
        $db->table('lista_itbi_sao_paulo')->insert(['numero' => '99', 'valor' => 900000, 'data' => '2026-12-20'] + $venda);
    }
    $ref = app(ReferenciaLeilao::class);
    expect($ref->calcular(anuncioLeilao()))->toMatchArray(['nivel' => 'rua', 'valor' => 900000.0, 'meses' => 12]);

    foreach ([['2026-12-20', 480000], ['2025-06-20', 500000], ['2025-03-20', 520000], ['2024-06-20', 100000]] as [$data, $valor]) {
        $db->table('lista_itbi_sao_paulo')->insert(['numero' => '76', 'valor' => $valor, 'data' => $data] + $venda);
    }
    expect($ref->calcular(anuncioLeilao()))->toMatchArray(['nivel' => 'predio', 'valor' => 500000.0, 'minimo' => 375000.0, 'maximo' => 665000.0, 'vendas' => 3, 'meses' => 24]);

    foreach ([510000, 530000] as $valor) {
        $db->table('lista_itbi_sao_paulo')->insert(['numero' => '76', 'valor' => $valor, 'data' => '2026-12-20'] + $venda);
    }
    expect($ref->calcular(anuncioLeilao()))->toMatchArray(['nivel' => 'predio', 'valor' => 510000.0, 'vendas' => 3, 'meses' => 12]);
});

function sincronizarLeiloesTeste(array $registros): array
{
    return app(SincronizacaoLeiloes::class)->executar(new FonteFicticiaLeiloes($registros), new NavegadorLeiloes('mega'));
}

it('troca a publicação, reaproveita a posição e mantém a última carga boa nas falhas', function () {
    Http::fake([
        'geo.test/*' => Http::response(camadaLeiloes([loteLeilao()])),
        'www.megaleiloes.com.br/*' => Http::response('<html></html>'),
    ]);
    $db = DB::connection('rfb');
    $cinco = [];
    foreach (range(1, 5) as $i) {
        $cinco["J{$i}"] = anuncioLeilao("J{$i}");
    }
    $r = sincronizarLeiloesTeste($cinco);
    expect($r['linhas'])->toBe(5)->and(strlen($r['versao']))->toBe(20);
    $this->travel(1)->days();
    $cinco['J5'] = new RuntimeException('Página inesperada com conteúdo reservado');
    $avisos = Log::spy();
    expect(sincronizarLeiloesTeste($cinco))->toMatchArray(['linhas' => 4, 'erros' => 1]);
    $avisos->shouldHaveReceived('warning')->once()->with('Leilão não lido.', Mockery::on(fn ($c) => $c['fonte'] === 'mega' && $c['motivo'] === 'Página inesperada com conteúdo reservado'));
    Http::assertSentCount(11);
    expect($db->table('lista_leiloes_mega')->count())->toBe(4)
        ->and($db->select("select tablename from pg_tables where schemaname = current_schema() and tablename like 'lista_leiloes_mega_c%'"))->toHaveCount(1);
    $cinco['J4'] = new RuntimeException('Formato mudou');
    expect(fn () => sincronizarLeiloesTeste($cinco))->toThrow(RuntimeException::class, '2 erros')
        ->and(fn () => sincronizarLeiloesTeste(['J1' => anuncioLeilao()]))->toThrow(RuntimeException::class, '1 anúncios');
    config(['leiloes.fontes.mega.minimo' => 3]);
    expect(fn () => sincronizarLeiloesTeste(array_slice($cinco, 0, 2)))->toThrow(RuntimeException::class)
        ->and(fn () => sincronizarLeiloesTeste(['J1' => new ColetaRecusada('reservado')]))->toThrow(RuntimeException::class, 'recusada')
        ->and($db->table('lista_leiloes_mega')->count())->toBe(4)
        ->and($db->table('lista_publica_carga')->whereNotNull('erro')->count())->toBe(4)
        ->and($db->table('lista_publica_carga')->where('erro', 'like', '%reservado%')->count())->toBe(0);
});

it('publica sem mapa quando o GeoSampa falha e consulta de novo no dia seguinte', function () {
    Http::fake([
        'www.megaleiloes.com.br/*' => Http::response('<html></html>'),
        'geo.test/*' => Http::sequence()->pushStatus(503)->push(camadaLeiloes([loteLeilao()])),
    ]);
    sincronizarLeiloesTeste(['J1' => anuncioLeilao()]);
    expect(app(LeiloesAbertos::class)->saoPaulo()['leiloes'][0]['posicao'])->toBeNull();
    $this->travel(1)->days();
    sincronizarLeiloesTeste(['J1' => anuncioLeilao()]);
    expect(app(LeiloesAbertos::class)->saoPaulo()['leiloes'][0]['posicao'])->toBe('lote');
    Http::assertSentCount(4);
});

it('refaz a posição ao mudar o endereço ou o contribuinte', function () {
    Http::fake([
        'www.megaleiloes.com.br/*' => Http::response('<html></html>'),
        'geo.test/*' => Http::response(camadaLeiloes([loteLeilao()])),
    ]);
    $imovel = anuncioLeilao();
    sincronizarLeiloesTeste(['J1' => $imovel]);
    $imovel['numero'] = '77';
    sincronizarLeiloesTeste(['J1' => $imovel]);
    $imovel['contribuinte'] = '00200300678';
    sincronizarLeiloesTeste(['J1' => $imovel]);
    Http::assertSentCount(6);
});

it('continua na segunda fonte após recusa da primeira e sinaliza falha no comando', function () {
    Http::fake([
        'www.megaleiloes.com.br/imovel/bloqueio' => Http::response('', 429),
        'www.megaleiloes.com.br/*' => Http::response('<html></html>'),
        'geo.test/*' => Http::response(camadaLeiloes([loteLeilao()])),
    ]);
    config(['leiloes.fontes.zuk.hosts' => ['www.megaleiloes.com.br']]);
    app()->instance(config('leiloes.fontes.mega.classe'), new FonteFicticiaLeiloes(['bloqueio' => null, 'outro' => anuncioLeilao()]));
    app()->instance(config('leiloes.fontes.zuk.classe'), new FonteFicticiaLeiloes(['J1' => anuncioLeilao()], 'zuk'));
    $this->artisan('leiloes:sync', ['fonte' => ['mega', 'zuk']])->assertExitCode(1);
    expect(app(LeiloesAbertos::class)->saoPaulo()['leiloes'][0]['id'])->toBe('zuk-J1');
    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/outro'));
});

function acessoLeiloes(array $escopos = ['consultas:todas'], bool $listada = true, bool $isenta = true): array
{
    Bus::fake();
    $owner = User::factory()->create(['credits' => 0]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $texto = app(TokenApiService::class)->emitir($conta->refresh(), $owner, 'Ficha', ['consultas:todas'])['texto'];
    $conta->tokens()->latest('id')->first()->forceFill(['abilities' => $escopos])->save();
    config(['api.relatorios.contas' => $listada ? [$conta->id] : [], 'api.relatorios.isentas' => $isenta ? [$conta->id] : []]);

    return ['Authorization' => 'Bearer '.$texto];
}

it('exige a conta parceira isenta e o escopo de todas as consultas', function () {
    $rota = '/v1/leiloes/sao-paulo';
    $this->getJson($rota, acessoLeiloes(['consultas:cndt']))->assertForbidden();
    app('auth')->forgetGuards();
    $this->getJson($rota, acessoLeiloes(listada: false))->assertForbidden();
    app('auth')->forgetGuards();
    $this->getJson($rota, acessoLeiloes(isenta: false))->assertForbidden();
});

it('entrega o mapa sem cobrança, exclui campos privados e filtra cada praça no instante da leitura', function () {
    Http::fake([
        'www.megaleiloes.com.br/*' => Http::response('<html></html>'),
        'geo.test/*' => Http::response(camadaLeiloes([loteLeilao()])),
    ]);
    $rota = '/v1/leiloes/sao-paulo';
    $h = acessoLeiloes();
    $this->getJson($rota, $h)->assertOk()->assertJsonPath('data.atualizado_em', null)
        ->assertJsonPath('data.leiloes', [])->assertJsonPath('data.fontes', []);
    $r = sincronizarLeiloesTeste(['J1' => ['fotos' => ['https://cdn1.megaleiloes.com.br/batches/1/a.jpg']] + anuncioLeilao()]);
    $resposta = $this->getJson($rota, $h)->assertOk()->assertJsonPath('header.billable', false)
        ->assertJsonPath('data.atualizado_em', $r['versao'])->assertJsonPath('data.fontes.0.total', 1)
        ->assertJsonPath('data.leiloes.0.id', 'mega-J1')->assertJsonPath('data.leiloes.0.area_tipo', 'privativa')
        ->assertJsonPath('data.leiloes.0.posicao', 'lote')->assertJsonCount(1, 'data.leiloes.0.datas')
        ->assertJsonPath('data.leiloes.0.datas.0.ordem', 2)
        ->assertJsonPath('data.leiloes.0.fotos', ['https://cdn1.megaleiloes.com.br/batches/1/a.jpg']);
    $gravado = DB::connection('rfb')->table('lista_leiloes_mega')->value('dados');
    foreach (['Pessoa Fictícia', '00000000000', 'reservado', '00200300456', 'contribuinte', 'cpf', 'html', 'teste@example.test'] as $proibido) {
        expect($resposta->getContent())->not->toContain($proibido)->and($gravado)->not->toContain($proibido);
    }
    $this->travel(2)->days();
    $this->getJson($rota, $h)->assertOk()->assertJsonPath('data.leiloes', [])
        ->assertJsonPath('data.fontes.0.total', 0)->assertJsonPath('data.atualizado_em', $r['versao']);
});

it('compara a rua como a prefeitura abrevia', function (string $anuncio, string $prefeitura) {
    expect(PosicaoGeoSampa::logradouro($anuncio))->toBe(PosicaoGeoSampa::logradouro($prefeitura));
})->with([
    ['Rua Doutor Zuquim', 'R DR ZUQUIM'], ['Alameda Barão de Limeira', 'AL BR DE LIMEIRA'], ['Rua Conselheiro Nébias', 'R CONS NEBIAS'], ['Rua Gal. Osório', 'R GAL OSORIO'],
    ['Avenida Nossa Senhora da Assunção', 'AV NSRA DA ASSUNCAO'], ['Rua Padre Landell de Moura', 'R PDE LANDELL DE MOURA'], ['Avenida São Gabriel', 'AV S GABRIEL'],
]);

it('sem a porta na camada marca a vizinha da mesma rua como aproximada', function (array $vizinhas, ?float $lon) {
    Http::fakeSequence()->push(camadaLeiloes([]))->push(camadaLeiloes($vizinhas));
    $p = app(PosicaoGeoSampa::class)->localizar(['contribuinte' => null] + anuncioLeilao());
    if ($lon === null) {
        expect($p)->toBeNull();
    } else {
        expect($p['posicao'])->toBe('quadra')->and($p['lon'])->toEqualWithDelta($lon, 0.00001);
    }
    Http::assertSentCount(2);
})->with([
    'a mais próxima' => [[loteLeilao(['cd_numero_porta' => '120'], -46.7), loteLeilao(['cd_numero_porta' => '80'])], -46.599],
    'rua homônima em outro setor' => [[loteLeilao(['cd_numero_porta' => '80']), loteLeilao(['cd_numero_porta' => '90', 'cd_setor_fiscal' => '150'])], null],
    'nenhuma' => [[], null],
]);
