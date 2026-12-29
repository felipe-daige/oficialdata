<?php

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

function linhasNaViewPep(): int
{
    return DB::connection('rfb')->table('lista_pep')->count();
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
