<?php

use App\Services\Consultas\Fontes\Advocacia\TjrsAlvaraFolhaCorridaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrsCivelFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrsCriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrsExecucaoFiscalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrsExecucaoPatrimonialFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrsFalenciaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrsFamiliaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrsInelegibilidadeCivelFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrsInelegibilidadeCriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrsInsolvenciaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrsOrfanologicaFonte;

beforeEach(function () {
    // O `.env` de produção é montado no app-test e a env real vence o Dotenv: o teste declara o
    // mundo que descreve — [[project-teste-dispara-rpa-producao]].
    config()->set('advocacia.fontes_publicas_liberadas', [
        'certidao_tjrs_civel', 'certidao_tjrs_falencia', 'certidao_tjrs_familia',
        'certidao_tjrs_orfanologica', 'certidao_tjrs_insolvencia',
        'certidao_tjrs_execucao_patrimonial', 'certidao_tjrs_execucao_fiscal',
        'certidao_tjrs_folha_corrida', 'certidao_tjrs_criminal',
        'certidao_tjrs_inelegibilidade_criminal', 'certidao_tjrs_inelegibilidade_civel',
    ]);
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
    // `value` do `<select id="tipoDocumento">`. São 12 documentos no menu e o CNPJ emite em 7
    // deles — a família "Cível Negativa de 1º Grau", medida uma a uma em 2026-09-21. Alvará (0),
    // criminal (1 e 2) e cível de 2º grau (10) recusaram para CNPJ; o 11 não é certidão de parte.
    expect((new TjrsCivelFonte)->params(alvoTjrs())['tipo_documento'])->toBe('3')
        ->and((new TjrsFamiliaFonte)->params(alvoTjrs())['tipo_documento'])->toBe('4')
        ->and((new TjrsOrfanologicaFonte)->params(alvoTjrs())['tipo_documento'])->toBe('5')
        ->and((new TjrsInsolvenciaFonte)->params(alvoTjrs())['tipo_documento'])->toBe('6')
        ->and((new TjrsFalenciaFonte)->params(alvoTjrs())['tipo_documento'])->toBe('7')
        ->and((new TjrsExecucaoPatrimonialFonte)->params(alvoTjrs())['tipo_documento'])->toBe('8')
        ->and((new TjrsExecucaoFiscalFonte)->params(alvoTjrs())['tipo_documento'])->toBe('9');
});

it('cada fonte aceita SÓ a natureza do seu documento — o título das 7 é o mesmo', function () {
    // 🔴 O tribunal imprime "CERTIDÃO JUDICIAL CÍVEL NEGATIVA" em todas. Quem separa é a frase do
    // corpo, e é esta conferência que impede entregar execução fiscal como se fosse falência.
    // As naturezas são as dos PDFs reais emitidos em 2026-09-21 (o gerador cola as palavras).
    $naturezas = [
        'certidao_tjrs_civel' => ['ação cível', new TjrsCivelFonte],
        'certidao_tjrs_familia' => ['ação defamília e sucessão', new TjrsFamiliaFonte],
        'certidao_tjrs_orfanologica' => ['feito orfanológico', new TjrsOrfanologicaFonte],
        'certidao_tjrs_insolvencia' => ['ação deinsolvência civil', new TjrsInsolvenciaFonte],
        'certidao_tjrs_falencia' => ['açãofalimentar, concordatária, recuperação judicial e extrajudicial', new TjrsFalenciaFonte],
        'certidao_tjrs_execucao_patrimonial' => ['ação deexecução patrimonial', new TjrsExecucaoPatrimonialFonte],
        'certidao_tjrs_execucao_fiscal' => ['ação deexecução fiscal', new TjrsExecucaoFiscalFonte],
        // Os 4 de PF: os dois criminais falam de CONDENAÇÃO e os dois da LC 135 de "feitos".
        // 🔴 A natureza do alvará é a da criminal MAIS "ou pena ativa" — é prefixo, e por isso a
        // conferência da criminal é ancorada nas duas pontas.
        'certidao_tjrs_folha_corrida' => ['condenação criminal com trânsitoem julgado ou pena ativa', new TjrsAlvaraFolhaCorridaFonte],
        'certidao_tjrs_criminal' => ['condenação criminal com trânsito em julgado', new TjrsCriminalFonte],
        'certidao_tjrs_inelegibilidade_criminal' => ['feitos criminais', new TjrsInelegibilidadeCriminalFonte],
        'certidao_tjrs_inelegibilidade_civel' => ['feitos cíveis', new TjrsInelegibilidadeCivelFonte],
    ];

    $comum = ['nada_consta' => true, 'documento_certidao' => '63112970000107', 'documento_consultado' => '63112970000107'];

    foreach ($naturezas as $chave => [$propria, $fonte]) {
        expect($fonte->normalizar(['data' => [$comum + ['natureza' => $propria]]])[$chave]['status'])
            ->toBe('Negativa', "{$chave} recusou a própria natureza");

        // E recusa a de TODAS as outras seis.
        foreach ($naturezas as $outraChave => [$outra, $_]) {
            if ($outraChave === $chave) {
                continue;
            }

            expect($fonte->normalizar(['data' => [$comum + ['natureza' => $outra]]])[$chave]['status'])
                ->toBe('INDETERMINADO', "{$chave} aceitou a natureza de {$outraChave}");
        }
    }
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

function alvoTjrsPf(array $extra = []): array
{
    // ⚠️ `$extra` PRIMEIRO — o `+` de array não sobrescreve chave existente.
    return $extra + [
        'documento' => '08403652178',
        'cpf' => '08403652178',
        'tipo_pessoa' => 'PF',
        'nome' => 'PARTE DE TESTE',
        'rg' => '1234567',
        'orgao_expedidor' => 'SSP',
        'nome_mae' => 'MAE DE TESTE',
        'birthdate' => '1980-03-14',
        'genero' => 'M',
        'uf_rg' => 'MS',
        'logradouro' => 'RUA UM',
        'numero_endereco' => '10',
    ];
}

it('vende pessoa física com os QUATRO campos que a origem cobra', function () {
    // 🔴 Medido em 2026-09-21, em três rodadas: nome+CPF+endereço recusou nos 12 documentos;
    // somando sexo, nascimento, nacionalidade, estado civil e UF do RG recusou de novo; com
    // RG + órgão + mãe + nascimento, ONZE dos 12 emitiram.
    $fonte = new TjrsCivelFonte;

    expect($fonte->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($fonte->aplicavelPara(alvoTjrsPf()))->toBeTrue()
        ->and($fonte->foraDeCobertura(alvoTjrsPf()))->toBeNull();

    // 🔴 `uf_rg` está aqui por medição, não pelo formulário: a tela do TJRS NÃO o marca
    // obrigatório, e o servidor recusa sem ele. Foi o que fez o primeiro lote real voltar 9
    // INDISPONÍVEL com a recusa genérica do tribunal — falha nossa vestida de homonímia.
    foreach (['rg', 'orgao_expedidor', 'uf_rg', 'nome_mae', 'birthdate'] as $campo) {
        expect($fonte->aplicavelPara(alvoTjrsPf([$campo => ''])))->toBeFalse($campo);
    }
});

it('a data de nascimento vai no formato do formulário, e o vazio é OMITIDO', function () {
    // 🔴 Nada é preenchido por default: tudo aqui sai IMPRESSO no documento, e default é
    // afirmação falsa sobre uma pessoa. O alvo sem nacionalidade não vira "Brasileiro".
    $params = (new TjrsCivelFonte)->params(alvoTjrsPf());

    expect($params['data_nascimento'])->toBe('14/03/1980')
        ->and($params['tipo_pessoa'])->toBe('PF')
        ->and($params)->not->toHaveKey('nacionalidade')
        ->and($params)->not->toHaveKey('estado_civil');

    $comExtras = (new TjrsCivelFonte)->params(alvoTjrsPf([
        'nacionalidade' => 'Brasileira', 'estado_civil' => 'Casada',
    ]));

    // Códigos do formulário, e o feminino do cadastro é o mesmo estado civil.
    expect($comExtras['nacionalidade'])->toBe('1')->and($comExtras['estado_civil'])->toBe('2');
});

it('os 4 documentos de PF recusam CNPJ, e dizem por quê antes de cobrar', function () {
    // Medido: com nome, endereço e sessão idênticos, o CNPJ emitiu 7 e foi recusado nestes.
    foreach ([new TjrsAlvaraFolhaCorridaFonte, new TjrsCriminalFonte,
        new TjrsInelegibilidadeCriminalFonte, new TjrsInelegibilidadeCivelFonte] as $fonte) {
        expect($fonte->aceitaPessoa())->toBe(['PF'])
            ->and($fonte->aplicavelPara(alvoTjrs()))->toBeFalse()
            ->and($fonte->foraDeCobertura(alvoTjrs()))->toContain('pessoa física');
    }
});

it('endereço é exigido de PJ, nunca de PF — a origem não o cobra de pessoa física', function () {
    // 🔴 Medido em 2026-09-21 no segundo alvo PF: os sete de 1º grau emitiram para um CPF SEM
    // endereço nenhum, e o documento saiu com a lacuna. Exigi-lo de PF esconderia a fonte de quase
    // todo CPF, porque endereço de pessoa física raramente está no cadastro.
    $semEndereco = alvoTjrsPf(['logradouro' => '', 'numero_endereco' => '']);

    foreach ([new TjrsCivelFonte, new TjrsCriminalFonte, new TjrsInelegibilidadeCivelFonte,
        new TjrsInelegibilidadeCriminalFonte] as $fonte) {
        expect($fonte->aplicavelPara($semEndereco))->toBeTrue($fonte->chave());
    }

    // Para PJ ele vem sempre da Receita, então continua exigido.
    expect((new TjrsCivelFonte)->aplicavelPara(alvoTjrs(['logradouro' => '', 'numero_endereco' => ''])))
        ->toBeFalse();
});

it('🔴 nos de 2º grau a âncora é o RG: certidão de outro RG não vira veredito', function () {
    // Eles não imprimem CPF, e o cível devolve o NOME do cadastro do tribunal, não o que
    // enviamos — medido em 2026-09-21. Sem esta trava, um documento de outra pessoa passaria.
    $fonte = new TjrsInelegibilidadeCivelFonte;
    $comum = ['nada_consta' => true, 'natureza' => 'feitos cíveis', 'rg_consultado' => '1234567'];

    $ok = $fonte->normalizar(['data' => [$comum + ['rg_certidao' => '1234567']]])['certidao_tjrs_inelegibilidade_civel'];
    $outro = $fonte->normalizar(['data' => [$comum + ['rg_certidao' => '7654321']]])['certidao_tjrs_inelegibilidade_civel'];

    expect($ok['status'])->toBe('Negativa')
        ->and($outro['status'])->toBe('INDETERMINADO')
        ->and($outro['mensagem'])->toContain('outro RG');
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

    foreach ([
        'certidao_tjrs_civel', 'certidao_tjrs_falencia', 'certidao_tjrs_familia',
        'certidao_tjrs_orfanologica', 'certidao_tjrs_insolvencia',
        'certidao_tjrs_execucao_patrimonial', 'certidao_tjrs_execucao_fiscal',
        'certidao_tjrs_folha_corrida', 'certidao_tjrs_criminal',
        'certidao_tjrs_inelegibilidade_criminal', 'certidao_tjrs_inelegibilidade_civel',
    ] as $chave) {
        expect($registradas)->toContain($chave)
            // Aberta em 2026-09-14, por decisão do dono do produto, com os dois desfechos
            // exercidos e as duas ressalvas da medição escritas no card.
            ->and(App\Support\JanelaFonte::emJanelaFechada($chave))->toBeFalse()
            ->and($catalogo->precoDe($chave))->toBe(4.90)
            ->and(config("advocacia.custo_provedor_ciclo.{$chave}"))->toBe(0.00)
            ->and(config("advocacia.catalogo_fontes.{$chave}.uf_escopo"))->toBe(['RS'])
            ->and(config("orgaos.por_fonte.{$chave}"))->toBe('tjrs')
            ->and(App\Support\NomeFonte::de($chave))->not->toBe($chave);

        // A fonte é estadual mas NÃO bloqueia por UF: processo no RS contra empresa de fora existe.
        expect(config("advocacia.catalogo_fontes.{$chave}"))->not->toHaveKey('uf_escopo_bloqueia');
    }

    // Os dois documentos têm nomes DIFERENTES na vitrine, apesar de o tribunal dar o mesmo título.
    expect(App\Support\NomeFonte::de('certidao_tjrs_civel'))
        ->not->toBe(App\Support\NomeFonte::de('certidao_tjrs_falencia'));
});
