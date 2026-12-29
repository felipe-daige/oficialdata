<?php

use App\Services\ListasPublicas\BuscaListasPublicas;
use App\Services\ListasPublicas\SincronizacaoListasPublicas;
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

    expect(app(SincronizacaoListasPublicas::class)->executar('pep')['versao'])->toBe('2026-09');
});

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

it('versão sai da data do arquivo', function () {
    $sync = app(SincronizacaoListasPublicas::class);

    expect($sync->executar('ue')['versao'])->toBe('2026-12-16')
        ->and($sync->executar('uk')['versao'])->toBe('2026-12-23');
});

it('XML cortado no meio falha e mantém a lista anterior', function (string $lista, string $origem, string $corte) {
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar($lista);

    // Corta depois de registros inteiros: sem a checagem do fim, a carga publicaria o pedaço.
    $xml = xmlFicticio($lista);
    $this->origens[$origem] = [substr($xml, 0, strpos($xml, $corte)), 200];
    $antes = libxml_use_internal_errors(false);

    try {
        expect(fn () => $sync->executar($lista))->toThrow(Exception::class)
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
