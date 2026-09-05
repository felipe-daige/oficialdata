<?php

use App\Services\Consultas\Fontes\Advocacia\ParticipacaoSocietariaFonte;
use App\Services\Consultas\Providers\RfbDumpProvider;
use App\Services\Patrimonio\PatrimonioService;
use App\Services\Rfb\NomeCanonico;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Support\Bem;
use App\Support\Cnpj;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Participação societária pelo dump da RFB (docs/produtos/busca-de-bens/estado-atual.md §11.4).
 *
 * O que estes testes protegem, em ordem de gravidade:
 * 1. **o achado nunca sobe de indício** — o CPF do sócio vem mascarado e o casamento é máscara+nome;
 * 2. **CPF sem nome não consulta** — a máscara sozinha aponta ~25 pessoas diferentes (medido);
 * 3. a raiz de 8 dígitos vira CNPJ completo pela conta oficial, não por chute;
 * 4. participação encerrada não é renderizada como patrimônio atual;
 * 5. os dois lados do casamento de nome usam a MESMA normalização.
 */
function fakeParticipacao(array $resultado): ParticipacaoSocietaria
{
    return new class($resultado) extends ParticipacaoSocietaria
    {
        public function __construct(private readonly array $resultado) {}

        public function buscar(string $documento, ?string $nome = null): array
        {
            return $this->resultado;
        }
    };
}

it('mascara o CPF como a Receita publica: 6 dígitos do meio', function () {
    expect(ParticipacaoSocietaria::mascara('123.456.789-09'))->toBe('***456789**')
        ->and(ParticipacaoSocietaria::mascara('12345678909'))->toBe('***456789**')
        ->and(ParticipacaoSocietaria::mascara('123456'))->toBeNull()
        ->and(ParticipacaoSocietaria::mascara('19131243000197'))->toBeNull()
        ->and(ParticipacaoSocietaria::normalizarMascara('***.456.789-**'))->toBe('***456789**')
        ->and(ParticipacaoSocietaria::normalizarMascara('***456789**'))->toBe('***456789**')
        // Seis dígitos soltos não viram um CPF parcial por acidente.
        ->and(ParticipacaoSocietaria::normalizarMascara('456789'))->toBeNull();
});

it('normaliza nome dos dois lados do casamento para a mesma forma', function () {
    expect(NomeCanonico::normalizar('José  Antônio da Conceição'))->toBe('JOSE ANTONIO DA CONCEICAO')
        ->and(NomeCanonico::normalizar('  maria da graça  '))->toBe('MARIA DA GRACA')
        // O dump vem em LATIN1; o cadastro em UTF-8. Os dois têm de cair no mesmo lugar.
        ->and(NomeCanonico::normalizar(mb_convert_encoding('JOSÉ DA SILVA', 'ISO-8859-1', 'UTF-8')))
        ->toBe('JOSE DA SILVA');
});

it('calcula o CNPJ da matriz a partir da raiz de 8 dígitos', function () {
    // Banco do Brasil: raiz 00000000 → 00.000.000/0001-91.
    expect(Cnpj::daRaiz('00000000'))->toBe('00000000000191')
        ->and(Cnpj::valido(Cnpj::daRaiz('42858754')))->toBeTrue()
        ->and(Cnpj::daRaiz('123'))->toBe('123');
});

it('não consulta CPF sem nome — a máscara sozinha aponta dezenas de pessoas', function () {
    $fonte = new ParticipacaoSocietariaFonte;

    expect($fonte->aplicavelPara(['documento' => '12345678909', 'nome' => '']))->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '12345678909', 'nome' => 'JOSE DA SILVA']))->toBeTrue()
        // CNPJ vem inteiro na origem: chave exata, nome não faz falta.
        ->and($fonte->aplicavelPara(['documento' => '19131243000197']))->toBeTrue()
        ->and($fonte->motivoIndisponivel([]))->toContain('nome completo');
});

it('devolve Negativa sem inventar ausência de bens', function () {
    $fonte = new ParticipacaoSocietariaFonte;

    // `normalizar()` devolve o ENVELOPE (`[chave => payload, consultas_realizadas => [...]]`) desde
    // que `bloco()` foi introduzido — ler a raiz aqui era o resto de uma versão anterior da fonte,
    // e deixava os dois testes de veredito vermelhos sem que nada estivesse quebrado no produto.
    $dados = $fonte->normalizar([
        'status' => 'nada_consta',
        'competencia' => '2026-08',
        'confianca' => 'INDICIO',
        'ativas' => [],
        'encerradas' => [],
    ])['participacao_societaria'];

    expect($dados['status'])->toBe('Negativa')
        ->and($dados['nada_consta'])->toBeTrue()
        ->and($dados['total_registros'])->toBe(0)
        // A frase diz o que foi consultado e em que competência — nunca "não tem empresas".
        ->and($dados['mensagem'])->toContain('quadro da Receita Federal')
        ->and($dados['mensagem'])->toContain('2026-08');
});

it('enriquece a empresa achada com razão social da minhareceita, e sobrevive à queda dela', function () {
    Http::fake(['*/19131243000197' => Http::response([
        'cnpj' => '19131243000197',
        'razao_social' => 'OPEN KNOWLEDGE BRASIL',
        'descricao_situacao_cadastral' => 'Ativa',
        'uf' => 'SP',
    ], 200)]);

    $fonte = new ParticipacaoSocietariaFonte;

    $dados = $fonte->normalizar([
        'status' => 'encontrado',
        'competencia' => '2026-08',
        'confianca' => 'INDICIO',
        'ativas' => [[
            'cnpj_basico' => '19131243',
            'cnpj' => '19131243000197',
            'qualificacao' => '49',
            'qualificacao_descricao' => 'Sócio-Administrador',
            'data_entrada' => '2013-10-03',
        ]],
        'encerradas' => [],
    ])['participacao_societaria'];

    expect($dados['status'])->toBe('Positiva')
        ->and($dados['total_registros'])->toBe(1)
        ->and($dados['participacoes'][0]['razao_social'])->toBe('OPEN KNOWLEDGE BRASIL')
        ->and($dados['confianca'])->toBe('INDICIO');
});

it('mapeia base não carregada para retry, e nunca cobra por isso', function () {
    $provider = new RfbDumpProvider(fakeParticipacao([
        'status' => 'base_indisponivel', 'competencia' => null, 'confianca' => 'INDICIO',
        'ativas' => [], 'encerradas' => [],
    ]));

    $resposta = $provider->consultar('', ['documento' => '12345678909', 'nome' => 'X']);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->foiFaturada())->toBeFalse()
        ->and($resposta->price)->toBe(0.0);
});

it('recusa CPF sem nome no provider como erro do participante, não como falha da origem', function () {
    $provider = new RfbDumpProvider(fakeParticipacao([
        'status' => 'nome_obrigatorio', 'competencia' => '2026-08', 'confianca' => 'INDICIO',
        'ativas' => [], 'encerradas' => [],
    ]));

    expect($provider->consultar('', ['documento' => '12345678909'])->status)->toBe('erro_participante');
});

it('extrai participação ativa e encerrada como bens distintos, sempre em indício', function () {
    $bens = (new PatrimonioService)->extrair([
        'participacao_societaria' => [
            'status' => 'Positiva',
            'nada_consta' => false,
            'competencia' => '2026-08',
            'participacoes' => [[
                'cnpj_basico' => '19131243',
                'cnpj' => '19131243000197',
                'razao_social' => 'OPEN KNOWLEDGE BRASIL',
                'qualificacao_descricao' => 'Sócio-Administrador',
                'data_entrada' => '2013-10-03',
            ]],
            'encerradas' => [[
                'cnpj_basico' => '42858754',
                'cnpj' => '42858754000127',
                'razao_social' => 'EMPRESA QUE SAIU LTDA',
                'data_entrada' => '2021-07-26',
                'saida_detectada_em' => '2026-08',
            ]],
        ],
    ]);

    expect($bens)->toHaveCount(2);

    $ativa = collect($bens)->firstWhere('identificador', '19131243000197');
    $saiu = collect($bens)->firstWhere('identificador', '42858754000127');

    expect($ativa['tipo'])->toBe(Bem::TIPO_EMPRESA)
        ->and($ativa['vinculo'])->toBe(Bem::VINCULO_SOCIO)
        // 🔴 O teto do que esta fonte pode afirmar: máscara + nome é indício, nunca prova.
        ->and($ativa['confianca'])->toBe(Bem::CONFIANCA_INDICIO)
        ->and($ativa['descricao'])->toContain('OPEN KNOWLEDGE BRASIL')
        ->and($saiu['vinculo'])->toBe(Bem::VINCULO_EX_SOCIO)
        ->and($saiu['detalhes']['saida_detectada_em'])->toBe('2026-08')
        ->and($saiu['confianca'])->toBe(Bem::CONFIANCA_INDICIO);
});

it('descarta linha sem CNPJ de 14 dígitos em vez de renderizar bem sem identificador', function () {
    $bens = (new PatrimonioService)->extrair([
        'participacao_societaria' => [
            'status' => 'Positiva',
            'participacoes' => [['cnpj_basico' => '19131243', 'cnpj' => '191312']],
            'encerradas' => [],
        ],
    ]);

    expect($bens)->toBe([]);
});

/**
 * Ficha completa da empresa achada (2026-08-20).
 *
 * A chamada à minhareceita sempre existiu — o que não existia era o aproveitamento dela. Saíam
 * quatro campos, e dois (`uf`, `municipio`) vinham nulos SEMPRE porque o normalizado guarda
 * endereço em `dados['endereco']`, não na raiz. O presenter tem rótulo para os dois, então a
 * coluna nascia vazia em toda consulta desde a estreia da fonte (medido nos lotes 346 e 347).
 */
function fichaMinhaReceita(array $sobrepor = []): array
{
    return array_merge([
        'cnpj' => '63112970000107',
        'razao_social' => 'F. D. D. SERVICOS LTDA',
        'nome_fantasia' => 'AIVRA',
        'descricao_situacao_cadastral' => 'ATIVA',
        'descricao_porte' => 'MICRO EMPRESA',
        'natureza_juridica' => 'Sociedade Empresária Limitada',
        'capital_social' => 1000,
        'data_inicio_atividade' => '2025-10-09',
        'cnae_fiscal' => 6203100,
        'cnae_fiscal_descricao' => 'Desenvolvimento e licenciamento de programas de computador',
        'identificador_matriz_filial' => 1,
        'opcao_pelo_simples' => false,
        'opcao_pelo_mei' => false,
        'descricao_tipo_de_logradouro' => 'AVENIDA',
        'logradouro' => 'MARCELINO PIRES',
        'numero' => '6385',
        'complemento' => 'SALA 7',
        'bairro' => 'VILA SAO FRANCISCO',
        'municipio' => 'DOURADOS',
        'uf' => 'MS',
        'cep' => '79833001',
        'qsa' => [
            ['nome_socio' => 'FELIPE DEVECCHI DAIGE', 'cnpj_cpf_do_socio' => '***036521**', 'qualificacao_socio' => 'Sócio-Administrador', 'identificador_de_socio' => 2],
            ['nome_socio' => 'FULANO DE TAL', 'cnpj_cpf_do_socio' => '***111222**', 'qualificacao_socio' => 'Sócio', 'identificador_de_socio' => 2],
        ],
    ], $sobrepor);
}

function participacaoNormalizada(array $ativas, array $encerradas = []): array
{
    return (new ParticipacaoSocietariaFonte)->normalizar([
        'status' => 'encontrado',
        'competencia' => '2026-07',
        'confianca' => 'INDICIO',
        'ativas' => $ativas,
        'encerradas' => $encerradas,
    ])['participacao_societaria'];
}

it('lê UF e município de dentro de endereco, e não da raiz do normalizado', function () {
    Cache::flush();
    Http::fake(['*' => Http::response(fichaMinhaReceita(), 200)]);

    $empresa = participacaoNormalizada([[
        'cnpj_basico' => '63112970', 'cnpj' => '63112970000107', 'qualificacao' => '49',
        'qualificacao_descricao' => 'Sócio-Administrador', 'data_entrada' => '2025-10-09',
    ]])['participacoes'][0];

    // 🔴 A regressão que este teste tranca: `CadastroFonte::normalizar` grava endereço em
    // `dados['endereco']`, e ler `dados['uf']` devolvia null em 100% das consultas.
    expect($empresa['uf'])->toBe('MS')
        ->and($empresa['municipio'])->toBe('DOURADOS')
        ->and($empresa['endereco'])->toContain('AVENIDA MARCELINO PIRES')
        ->and($empresa['endereco'])->toContain('DOURADOS/MS')
        ->and($empresa['endereco'])->toContain('CEP 79833-001');
});

it('aproveita a ficha inteira da chamada que já era feita, e marca a linha como detalhada', function () {
    Cache::flush();
    Http::fake(['*' => Http::response(fichaMinhaReceita(), 200)]);

    $empresa = participacaoNormalizada([[
        'cnpj_basico' => '63112970', 'cnpj' => '63112970000107', 'qualificacao' => '49',
        'data_entrada' => '2025-10-09',
    ]])['participacoes'][0];

    expect($empresa['nome_fantasia'])->toBe('AIVRA')
        ->and($empresa['situacao_cadastral'])->toBe('ATIVA')
        ->and($empresa['porte'])->toBe('MICRO EMPRESA')
        ->and($empresa['natureza_juridica'])->toBe('Sociedade Empresária Limitada')
        ->and($empresa['capital_social'])->toBe(1000)
        ->and($empresa['data_inicio_atividade'])->toBe('2025-10-09')
        ->and($empresa['cnae_principal'])->toContain('6203-1/00')
        ->and($empresa['detalhada'])->toBeTrue()
        // `false` é resposta ("não é do Simples"), e não pode ser apagado junto com os nulos.
        ->and($empresa)->toHaveKey('simples_nacional')
        ->and($empresa['simples_nacional'])->toBeFalse()
        ->and($empresa['mei'])->toBeFalse();
});

it('traz o quadro societário da empresa achada — quem mais está lá dentro com o alvo', function () {
    Cache::flush();
    Http::fake(['*' => Http::response(fichaMinhaReceita(), 200)]);

    $empresa = participacaoNormalizada([[
        'cnpj_basico' => '63112970', 'cnpj' => '63112970000107', 'data_entrada' => '2025-10-09',
    ]])['participacoes'][0];

    expect($empresa['socios'])->toHaveCount(2)
        ->and($empresa['total_socios'])->toBe(2)
        ->and($empresa['socios'][1]['nome'])->toBe('FULANO DE TAL')
        // O CPF sai como a Receita publica: mascarado. Nada é desmascarado aqui.
        ->and($empresa['socios'][0]['cpf_cnpj'])->toBe('***036521**');
});

it('corta o quadro societário pelo teto, mas nunca mente sobre o tamanho dele', function () {
    Cache::flush();
    config()->set('rfb.socios_max_por_empresa', 1);
    Http::fake(['*' => Http::response(fichaMinhaReceita(), 200)]);

    $empresa = participacaoNormalizada([[
        'cnpj_basico' => '63112970', 'cnpj' => '63112970000107', 'data_entrada' => '2025-10-09',
    ]])['participacoes'][0];

    expect($empresa['socios'])->toHaveCount(1)
        // O número cheio continua gravado — a tela declara "e mais N de um quadro de M".
        ->and($empresa['total_socios'])->toBe(2);
});

it('divide UM orçamento de enriquecimento entre ativas e encerradas', function () {
    Cache::flush();
    config()->set('rfb.enriquecimento_max', 1);
    Http::fake(['*' => Http::response(fichaMinhaReceita(), 200)]);

    $bloco = participacaoNormalizada(
        [['cnpj_basico' => '63112970', 'cnpj' => '63112970000107', 'data_entrada' => '2025-10-09']],
        [['cnpj_basico' => '19131243', 'cnpj' => '19131243000197', 'data_entrada' => '2013-10-03', 'saida_detectada_em' => '2026-05']],
    );

    // 🔴 Enquanto cada lista tinha o SEU teto, `RFB_ENRIQUECIMENTO_MAX=8` autorizava 16 chamadas
    // HTTP dentro do job. A ativa vem primeiro porque é patrimônio de hoje.
    expect($bloco['participacoes'][0]['detalhada'] ?? false)->toBeTrue()
        ->and($bloco['encerradas'][0]['detalhada'] ?? false)->toBeFalse()
        ->and($bloco['detalhadas'])->toBe(1)
        ->and($bloco['total_ativas'])->toBe(1)
        ->and($bloco['total_encerradas'])->toBe(1);
});

it('não gasta orçamento com origem fora do ar, e entrega a participação assim mesmo', function () {
    Cache::flush();
    config()->set('rfb.enriquecimento_max', 1);
    Http::fake(function ($request) {
        return str_contains($request->url(), '19131243000197')
            ? Http::response(fichaMinhaReceita(['cnpj' => '19131243000197', 'razao_social' => 'OPEN KNOWLEDGE BRASIL']), 200)
            : Http::response(null, 500);
    });

    $bloco = participacaoNormalizada([
        ['cnpj_basico' => '63112970', 'cnpj' => '63112970000107', 'data_entrada' => '2025-10-09'],
        ['cnpj_basico' => '19131243', 'cnpj' => '19131243000197', 'data_entrada' => '2013-10-03'],
    ]);

    // A queda não pode consumir a cota das outras empresas nem derrubar um achado que já é nosso.
    expect($bloco['participacoes'])->toHaveCount(2)
        ->and($bloco['participacoes'][0]['razao_social'] ?? null)->toBeNull()
        ->and($bloco['participacoes'][1]['razao_social'])->toBe('OPEN KNOWLEDGE BRASIL')
        ->and($bloco['detalhadas'])->toBe(1);
});
