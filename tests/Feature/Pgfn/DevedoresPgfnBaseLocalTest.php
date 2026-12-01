<?php

use App\Services\Pgfn\DevedoresPgfn;
use App\Services\Pgfn\OrigemDadosAbertosPgfn;
use App\Services\Pgfn\SincronizacaoDevedoresPgfn;
use Illuminate\Support\Facades\DB;

/**
 * Carga trimestral + busca contra um Postgres DE VERDADE.
 *
 * 🔴 No contêiner de teste a conexão `rfb` aponta para o banco `rfb` de PRODUÇÃO (mesmo servidor,
 * sem `RFB_DB_DATABASE` no ambiente). Por isso cada teste redireciona a conexão para um schema
 * descartável dentro de `oficialdata_test` — e a trava abaixo recusa rodar em qualquer banco que
 * não termine em `_test`.
 */
beforeEach(function () {
    $banco = (string) config('database.connections.pgsql.database');

    // `_test` como palavra do nome: `oficialdata_test`, o da worktree e o de cada processo do
    // `--parallel` (`oficialdata_test_test_2`). Recusa `oficialdata` e `rfb`.
    if (! preg_match('/(^|_)test(_|$)/', $banco)) {
        throw new RuntimeException("Recusado: o banco de teste é `{$banco}`, sem `_test` no nome.");
    }

    $this->schema = 'pgfn_t'.bin2hex(random_bytes(4));
    DB::connection('pgsql')->statement("create schema {$this->schema}");

    config([
        'database.connections.rfb.database' => $banco,
        'database.connections.rfb.search_path' => $this->schema,
        'pgfn.disponivel_forcado' => null,
        'pgfn.trabalho.diretorio' => sys_get_temp_dir().'/'.$this->schema,
        'pgfn.trabalho.disco_livre_minimo_gb' => 0,
    ]);
    DB::purge('rfb');

    expect(DB::connection('rfb')->selectOne('select current_database() as b')->b)->toMatch('/(^|_)test(_|$)/');

    (require base_path('database/migrations-rfb/2026_08_18_190000_criar_base_rfb.php'))->up();
});

afterEach(function () {
    DB::purge('rfb');
    DB::connection('pgsql')->statement("drop schema if exists {$this->schema} cascade");
});

/** Origem fingida: cada "download" escreve um zip montado a partir das linhas do teste. */
function origemPgfn(array $trimestres): OrigemDadosAbertosPgfn
{
    return new class($trimestres) extends OrigemDadosAbertosPgfn
    {
        public function __construct(private array $trimestres) {}

        public function ultimoTrimestre(): ?string
        {
            return array_key_last($this->trimestres);
        }

        public function baixar(string $trimestre, string $arquivo, string $destino): int
        {
            $zip = new ZipArchive;
            $zip->open($destino, ZipArchive::CREATE | ZipArchive::OVERWRITE);

            foreach ($this->trimestres[$trimestre][$arquivo] ?? [] as $i => $csv) {
                $zip->addFromString("parte_{$i}.csv", mb_convert_encoding($csv, 'ISO-8859-1', 'UTF-8'));
            }

            $zip->close();

            return (int) filesize($destino);
        }
    };
}

const PGFN_T_SIDA = 'CPF_CNPJ;TIPO_PESSOA;TIPO_DEVEDOR;NOME_DEVEDOR;UF_DEVEDOR;UNIDADE_RESPONSAVEL;NUMERO_INSCRICAO;TIPO_SITUACAO_INSCRICAO;SITUACAO_INSCRICAO;RECEITA_PRINCIPAL;DATA_INSCRICAO;INDICADOR_AJUIZADO;VALOR_CONSOLIDADO';
const PGFN_T_PREV = 'CPF_CNPJ;TIPO_PESSOA;TIPO_DEVEDOR;NOME_DEVEDOR;UF_DEVEDOR;UNIDADE_RESPONSAVEL;NUMERO_INSCRICAO;TIPO_SITUACAO_INSCRICAO;SITUACAO_INSCRICAO;TIPO_CREDITO;DATA_INSCRICAO;INDICADOR_AJUIZADO;VALOR_CONSOLIDADO';
const PGFN_T_FGTS = 'CPF_CNPJ;TIPO_PESSOA;TIPO_DEVEDOR;NOME_DEVEDOR;UF_DEVEDOR;UNIDADE_RESPONSAVEL;ENTIDADE_RESPONSAVEL;UNIDADE_INSCRICAO;NUMERO_INSCRICAO;TIPO_SITUACAO_INSCRICAO;SITUACAO_INSCRICAO;RECEITA_PRINCIPAL;DATA_INSCRICAO;INDICADOR_AJUIZADO;VALOR_CONSOLIDADO';

/** Um trimestre com os três arquivos. `$sida` são linhas extras do não previdenciário. */
function trimestrePgfn(array $sida = []): array
{
    return [
        'Dados_abertos_Nao_Previdenciario.zip' => [
            implode("\n", array_merge([PGFN_T_SIDA,
                '19.131.243/0001-97;Pessoa jurídica;PRINCIPAL;EMPRESA ALFA LTDA;SP;SAO PAULO;80224165738;Em cobrança;ATIVA EM COBRANCA;Receita da dívida ativa - COFINS;10/03/2024;NAO;7317.40',
                'XXX456.789XX;Pessoa física;CORRESPONSAVEL;JOSÉ ANTÔNIO FAGUNDES;SP;SAO PAULO;80224165738;Em cobrança;ATIVA EM COBRANCA;Receita da dívida ativa - COFINS;10/03/2024;NAO;7317.40',
                'XXX111.222XX;Pessoa física;PRINCIPAL;MARIA DA SILVA;RJ;RIO;80125000001;Em cobrança;ATIVA EM COBRANCA;Receita da dívida ativa - IRPF;01/01/2025;NAO;100.00',
                'XXX111.222XX;Pessoa física;PRINCIPAL;MARIA DA SILVA;BA;SALVADOR;80125000002;Em cobrança;ATIVA EM COBRANCA;Receita da dívida ativa - IRPF;01/01/2025;NAO;200.00',
            ], $sida))."\n",
        ],
        'Dados_abertos_Previdenciario.zip' => [
            PGFN_T_PREV."\n".'19.131.243/0001-97;Pessoa jurídica;Principal;EMPRESA ALFA LTDA;SP;1ª REGIÃO;354880225;Em cobrança;INSCRICAO DE CREDITO EM DIVIDA ATIVA;Contribuição Segurados;01/02/2020;SIM;1500.10'."\n",
        ],
        'Dados_abertos_FGTS.zip' => [
            PGFN_T_FGTS."\n".'14.294.326/0001-83;Pessoa jurídica;Principal;IMOBILIARIA FORTALEZA LTDA;AC;ACRE;PGFN;1ª REGIÃO;FGAC202200129;Em cobrança;AJUIZADA;Contribuições FGTS;21/12/2022;SIM;56338.12'."\n",
        ],
    ];
}

function sincronizarPgfn(array $trimestres, bool $forcar = false): array
{
    return (new SincronizacaoDevedoresPgfn(origemPgfn($trimestres), app(\App\Services\Pgfn\ImportadorInscricoesPgfn::class)))
        ->executar(forcar: $forcar);
}

it('não está disponível antes da primeira carga', function () {
    expect(app(DevedoresPgfn::class)->disponivel())->toBeFalse()
        ->and(app(DevedoresPgfn::class)->buscar('19131243000197')['status'])->toBe('base_indisponivel');
});

it('carrega os três sistemas, publica e acha a PJ pelo CNPJ inteiro', function () {
    $r = sincronizarPgfn(['2026_trimestre_02' => trimestrePgfn()]);

    expect($r['linhas'])->toBe(6)->and($r['trimestre'])->toBe('2026_trimestre_02');

    $busca = app(DevedoresPgfn::class)->buscar('19.131.243/0001-97');

    expect($busca['status'])->toBe('encontrado')
        ->and($busca['posicao'])->toBe('06/2026')
        ->and(collect($busca['inscricoes'])->pluck('sistema')->sort()->values()->all())->toBe(['PREV', 'SIDA'])
        ->and(collect($busca['inscricoes'])->sum('valor'))->toBe(8817.5);
});

it('casa PF por máscara + nome canônico e nunca só pela máscara', function () {
    sincronizarPgfn(['2026_trimestre_02' => trimestrePgfn()]);
    $base = app(DevedoresPgfn::class);

    $achou = $base->buscar('123.456.789-09', 'José Antonio Fagundes');

    expect($achou['status'])->toBe('encontrado')
        ->and($achou['inscricoes'][0]['tipo_devedor'])->toBe('CORRESPONSAVEL')
        ->and($achou['inscricoes'][0]['inscricao'])->toBe('80224165738')
        ->and($base->buscar('123.456.789-09', 'OUTRA PESSOA')['status'])->toBe('nada_consta')
        ->and($base->buscar('123.456.789-09')['status'])->toBe('nome_obrigatorio')
        ->and($base->buscar('123')['status'])->toBe('documento_invalido');
});

it('declara ambiguidade quando máscara + nome aparecem em UFs diferentes, e a UF do alvo desempata', function () {
    sincronizarPgfn(['2026_trimestre_02' => trimestrePgfn()]);
    $base = app(DevedoresPgfn::class);

    $ambiguo = $base->buscar('000.111.222-85', 'Maria da Silva');
    $desempatado = $base->buscar('000.111.222-85', 'Maria da Silva', 'ba');

    expect($ambiguo['status'])->toBe('ambiguo')
        ->and($ambiguo['ufs'])->toBe(['BA', 'RJ'])
        ->and($desempatado['status'])->toBe('encontrado')
        ->and($desempatado['inscricoes'])->toHaveCount(1)
        ->and($desempatado['inscricoes'][0]['valor'])->toBe(200.0);
});

/**
 * Casos medidos em 2026-09-25 contra a InfoSimples: o cadastro trazia "Werley Santos Maia" para o
 * CPF de WESLEY DOS SANTOS MAIA, e "José Antonio" para JOSE ANTONIO FAGUNDES — o casamento exato
 * dava falso "nada consta" nos dois.
 */
it('casa nome aproximado quando há UM só candidato compatível dentro da máscara', function () {
    sincronizarPgfn(['2026_trimestre_02' => trimestrePgfn([
        'XXX475.086XX;Pessoa física;CORRESPONSAVEL;WESLEY DOS SANTOS MAIA;MG;BH;6042304023300;Em cobrança;ATIVA EM COBRANCA;Simples Nacional;01/01/2023;NAO;1482.95',
        'XXX475.086XX;Pessoa física;PRINCIPAL;MARCIO DOS SANTOS PINTO;DF;BSB;1042407759957;Em cobrança;ATIVA EM COBRANCA;IRPF;01/01/2024;NAO;10.00',
    ])]);
    $base = app(DevedoresPgfn::class);

    $werley = $base->buscar('051.475.086-35', 'Werley Santos Maia');
    $jose = $base->buscar('123.456.789-09', 'José Antonio');

    expect($werley['status'])->toBe('encontrado')
        ->and($werley['casamento'])->toBe('aproximado')
        ->and($werley['nome_origem'])->toBe('WESLEY DOS SANTOS MAIA')
        ->and($werley['inscricoes'])->toHaveCount(1)
        ->and($jose['status'])->toBe('encontrado')
        ->and($jose['nome_origem'])->toBe('JOSE ANTONIO FAGUNDES')
        ->and($base->buscar('123.456.789-09', 'José Antônio Fagundes')['casamento'])->toBe('exato');
});

it('nome de uma palavra só nunca casa por aproximação, e dois candidatos compatíveis são ambíguos', function () {
    sincronizarPgfn(['2026_trimestre_02' => trimestrePgfn([
        'XXX456.789XX;Pessoa física;PRINCIPAL;JOSE ANTONIO SILVA;SP;SP;80125000009;Em cobrança;ATIVA EM COBRANCA;IRPF;01/01/2025;NAO;1.00',
    ])]);
    $base = app(DevedoresPgfn::class);

    expect($base->buscar('123.456.789-09', 'José')['status'])->toBe('nada_consta')
        ->and($base->buscar('123.456.789-09', 'José Antonio')['status'])->toBe('ambiguo')
        ->and($base->buscar('123.456.789-09', 'Pedro Alvares')['status'])->toBe('nada_consta');
});

it('responde nada consta para CNPJ fora da base', function () {
    sincronizarPgfn(['2026_trimestre_02' => trimestrePgfn()]);

    expect(app(DevedoresPgfn::class)->buscar('11222333000181')['status'])->toBe('nada_consta');
});

/**
 * 🔴 O incidente de 2026-10-24: o snapshot era `unlogged`, a recuperação de crash do Postgres o
 * TRUNCOU e a view ficou de pé. `disponivel()` olhava só o registro da carga, então a base vazia
 * se declarava pronta e respondia "nada consta" — dizer que ninguém deve nada à União quando a
 * resposta certa é "não sei". O `truncate` aqui é o crash: mesma tabela publicada, zero linha.
 */
it('base publicada mas vazia se declara indisponível, em vez de jurar que ninguém deve', function () {
    sincronizarPgfn(['2026_trimestre_02' => trimestrePgfn()]);
    $base = app(DevedoresPgfn::class);

    expect($base->disponivel())->toBeTrue()
        ->and($base->buscar('11222333000181')['status'])->toBe('nada_consta');

    $publicada = app(SincronizacaoDevedoresPgfn::class)->tabelaPublicada();
    DB::connection('rfb')->statement('truncate table "'.$publicada.'"');

    expect($publicada)->not->toBeNull()
        ->and($base->disponivel())->toBeFalse()
        ->and($base->buscar('11222333000181')['status'])->toBe('base_indisponivel');
});

it('no trimestre seguinte apura entradas e saídas e descarta o snapshot velho', function () {
    $t2 = trimestrePgfn();
    $t3 = trimestrePgfn(['11.222.333/0001-81;Pessoa jurídica;PRINCIPAL;NOVA DEVEDORA LTDA;MG;BH;80626000001;Em cobrança;ATIVA EM COBRANCA;Receita da dívida ativa - IRPJ;05/05/2026;NAO;999.99']);
    // A imobiliária quitou o FGTS: some do trimestre 3.
    $t3['Dados_abertos_FGTS.zip'] = [PGFN_T_FGTS."\n"];

    sincronizarPgfn(['2026_trimestre_02' => $t2]);
    $r = sincronizarPgfn(['2026_trimestre_02' => $t2, '2026_trimestre_03' => $t3]);

    $eventos = DB::connection('rfb')->table('pgfn_inscricao_evento')->orderBy('tipo')->get();
    $tabelas = collect(DB::connection('rfb')->select("select relname from pg_class where relname ~ '^pgfn_inscricoes_c[0-9]+$'"))->pluck('relname');

    expect($r['entradas'])->toBe(1)->and($r['saidas'])->toBe(1)
        ->and($eventos->pluck('tipo')->all())->toBe(['E', 'S'])
        ->and($eventos->firstWhere('tipo', 'S')->inscricao)->toBe('FGAC202200129')
        ->and($tabelas)->toHaveCount(1)
        ->and(app(DevedoresPgfn::class)->buscar('11222333000181')['status'])->toBe('encontrado')
        ->and(app(DevedoresPgfn::class)->buscar('14294326000183')['status'])->toBe('nada_consta');
});

it('o comando agendado carrega o trimestre novo e depois vira no-op até sair outro', function () {
    app()->instance(OrigemDadosAbertosPgfn::class, origemPgfn(['2026_trimestre_02' => trimestrePgfn()]));

    $this->artisan('pgfn:devedores-sync')
        ->expectsOutputToContain('2026_trimestre_02 publicado: 6 linhas')
        ->assertExitCode(0);

    $this->artisan('pgfn:devedores-sync')
        ->expectsOutputToContain('já está publicado')
        ->assertExitCode(0);
});

it('não recarrega o trimestre já publicado sem --forcar', function () {
    sincronizarPgfn(['2026_trimestre_02' => trimestrePgfn()]);

    expect(fn () => sincronizarPgfn(['2026_trimestre_02' => trimestrePgfn()]))
        ->toThrow(RuntimeException::class, 'já está publicado');
});
