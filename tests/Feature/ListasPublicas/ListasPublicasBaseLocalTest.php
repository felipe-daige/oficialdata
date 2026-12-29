<?php

use App\Services\Consultas\Fontes\Advocacia\IcijOffshoreLeaksFonte;
use App\Services\Consultas\Fontes\Advocacia\OfacSancoesFonte;
use App\Services\Consultas\Fontes\Advocacia\OnuSancoesFonte;
use App\Services\Consultas\Fontes\Advocacia\SitTrabalhoEscravoFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\ListasPublicasProvider;
use App\Services\ListasPublicas\BuscaListasPublicas;
use App\Services\ListasPublicas\Importadores\ImportadorTrabalhoEscravo;
use App\Services\ListasPublicas\SincronizacaoListasPublicas;
use App\Support\Consultas\OrigemExecucao;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Carga + busca + provider contra um Postgres DE VERDADE.
 *
 * 🔴 No contêiner de teste a conexão `rfb` aponta para o banco `rfb` de PRODUÇÃO. Cada teste a
 * redireciona para um schema descartável dentro do banco de teste, com a mesma trava da PGFN.
 */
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
        'listas_publicas.mte_escravo.minimo_linhas' => 1,
    ]);
    DB::purge('rfb');

    expect(DB::connection('rfb')->selectOne('select current_database() as b')->b)->toMatch('/(^|_)test(_|$)/');

    (require base_path('database/migrations-rfb/2026_08_18_190000_criar_base_rfb.php'))->up();

    $this->sdn = implode("\r\n", [
        '101,"MADURO MOROS, Nicolas","individual","VENEZUELA-EO13692",-0- ,-0- ,-0- ,-0- ,-0- ,-0- ,-0- ,"DOB 23 Nov 1962."',
        '102,"PETROLEOS DE VENEZUELA, S.A.",-0- ,"VENEZUELA-EO13850",-0- ,-0- ,-0- ,-0- ,-0- ,-0- ,-0- ,-0- ',
        '103,"SILVA",-0- ,"SDGT",-0- ,-0- ,-0- ,-0- ,-0- ,-0- ,-0- ,-0- ',
    ]);
    // Origens fingidas, por nome do arquivo. O teste troca `$this->origens` no meio: o `Http::fake`
    // chamado de novo não substitui o primeiro (o stub mais antigo vence).
    $this->origens = [
        'SDN.CSV' => [$this->sdn, 200],
        'ALT.CSV' => ['102,201,"aka","PDVSA",-0-', 200],
        'ADD.CSV' => ['101,301,"Caracas",-0- ,-0- ,-0-', 200],
        'consolidated.xml' => ['<?xml version="1.0"?><CONSOLIDATED_LIST dateGenerated="2026-12-05T00:00:00Z"><INDIVIDUALS><INDIVIDUAL><DATAID>1</DATAID><FIRST_NAME>FULANO</FIRST_NAME><SECOND_NAME>SANCIONADO</SECOND_NAME><UN_LIST_TYPE>DPRK</UN_LIST_TYPE></INDIVIDUAL></INDIVIDUALS><ENTITIES/></CONSOLIDATED_LIST>', 200],
        'cadastro_de_empregadores.pdf' => ['%PDF-1.4 fingido', 200],
    ];
    Http::fake(function ($request) {
        [$corpo, $status] = $this->origens[basename(parse_url($request->url(), PHP_URL_PATH))] ?? ['', 404];

        return Http::response($corpo, $status);
    });

    // O PDF fingido não passa pelo pdftotext: o texto vem da fixture (layout real, dados fictícios).
    app()->bind(ImportadorTrabalhoEscravo::class, fn () => new class extends ImportadorTrabalhoEscravo
    {
        protected function texto(array $arquivos): string
        {
            return file_get_contents(base_path('tests/Fixtures/ListasPublicas/cadastro-empregadores.txt'));
        }
    });

    foreach (array_keys(SincronizacaoListasPublicas::IMPORTADORES) as $lista) {
        Cache::forget("listas-publicas:disponivel:{$lista}");
    }
});

afterEach(function () {
    DB::purge('rfb');
    DB::connection('pgsql')->statement("drop schema if exists {$this->schema} cascade");
});

it('publica a carga numa view, não recarrega arquivo igual e troca a tabela quando a origem muda', function () {
    $sync = app(SincronizacaoListasPublicas::class);

    $r = $sync->executar('ofac');

    expect($r['linhas'])->toBe(4)                               // 3 do SDN + 1 apelido
        ->and($sync->disponivel('ofac'))->toBeTrue()
        ->and($sync->executar('ofac'))->toMatchArray(['sem_mudanca' => true]);

    $this->origens['SDN.CSV'][0] = $this->sdn."\r\n".'104,"NOVO SANCIONADO",-0- ,"SDGT",-0- ,-0- ,-0- ,-0- ,-0- ,-0- ,-0- ,-0- ';
    $novo = $sync->executar('ofac');

    $tabelas = collect(DB::connection('rfb')->select("select tablename from pg_tables where schemaname = ? and tablename like 'lista_ofac_c%'", [$this->schema]))->pluck('tablename');

    expect($novo['linhas'])->toBe(5)
        ->and($tabelas->all())->toBe([$novo['tabela']])            // a anterior foi descartada
        ->and(DB::connection('rfb')->table('lista_publica_carga')->where('lista', 'ofac')->whereNull('erro')->count())->toBe(2);
});

it('carga que falha deixa a anterior publicada e registra o erro', function () {
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar('ofac');

    $this->origens['SDN.CSV'] = ['fora do ar', 503];
    expect(fn () => $sync->executar('ofac', forcar: true))->toThrow(RuntimeException::class, 'HTTP 503');

    // Arquivo baixado mas sem nenhum registro legível: a carga falha dentro da tabela nova.
    $this->origens['SDN.CSV'] = ["\x1A", 200];
    $this->origens['ALT.CSV'] = ["\x1A", 200];
    expect(fn () => $sync->executar('ofac', forcar: true))->toThrow(RuntimeException::class, 'nenhuma linha');

    expect(app(BuscaListasPublicas::class)->porNome('ofac', 'Nicolas Maduro Moros'))->toHaveCount(1)
        // As duas falhas ficam no histórico: a do download e a da importação.
        ->and(DB::connection('rfb')->table('lista_publica_carga')->whereNotNull('erro')->count())->toBe(2)
        ->and(DB::connection('rfb')->table('lista_publica_carga')->orderByDesc('id')->value('erro'))->toContain('nenhuma linha')
        ->and(DB::connection('rfb')->selectOne("select count(*) as n from pg_tables where schemaname = ? and tablename like 'lista_ofac_c%'", [$this->schema])->n)->toBe(1);
});

it('busca por nome em qualquer ordem, pelo apelido, e não acusa por uma palavra só', function () {
    app(SincronizacaoListasPublicas::class)->executar('ofac');
    $busca = app(BuscaListasPublicas::class);

    $maduro = $busca->porNome('ofac', 'Nicolás Maduro Moros');
    $pdvsa = $busca->porNome('ofac', 'PDVSA');

    expect($maduro)->toHaveCount(1)
        ->and($maduro[0]['score'])->toBe(100)
        ->and($maduro[0]['dados']['address'])->toBe('Caracas')
        ->and($pdvsa)->toHaveCount(1)
        ->and($pdvsa[0]['dados']['name'])->toBe('PETROLEOS DE VENEZUELA, S.A.')
        ->and($busca->porNome('ofac', 'Jose da Silva Santos'))->toBe([])     // "SILVA" sozinho
        ->and($busca->porNome('ofac', 'Fulano Qualquer'))->toBe([]);
});

it('a fonte OFAC pelo provider local: Positiva com revisão humana, e Negativa sem correspondência', function () {
    app(SincronizacaoListasPublicas::class)->executar('ofac');
    config(['consultas.ofac_sancoes_provider' => 'listas_publicas', 'advocacia.fontes_publicas_liberadas' => ['ofac_sancoes']]);
    $fonte = new OfacSancoesFonte;
    $provider = app(ProviderResolver::class)->resolver($fonte->provider());

    $achou = $provider->consultar($fonte->slug(), $fonte->params(['tipo_pessoa' => 'PJ', 'razao_social' => 'PDVSA']));
    $nada = $provider->consultar($fonte->slug(), $fonte->params(['tipo_pessoa' => 'PF', 'nome' => 'Fulano Qualquer']));
    $positiva = $fonte->normalizar($achou->raw, $achou->status)['ofac_sancoes'];
    $negativa = $fonte->normalizar($nada->raw, $nada->status)['ofac_sancoes'];

    expect($fonte->pronta())->toBeTrue()
        ->and($provider->nome())->toBe(ListasPublicasProvider::NOME)
        ->and(in_array($fonte->provider(), OrigemExecucao::PROVIDERS_BASE_PROPRIA, true))->toBeTrue()
        ->and([$achou->billable, $achou->price, $nada->billable, $nada->price])->toBe([false, 0.0, false, 0.0])
        ->and($positiva)->toMatchArray(['status' => 'Positiva', 'total_registros' => 1, 'requer_revisao_manual' => true])
        ->and($positiva['registros'][0]['name'])->toBe('PETROLEOS DE VENEZUELA, S.A. (a.k.a. PDVSA)')
        ->and($positiva['registros'][0]['score'])->toBe(100)
        ->and($nada->status)->toBe('nao_encontrado')
        ->and($negativa)->toMatchArray(['status' => 'Negativa', 'nada_consta' => true]);
});

it('ONU e ICIJ seguem o envelope da revenda', function () {
    $sync = app(SincronizacaoListasPublicas::class);
    $sync->executar('onu');
    $provider = app(ListasPublicasProvider::class);

    $onu = $provider->consultar('onu/sancoes', ['query' => 'Sancionado Fulano']);
    $normalizada = (new OnuSancoesFonte)->normalizar($onu->raw, $onu->status)['onu_sancoes'];

    expect($normalizada)->toMatchArray(['status' => 'Positiva', 'total_registros' => 1])
        ->and($normalizada['registros'][0]['reference_number'] ?? $normalizada['registros'][0]['un_list_type'])->not->toBeNull();

    // Sem carga do ICIJ: falha transitória, sem cobrar, e a fonte não fica pronta.
    config(['consultas.icij_offshore_leaks_provider' => 'listas_publicas', 'advocacia.fontes_publicas_liberadas' => ['icij_offshore_leaks']]);
    $icij = $provider->consultar('icij/offshore-leaks', ['query' => 'Exemplo']);

    expect($icij->status)->toBe('retry')
        ->and($icij->billable)->toBeFalse()
        ->and((new IcijOffshoreLeaksFonte)->pronta())->toBeFalse();
});

it('lista suja: busca pelo CPF/CNPJ com os campos do cadastro e a nota judicial', function () {
    $r = app(SincronizacaoListasPublicas::class)->executar('mte_escravo');
    config(['consultas.sit_trabalho_escravo_provider' => 'listas_publicas', 'advocacia.fontes_publicas_liberadas' => ['sit_trabalho_escravo']]);
    $fonte = new SitTrabalhoEscravoFonte;
    $provider = app(ProviderResolver::class)->resolver($fonte->provider());

    $cnpj = $provider->consultar($fonte->slug(), $fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '11.222.333/0001-81']));
    $cpf = $provider->consultar($fonte->slug(), $fonte->params(['tipo_pessoa' => 'PF', 'documento' => '123.456.789-09']));
    $limpo = $provider->consultar($fonte->slug(), ['cnpj' => '00000000000191']);
    $positiva = $fonte->normalizar($cnpj->raw, $cnpj->status)['sit_trabalho_escravo'];
    $judicial = $fonte->normalizar($cpf->raw, $cpf->status)['sit_trabalho_escravo'];

    expect($r['versao'])->toBe('2026-12-07')
        ->and($r['linhas'])->toBe(6)
        ->and($fonte->pronta())->toBeTrue()
        ->and($positiva)->toMatchArray(['status' => 'Positiva', 'total_registros' => 1])
        ->and($positiva['registros'][0])->toMatchArray([
            'uf' => 'SP',
            'cnae' => '4399-1/03',
            'inclusao_data' => '06/10/2025',
            'lista_data' => '2026-12-07',
        ])
        ->and($judicial['registros'][0]['observacao'])->toContain('sentença')
        ->and($limpo->status)->toBe('nao_encontrado')
        ->and($fonte->normalizar($limpo->raw, $limpo->status)['sit_trabalho_escravo']['status'])->toBe('Negativa');
});

it('sem trocar o provider, as fontes continuam na revenda', function () {
    expect((new OfacSancoesFonte)->provider())->toBe('infosimples')
        ->and((new SitTrabalhoEscravoFonte)->provider())->toBe('infosimples');
});
