<?php

use App\Services\Consultas\Fontes\Advocacia\TjrsCivelFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrsFalenciaFonte;

beforeEach(function () {
    // O `.env` de produção é montado no app-test e a env real vence o Dotenv: o teste declara o
    // mundo que descreve — [[project-teste-dispara-rpa-producao]].
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjrs_civel', 'certidao_tjrs_falencia']);
    config()->set('consultas.providers.tjrs_certidoes.url', 'https://www.tjrs.jus.br');
});

function alvoTjrs(array $extra = []): array
{
    // ⚠️ `$extra` PRIMEIRO — o `+` de array não sobrescreve chave existente.
    return $extra + [
        'cnpj' => '63112970000107',
        'documento' => '63112970000107',
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'F. D. D. SERVICOS LTDA',
        'logradouro' => 'AVENIDA MARCELINO PIRES',
        'numero_endereco' => '6385',
        'uf' => 'MS',
        'municipio' => 'DOURADOS',
    ];
}

it('declara o tipo de documento que o formulário do TJRS publica', function () {
    // `value` do `<select id="tipoDocumento">`: 3 = "Certidão Judicial Cível Negativa de 1º Grau",
    // 7 = a mesma "- Falência". Os outros 10 tipos do menu não são desta família.
    expect((new TjrsCivelFonte)->params(alvoTjrs())['tipo_documento'])->toBe('3')
        ->and((new TjrsFalenciaFonte)->params(alvoTjrs())['tipo_documento'])->toBe('7');
});

it('manda a razão social EXATA do cadastro — sanear trocaria a chave da busca', function () {
    // 🔴 A busca do TJRS é por NOME. O `.alfa` que recusa pontuação é validação do JavaScript da
    // tela: o servidor aceita, e foi medido ("COMERCIO DE PARAFUSOS Z.Y.X. QWERTY LTDA" emitiu
    // certidão com a pontuação impressa).
    expect((new TjrsCivelFonte)->params(alvoTjrs())['nome'])->toBe('F. D. D. SERVICOS LTDA');
});

it('monta o endereço com logradouro e número, como o cadastro tem', function () {
    expect((new TjrsCivelFonte)->params(alvoTjrs())['endereco'])->toBe('AVENIDA MARCELINO PIRES 6385');
});

it('roda para empresa de qualquer UF — o processo pode estar no RS', function () {
    // A certidão é do acervo do RS, não do domicílio do alvo. Barrar por UF produziria falso
    // negativo: empresa de SP é ré em ação no RS o tempo todo.
    expect((new TjrsCivelFonte)->aplicavelPara(alvoTjrs(['uf' => 'SP'])))->toBeTrue()
        ->and((new TjrsCivelFonte)->foraDeCobertura(alvoTjrs(['uf' => 'SP'])))->toBeNull();
});

it('sem razão social não roda, e diz o que falta antes de cobrar', function () {
    $fonte = new TjrsCivelFonte;
    $alvo = alvoTjrs(['razao_social' => '']);

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('razão social');
});

it('sem endereço não roda: o formulário do TJRS o exige', function () {
    $fonte = new TjrsCivelFonte;
    $alvo = alvoTjrs(['logradouro' => '', 'numero_endereco' => '']);

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('endereço');
});

it('não vende pessoa física enquanto o ramo não for exercido', function () {
    // O formulário tem o ramo PF completo (sexo, mãe, pai, nascimento, nacionalidade, estado
    // civil, RG/órgão/UF). Ele NÃO foi exercido — a recusa é nossa, não da origem.
    expect((new TjrsCivelFonte)->aceitaPessoa())->toBe(['PJ']);

    $pf = ['documento' => '08403652178', 'cpf' => '08403652178', 'tipo_pessoa' => 'PF', 'nome' => 'FULANO'];

    expect((new TjrsCivelFonte)->aplicavelPara($pf))->toBeFalse()
        ->and((new TjrsCivelFonte)->foraDeCobertura($pf))->toContain('pessoa física');
});

it('lê a certidão negativa quando natureza e documento conferem', function () {
    $bloco = (new TjrsCivelFonte)->normalizar(['data' => [[
        'nada_consta' => true,
        'natureza' => 'ação cível',
        'documento_certidao' => '63112970000107',
        'documento_consultado' => '63112970000107',
        'certidao_codigo' => '4056f83d9ccc0363f6ca990b4033e283',
        'emissao_data' => '14/09/2026',
        'validade_dias' => 90,
        'comprovante_bytes_base64' => 'JVBERg==',
    ]]])['certidao_tjrs_civel'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['data_validade'])->toBe('13/12/2026')
        ->and($bloco['comprovante_bytes_base64'])->toBe('JVBERg==');
});

it('pedir cível e receber falência é divergência, não veredito', function () {
    $bloco = (new TjrsCivelFonte)->normalizar(['data' => [[
        'nada_consta' => true,
        'natureza' => 'açãofalimentar, concordatária, recuperação judicial e extrajudicial',
        'documento_certidao' => '63112970000107',
        'documento_consultado' => '63112970000107',
    ]]])['certidao_tjrs_civel'];

    expect($bloco['status'])->toBe('INDETERMINADO')->and($bloco['nada_consta'])->toBeFalse();
});

it('a fonte de falência aceita a natureza falimentar e recusa a cível', function () {
    $fonte = new TjrsFalenciaFonte;
    $comum = ['nada_consta' => true, 'documento_certidao' => '63112970000107', 'documento_consultado' => '63112970000107'];

    $ok = $fonte->normalizar(['data' => [$comum + ['natureza' => 'açãofalimentar, concordatária, recuperação judicial e extrajudicial']]])['certidao_tjrs_falencia'];
    $errada = $fonte->normalizar(['data' => [$comum + ['natureza' => 'ação cível']]])['certidao_tjrs_falencia'];

    expect($ok['status'])->toBe('Negativa')->and($errada['status'])->toBe('INDETERMINADO');
});

it('certidão em nome de outro documento não vira veredito', function () {
    $bloco = (new TjrsCivelFonte)->normalizar(['data' => [[
        'nada_consta' => true,
        'natureza' => 'ação cível',
        'documento_certidao' => '11111111000111',
        'documento_consultado' => '63112970000107',
    ]]])['certidao_tjrs_civel'];

    expect($bloco['status'])->toBe('INDETERMINADO');
});

it('recusa do tribunal vira INDISPONÍVEL explicado, nunca "consta processo"', function () {
    // 🔴 O texto da recusa é IDÊNTICO para quem tem processo e para quem só tem homônimo. O
    // dinheiro volta (o job classifica `fatal` como estornável) e o card diz o que fazer.
    $bloco = (new TjrsCivelFonte)->normalizar([
        'errors' => ['O documento solicitado não pode ser fornecido por meio eletrônico para a pessoa acima referida. (...) dirija-se ao Foro mais próximo.'],
        'data' => [],
    ], 'fatal')['certidao_tjrs_civel'];

    expect($bloco['status'])->toBe('INDISPONIVEL')
        ->and($bloco['status_consulta'])->toBe('INDISPONIVEL')
        ->and($bloco['nada_consta'] ?? null)->toBeNull()
        ->and($bloco['mensagem'])->toContain('Foro')
        ->and($bloco['mensagem'])->toContain('NÃO significa que exista processo');
});

it('sem frase de negativa o resultado é indeterminado, não negativa', function () {
    $bloco = (new TjrsCivelFonte)->normalizar(['data' => [[
        'nada_consta' => null,
        'natureza' => 'ação cível',
        'documento_certidao' => '63112970000107',
        'documento_consultado' => '63112970000107',
    ]]])['certidao_tjrs_civel'];

    expect($bloco['status'])->toBe('INDETERMINADO')->and($bloco['nada_consta'])->toBeFalse();
});

it('roteia para o provider do TJRS e cobra o preço do produto', function () {
    config()->set('consultas.fontes.certidao_tjrs_civel', 1.00);

    $fonte = new TjrsCivelFonte;

    expect($fonte->provider())->toBe('tjrs_certidoes')
        ->and($fonte->slug())->toBe('tjrs-certidoes/emitir')
        ->and($fonte->fornece())->toBe(['certidao_tjrs_civel'])
        ->and($fonte->custoCreditos())->toBe(1.00)
        ->and($fonte->documentoComVigencia())->toBeTrue()
        ->and($fonte->pronta())->toBeTrue();
});

it('fora da lista de liberadas a fonte não está pronta', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new TjrsCivelFonte)->pronta())->toBeFalse();
});

it('está à venda, precificada e com marca', function () {
    // 🔴 Sem estes registros a fonte cobra e não aparece — [[project-fonte-dado-sem-veredito]],
    // [[feedback-fonte-nova-tem-preco-e-marca-proprios]], [[project-fonte-nasce-em-janela-de-admin]].
    $catalogo = app(App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $registradas = collect(app(App\Services\Consultas\FonteRegistry::class)->todas())->map->chave()->all();

    foreach (['certidao_tjrs_civel', 'certidao_tjrs_falencia'] as $chave) {
        expect($registradas)->toContain($chave)
            // Aberta em 2026-09-14, por decisão do dono do produto, com os dois desfechos
            // exercidos e as duas ressalvas da medição escritas no card.
            ->and(App\Support\JanelaFonte::emJanelaFechada($chave))->toBeFalse()
            ->and($catalogo->precoDe($chave))->toBe(1.00)
            ->and(config("advocacia.custo_provedor_ciclo.{$chave}"))->toBe(0.00)
            ->and(config("advocacia.catalogo_fontes.{$chave}.uf_escopo"))->toBe(['RS'])
            ->and(config("advocacia.catalogo_fontes.{$chave}.tipos_pessoa"))->toBe(['PJ'])
            ->and(config("orgaos.por_fonte.{$chave}"))->toBe('tjrs')
            ->and(App\Support\NomeFonte::de($chave))->not->toBe($chave);

        // A fonte é estadual mas NÃO bloqueia por UF: processo no RS contra empresa de fora existe.
        expect(config("advocacia.catalogo_fontes.{$chave}"))->not->toHaveKey('uf_escopo_bloqueia');
    }

    // Os dois documentos têm nomes DIFERENTES na vitrine, apesar de o tribunal dar o mesmo título.
    expect(App\Support\NomeFonte::de('certidao_tjrs_civel'))
        ->not->toBe(App\Support\NomeFonte::de('certidao_tjrs_falencia'));
});
