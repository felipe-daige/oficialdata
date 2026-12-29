<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\ListasPublicas\BuscaListasPublicas;
use App\Services\ListasPublicas\SincronizacaoListasPublicas;
use App\Services\Relatorios\Conhecer\ListasConhecer;
use App\Services\Relatorios\LeitorResultados;
use App\Support\Consultas\CustoFonte;
use App\Support\FonteSemVeredito;
use App\Support\Mail\VereditoFonte;
use App\Support\Pdf\ResultadoFonte;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Carga das listas PEP, UE e Reino Unido contra um Postgres DE VERDADE. Pessoas e CPFs fictícios.
 *
 * 🔴 No contêiner de teste a conexão `rfb` aponta para o banco `rfb` de PRODUÇÃO. Cada teste a
 * redireciona para um schema descartável dentro do banco de teste, com a mesma trava da PGFN.
 */
const CABECALHO_PEP = 'CPF;Nome_PEP;Sigla_Função;Descrição_Função;Nível_Função;Nome_Órgão;Data_Início_Exercício;Data_Fim_Exercício;Data_Fim_Carência';

/** Zip da CGU como o portal publica: um CSV `{AAAAMM}_PEP.csv` em Latin-1. */
function zipPepFicticio(string $competencia, array $linhas, string $cabecalho = CABECALHO_PEP): string
{
    $arquivo = tempnam(sys_get_temp_dir(), 'pep');
    $zip = new ZipArchive;
    $zip->open($arquivo, ZipArchive::OVERWRITE);
    $zip->addFromString("{$competencia}_PEP.csv", mb_convert_encoding(implode("\r\n", [$cabecalho, ...$linhas])."\r\n", 'ISO-8859-1', 'UTF-8'));
    $zip->close();
    $bytes = file_get_contents($arquivo);
    unlink($arquivo);

    return $bytes;
}

function linhasPepFicticias(): array
{
    return [
        '"***.991.243-**";"AARAO FICTICIO NETO";"VER";"VEREADOR";"";"CIDADE FICTÍCIA-MA";"01/01/2025";"31/12/2028";"31/12/2033"',
        '"***.102.938-**";"(CUMULATIVAMENTE) ÉRICA INVENTADA DE TESTE";"SEC";"SECRETÁRIO MUNICIPAL";"";"ÓRGÃO; DE TESTE";"02/03/2024";"Não informada";"Não informada"',
        '"***.564.738-**";"BELTRANO IMAGINARIO";"PREF";"PREFEITO";"";"CIDADE FICTÍCIA-PI";"Não informada";"Não informada";"Não informada"',
        '"***.000.111-**";"SICRANA DE MENTIRA";"DEP";"DEPUTADO";"";"ASSEMBLEIA FICTÍCIA";"15/02/2019";"31/01/2023";"31/01/2028"',
    ];
}

/** Recorte do formato real da UE ou do Reino Unido, com nomes fictícios. */
function xmlFicticio(string $lista): string
{
    return file_get_contents(base_path("tests/Fixtures/ListasPublicas/{$lista}.xml"));
}

/** @return list<array{origem_id:string, nome:string, documento:?string, dados:array<string,mixed>}> */
function linhasDaView(string $lista): array
{
    return DB::connection('rfb')->table('lista_'.$lista)->orderBy('id')->get()->map(fn ($l) => [
        'origem_id' => $l->origem_id,
        'nome' => $l->nome,
        'documento' => $l->documento,
        'dados' => json_decode($l->dados, true),
    ])->all();
}

function linhasNaViewPep(): int
{
    return DB::connection('rfb')->table('lista_pep')->count();
}

/** Linha do CSV da CGU: os 6 dígitos são os do meio do CPF mascarado. */
function linhaPep(string $meio, string $nome, string $funcao = 'VEREADOR', string $fimCarencia = 'Não informada'): string
{
    $mascara = '***.'.substr($meio, 0, 3).'.'.substr($meio, 3).'-**';

    return "\"{$mascara}\";\"{$nome}\";\"X\";\"{$funcao}\";\"\";\"ÓRGÃO FICTÍCIO\";\"01/01/2021\";\"31/12/2024\";\"{$fimCarencia}\"";
}

beforeEach(function () {
    $banco = (string) config('database.connections.pgsql.database');

    if (! preg_match('/(^|_)test(_|$)/', $banco)) {
        throw new RuntimeException("Recusado: o banco de teste é `{$banco}`, sem `_test` no nome.");
    }

    $this->schema = 'listas_t'.bin2hex(random_bytes(4));
    DB::connection('pgsql')->statement("create schema {$this->schema}");

    config([
        'database.connections.rfb.database' => $banco,
        'database.connections.rfb.search_path' => $this->schema,
        'listas_publicas.trabalho.diretorio' => sys_get_temp_dir().'/'.$this->schema,
        'listas_publicas.minimos.pep' => 1,
        'listas_publicas.minimos.ue' => 1,
        'listas_publicas.minimos.uk' => 1,
    ]);
    DB::purge('rfb');

    expect(DB::connection('rfb')->selectOne('select current_database() as b')->b)->toMatch('/(^|_)test(_|$)/');

    (require base_path('database/migrations-rfb/2026_08_18_190000_criar_base_rfb.php'))->up();

    // Origens fingidas, pelo último trecho da URL (na PEP é o mês). Mês não listado = 404.
    $this->origens = [
        '202612' => ['<Error>AccessDenied</Error>', 403],
        '202611' => ['<Error>AccessDenied</Error>', 403],
        '202610' => [zipPepFicticio('202610', linhasPepFicticias()), 200],
        'content' => [xmlFicticio('ue'), 200],
        'UK-Sanctions-List.xml' => [xmlFicticio('uk'), 200],
    ];
    Http::fake(function ($request) {
        [$corpo, $status] = $this->origens[basename(parse_url($request->url(), PHP_URL_PATH))] ?? ['', 404];

        return Http::response($corpo, $status);
    });

    foreach (array_keys(SincronizacaoListasPublicas::IMPORTADORES) as $lista) {
        Cache::forget("listas-publicas:disponivel:{$lista}");
    }
});

afterEach(function () {
    DB::purge('rfb');
    DB::connection('pgsql')->statement("drop schema if exists {$this->schema} cascade");
});

it('PEP: usa o último mês publicado e guarda a competência', function () {
    $this->travelTo('2026-12-28');                       // 202612 e 202611 = 403, 202610 = 200
    $r = app(SincronizacaoListasPublicas::class)->executar('pep');
    expect($r['versao'])->toBe('2026-10')->and($r['linhas'])->toBe(4);
    $l = DB::connection('rfb')->table('lista_pep')->where('documento', '991243')->first();
    expect($l->nome)->toBe('AARAO FICTICIO NETO')
        ->and($l->origem_id)->toBe('991243-2')
        ->and(json_decode($l->dados, true))->toEqual([
            'cpf_mascarado' => '***.991.243-**', 'nome' => 'AARAO FICTICIO NETO',
            'funcao' => 'VEREADOR', 'orgao' => 'CIDADE FICTÍCIA-MA',
            'inicio' => '2025-01-01', 'fim' => '2028-12-31',
            'fim_carencia' => '2033-12-31', 'competencia' => '2026-10']);
});

it('PEP: tira o prefixo cumulativo do nome, lê Latin-1 e data não informada vira null', function () {
    $this->travelTo('2026-12-28');
    app(SincronizacaoListasPublicas::class)->executar('pep');

    $l = DB::connection('rfb')->table('lista_pep')->where('documento', '102938')->first();

    expect($l->nome)->toBe('ÉRICA INVENTADA DE TESTE')
        ->and(json_decode($l->dados, true))->toMatchArray([
            'nome' => 'ÉRICA INVENTADA DE TESTE', 'funcao' => 'SECRETÁRIO MUNICIPAL',
            'orgao' => 'ÓRGÃO; DE TESTE', 'inicio' => '2024-03-02', 'fim' => null, 'fim_carencia' => null]);
});

it('PEP: o mês corrente é o de São Paulo e recuar no dia 31 não pula mês', function () {
    $this->origens['202701'] = [zipPepFicticio('202701', linhasPepFicticias()), 200];
    $this->origens['202612'] = [zipPepFicticio('202612', linhasPepFicticias()), 200];
    $this->travelTo('2027-01-01 01:00:00');              // UTC: em São Paulo ainda é 31/12/2026

    expect(app(SincronizacaoListasPublicas::class)->executar('pep')['versao'])->toBe('2026-12');

    unset($this->origens['202701'], $this->origens['202612'], $this->origens['202611'], $this->origens['202610']);
    $this->origens['202609'] = [zipPepFicticio('202609', linhasPepFicticias()), 200];
    $this->travelTo('2026-12-31 12:00:00');

    // Recuar de 12/2026 para 09/2026 exige `--forcar`.
    expect(app(SincronizacaoListasPublicas::class)->executar('pep', forcar: true)['versao'])->toBe('2026-09');
});

it('PEP: mês mais antigo que o publicado falha, salvo com forcar', function () {
    $this->travelTo('2026-12-28');
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar('pep');

    $this->origens['202610'] = ['<Error>AccessDenied</Error>', 403];
    $this->origens['202609'] = [zipPepFicticio('202609', array_slice(linhasPepFicticias(), 0, 2)), 200];

    expect(fn () => $sync->executar('pep'))->toThrow(RuntimeException::class, 'versão 2026-09, mais antiga que a publicada (2026-10)')
        ->and(linhasNaViewPep())->toBe(4)
        ->and(app(BuscaListasPublicas::class)->versao('pep'))->toBe('2026-10');

    // A falha não vira a referência: a segunda tentativa também é recusada.
    expect(fn () => $sync->executar('pep'))->toThrow(RuntimeException::class, 'mais antiga');

    expect($sync->executar('pep', forcar: true)['versao'])->toBe('2026-09')
        ->and(linhasNaViewPep())->toBe(2)
        ->and(app(BuscaListasPublicas::class)->versao('pep'))->toBe('2026-09');
});

it('fora da PEP, versão mais antiga continua sendo publicada', function () {
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar('uk');
    $this->origens['UK-Sanctions-List.xml'] = [str_replace('23/12/2026', '01/12/2026', xmlFicticio('uk')), 200];

    expect($sync->executar('uk')['versao'])->toBe('2026-12-01');
});

it('PEP: CPF mascarado em outra posição falha e mantém a lista anterior', function (string $cpf) {
    $this->travelTo('2026-12-28');
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar('pep');

    $linhas = array_map(fn (string $l) => preg_replace('/^"[^"]+"/', '"'.$cpf.'"', $l), linhasPepFicticias());
    $this->origens['202610'] = [zipPepFicticio('202610', $linhas), 200];

    expect(fn () => $sync->executar('pep'))->toThrow(RuntimeException::class, 'não rendeu nenhuma linha')
        ->and(linhasNaViewPep())->toBe(4)
        ->and(DB::connection('rfb')->table('lista_pep')->where('documento', '991243')->exists())->toBeTrue();
})->with(['início à mostra' => ['000.991.***-**'], 'fim à mostra' => ['***.***.991-243'], 'sem pontuação' => ['***991243**']]);

it('PEP: nenhum mês publicado nos últimos 6 falha sem apagar a lista anterior', function () {
    $this->travelTo('2026-12-28');
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar('pep');

    $this->travelTo('2027-05-10');                       // 202610 fica 7 meses atrás
    expect(fn () => $sync->executar('pep'))->toThrow(RuntimeException::class, 'nenhum mês publicado')
        ->and(linhasNaViewPep())->toBe(4);

    $this->travelTo('2027-04-10');                       // 6 meses atrás ainda vale
    expect($sync->executar('pep'))->toMatchArray(['sem_mudanca' => true, 'versao' => '2026-10']);
});

it('PEP: erro 500 não é lido como mês ausente', function () {
    $this->travelTo('2026-12-28');
    $this->origens['202612'] = ['fora do ar', 500];

    expect(fn () => app(SincronizacaoListasPublicas::class)->executar('pep'))->toThrow(RuntimeException::class, 'HTTP 500');
    Http::assertSentCount(1);
});

it('PEP: cabeçalho diferente falha a carga', function () {
    $this->travelTo('2026-12-28');
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar('pep');

    $this->origens['202610'] = [zipPepFicticio('202610', linhasPepFicticias(), str_replace('Data_Fim_Carência', 'Outra_Coluna', CABECALHO_PEP)), 200];

    expect(fn () => $sync->executar('pep'))->toThrow(RuntimeException::class, 'cabeçalho')
        ->and(linhasNaViewPep())->toBe(4);
});

it('PEP: zip corrompido falha e mantém a lista anterior', function (string $corpo) {
    $this->travelTo('2026-12-28');
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar('pep');
    $publicada = DB::connection('rfb')->selectOne("select pg_get_viewdef('lista_pep'::regclass) as v")->v;

    $this->origens['202610'] = [$corpo, 200];

    expect(fn () => $sync->executar('pep'))->toThrow(RuntimeException::class, 'zip')
        ->and(DB::connection('rfb')->selectOne("select pg_get_viewdef('lista_pep'::regclass) as v")->v)->toBe($publicada)
        ->and(linhasNaViewPep())->toBe(4);
})->with([
    'não é zip' => ['<html>manutenção</html>'],
    'zip cortado' => [substr(zipPepFicticio('202610', linhasPepFicticias()), 0, 120)],
]);

it('lista abaixo do mínimo configurado falha e mantém a anterior', function () {
    $this->travelTo('2026-12-28');
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar('pep');

    config(['listas_publicas.minimos.pep' => 100]);
    $this->origens['202610'] = [zipPepFicticio('202610', array_slice(linhasPepFicticias(), 0, 2)), 200];

    expect(fn () => $sync->executar('pep'))->toThrow(RuntimeException::class, 'mínimo')
        ->and(linhasNaViewPep())->toBe(4)
        ->and(DB::connection('rfb')->table('lista_publica_carga')->whereNotNull('erro')->value('erro'))->toContain('mínimo');
});

it('UE: cada nome vira linha do mesmo registro', function () {
    $r = app(SincronizacaoListasPublicas::class)->executar('ue');

    $linhas = array_values(array_filter(linhasDaView('ue'), fn ($l) => $l['origem_id'] === '13'));
    $dados = [
        'tipo' => 'Pessoa', 'nome_principal' => 'Fulano Inventado', 'referencia' => 'EU.900.1',
        'programa' => 'IRQ', 'data_inclusao' => '2003-07-08',
        'apelidos' => 'Fulan Invente; Fulano de Tal Imaginario',
    ];

    expect($r['linhas'])->toBe(4)
        ->and(array_column($linhas, 'nome'))->toBe(['Fulano Inventado', 'Fulan Invente', 'Fulano de Tal Imaginario'])
        ->and(array_column($linhas, 'documento'))->toBe([null, null, null]);

    foreach ($linhas as $l) {
        expect($l['dados'])->toEqual($dados);
    }
});

it('UE: ignora nome sem letra latina e nome vazio', function () {
    app(SincronizacaoListasPublicas::class)->executar('ue');

    $linhas = linhasDaView('ue');
    $empresa = array_values(array_filter($linhas, fn ($l) => $l['origem_id'] === '14'));

    // A entidade 15 só tem nome em cirílico e em branco: não grava.
    expect(array_values(array_unique(array_column($linhas, 'origem_id'))))->toBe(['13', '14'])
        ->and($empresa)->toHaveCount(1)
        ->and($empresa[0]['nome'])->toBe('Empresa Imaginaria Ltd')
        ->and($empresa[0]['dados'])->toEqual([
            'tipo' => 'Empresa', 'nome_principal' => 'Empresa Imaginaria Ltd', 'referencia' => 'EU.900.2',
            'programa' => 'UKR', 'data_inclusao' => '2022-03-15', 'apelidos' => null,
        ]);
});

it('UK: junta Name1 a Name6 na ordem e aceita apelido', function () {
    app(SincronizacaoListasPublicas::class)->executar('uk');

    $linhas = array_values(array_filter(linhasDaView('uk'), fn ($l) => $l['origem_id'] === 'FIC0001'));

    expect(array_column($linhas, 'nome'))->toBe(['MOHAMMAD HASSAN FICTICIO', 'Hassan the Invented', 'Muhammad Ficticio']);

    foreach ($linhas as $l) {
        expect($l['dados'])->toEqual([
            'tipo' => 'Pessoa', 'nome_principal' => 'MOHAMMAD HASSAN FICTICIO', 'referencia' => 'FIC0001',
            'programa' => 'The Invented (Sanctions) Regulations 2020', 'data_inclusao' => '2012-06-29',
            'apelidos' => 'Hassan the Invented; Muhammad Ficticio', 'medidas' => 'Asset freeze|Travel Ban',
        ]);
    }
});

it('UK: navio fica fora', function () {
    $r = app(SincronizacaoListasPublicas::class)->executar('uk');

    $empresa = collect(linhasDaView('uk'))->firstWhere('origem_id', 'FIC0002');

    expect($r['linhas'])->toBe(4)
        ->and(array_column(linhasDaView('uk'), 'origem_id'))->not->toContain('FIC0003')
        ->and($empresa['dados'])->toMatchArray(['tipo' => 'Empresa', 'apelidos' => null, 'data_inclusao' => '2012-11-05']);
});

it('UK: sem "Primary Name" o primeiro nome é o principal', function () {
    $this->origens['UK-Sanctions-List.xml'] = [<<<'XML'
    <?xml version="1.0" encoding="utf-8"?>
    <Designations>
      <DateGenerated>23/12/2026</DateGenerated>
      <Designation>
        <UniqueID>FIC0009</UniqueID>
        <Names>
          <Name><Name6>PRIMEIRO INVENTADO</Name6><NameType>Alias</NameType></Name>
          <Name><Name6>SEGUNDO INVENTADO</Name6><NameType>Alias</NameType></Name>
        </Names>
        <IndividualEntityShip>Individual</IndividualEntityShip>
      </Designation>
    </Designations>
    XML, 200];

    app(SincronizacaoListasPublicas::class)->executar('uk');
    $linhas = linhasDaView('uk');

    expect(array_column($linhas, 'nome'))->toBe(['PRIMEIRO INVENTADO', 'SEGUNDO INVENTADO'])
        ->and($linhas[1]['dados'])->toMatchArray(['nome_principal' => 'PRIMEIRO INVENTADO', 'apelidos' => 'SEGUNDO INVENTADO']);
});

it('versão sai da data do arquivo', function () {
    $sync = app(SincronizacaoListasPublicas::class);

    expect($sync->executar('ue')['versao'])->toBe('2026-12-16')
        ->and($sync->executar('uk')['versao'])->toBe('2026-12-23');
});

it('XML cortado no meio falha e mantém a lista anterior', function (string $lista, string $origem, string $corte) {
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar($lista);
    // A view aponta para a tabela da PRIMEIRA carga e tem de continuar apontando.
    $publicada = DB::connection('rfb')->selectOne("select pg_get_viewdef('lista_{$lista}'::regclass) as v")->v;

    // Corta depois de registros inteiros: sem a checagem do fim, a carga publicaria o pedaço.
    $xml = xmlFicticio($lista);
    $this->origens[$origem] = [substr($xml, 0, strpos($xml, $corte)), 200];
    $antes = libxml_use_internal_errors(false);

    try {
        expect(fn () => $sync->executar($lista))->toThrow(RuntimeException::class, "O XML da lista {$lista} veio cortado")
            ->and(DB::connection('rfb')->selectOne("select pg_get_viewdef('lista_{$lista}'::regclass) as v")->v)->toBe($publicada)
            ->and(linhasDaView($lista))->toHaveCount(4)
            ->and(DB::connection('rfb')->table('lista_publica_carga')->whereNotNull('erro')->count())->toBe(1)
            // O estado do libxml volta a ser o de antes da carga.
            ->and(libxml_use_internal_errors(false))->toBeFalse()
            ->and(libxml_get_errors())->toBe([]);
    } finally {
        libxml_use_internal_errors($antes);
    }
})->with([
    'UE entre registros' => ['ue', 'content', '<sanctionEntity euReferenceNumber="EU.900.3"'],
    'UE dentro de um registro' => ['ue', 'content', '<nameAlias wholeName="Только'],
    'UK entre registros' => ['uk', 'UK-Sanctions-List.xml', '</Designations>'],
    'UK dentro de um registro' => ['uk', 'UK-Sanctions-List.xml', '<Name6>PHANTOM'],
]);

/** Publica a PEP com estas linhas e devolve a busca, com o relógio em 28/12/2026. */
function buscaNaPep(array $linhas): BuscaListasPublicas
{
    test()->origens = array_replace(test()->origens, ['202610' => [zipPepFicticio('202610', $linhas), 200]]);
    test()->travelTo('2026-12-28 15:00:00');
    app(SincronizacaoListasPublicas::class)->executar('pep');

    return app(BuscaListasPublicas::class);
}

it('PEP: casa CPF e nome, com ou sem pontuação no CPF', function () {
    $busca = buscaNaPep(linhasPepFicticias());

    $achados = $busca->porCpfMascarado('pep', '000.991.243-00', 'Aarão Fictício Neto');

    expect($achados)->toHaveCount(1)
        ->and(array_keys($achados[0]))->toBe(['score', 'dados'])
        ->and($achados[0]['score'])->toBe(100)
        ->and($achados[0]['dados'])->toMatchArray(['nome' => 'AARAO FICTICIO NETO', 'funcao' => 'VEREADOR', 'competencia' => '2026-10'])
        ->and($busca->porCpfMascarado('pep', '00099124300', 'Aarão Fictício Neto'))->toBe($achados);
});

it('PEP: mesmo nome com outro CPF não acusa', function () {
    $busca = buscaNaPep(linhasPepFicticias());

    expect($busca->porCpfMascarado('pep', '000.991.244-00', 'AARAO FICTICIO NETO'))->toBe([]);
});

it('PEP: mesmos 6 dígitos com outro nome não acusa', function () {
    $busca = buscaNaPep(linhasPepFicticias());

    expect($busca->porCpfMascarado('pep', '000.991.243-00', 'CICRANO INVENTADO SOUZA'))->toBe([]);
});

it('PEP: nome cortado no arquivo ainda casa', function () {
    $busca = buscaNaPep([linhaPep('123456', 'JOAO PEDRO FICTICIO DE ALB')]);

    $achados = $busca->porCpfMascarado('pep', '000.123.456-00', 'JOAO PEDRO FICTICIO DE ALBUQUERQUE');

    expect($achados)->toHaveCount(1)
        ->and($achados[0]['score'])->toBe(60);
});

it('PEP: o corte do score é o configurado', function () {
    $busca = buscaNaPep([linhaPep('123456', 'JOAO PEDRO FICTICIO DE ALB')]);

    config(['listas_publicas.busca.score_minimo' => 61]);

    expect($busca->porCpfMascarado('pep', '000.123.456-00', 'JOAO PEDRO FICTICIO DE ALBUQUERQUE'))->toBe([]);
});

it('PEP: o maior score vem primeiro', function () {
    $busca = buscaNaPep([
        linhaPep('123456', 'JOAO PEDRO FICTICIO', 'VEREADOR'),
        linhaPep('123456', 'JOAO PEDRO FICTICIO LIMA', 'PREFEITO'),
    ]);

    $achados = $busca->porCpfMascarado('pep', '000.123.456-00', 'JOAO PEDRO FICTICIO LIMA');

    expect(array_column($achados, 'score'))->toBe([100, 75]);
});

it('PEP: carência vencida some; não informada fica', function () {
    $busca = buscaNaPep([
        linhaPep('123456', 'BELTRANA FICTICIA', 'VEREADOR', '27/12/2026'),
        linhaPep('123456', 'BELTRANA FICTICIA', 'SECRETÁRIO', 'Não informada'),
    ]);

    $achados = $busca->porCpfMascarado('pep', '000.123.456-00', 'BELTRANA FICTICIA');

    expect($achados)->toHaveCount(1)
        ->and($achados[0]['dados'])->toMatchArray(['funcao' => 'SECRETÁRIO', 'fim_carencia' => null]);
});

it('PEP: carência que termina hoje ainda vale, no dia de São Paulo', function () {
    $busca = buscaNaPep([linhaPep('123456', 'BELTRANA FICTICIA', 'VEREADOR', '31/12/2026')]);
    $procura = fn () => $busca->porCpfMascarado('pep', '000.123.456-00', 'BELTRANA FICTICIA');

    $this->travelTo('2026-12-31 12:00:00');
    expect($procura())->toHaveCount(1);

    $this->travelTo('2027-01-01 02:59:59');              // UTC: em São Paulo ainda é 31/12
    expect($procura())->toHaveCount(1);

    $this->travelTo('2027-01-01 03:00:00');              // meia-noite em São Paulo
    expect($procura())->toBe([]);
});

it('PEP: duas funções da mesma pessoa voltam as duas', function () {
    $busca = buscaNaPep([
        linhaPep('123456', 'BELTRANA FICTICIA', 'VEREADOR'),
        linhaPep('123456', 'BELTRANA FICTICIA', 'SECRETÁRIO'),
    ]);

    $achados = $busca->porCpfMascarado('pep', '000.123.456-00', 'BELTRANA FICTICIA');

    expect(array_column(array_column($achados, 'dados'), 'funcao'))->toBe(['VEREADOR', 'SECRETÁRIO']);
});

it('PEP: CPF com tamanho errado ou nome vazio devolve vazio', function (string $cpf, string $nome) {
    $busca = buscaNaPep(linhasPepFicticias());

    expect($busca->porCpfMascarado('pep', $cpf, $nome))->toBe([]);
})->with([
    'CPF vazio' => ['', 'AARAO FICTICIO NETO'],
    'só os 6 dígitos' => ['991243', 'AARAO FICTICIO NETO'],
    'um dígito a menos' => ['0009912430', 'AARAO FICTICIO NETO'],
    'CNPJ' => ['00.099.124/3000-00', 'AARAO FICTICIO NETO'],
    'nome vazio' => ['000.991.243-00', ''],
    'nome só de partículas' => ['000.991.243-00', 'DE DA'],
]);

it('nome vazio ou só de partículas não acusa ninguém nem com score mínimo zero', function (string $nome) {
    $busca = buscaNaPep(linhasPepFicticias());
    app(SincronizacaoListasPublicas::class)->executar('ue');
    config(['listas_publicas.busca.score_minimo' => 0]);

    expect($busca->porCpfMascarado('pep', '000.991.243-00', $nome))->toBe([])
        ->and($busca->porNome('ue', $nome))->toBe([]);
})->with(['vazio' => [''], 'só partículas' => ['DE DA DOS']]);

const FONTES_NOVAS = ['pep_cgu' => 'pep', 'ue_sancoes' => 'ue', 'uk_sancoes' => 'uk'];

function fonteNova(string $chave): Fonte
{
    return app(FonteRegistry::class)->get($chave);
}

function respostaDaFonte(string $chave, array $alvo): RespostaProvider
{
    $fonte = fonteNova($chave);

    return app(ProviderResolver::class)->resolver($fonte->provider())->consultar($fonte->slug(), $fonte->params($alvo));
}

/** Bloco que a fonte grava, passando pelo provedor de verdade. */
function blocoDaFonte(string $chave, array $alvo): array
{
    $resposta = respostaDaFonte($chave, $alvo);

    return fonteNova($chave)->normalizar($resposta->raw, $resposta->status)[$chave];
}

/** @return array{0: array, 1: array, 2: string} card, chip e tudo o que o cliente lê neles, numa string */
function telaDaFonte(string $chave, array $bloco): array
{
    $resultado = new ConsultaResultado;
    $resultado->status = ConsultaResultado::STATUS_SUCESSO;
    $resultado->resultado_dados = [$chave => $bloco];
    $presenter = app(ResultadoDetalhePresenter::class);

    $card = collect($presenter->blocos($resultado))->firstWhere('chave', $chave);
    $chip = collect($presenter->certidoes($resultado))->firstWhere('chave', $chave);
    $resumo = $presenter->analiseLote([['detalhe_blocos' => [$card]]])['texto'];
    unset($card['status_fonte']);                        // campo interno, só dá a cor do card
    $texto = json_encode([$card, $chip, $resumo, $presenter->resumoTextual($resultado)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

    return [$card, $chip, $texto];
}

const ALVO_PEP = ['tipo_pessoa' => 'PF', 'documento' => '000.991.243-00', 'nome' => 'Aarão Fictício Neto'];

it('versão é a da última carga boa da lista', function () {
    $this->travelTo('2026-12-28');
    $busca = app(BuscaListasPublicas::class);
    $sync = app(SincronizacaoListasPublicas::class);

    expect($busca->versao('pep'))->toBeNull();

    $sync->executar('pep');
    $sync->executar('ue');
    expect($busca->versao('pep'))->toBe('2026-10');

    // Carga nova que falha no meio não vira a versão publicada.
    config(['listas_publicas.minimos.pep' => 100]);
    $this->origens['202611'] = [zipPepFicticio('202611', linhasPepFicticias()), 200];
    expect(fn () => $sync->executar('pep'))->toThrow(RuntimeException::class, 'mínimo')
        ->and($busca->versao('pep'))->toBe('2026-10');
});

it('UE e UK devolvem Positiva com revisão humana e Negativa sem correspondência', function (string $chave, string $alvo, string $casado, string $principal, string $lista) {
    app(SincronizacaoListasPublicas::class)->executar(FONTES_NOVAS[$chave]);

    $achou = blocoDaFonte($chave, ['razao_social' => $alvo]);

    expect($achou)->toMatchArray([
        'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1, 'requer_revisao_manual' => true,
        'site_origem' => config('listas_publicas.sites.'.FONTES_NOVAS[$chave]),
        'mensagem' => "Foram encontradas 1 possível(is) correspondência(s) na lista {$lista}; a identidade deve ser revisada manualmente.",
    ])->and($achou['registros'][0])->toMatchArray(['nome_principal' => $principal, 'nome_casado' => $casado, 'search_score' => 100])
        ->toHaveKeys(['tipo', 'referencia', 'programa', 'data_inclusao', 'apelidos']);

    // Casou pelo próprio nome principal: não repete o nome.
    expect(blocoDaFonte($chave, ['nome' => $principal])['registros'][0])->not->toHaveKey('nome_casado');

    expect(blocoDaFonte($chave, ['nome' => 'Beltrana Inexistente Souza']))->toMatchArray([
        'status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => [], 'requer_revisao_manual' => false,
        'site_origem' => config('listas_publicas.sites.'.FONTES_NOVAS[$chave]),
    ])->and(fonteNova($chave)->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and(fonteNova($chave)->aplicavelPara(['nome' => ' ']))->toBeFalse()
        ->and(fonteNova($chave)->motivoIndisponivel([]))->toBe("Nome completo ou razão social é obrigatório para pesquisar sanções {$lista}.");
})->with([
    'UE' => ['ue_sancoes', 'Fulan Invente', 'Fulan Invente', 'Fulano Inventado', 'da União Europeia'],
    'Reino Unido' => ['uk_sancoes', 'Hassan the Invented', 'Hassan the Invented', 'MOHAMMAD HASSAN FICTICIO', 'do Reino Unido'],
]);

it('UE e UK mostram no card o nome casado, o score e a sanção', function () {
    app(SincronizacaoListasPublicas::class)->executar('uk');

    [$card, $chip, $texto] = telaDaFonte('uk_sancoes', blocoDaFonte('uk_sancoes', ['nome' => 'Hassan the Invented']));

    expect($card['listas'][0]['linhas'])->toHaveCount(1)
        ->and($texto)->toContain('Nome na lista: MOHAMMAD HASSAN FICTICIO')
        ->toContain('Nome que coincidiu: Hassan the Invented')
        ->toContain('Score: 100')
        ->toContain('Referência: FIC0001')
        ->toContain('Incluído em: 29/06/2012')
        ->and($chip['sigla'])->toBe('UK');
});

it('PEP com achado pede revisão e não fala em irregularidade', function () {
    buscaNaPep(linhasPepFicticias());

    $bloco = blocoDaFonte('pep_cgu', ALVO_PEP);

    expect($bloco)->toMatchArray([
        'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1, 'requer_revisao_manual' => true,
        'competencia' => '2026-10', 'site_origem' => config('listas_publicas.sites.pep'),
        'mensagem' => 'Possível cargo público politicamente exposto: CPF parcial e nome coincidem. Confirme com a pessoa.',
    ])->and($bloco['registros'])->toBe([[
        'nome' => 'AARAO FICTICIO NETO', 'cpf_mascarado' => '***.991.243-**', 'funcao' => 'VEREADOR',
        'orgao' => 'CIDADE FICTÍCIA-MA', 'inicio' => '2025-01-01', 'fim' => '2028-12-31',
        'fim_carencia' => '2033-12-31', 'search_score' => 100,
    ]]);
});

it('PEP com achado não vira irregularidade nem sanção na tela e no e-mail', function () {
    buscaNaPep(linhasPepFicticias());

    [$card, $chip, $texto] = telaDaFonte('pep_cgu', blocoDaFonte('pep_cgu', ALVO_PEP));

    expect($card['badge'])->toBeNull()
        ->and($texto)->not->toMatch('/irregular|restri[cç]|san[cç][aãoõ]|pend[eê]ncia|apontamento|d[eé]bito|Positiva"/iu')
        ->toContain('Confirme com a pessoa')
        ->toContain('CPF parcial: ***.991.243-**')
        ->toContain('Função: VEREADOR')
        ->toContain('Órgão: CIDADE FICTÍCIA-MA')
        ->toContain('Fim da carência: 31/12/2033')
        ->toContain('10/2026')
        ->and($chip)->toMatchArray(['label' => '1 possível cargo', 'estado' => 'neutro', 'hex' => '#0f766e'])
        ->and(FonteSemVeredito::inclui('pep_cgu'))->toBeTrue()
        ->and(VereditoFonte::linha('pep_cgu', 'Positiva'))->toBe('Encontrado');
});

it('PEP no resultado por fonte é Encontrado ou Não Encontrado, nunca Consta', function () {
    buscaNaPep(linhasPepFicticias());

    $achou = ResultadoFonte::de('pep_cgu', blocoDaFonte('pep_cgu', ALVO_PEP));
    $vazio = ResultadoFonte::de('pep_cgu', blocoDaFonte('pep_cgu', ['nome' => 'Cicrana Inexistente Souza'] + ALVO_PEP));

    expect([$achou->estado, $achou->tom, $achou->fato])->toBe(['Encontrado', 'info', '1 Registro'])
        ->and([$vazio->estado, $vazio->tom])->toBe(['Não Encontrado', 'neutro']);
});

it('PEP sem data de fim da carência avisa no card', function () {
    buscaNaPep(linhasPepFicticias());

    [, , $texto] = telaDaFonte('pep_cgu', blocoDaFonte('pep_cgu', [
        'tipo_pessoa' => 'PF', 'cpf' => '00056473800', 'nome' => 'Beltrano Imaginario',
    ]));

    expect($texto)->toContain('Fim da carência: não informado pela CGU');
});

it('PEP sem achado informa a competência e o que a lista não traz', function () {
    buscaNaPep(linhasPepFicticias());
    $alvo = ['nome' => 'Cicrana Inexistente Souza'] + ALVO_PEP;

    $bloco = blocoDaFonte('pep_cgu', $alvo);

    expect($bloco)->toMatchArray([
        'status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => [],
        'requer_revisao_manual' => false, 'competencia' => '2026-10', 'site_origem' => config('listas_publicas.sites.pep'),
        'mensagem' => 'Nenhum cargo encontrado na lista da CGU de 10/2026. A lista não traz parentes nem colaboradores.',
    ]);

    [$card, $chip] = telaDaFonte('pep_cgu', $bloco);
    expect($card['badge'])->toBeNull()->and($chip['label'])->toBe('Nenhum registro');

    // Sem versão no histórico de cargas a frase continua inteira.
    DB::connection('rfb')->table('lista_publica_carga')->delete();
    $semVersao = blocoDaFonte('pep_cgu', $alvo);
    expect($semVersao['mensagem'])->toBe('Nenhum cargo encontrado na lista da CGU. A lista não traz parentes nem colaboradores.')
        ->and($semVersao['status'])->toBe('Negativa');
});

it('PEP sem nome ou sem CPF é inaplicável, não Negativa', function (array $alvo) {
    buscaNaPep(linhasPepFicticias());
    $fonte = fonteNova('pep_cgu');

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toBe('CPF e nome completo são obrigatórios para pesquisar cargos públicos.')
        // Se chamada assim mesmo, o provedor recusa e nada é gravado.
        ->and(($r = respostaDaFonte('pep_cgu', $alvo))->status)->toBe('erro_participante')
        ->and($fonte->normalizar($r->raw, $r->status))->toBe([]);
})->with([
    'sem nome' => [['tipo_pessoa' => 'PF', 'documento' => '00099124300']],
    'nome só de partículas' => [['tipo_pessoa' => 'PF', 'documento' => '00099124300', 'nome' => 'de da']],
    'sem CPF' => [['tipo_pessoa' => 'PF', 'nome' => 'Aarão Fictício Neto']],
    'CPF incompleto' => [['tipo_pessoa' => 'PF', 'documento' => '991243', 'nome' => 'Aarão Fictício Neto']],
    'empresa' => [['tipo_pessoa' => 'PJ', 'documento' => '00.099.124/3000-00', 'razao_social' => 'Aarão Fictício Neto']],
    'empresa com CPF do sócio no alvo' => [['tipo_pessoa' => 'PJ', 'cpf' => '00099124300', 'razao_social' => 'Aarão Fictício Neto']],
]);

it('PEP com CPF e nome é aplicável e envia os dois', function () {
    $fonte = fonteNova('pep_cgu');

    expect($fonte->aplicavelPara(ALVO_PEP))->toBeTrue()
        ->and($fonte->aceitaPessoa())->toBe(['PF'])
        ->and($fonte->params(ALVO_PEP))->toBe(['cpf' => '00099124300', 'nome' => 'Aarão Fictício Neto']);
});

it('sem lista carregada responde retry e R$ 0', function (string $chave) {
    $resposta = respostaDaFonte($chave, ALVO_PEP);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and(fonteNova($chave)->normalizar($resposta->raw, $resposta->status))->toBe([]);
})->with(array_keys(FONTES_NOVAS));

it('com a lista carregada continuam fechadas até a liberação ao público', function (string $chave) {
    $this->travelTo('2026-12-28');
    app(SincronizacaoListasPublicas::class)->executar(FONTES_NOVAS[$chave]);

    expect(app(BuscaListasPublicas::class)->disponivel(FONTES_NOVAS[$chave]))->toBeTrue()
        ->and(fonteNova($chave)->pronta())->toBeFalse();

    // Prova que só a liberação segura: com a chave na lista, a mesma carga abre a fonte.
    config(['advocacia.fontes_publicas_liberadas' => [$chave]]);
    expect(fonteNova($chave)->pronta())->toBeTrue();
})->with(array_keys(FONTES_NOVAS));

it('custo das três é zero', function (string $chave) {
    expect(CustoFonte::de($chave))->toBe(0.0)
        ->and(CustoFonte::tabela($chave))->toBeNull()
        ->and(fonteNova($chave)->provider())->toBe('listas_publicas');
})->with(array_keys(FONTES_NOVAS));

it('textos das três não têm travessão nem ponto médio, e PEP não é tratada como sanção', function (string $chave) {
    $textos = json_encode([
        config("consultas.fonte_nome.{$chave}"), config("advocacia.catalogo_fontes.{$chave}"),
        ResultadoDetalhePresenter::ORGAO[$chave] ?? null,
    ], JSON_UNESCAPED_UNICODE);

    expect($textos)->not->toMatch('/—| · |null/u');
    if ($chave === 'pep_cgu') {
        expect($textos)->not->toMatch('/irregular|restri[cç]|san[cç]/iu');
    }
})->with(array_keys(FONTES_NOVAS));

it('nada consta da União Europeia e do Reino Unido diz a data da lista', function (string $chave, string $versao, string $mensagem) {
    app(SincronizacaoListasPublicas::class)->executar(FONTES_NOVAS[$chave]);

    $nada = blocoDaFonte($chave, ['nome' => 'Beltrana Inexistente Souza']);

    expect($nada)->toMatchArray(['status' => 'Negativa', 'versao' => $versao, 'mensagem' => $mensagem])
        ->and(telaDaFonte($chave, $nada)[2])->toContain($mensagem);
})->with([
    'UE' => ['ue_sancoes', '2026-12-16', 'Nenhuma possível correspondência foi encontrada na lista da União Europeia de 16/12/2026.'],
    'Reino Unido' => ['uk_sancoes', '2026-12-23', 'Nenhuma possível correspondência foi encontrada na lista do Reino Unido de 23/12/2026.'],
]);

it('achado da União Europeia e do Reino Unido leva a data da lista', function (string $chave, string $alvo, string $versao) {
    app(SincronizacaoListasPublicas::class)->executar(FONTES_NOVAS[$chave]);

    expect(blocoDaFonte($chave, ['nome' => $alvo])['versao'])->toBe($versao);
})->with([
    'UE' => ['ue_sancoes', 'Fulan Invente', '2026-12-16'],
    'Reino Unido' => ['uk_sancoes', 'Hassan the Invented', '2026-12-23'],
]);

it('download que falha fica no histórico', function () {
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar('ue');
    $publicada = DB::connection('rfb')->selectOne("select pg_get_viewdef('lista_ue'::regclass) as v")->v;
    $this->origens['content'] = ['fora do ar', 503];

    expect(fn () => $sync->executar('ue'))->toThrow(RuntimeException::class, 'HTTP 503');

    $ultima = DB::connection('rfb')->table('lista_publica_carga')->orderByDesc('id')->first();

    // O nome da tabela leva o prefixo da lista: é por ele que o painel separa as bases.
    expect($ultima->lista)->toBe('ue')
        ->and($ultima->tabela)->toBe("lista_ue_c{$ultima->id}")
        ->and($ultima->erro)->toContain('HTTP 503')
        ->and($ultima->terminada_em)->not->toBeNull()
        ->and(DB::connection('rfb')->selectOne("select pg_get_viewdef('lista_ue'::regclass) as v")->v)->toBe($publicada)
        ->and(linhasDaView('ue'))->toHaveCount(4)
        ->and(app(BuscaListasPublicas::class)->versao('ue'))->toBe('2026-12-16');
});

it('zip corrompido da PEP fica no histórico', function () {
    $this->travelTo('2026-12-28');
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar('pep');
    $publicada = DB::connection('rfb')->selectOne("select pg_get_viewdef('lista_pep'::regclass) as v")->v;
    $this->origens['202610'] = ['<html>manutenção</html>', 200];

    expect(fn () => $sync->executar('pep'))->toThrow(RuntimeException::class, 'zip');

    $ultima = DB::connection('rfb')->table('lista_publica_carga')->orderByDesc('id')->first();

    expect($ultima->lista)->toBe('pep')
        ->and($ultima->tabela)->toBe("lista_pep_c{$ultima->id}")
        ->and($ultima->erro)->toContain('zip')
        ->and($ultima->terminada_em)->not->toBeNull()
        ->and(DB::connection('rfb')->selectOne("select pg_get_viewdef('lista_pep'::regclass) as v")->v)->toBe($publicada)
        ->and(linhasNaViewPep())->toBe(4)
        ->and(app(BuscaListasPublicas::class)->versao('pep'))->toBe('2026-10');
});

it('arquivo igual ao publicado não deixa linha sem fim no histórico', function () {
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar('ue');

    expect($sync->executar('ue')['sem_mudanca'])->toBeTrue()
        ->and(DB::connection('rfb')->table('lista_publica_carga')->count())->toBe(1);
});

it('CPF mascarado de sócio casa só com os mesmos 6 dígitos e o nome', function () {
    $busca = buscaNaPep(linhasPepFicticias());

    expect($busca->porCpfMascarado('pep', '***991243**', 'AARAO FICTICIO NETO'))->toHaveCount(1)
        ->and($busca->porCpfMascarado('pep', '***.991.243-**', 'AARAO FICTICIO NETO'))->toHaveCount(1)
        ->and($busca->porCpfMascarado('pep', '***991244**', 'AARAO FICTICIO NETO'))->toBe([])
        ->and($busca->porCpfMascarado('pep', '***991243**', 'CICRANO INVENTADO SOUZA'))->toBe([])
        ->and($busca->porCpfMascarado('pep', '991243', 'AARAO FICTICIO NETO'))->toBe([])
        // Máscara em outra posição não é o miolo do CPF.
        ->and($busca->porCpfMascarado('pep', '991243*****', 'AARAO FICTICIO NETO'))->toBe([]);
});

it('Conhecer lê PEP, União Europeia e Reino Unido do alvo com as fontes fechadas', function () {
    buscaNaPep(linhasPepFicticias());
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar('ue');
    $sync->executar('uk');
    $leitor = app(LeitorResultados::class);

    $pessoa = app(ListasConhecer::class)->doAlvo('PF', '00099124300', 'Aarão Fictício Neto');
    $empresa = app(ListasConhecer::class)->doAlvo('PJ', '00099124000300', 'Fulan Invente');

    expect(fonteNova('pep_cgu')->pronta())->toBeFalse()
        ->and(array_keys($pessoa))->toBe(['pep_cgu', '_fontes_meta', 'ue_sancoes', 'uk_sancoes'])
        ->and($pessoa['pep_cgu']['registros'][0]['funcao'])->toBe('VEREADOR')
        ->and($leitor->situacao($pessoa, 'pep_cgu'))->toBe(LeitorResultados::POSITIVA)
        ->and($leitor->situacao($pessoa, 'ue_sancoes'))->toBe(LeitorResultados::NEGATIVA)
        ->and($pessoa['ue_sancoes']['versao'])->toBe('2026-12-16')
        ->and(array_keys($empresa))->toBe(['ue_sancoes', '_fontes_meta', 'uk_sancoes'])
        ->and($leitor->situacao($empresa, 'ue_sancoes'))->toBe(LeitorResultados::POSITIVA)
        ->and($empresa['ue_sancoes']['requer_revisao_manual'])->toBeTrue();

    $limpo = app(ListasConhecer::class)->doAlvo('PF', '00099124300', 'Cicrana Inexistente Souza');
    expect($leitor->situacao($limpo, 'pep_cgu'))->toBe(LeitorResultados::NEGATIVA);
});

/** Publica PEP, União Europeia e Reino Unido; OFAC e ONU ficam por carregar. */
function carregarListasDosSocios(): void
{
    buscaNaPep(linhasPepFicticias());
    app(SincronizacaoListasPublicas::class)->executar('ue');
    app(SincronizacaoListasPublicas::class)->executar('uk');
}

/** OFAC e ONU carregadas sem ninguém dentro. */
function carregarOfacEOnuVazias(): void
{
    foreach (['ofac', 'onu'] as $lista) {
        DB::connection('rfb')->statement("create view lista_{$lista} as select * from lista_ue where false");
    }
}

it('lista fora do ar não esconde o achado das outras', function () {
    carregarListasDosSocios();

    $r = app(ListasConhecer::class)->dosSocios([
        ['nome' => 'Aarão Fictício Neto', 'mascara' => '***991243**'],
        ['nome' => 'Fulan Invente', 'mascara' => '***000000**'],
    ]);

    expect(array_map(fn (array $a) => [$a['nome'], $a['lista'], $a['score'], $a['versao']], $r['achados']))->toBe([
        ['Aarão Fictício Neto', 'pep', 100, '2026-10'],
        ['Fulan Invente', 'ue', 100, '2026-12-16'],
    ])->and($r['achados'][0]['dados'])->toMatchArray(['funcao' => 'VEREADOR'])
        ->and($r['achados'][1]['dados'])->toMatchArray(['nome_principal' => 'Fulano Inventado', 'nome_casado' => 'Fulan Invente'])
        ->and($r['sem_resposta'])->toBe(['ofac', 'onu'])
        ->and($r['nao_procurados'])->toBe([]);
});

it('sócio que não dá para procurar não passa por limpo', function () {
    carregarListasDosSocios();
    carregarOfacEOnuVazias();

    $r = app(ListasConhecer::class)->dosSocios([
        ['nome' => 'de da', 'mascara' => '***991243**', 'tipo' => 'PF'],
        ['nome' => 'Cicrana Inexistente Souza', 'mascara' => null],
        ['nome' => 'Beltrana Inexistente Souza', 'mascara' => '991243'],
        ['nome' => 'Empresa Inexistente Holding', 'mascara' => null, 'tipo' => 'PJ'],
    ]);

    expect($r['achados'])->toBe([])
        ->and($r['sem_resposta'])->toBe([])
        ->and($r['nao_procurados'])->toBe([
            ...array_map(fn (string $lista) => ['nome' => 'de da', 'lista' => $lista, 'motivo' => 'sem_nome'], ['pep', 'ofac', 'onu', 'ue', 'uk']),
            ['nome' => 'Cicrana Inexistente Souza', 'lista' => 'pep', 'motivo' => 'sem_cpf'],
            ['nome' => 'Beltrana Inexistente Souza', 'lista' => 'pep', 'motivo' => 'sem_cpf'],
        ]);
});

it('sócios todos limpos devolvem três listas vazias', function () {
    carregarListasDosSocios();
    carregarOfacEOnuVazias();

    expect(app(ListasConhecer::class)->dosSocios([
        ['nome' => 'Cicrana Inexistente Souza', 'mascara' => '***123456**'],
        ['nome' => 'Empresa Inexistente Holding', 'mascara' => null, 'tipo' => 'PJ'],
    ]))->toBe(['achados' => [], 'sem_resposta' => [], 'nao_procurados' => []])
        ->and(app(ListasConhecer::class)->versoes())->toBe(['ofac' => null, 'onu' => null, 'icij' => null,
            'mte_escravo' => null, 'pep' => '2026-10', 'ue' => '2026-12-16', 'uk' => '2026-12-23']);
});
