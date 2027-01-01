<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\AndamentoApi;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\ValorImovelVendasFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\VendasItbi\SincronizacaoVendasItbi;
use App\Services\VendasItbi\ValorPorVendas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/*
 * Quanto vale pelas vendas do ITBI, contra um Postgres de verdade e arquivos fictícios no formato de cada prefeitura.
 * A conexão `rfb` do contêiner de teste aponta para produção: cada teste a redireciona para um schema descartável.
 */

function zipItbi(array $partes): string
{
    $arquivo = tempnam(sys_get_temp_dir(), 'itbi');
    $zip = new ZipArchive;
    $zip->open($arquivo, ZipArchive::OVERWRITE);
    foreach ($partes as $nome => $conteudo) {
        $zip->addFromString($nome, $conteudo);
    }
    $zip->close();
    $bytes = file_get_contents($arquivo);
    unlink($arquivo);

    return $bytes;
}

/** XLSX mínimo: uma aba de vendas e a legenda, com textos compartilhados e números crus, como o da prefeitura. */
function planilhaSp(array $vendas, string $colunaArea = 'Área Construída (m2)'): string
{
    $cabecalho = ['N° do Cadastro (SQL)', 'Nome do Logradouro', 'Número', 'Complemento', 'Bairro', 'Referência', 'CEP', 'Natureza de Transação',
        'Valor de Transação (declarado pelo contribuinte)', 'Data de Transação', 'Proporção Transmitida (%)', $colunaArea, 'Uso (IPTU)', 'Descrição do uso (IPTU)'];
    $textos = [];
    $aba = function (array $linhas) use (&$textos): string {
        $xml = '';
        foreach ($linhas as $i => $linha) {
            $xml .= '<row r="'.($i + 1).'">';
            foreach ($linha as $j => $v) {
                $ref = chr(65 + $j).($i + 1);
                if (is_string($v)) {
                    $textos[] = $v;
                    $xml .= "<c r=\"{$ref}\" t=\"s\"><v>".(count($textos) - 1).'</v></c>';
                } elseif ($v !== null) {
                    $xml .= "<c r=\"{$ref}\"><v>{$v}</v></c>";
                }
            }
            $xml .= '</row>';
        }

        return '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xml.'</sheetData></worksheet>';
    };
    $serie = fn (string $d) => (int) (new DateTime('1899-12-30'))->diff(new DateTime($d))->days;
    $linhas = [$cabecalho];
    foreach ($vendas as $i => $v) {
        $v += ['rua' => 'R DAS FLORES', 'numero' => 100, 'cep' => 1234000, 'natureza' => '1.Compra e venda', 'parte' => 100, 'area' => 100, 'uso' => 'APARTAMENTO EM CONDOMÍNIO'];
        $linhas[] = [$v['sql'] ?? 10000000000 + $i, $v['rua'], $v['numero'], 'AP '.$i, 'CENTRO', null, $v['cep'], $v['natureza'], $v['valor'], $serie($v['data']), $v['parte'], $v['area'], 20, $v['uso']];
    }
    $abas = ['xl/worksheets/sheet1.xml' => $aba($linhas), 'xl/worksheets/sheet2.xml' => $aba([['Explicações'], ['texto']])];
    $si = implode('', array_map(fn ($t) => '<si><t>'.htmlspecialchars($t).'</t></si>', $textos));

    return zipItbi($abas + [
        'xl/sharedStrings.xml' => '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.$si.'</sst>',
        'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="NOV-2026" sheetId="1" r:id="rId1"/><sheet name="EXPLICAÇÕES" sheetId="2" r:id="rId2"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Target="worksheets/sheet2.xml"/></Relationships>',
    ]);
}

function vendasSp(): array
{
    return [
        ['data' => '2026-11-10', 'valor' => 620000], ['data' => '2026-10-07', 'valor' => 600000], ['data' => '2026-07-03', 'valor' => 580000],
        ['data' => '2026-06-01', 'valor' => 300000, 'area' => 50],          // outro tamanho
        ['data' => '2025-11-01', 'valor' => 100000],                       // mais de 12 meses
        ['data' => '2026-09-01', 'valor' => 90000, 'parte' => 50],         // metade do imóvel
        ['data' => '2026-09-02', 'valor' => 900000, 'natureza' => '2.Permuta'],
        ['data' => '2026-09-03', 'valor' => 900000, 'uso' => 'LOJA'],
        ['data' => '2026-09-04', 'valor' => 1],
    ];
}

beforeEach(function () {
    $banco = (string) config('database.connections.pgsql.database');
    if (! preg_match('/(^|_)test(_|$)/', $banco)) {
        throw new RuntimeException("Recusado: o banco de teste é `{$banco}`, sem `_test` no nome.");
    }
    $this->travelTo('2027-01-01 12:00:00');
    $this->schema = 'itbi_t'.bin2hex(random_bytes(4));
    config(['database.connections.rfb.database' => $banco, 'database.connections.rfb.search_path' => $this->schema,
        'vendas_itbi.diretorio' => sys_get_temp_dir().'/'.$this->schema, 'vendas_itbi.espera_retentativa_ms' => 0,
        'vendas_itbi.cidades.sao_paulo.minimo' => 1, 'vendas_itbi.cidades.belo_horizonte.minimo' => 1, 'vendas_itbi.cidades.porto_alegre.minimo' => 1,
        'vendas_itbi.cidades.belo_horizonte.arquivos' => 2]);
    DB::purge('rfb');
    expect(DB::connection('rfb')->selectOne('select current_database() as b')->b)->toMatch('/(^|_)test(_|$)/');
    // Pela própria `rfb`: o `RefreshDatabase` deixa a `pgsql` numa transação que a outra conexão não enxerga.
    DB::connection('rfb')->statement("create schema {$this->schema}");
    (require base_path('database/migrations-rfb/2026_08_18_190000_criar_base_rfb.php'))->up();

    $this->sp = planilhaSp(vendasSp());
    $this->bhFalhas = 1;
    Http::fake(function ($request) {
        $url = rawurldecode($request->url());

        return match (true) {
            str_contains($url, '31501') => Http::response('<a href="https://x.sp/GUIAS-DE-ITBI-PAGAS-2024.xlsx">a</a><a href="https://x.sp/GUIAS DE ITBI PAGAS %2828012026%29 XLS.xlsx">b</a>'
                .'<a href="https://x.sp/GUIAS DE ITBI PAGAS %2830122026%29.xlsx">c</a><a href="https://x.sp/outra.xlsx">d</a>'),
            str_contains($url, '(30122026)') => Http::response($this->sp),
            str_contains($url, '(28012026)') => Http::response(planilhaSp([['data' => '2026-01-15', 'valor' => 590000, 'numero' => 200]])),
            str_contains($url, 'ckan.pbh') => Http::response(['result' => ['resources' => [
                ['name' => '01/2008 a 05/2024 - ITBI Relatórios', 'format' => 'CSV', 'url' => 'https://bh/velho'],
                ['name' => '2026 - Março -  ITBI Relatórios', 'format' => 'CSV', 'url' => 'https://bh/marco'],
                ['name' => '2026 - Novembro - ITBI Relatórios', 'format' => 'CSV', 'url' => 'https://bh/novembro'],
                ['name' => '2025 - Dezembro - ITBI Relatórios', 'format' => 'CSV', 'url' => 'https://bh/dezembro'],
                ['name' => 'Dicionário 2026', 'format' => 'PDF', 'url' => 'https://bh/pdf']]]]),
            str_contains($url, 'bh/novembro') && $this->bhFalhas-- > 0 => Http::response('<html>aguarde</html>'),
            str_contains($url, 'bh/') => Http::response("\xEF\xBB\xBFEndereco Completo;Bairro;Area Construida Adquirida;Tipo Construtivo Preponderante;Descrição Tipo Ocupacao (Unidade); Valor Declarado ;Data Quitacao\n"
                ."RUA DOS IPES 62 - APT 301 - FLORESTA - 31015-240 - BELO HORIZONTE - MG;FLORESTA;112,4;AP;RESIDENCIAL;305.000,00;01/11/2026\n"
                .'RUA DOS IPES 62 - APT 302 - FLORESTA - 31015-240 - BELO HORIZONTE - MG;FLORESTA;112,4;AP;RESIDENCIAL;315.000,00;0'.(str_contains($url, 'marco') ? 3 : 2)."/03/2026\n"
                ."RUA DOS IPES 64 - FLORESTA - 31015-240 - BELO HORIZONTE - MG;FLORESTA;90;CA;RESIDENCIAL;400.000,00;01/11/2026\n"),
            str_contains($url, 'dadosabertos.poa') => Http::response(['result' => ['resources' => [
                ['name' => 'ITBI 2025', 'format' => 'ZIP', 'url' => 'https://poa/2025'], ['name' => 'ITBI 2026', 'format' => 'ZIP', 'url' => 'https://poa/2026'], ['name' => 'ITBI 2024', 'format' => 'ZIP', 'url' => 'https://poa/2024']]]]),
            str_contains($url, 'poa/') => Http::response(zipItbi(['itbi.csv' => "numero_guia;data_pagamento;base_de_calculo;perc_transmitido;\"finalidade_construcao\";\"logradouro\";n_endereco;\"bairro\";\"cep\";area_constr_total;area_constr_privativa\n"
                .basename($url)."1;2026-03-20;250000.00;100.0000;\"APARTAMENTO\";\"Rua DAS HORTENSIAS\";101;\"CENTRO\";\"90640050\";76.68;51.41\n"
                .basename($url)."2;;337000.00;100.0000;\"APARTAMENTO\";\"Rua DAS HORTENSIAS\";101;\"CENTRO\";\"90640050\";60.23;52.62\n"])),
            default => Http::response('', 404),
        };
    });
});

afterEach(function () {
    DB::connection('rfb')->statement("drop schema if exists {$this->schema} cascade");
    DB::purge('rfb');
});

function carregarItbi(string $cidade = 'sao_paulo', bool $forcar = false): array
{
    return app(SincronizacaoVendasItbi::class)->executar($cidade, $forcar);
}

it('carrega só venda inteira de apartamento das duas planilhas mais novas de São Paulo', function () {
    expect(carregarItbi())->toMatchArray(['versao' => '2026-11-10', 'linhas' => 6]);
    $v = DB::connection('rfb')->table('lista_itbi_sao_paulo')->where('data', '2026-11-10')->first();
    expect($v->cep)->toBe('01234000')->and($v->numero)->toBe('100')->and((float) $v->valor)->toBe(620000.0)->and((float) $v->area)->toBe(100.0)->and($v->logradouro)->toBe('R DAS FLORES');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '2024'));
});

it('repetir sem novidade não recarrega, e carga quebrada deixa a anterior no ar', function () {
    carregarItbi();
    expect(carregarItbi())->toBe(['sem_mudanca' => true, 'versao' => '2026-11-10']);
    $this->sp = planilhaSp(vendasSp(), 'Outra coluna');
    expect(fn () => carregarItbi())->toThrow(RuntimeException::class, 'sem a coluna');
    config(['vendas_itbi.cidades.sao_paulo.minimo' => 1000]);
    $this->sp = planilhaSp(vendasSp());
    expect(fn () => carregarItbi(forcar: true))->toThrow(RuntimeException::class, 'abaixo do mínimo')
        ->and(DB::connection('rfb')->table('lista_itbi_sao_paulo')->count())->toBe(6)
        ->and(DB::connection('rfb')->table('lista_publica_carga')->whereNotNull('erro')->count())->toBe(2)
        ->and(DB::connection('rfb')->select("select tablename from pg_tables where schemaname = current_schema() and tablename like 'lista_itbi%'"))->toHaveCount(1);
});

it('lê Belo Horizonte, tenta de novo quando o portal devolve HTML e lê Porto Alegre no zip', function () {
    expect(carregarItbi('belo_horizonte')['linhas'])->toBe(3);   // a venda de 01/11 repete nos dois arquivos
    $bh = DB::connection('rfb')->table('lista_itbi_belo_horizonte')->orderByDesc('data')->first();
    expect($bh->cep)->toBe('31015240')->and($bh->numero)->toBe('62')->and((float) $bh->valor)->toBe(305000.0)->and((float) $bh->area)->toBe(112.4)->and($bh->data)->toBe('2026-11-01');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'bh/velho') || str_contains($r->url(), 'bh/dezembro'));
    expect(carregarItbi('porto_alegre')['linhas'])->toBe(2);
    expect((float) DB::connection('rfb')->table('lista_itbi_porto_alegre')->value('area'))->toBe(51.41);
});

it('calcula pela mediana das vendas parecidas do prédio, com a faixa da cidade', function () {
    carregarItbi();
    $r = app(ValorPorVendas::class)->calcular('01234-000', '100', 105);
    expect($r)->toMatchArray(['encontrado' => true, 'valor_m2' => 6000.0, 'valor' => 630000.0, 'minimo' => 542000.0, 'maximo' => 762000.0, 'dados_ate' => '2026-11-10'])
        ->and($r['vendas'])->toHaveCount(3)->and($r['predio'])->toMatchArray(['cidade' => 'São Paulo', 'uf' => 'SP', 'numero' => '100']);
});

it('sem vendas suficientes não inventa preço e diz o motivo', function () {
    $valor = app(ValorPorVendas::class);
    expect($valor->calcular('01234000', '100', 100)['motivo'])->toContain('sendo atualizada');
    carregarItbi();
    expect($valor->calcular('01234000', '999', 100)['motivo'])->toContain('São Paulo, Belo Horizonte e Porto Alegre')
        ->and($valor->calcular('01234000', '100', 75)['motivo'])->toContain('de 50 a 100 m²')
        ->and($valor->calcular('01234000', '100', 50)['motivo'])->toContain('poucas vendas')
        ->and($valor->calcular('01234000', '100', 50)['encontrado'])->toBeFalse();
});

it('a API recusa antes de cobrar, e com vendas abre o lote a R$ 0', function () {
    Bus::fake();
    carregarItbi();
    $owner = User::factory()->create(['credits' => 0]);
    $owner->update(['cpf' => '52998224725']);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    config(['api.relatorios.contas' => [$conta->id], 'api.relatorios.isentas' => [$conta->id]]);
    $h = ['Authorization' => 'Bearer '.app(TokenApiService::class)->emitir($conta->refresh(), $owner, 'Ficha', ['consultas:todas'])['texto'], 'Accept' => 'application/json'];
    $imovel = ['cep' => '01234-000', 'numero' => '100', 'area' => 100];

    $this->postJson('/v1/orcamento/documento/quanto-vale', ['imovel' => ['cep' => '123'] + $imovel], $h)->assertStatus(422);
    $this->postJson('/v1/orcamento/documento/quanto-vale', ['imovel' => ['area' => 75] + $imovel], $h)->assertOk()->assertJsonPath('data.0.liberado', false);
    $this->postJson('/v1/documentos/quanto-vale', ['imovel' => ['area' => 75] + $imovel, 'referencia' => 'ficha-0', 'emolumento_max' => 0], $h)->assertStatus(422);
    expect(ConsultaLote::count())->toBe(0);
    $this->postJson('/v1/orcamento/documento/quanto-vale', ['imovel' => $imovel], $h)->assertOk()
        ->assertJsonPath('data.0.liberado', true)->assertJsonPath('data.0.predio.area_maxima', 100.0)->assertJsonPath('data.0.total', 4.9)->assertJsonPath('data.0.emolumento', 0.0);
    $this->postJson('/v1/documentos/quanto-vale', ['imovel' => $imovel, 'referencia' => 'ficha-1', 'emolumento_max' => 0], $h)->assertStatus(202);
    expect(ConsultaLote::sole()->fontes_selecionadas)->toBe(['valor_imovel_vendas']);
    config(['api.relatorios.quanto_vale_aberto' => false]);
    $this->postJson('/v1/orcamento/documento/quanto-vale', ['imovel' => $imovel], $h)->assertOk()->assertJsonPath('data.0.motivo', 'Este documento não está à venda agora.');
});

it('a fonte grava a estimativa, a ficha do PDF explica e a API devolve', function () {
    carregarItbi();
    $fonte = app(FonteRegistry::class)->get('valor_imovel_vendas');
    expect($fonte)->toBeInstanceOf(ValorImovelVendasFonte::class);
    $r = app(ProviderResolver::class)->resolver($fonte->provider())->consultar($fonte->slug(), ['cep' => '01234000', 'numero' => '100', 'area' => 100.0]);
    $bloco = $fonte->normalizar($r->raw, $r->status)['valor_imovel_vendas'];
    expect($r->price)->toBe(0.0)->and($bloco['status_consulta'])->toBe('SUCESSO')->and(AndamentoApi::valor($bloco))->toMatchArray(['encontrado' => true, 'valor' => 600000.0]);
    $texto = json_encode($fonte->fichasComprovante($bloco), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    expect($texto)->toContain('R$ 600.000')->toContain('de R$ 516.000 a R$ 726.000')->toContain('não é laudo de avaliação')->toContain('10/11/2026');
    $sem = app(ProviderResolver::class)->resolver('vendas_itbi')->consultar($fonte->slug(), ['cep' => '01234000', 'numero' => '100', 'area' => 50.0]);
    expect($sem->status)->toBe('indeterminado')->and($fonte->normalizar($sem->raw, $sem->status)['valor_imovel_vendas']['mensagem'])->toContain('poucas vendas');
    expect(AndamentoApi::valor(['mensagem' => 'Poucas vendas.']))->toBe(['encontrado' => false, 'motivo' => 'Poucas vendas.']);
});

it('o PDF mostra o prédio e a prefeitura da cidade dele, nunca o documento de quem pediu', function (string $cidade, string $uf, bool $brasao) {
    $estimativa = ['encontrado' => true, 'orgao' => 'Prefeitura de '.$cidade, 'origem' => 'https://dados.exemplo.gov.br/itbi', 'area' => 50, 'valor' => 300000,
        'minimo' => 270000, 'maximo' => 360000, 'valor_m2' => 6000, 'valor_rotulo' => 'declarado na compra', 'dados_ate' => '2026-11-10', 'vendas' => [],
        'predio' => ['logradouro' => 'RUA A', 'numero' => '100', 'bairro' => '', 'cidade' => $cidade, 'uf' => $uf, 'area_rotulo' => 'área privativa']];
    $pagina = (new \App\Support\Pdf\Comprovante)->paginas(1, 'valor_imovel_vendas', ['documento' => '11222333000181', 'bloco' => ['status_consulta' => 'SUCESSO', 'estimativa' => $estimativa]])[0];

    expect($pagina['alvo'])->toMatchArray(['nome' => 'RUA A, 100', 'identificador' => "{$cidade}/{$uf}"])
        ->and($pagina['fonte']['orgao'])->toBe('Prefeitura de '.$cidade)->and($pagina['fonte']['logo'] !== null)->toBe($brasao)
        ->and($pagina['prova']['endereco'])->toBe('dados.exemplo.gov.br/itbi')
        ->and($pagina['lembrete'])->not->toContain('11.222.333');
})->with([['São Paulo', 'SP', true], ['Belo Horizonte', 'MG', false], ['Porto Alegre', 'RS', false]]);
