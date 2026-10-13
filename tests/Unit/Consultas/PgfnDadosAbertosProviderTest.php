<?php

use App\Services\Consultas\Fontes\Advocacia\PgfnDevedoresFonte;
use App\Services\Consultas\Providers\PgfnDadosAbertosProvider;
use App\Services\Pgfn\DevedoresPgfn;
use App\Services\Pgfn\SincronizacaoDevedoresPgfn;

/**
 * O provider traduz a busca local para o MESMO envelope que a InfoSimples devolve em
 * `receita-federal/pgfn/devedores` — `naturezas_debitos[{descricao, total, debitos[{inscricao,
 * valor_divida}]}]` —, para que `PgfnDevedoresFonte::mapearSucesso()` e a tela não saibam de onde
 * o dado veio, e a comparação lado a lado com a revenda seja direta.
 */
function devedoresFake(array $resultado): DevedoresPgfn
{
    return new class($resultado) extends DevedoresPgfn
    {
        public array $chamada = [];

        public function __construct(private readonly array $resultado) {}

        public function buscar(string $documento, ?string $nome = null, ?string $uf = null): array
        {
            $this->chamada = [$documento, $nome, $uf];

            return $this->resultado;
        }
    };
}

function inscricaoPgfn(array $sobre = []): array
{
    return array_merge([
        'sistema' => 'SIDA', 'tipo_devedor' => 'PRINCIPAL', 'nome' => 'EMPRESA ALFA LTDA', 'uf' => 'SP',
        'unidade' => 'SAO PAULO', 'inscricao' => '80224165738', 'tipo_situacao' => 'Em cobrança',
        'situacao' => 'ATIVA EM COBRANCA', 'receita' => 'Receita da dívida ativa - COFINS',
        'data_inscricao' => '2024-03-10', 'ajuizado' => false, 'valor' => 7317.40,
    ], $sobre);
}

it('agrupa as inscrições por natureza no envelope da InfoSimples', function () {
    $provider = new PgfnDadosAbertosProvider(devedoresFake([
        'status' => 'encontrado', 'trimestre' => '2026_trimestre_02', 'posicao' => '06/2026', 'ufs' => ['SP'],
        'inscricoes' => [
            inscricaoPgfn(),
            inscricaoPgfn(['inscricao' => '80426898141', 'receita' => 'Receita da dívida ativa - Simples Nacional', 'valor' => 100.0]),
            inscricaoPgfn(['sistema' => 'PREV', 'inscricao' => '354880225', 'receita' => 'Contribuição Segurados', 'valor' => 1500.10]),
            inscricaoPgfn(['inscricao' => '80624000001', 'receita' => 'R D Ativa - Contribuição Previdenciária Sobre Receita Bruta', 'valor' => 10.0]),
            inscricaoPgfn(['sistema' => 'FGTS', 'inscricao' => 'FGSP2022', 'receita' => 'Contribuições FGTS', 'valor' => 50.0]),
            inscricaoPgfn(['inscricao' => '80525000009', 'receita' => 'Receita da dívida ativa - Multa - CLT', 'valor' => 5.0]),
        ],
    ]));

    $r = $provider->consultar('', ['documento' => '19131243000197']);
    $d0 = $r->raw['data'][0];
    $naturezas = collect($d0['naturezas_debitos'])->keyBy('descricao');

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()->and($r->price)->toBe(0.0)
        ->and($naturezas->keys()->sort()->values()->all())->toBe([
            'FGTS', 'Não tributário', 'Tributário - Demais débitos', 'Tributário - Previdenciário', 'Tributário - Simples Nacional',
        ])
        ->and($naturezas['Tributário - Previdenciário']['total'])->toBe(1510.1)
        ->and($naturezas['Tributário - Demais débitos']['debitos'][0])->toMatchArray(['inscricao' => '80224165738', 'valor_divida' => 7317.4])
        ->and($d0['total_divida'])->toBe(8982.5)
        ->and($d0['nome'])->toBe('EMPRESA ALFA LTDA')
        ->and($d0['uf'])->toBe('SP')
        ->and($d0['posicao'])->toBe('06/2026');
});

it('mostra a inscrição do SIDA como o portal: 11 dígitos, DV à parte', function () {
    $d0 = (new PgfnDadosAbertosProvider(devedoresFake([
        'status' => 'encontrado', 'posicao' => '06/2026', 'ufs' => ['SP'],
        'inscricoes' => [inscricaoPgfn(['inscricao' => '8022416573821']), inscricaoPgfn(['sistema' => 'PREV', 'inscricao' => '186574401'])],
    ])))->consultar('', ['documento' => '19131243000197'])->raw['data'][0];

    $debitos = collect($d0['naturezas_debitos'])->flatMap(fn ($n) => $n['debitos']);

    expect($debitos->pluck('inscricao')->sort()->values()->all())->toBe(['186574401', '80224165738'])
        ->and($debitos->firstWhere('inscricao', '80224165738')['inscricao_completa'])->toBe('8022416573821')
        ->and($debitos->firstWhere('inscricao', '186574401')['inscricao_completa'])->toBe('186574401');
});

it('só "Em cobrança" faz constar; parcelada, garantida e suspensa vão à parte', function () {
    $d0 = (new PgfnDadosAbertosProvider(devedoresFake([
        'status' => 'encontrado', 'posicao' => '06/2026', 'ufs' => ['AL'],
        'inscricoes' => [inscricaoPgfn(['inscricao' => '4342403846605', 'tipo_situacao' => 'Benefício Fiscal', 'situacao' => 'ATIVA NAO AJUIZAVEL NEGOCIADA NO SISPAR', 'valor' => 1215227.10])],
    ])))->consultar('', ['documento' => '06007841000107'])->raw['data'][0];

    $bloco = (new PgfnDevedoresFonte)->normalizar(['data' => [$d0]])['pgfn_devedores'];

    expect($d0['naturezas_debitos'])->toBe([])
        ->and($d0['total_divida'])->toBe(0.0)
        ->and($d0['outras_inscricoes'][0])->toMatchArray(['inscricao' => '43424038466', 'inscricao_completa' => '4342403846605', 'tipo_situacao' => 'Benefício Fiscal'])
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['outras_inscricoes'])->toHaveCount(1)
        ->and($bloco['mensagem'])->toContain('1 inscrição parcelada, garantida ou suspensa');
});

it('classifica a natureza como a revenda (casos medidos no lote 772 contra o 770)', function (string $receita, string $esperada) {
    expect(PgfnDadosAbertosProvider::natureza('SIDA', $receita))->toBe($esperada);
})->with([
    ['R D Ativa - Contribuição Empresa/Empregador', 'Tributário - Previdenciário'],
    ['R D Ativa - Cide - Sebrae/Apex/ABDI', 'Tributário - Previdenciário'],
    ['R D Ativa - Contribuição Terceiros - Incra', 'Tributário - Previdenciário'],
    ['Receita da dívida ativa - Custas judiciais', 'Tributário - Demais débitos'],
    ['R D Ativa - Simples Nacional', 'Tributário - Simples Nacional'],
    ['Receita da dívida ativa - Multa - CLT', 'Não tributário'],
    ['Receita da dívida ativa - COFINS', 'Tributário - Demais débitos'],
]);

it('nada consta volta relação VAZIA e presente — nunca ausente', function () {
    $r = (new PgfnDadosAbertosProvider(devedoresFake(['status' => 'nada_consta', 'posicao' => '06/2026', 'trimestre' => '2026_trimestre_02'])))
        ->consultar('', ['documento' => '11222333000181']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['naturezas_debitos'])->toBe([])
        ->and($r->raw['data'][0]['total_divida'])->toBe(0.0);
});

it('base fora do ar é retry, e homônimo sem UF não cobra nem acusa', function () {
    $indisponivel = (new PgfnDadosAbertosProvider(devedoresFake(['status' => 'base_indisponivel'])))->consultar('', ['documento' => '1']);
    $ambiguo = (new PgfnDadosAbertosProvider(devedoresFake(['status' => 'ambiguo', 'ufs' => ['BA', 'RJ']])))->consultar('', ['documento' => '1']);
    $semNome = (new PgfnDadosAbertosProvider(devedoresFake(['status' => 'nome_obrigatorio'])))->consultar('', ['documento' => '1']);

    expect($indisponivel->status)->toBe('retry')
        ->and($ambiguo->status)->toBe('erro_participante')
        ->and($ambiguo->mensagem)->toContain('BA, RJ')
        ->and($semNome->status)->toBe('erro_participante');
});

it('repassa documento, nome e UF para a busca', function () {
    $fake = devedoresFake(['status' => 'nada_consta']);
    (new PgfnDadosAbertosProvider($fake))->consultar('', ['documento' => '12345678909', 'nome' => 'JOSE', 'uf' => 'SP']);

    expect($fake->chamada)->toBe(['12345678909', 'JOSE', 'SP']);
});

it('a fonte troca de provedor pela env e só manda nome/UF ao provedor próprio', function () {
    $fonte = new PgfnDevedoresFonte;
    $alvoPf = ['tipo_pessoa' => 'PF', 'documento' => '12345678909', 'nome' => 'José Fagundes', 'uf' => 'SP'];

    config(['consultas.pgfn_devedores_provider' => 'infosimples']);
    expect($fonte->provider())->toBe('infosimples')
        ->and($fonte->params($alvoPf))->toBe(['cpf' => '12345678909']);

    config(['consultas.pgfn_devedores_provider' => 'pgfn_dados_abertos']);
    expect($fonte->provider())->toBe('pgfn_dados_abertos')
        ->and($fonte->params($alvoPf))->toBe(['documento' => '12345678909', 'nome' => 'José Fagundes', 'uf' => 'SP'])
        ->and($fonte->aplicavelPara($alvoPf))->toBeTrue()
        ->and($fonte->aplicavelPara(['tipo_pessoa' => 'PF', 'documento' => '12345678909', 'nome' => '']))->toBeFalse()
        ->and($fonte->aplicavelPara(['tipo_pessoa' => 'PJ', 'documento' => '19131243000197']))->toBeTrue()
        ->and($fonte->motivoIndisponivel([]))->toContain('nome completo');
});

it('a fonte fica pronta no provedor próprio só com a base carregada', function () {
    config([
        'consultas.pgfn_devedores_provider' => 'pgfn_dados_abertos',
        'advocacia.fontes_publicas_liberadas' => ['pgfn_devedores'],
    ]);
    cache()->forget('pgfn:devedores:disponivel');

    app()->instance(DevedoresPgfn::class, new class(app(SincronizacaoDevedoresPgfn::class)) extends DevedoresPgfn
    {
        public function disponivel(): bool
        {
            return false;
        }
    });
    expect((new PgfnDevedoresFonte)->pronta())->toBeFalse();

    cache()->forget('pgfn:devedores:disponivel');
    app()->instance(DevedoresPgfn::class, new class(app(SincronizacaoDevedoresPgfn::class)) extends DevedoresPgfn
    {
        public function disponivel(): bool
        {
            return true;
        }
    });
    expect((new PgfnDevedoresFonte)->pronta())->toBeTrue();
});

it('sem documento da origem, o positivo sai com comprovante nosso por natureza', function () {
    expect(new PgfnDevedoresFonte)->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem::class)
        ->and((new PgfnDevedoresFonte)->colunasComprovante())->toBe(['descricao' => 'Natureza da dívida', 'total' => 'Total (R$)']);
});

it('a tela diz a posição do retrato quando o dado vem dos dados abertos', function () {
    $raw = (new PgfnDadosAbertosProvider(devedoresFake([
        'status' => 'encontrado', 'trimestre' => '2026_trimestre_02', 'posicao' => '06/2026', 'ufs' => ['SP'],
        'inscricoes' => [inscricaoPgfn()],
    ])))->consultar('', ['documento' => '19131243000197'])->raw;

    $bloco = (new PgfnDevedoresFonte)->normalizar($raw)['pgfn_devedores'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['posicao'])->toBe('06/2026')
        ->and($bloco['mensagem'])->toContain('posição de 06/2026')
        ->and($bloco['registros'][0]['descricao'])->toBe('Tributário - Demais débitos');
});
