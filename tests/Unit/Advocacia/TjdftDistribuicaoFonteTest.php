<?php

use App\Services\Consultas\Fontes\Advocacia\TjdftCivelFonte;
use App\Services\Consultas\Fontes\Advocacia\TjdftCriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjdftEspecialFonte;
use App\Services\Consultas\Fontes\Advocacia\TjdftFalenciaFonte;
use App\Services\Consultas\Tjdft\CertidaoTjdftDocumento;

beforeEach(function () {
    // O `.env` de produção é montado no app-test e a env real vence o Dotenv: o teste declara o
    // mundo que descreve — [[project-teste-dispara-rpa-producao]].
    config()->set('advocacia.fontes_publicas_liberadas', [
        'certidao_tjdft_civel', 'certidao_tjdft_falencia', 'certidao_tjdft_criminal', 'certidao_tjdft_especial',
    ]);
    config()->set('consultas.providers.tjdft_certidoes.url', 'https://cnc-api.tjdft.jus.br');
});

function alvoTjdft(array $extra = []): array
{
    // ⚠️ `$extra` PRIMEIRO — o `+` de array não sobrescreve chave existente.
    return $extra + [
        'cnpj' => '63112970000107',
        'documento' => '63112970000107',
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'F. D. D. SERVICOS LTDA',
        'uf' => 'MS',
    ];
}

function dadosTjdft(array $extra = []): array
{
    return $extra + [
        'veredito' => CertidaoTjdftDocumento::NEGATIVA,
        'nada_consta' => true,
        'natureza' => 'A??ES C?VEIS',
        'documento_certidao' => '63112970000107',
        'documento_consultado' => '63112970000107',
        'certidao_codigo' => '2026.CTD.DUAZ.BVT5.KGZW.NEZX.QQVJ',
        'emissao_data' => '15/09/2026',
        'validade_dias' => 30,
        'quantidade_processos' => 0,
        'reaproveitada' => false,
    ];
}

it('declara as QUATRO constantes `tipo_certidao` que a API do NUCER publica', function () {
    // São as 4 do rádio externo do `cnc.tjdft.jus.br` — a origem inteira. A 5ª do enum
    // (`ANTECEDENTES_PENAIS`) é interna do NUCER: o POST externo devolve `422 RecordInvalid`,
    // medido em 2026-09-16.
    expect((new TjdftCivelFonte)->params(alvoTjdft())['tipo_certidao'])->toBe('CIVEL')
        ->and((new TjdftFalenciaFonte)->params(alvoTjdft())['tipo_certidao'])->toBe('FALENCIA_CONCORDATA')
        ->and((new TjdftCriminalFonte)->params(alvoTjdft())['tipo_certidao'])->toBe('CRIMINAL')
        ->and((new TjdftEspecialFonte)->params(alvoTjdft())['tipo_certidao'])->toBe('ESPECIAL');
});

it('🔴 cada fonte aceita SÓ a sua natureza e recusa as outras três', function () {
    // Sem isto, pedir criminal e receber a especial (ou a cível) passaria por veredito — e o
    // título dos quatro documentos é quase o mesmo, mudando só o que vem entre parênteses.
    $naturezas = [
        'certidao_tjdft_civel' => 'A??ES C?VEIS',
        'certidao_tjdft_falencia' => 'A??ES DE FAL?NCIAS E RECUPERA??ES JUDICIAIS',
        'certidao_tjdft_criminal' => 'A??ES CRIMINAIS',
        'certidao_tjdft_especial' => 'ESPECIAL - A??ES C?VEIS E CRIMINAIS',
    ];
    $fontes = [
        'certidao_tjdft_civel' => new TjdftCivelFonte,
        'certidao_tjdft_falencia' => new TjdftFalenciaFonte,
        'certidao_tjdft_criminal' => new TjdftCriminalFonte,
        'certidao_tjdft_especial' => new TjdftEspecialFonte,
    ];

    foreach ($fontes as $chave => $fonte) {
        foreach ($naturezas as $deQuem => $natureza) {
            $bloco = $fonte->normalizar(['data' => [dadosTjdft(['natureza' => $natureza])]])[$chave];

            expect($bloco['status'])->toBe(
                $deQuem === $chave ? 'Negativa' : 'INDETERMINADO',
                "{$chave} × natureza de {$deQuem}",
            );
        }
    }
});

it('🔴 manda só o DOCUMENTO — quem resolve o nome na Receita é o tribunal', function () {
    // É o oposto do TJRS, onde o nome era a chave da busca. Mandar nome do nosso cadastro aqui
    // seria substituir a identificação da origem pela nossa.
    $params = (new TjdftCivelFonte)->params(alvoTjdft());

    expect($params)->toHaveKey('documento')
        ->and($params['documento'])->toBe('63112970000107')
        ->and($params)->not->toHaveKey('nome')
        ->and($params)->not->toHaveKey('razao_social');
});

it('roda para empresa de qualquer UF — o processo pode estar no DF', function () {
    expect((new TjdftCivelFonte)->aplicavelPara(alvoTjdft(['uf' => 'SP'])))->toBeTrue()
        ->and((new TjdftCivelFonte)->foraDeCobertura(alvoTjdft(['uf' => 'SP'])))->toBeNull();
});

it('não vende pessoa física enquanto o ramo não for exercido', function () {
    // A origem atende CPF (com primeiro nome conferido na Receita, e filiação nas certidões
    // criminal e especial). A recusa é NOSSA — [[feedback-aceitapessoa-mais-estreito-que-a-origem]].
    expect((new TjdftCivelFonte)->aceitaPessoa())->toBe(['PJ']);

    $pf = ['documento' => '08403652178', 'cpf' => '08403652178', 'tipo_pessoa' => 'PF'];

    expect((new TjdftCivelFonte)->aplicavelPara($pf))->toBeFalse()
        ->and((new TjdftCivelFonte)->foraDeCobertura($pf))->toContain('pessoa física');
});

it('lê a certidão negativa e soma a validade do documento', function () {
    $bloco = (new TjdftCivelFonte)->normalizar(['data' => [dadosTjdft([
        'comprovante_bytes_base64' => 'JVBERg==',
    ])]])['certidao_tjdft_civel'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['data_validade'])->toBe('15/10/2026')
        ->and($bloco['certidao_codigo'])->toBe('2026.CTD.DUAZ.BVT5.KGZW.NEZX.QQVJ')
        ->and($bloco['comprovante_bytes_base64'])->toBe('JVBERg==')
        ->and($bloco['mensagem'])->toContain('NADA CONSTA');
});

it('a positiva vira veredito "Positiva" e diz quantos processos', function () {
    $bloco = (new TjdftCivelFonte)->normalizar(['data' => [dadosTjdft([
        'veredito' => CertidaoTjdftDocumento::POSITIVA,
        'nada_consta' => false,
        'quantidade_processos' => 12,
    ])]])['certidao_tjdft_civel'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['mensagem'])->toContain('12 processos');
});

it('🔴 a positiva COM EFEITOS NEGATIVOS não pode ser lida como impedimento', function () {
    // `CertidaoBadge` decide regularidade por `str_contains("negativa")`. Escrever o status com a
    // grafia do tribunal ("com efeitos negativos") carimbaria Irregular em vermelho — "negativos"
    // não contém "negativa". O status usa a frase canônica; a do tribunal fica na mensagem.
    $bloco = (new TjdftFalenciaFonte)->normalizar(['data' => [dadosTjdft([
        'veredito' => CertidaoTjdftDocumento::POSITIVA_EFEITOS_NEGATIVOS,
        'nada_consta' => false,
        'natureza' => 'A??ES DE FAL?NCIAS E RECUPERA??ES JUDICIAIS',
        'quantidade_processos' => 1,
    ])]])['certidao_tjdft_falencia'];

    expect($bloco['status'])->toBe('Positiva com efeitos de negativa')
        ->and(App\Support\CertidaoBadge::classificar($bloco)['label'])->toBe('Regular')
        ->and(App\Support\CertidaoBadge::classificar(['status' => 'Positiva'])['label'])->toBe('Irregular');
});

it('🔴 a ressalva de polo é POR FONTE — a criminal não tem, e não ganha uma inventada', function () {
    // A carta de serviço do TJDFT restringe ao polo passivo a CÍVEL e a de FALÊNCIAS; da CRIMINAL
    // e da ESPECIAL ela diz "em nome da pessoa a respeito da qual foi solicitada a certidão", sem
    // recorte. Afirmar a restrição onde a origem não a faz levaria o cliente a descartar como
    // "meio quadro" uma certidão que é o quadro inteiro.
    $msg = fn ($fonte, $chave) => $fonte->normalizar(['data' => [dadosTjdft([
        'natureza' => $chave === 'certidao_tjdft_criminal' ? 'A??ES CRIMINAIS'
            : ($chave === 'certidao_tjdft_especial' ? 'ESPECIAL - A??ES C?VEIS E CRIMINAIS'
            : ($chave === 'certidao_tjdft_falencia' ? 'A??ES DE FAL?NCIAS E RECUPERA??ES JUDICIAIS' : 'A??ES C?VEIS')),
    ])]])[$chave]['mensagem'];

    expect($msg(new TjdftCivelFonte, 'certidao_tjdft_civel'))->toContain('POLO PASSIVO')
        ->and($msg(new TjdftFalenciaFonte, 'certidao_tjdft_falencia'))->toContain('POLO PASSIVO')
        // 🔴 a criminal NÃO carrega a ressalva
        ->and($msg(new TjdftCriminalFonte, 'certidao_tjdft_criminal'))->not->toContain('POLO PASSIVO')
        // a especial carrega, mas dizendo que vale só para a METADE cível
        ->and($msg(new TjdftEspecialFonte, 'certidao_tjdft_especial'))->toContain('Na parte CÍVEL')
        ->and($msg(new TjdftEspecialFonte, 'certidao_tjdft_especial'))->toContain('criminal não tem esse recorte');
});

it('🔴 a ressalva de CONDENAÇÃO chega ao RESULTADO, não só ao card', function () {
    // O card não sobrevive à compra: `advocacia.catalogo_fontes.especificidades` é lido pela
    // vitrine e pela tela de seleção, e o `ResultadoDetalhePresenter` NÃO o enxerga. Quem lê o
    // resultado — ou recebe o PDF encaminhado, ou cola o trecho num parecer — vê só a mensagem.
    // Sem esta frase, "NADA CONSTA de distribuição de ações criminais" vira ficha limpa sobre
    // alguém que pode ter ação penal EM CURSO.
    $msg = fn ($fonte, $chave, $natureza) => $fonte->normalizar(['data' => [dadosTjdft([
        'natureza' => $natureza,
    ])]])[$chave]['mensagem'];

    expect($msg(new TjdftCriminalFonte, 'certidao_tjdft_criminal', 'A??ES CRIMINAIS'))
        ->toContain('TRANSITADA EM JULGADO')
        ->and($msg(new TjdftEspecialFonte, 'certidao_tjdft_especial', 'ESPECIAL - A??ES C?VEIS E CRIMINAIS'))
        ->toContain('TRANSITADA EM JULGADO')
        // As duas sem metade criminal não ganham a ressalva — ela não se aplica a elas.
        ->and($msg(new TjdftCivelFonte, 'certidao_tjdft_civel', 'A??ES C?VEIS'))
        ->not->toContain('TRANSITADA EM JULGADO')
        ->and($msg(new TjdftFalenciaFonte, 'certidao_tjdft_falencia', 'A??ES DE FAL?NCIAS E RECUPERA??ES JUDICIAIS'))
        ->not->toContain('TRANSITADA EM JULGADO');
});

it('🔴 toda ressalva de PESO 4 que é de LEITURA chega ao resultado', function () {
    // O guard anti-divergência entre o card e o resultado: o que o card promete com peso máximo
    // sobre COMO LER o documento tem de estar na mensagem. (Aviso de COMPRA — "contém a cível" —
    // fica de fora de propósito: depois da compra é ruído.)
    $deLeitura = [
        'certidao_tjdft_civel' => ['Só o polo passivo' => 'POLO PASSIVO'],
        'certidao_tjdft_falencia' => ['Só o polo passivo' => 'POLO PASSIVO'],
        'certidao_tjdft_criminal' => ['Só condenação final' => 'TRANSITADA EM JULGADO'],
        'certidao_tjdft_especial' => ['Só condenação final' => 'TRANSITADA EM JULGADO'],
    ];
    $fontes = [
        'certidao_tjdft_civel' => [new TjdftCivelFonte, 'A??ES C?VEIS'],
        'certidao_tjdft_falencia' => [new TjdftFalenciaFonte, 'A??ES DE FAL?NCIAS E RECUPERA??ES JUDICIAIS'],
        'certidao_tjdft_criminal' => [new TjdftCriminalFonte, 'A??ES CRIMINAIS'],
        'certidao_tjdft_especial' => [new TjdftEspecialFonte, 'ESPECIAL - A??ES C?VEIS E CRIMINAIS'],
    ];

    foreach ($deLeitura as $chave => $chips) {
        [$fonte, $natureza] = $fontes[$chave];
        $mensagem = $fonte->normalizar(['data' => [dadosTjdft(['natureza' => $natureza])]])[$chave]['mensagem'];

        foreach ($chips as $rotulo => $frase) {
            $chip = collect(config("advocacia.catalogo_fontes.{$chave}.especificidades"))
                ->firstWhere('rotulo', $rotulo);

            // ⚠️ `toContain` do Pest trata argumento extra como OUTRA agulha, não como mensagem —
            // o diagnóstico vai no `toBe`, que aceita, e na própria frase procurada.
            expect($chip['peso'])->toBe(4, "{$chave}: chip '{$rotulo}' deveria ser peso 4");
            expect($mensagem)->toContain($frase);
        }
    }
});

it('a ressalva de POLO PASSIVO acompanha os três desfechos', function () {
    // 🔴 É a que mais muda a leitura da NEGATIVA: sem ela o cliente lê "não tem processo" onde o
    // certo é "não é ré em processo nenhum".
    foreach ([CertidaoTjdftDocumento::NEGATIVA, CertidaoTjdftDocumento::POSITIVA, CertidaoTjdftDocumento::POSITIVA_EFEITOS_NEGATIVOS] as $v) {
        $bloco = (new TjdftCivelFonte)->normalizar(['data' => [dadosTjdft([
            'veredito' => $v, 'nada_consta' => $v === CertidaoTjdftDocumento::NEGATIVA,
        ])]])['certidao_tjdft_civel'];

        expect($bloco['mensagem'])->toContain('POLO PASSIVO');
    }
});

it('documento reaproveitado pelo tribunal declara a data da emissão', function () {
    // O acervo do TJDFT é COMPARTILHADO: uma certidão vigente pedida por terceiro é devolvida em
    // vez de reemitida (medido: a cível do BRB veio emitida 4 dias antes, por outra pessoa).
    $bloco = (new TjdftCivelFonte)->normalizar(['data' => [dadosTjdft([
        'reaproveitada' => true,
        'emissao_data' => '11/09/2026',
    ])]])['certidao_tjdft_civel'];

    expect($bloco['mensagem'])->toContain('11/09/2026')
        ->and($bloco['mensagem'])->toContain('reaproveitado');
});

it('🔴 não avisa de reaproveitamento quando a certidão é do próprio dia', function () {
    // Achado do primeiro e2e real (2026-09-15): o aviso saía sobre um documento emitido no mesmo
    // minuto. "Processos distribuídos depois dessa data não constam dele" sobre uma certidão de
    // hoje é ruído — e ruído é como um aviso verdadeiro deixa de ser lido.
    $bloco = (new TjdftCivelFonte)->normalizar(['data' => [dadosTjdft([
        'reaproveitada' => true,
        'emissao_data' => Illuminate\Support\Carbon::now(App\Support\HoraBr::FUSO)->format('d/m/Y'),
    ])]])['certidao_tjdft_civel'];

    expect($bloco['mensagem'])->not->toContain('reaproveitado')
        ->and($bloco['mensagem'])->toContain('NADA CONSTA');
});

it('pedir cível e receber falência é divergência, não veredito', function () {
    $bloco = (new TjdftCivelFonte)->normalizar(['data' => [dadosTjdft([
        'natureza' => 'A??ES DE FAL?NCIAS E RECUPERA??ES JUDICIAIS',
    ])]])['certidao_tjdft_civel'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['nada_consta'] ?? null)->toBeNull();
});

it('a fonte de falência recusa a natureza cível e aceita a dela', function () {
    $fonte = new TjdftFalenciaFonte;

    $ok = $fonte->normalizar(['data' => [dadosTjdft(['natureza' => 'A??ES DE FAL?NCIAS E RECUPERA??ES JUDICIAIS'])]])['certidao_tjdft_falencia'];
    $errada = $fonte->normalizar(['data' => [dadosTjdft(['natureza' => 'A??ES C?VEIS'])]])['certidao_tjdft_falencia'];

    expect($ok['status'])->toBe('Negativa')->and($errada['status'])->toBe('INDETERMINADO');
});

it('a cível NÃO aceita o documento ESPECIAL, que é outro produto da mesma origem', function () {
    $bloco = (new TjdftCivelFonte)->normalizar(['data' => [dadosTjdft([
        'natureza' => 'ESPECIAL - A??ES C?VEIS E CRIMINAIS',
    ])]])['certidao_tjdft_civel'];

    expect($bloco['status'])->toBe('INDETERMINADO');
});

it('certidão em nome de outro documento não vira veredito', function () {
    $bloco = (new TjdftCivelFonte)->normalizar(['data' => [dadosTjdft([
        'documento_certidao' => '11111111000111',
    ])]])['certidao_tjdft_civel'];

    expect($bloco['status'])->toBe('INDETERMINADO');
});

it('título ilegível não vira "nada consta"', function () {
    $bloco = (new TjdftCivelFonte)->normalizar(['data' => [dadosTjdft([
        'veredito' => null, 'nada_consta' => null, 'natureza' => null,
    ])]])['certidao_tjdft_civel'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['nada_consta'] ?? null)->toBeNull();
});

it('🔴 "em análise" volta INDISPONÍVEL sem cobrar e nunca diz "consta processo"', function () {
    // A trava do §5: a triagem do NUCER existe para separar o consultado de homônimos, e pode
    // terminar em certidão negativa. Vender isso como veredito acusaria alguém.
    $bloco = (new TjdftCivelFonte)->normalizar([
        'errors' => ['O TJDFT não emitiu a certidão na hora: o pedido foi encaminhado para análise de servidor do NUCER, que responde por e-mail em até 24 h. 🔴 Isso NÃO é um veredito — a análise existe para separar o consultado de homônimos, e pode terminar em certidão negativa. Nada foi cobrado.'],
        'data' => [],
    ], 'fatal')['certidao_tjdft_civel'];

    expect($bloco['status'])->toBe('INDISPONIVEL')
        ->and($bloco['status_consulta'])->toBe('INDISPONIVEL')
        ->and($bloco['nada_consta'] ?? null)->toBeNull()
        ->and($bloco['mensagem'])->toContain('NÃO é um veredito')
        ->and($bloco['mensagem'])->toContain('Nada foi cobrado');
});

it('roteia para o provider do TJDFT e cobra o preço do produto', function () {
    config()->set('consultas.fontes.certidao_tjdft_civel', 1.00);

    $fonte = new TjdftCivelFonte;

    expect($fonte->provider())->toBe('tjdft_certidoes')
        ->and($fonte->slug())->toBe('tjdft-certidoes/emitir')
        ->and($fonte->fornece())->toBe(['certidao_tjdft_civel'])
        ->and($fonte->custoCreditos())->toBe(1.00)
        ->and($fonte->documentoComVigencia())->toBeTrue()
        ->and($fonte->pronta())->toBeTrue();
});

it('sem a URL da API a fonte não está pronta — é a saída de emergência', function () {
    config()->set('consultas.providers.tjdft_certidoes.url', '');

    expect((new TjdftCivelFonte)->pronta())->toBeFalse();
});

it('fora da lista de liberadas a fonte não está pronta', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new TjdftCivelFonte)->pronta())->toBeFalse();
});

it('está registrada, precificada, com marca — e À VENDA', function () {
    // 🔴 Sem estes registros a fonte cobra e não aparece — [[project-fonte-dado-sem-veredito]],
    // [[feedback-fonte-nova-tem-preco-e-marca-proprios]], [[project-fonte-nasce-em-janela-de-admin]].
    $catalogo = app(App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $registradas = collect(app(App\Services\Consultas\FonteRegistry::class)->todas())->map->chave()->all();

    foreach (['certidao_tjdft_civel', 'certidao_tjdft_falencia', 'certidao_tjdft_criminal', 'certidao_tjdft_especial'] as $chave) {
        expect($registradas)->toContain($chave)
            // 🟢 Aberta em 2026-09-16, por decisão do dono do produto, com as 4 naturezas
            // emitidas e conferidas e as ressalvas escritas no card — e, nas que mudam a leitura
            // do veredito, também na mensagem do resultado.
            ->and(App\Support\JanelaFonte::emJanelaFechada($chave))->toBeFalse()
            ->and($catalogo->precoDe($chave))->toBe(1.00)
            ->and(config("advocacia.custo_provedor_ciclo.{$chave}"))->toBe(0.00)
            ->and(config("advocacia.catalogo_fontes.{$chave}.uf_escopo"))->toBe(['DF'])
            ->and(config("advocacia.catalogo_fontes.{$chave}.tipos_pessoa"))->toBe(['PJ'])
            ->and(config("orgaos.por_fonte.{$chave}"))->toBe('tjdft')
            ->and(config("advocacia.esferas.{$chave}"))->toBe('estadual')
            ->and(App\Support\NomeFonte::de($chave))->not->toBe($chave);

        // Estadual, mas NÃO bloqueia por UF: processo no DF contra empresa de fora existe.
        expect(config("advocacia.catalogo_fontes.{$chave}"))->not->toHaveKey('uf_escopo_bloqueia');

        // Todo card declara ao menos uma ressalva de PESO 4 — o que muda a decisão de compra.
        $peso4 = collect(config("advocacia.catalogo_fontes.{$chave}.especificidades"))
            ->where('peso', 4);
        expect($peso4)->not->toBeEmpty("{$chave} sem ressalva de peso 4");
    }

    // 🔴 O polo passivo é a ressalva de maior peso nas DUAS que a carta restringe.
    foreach (['certidao_tjdft_civel', 'certidao_tjdft_falencia'] as $chave) {
        $chip = collect(config("advocacia.catalogo_fontes.{$chave}.especificidades"))
            ->firstWhere('rotulo', 'Só o polo passivo');
        expect($chip['peso'])->toBe(4)->and($chip['texto'])->toContain('POLO PASSIVO');
    }

    // 🔴 A criminal avisa que "negativa" não é "sem processo" — só sem condenação transitada.
    $chipCriminal = collect(config('advocacia.catalogo_fontes.certidao_tjdft_criminal.especificidades'))
        ->firstWhere('rotulo', 'Só condenação final');
    expect($chipCriminal['peso'])->toBe(4)
        ->and($chipCriminal['texto'])->toContain('TRANSITADA EM JULGADO');

    // 🔴 A especial avisa que SE SOBREPÕE à cível — é decisão de compra, não de resultado.
    $chipEspecial = collect(config('advocacia.catalogo_fontes.certidao_tjdft_especial.especificidades'))
        ->firstWhere('rotulo', 'Contém a cível');
    expect($chipEspecial['peso'])->toBe(4)
        ->and($chipEspecial['texto'])->toContain('pagar duas vezes');

    // Os quatro documentos têm nomes DIFERENTES na vitrine.
    $nomes = array_map(
        fn ($c) => App\Support\NomeFonte::de($c),
        ['certidao_tjdft_civel', 'certidao_tjdft_falencia', 'certidao_tjdft_criminal', 'certidao_tjdft_especial'],
    );
    expect(array_unique($nomes))->toHaveCount(4);
});
