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
    // A cível tem o ramo PF pronto (20/12/2026), mas sem a prova (`fontes_pf_liberadas`) segue só PJ.
    config()->set('advocacia.fontes_pf_liberadas', []);
    expect((new TjdftCivelFonte)->aceitaPessoa())->toBe(['PJ']);

    $pf = ['documento' => '08403652178', 'cpf' => '08403652178', 'tipo_pessoa' => 'PF', 'nome' => 'FELIPE DE TAL'];

    expect((new TjdftCivelFonte)->aplicavelPara($pf))->toBeFalse()
        ->and((new TjdftCivelFonte)->foraDeCobertura($pf))->toContain('pessoa física');
});

function alvoTjdftPf(array $extra = []): array
{
    return $extra + ['documento' => '08403652178', 'cpf' => '08403652178', 'tipo_pessoa' => 'PF', 'nome' => 'Felipe  de Tal', 'uf' => 'SP'];
}

it('cível com a prova na lista atende CPF e exige o nome, que a origem confere', function () {
    config()->set('advocacia.fontes_pf_liberadas', ['certidao_tjdft_civel']);
    $fonte = new TjdftCivelFonte;

    expect($fonte->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($fonte->aplicavelPara(alvoTjdftPf()))->toBeTrue()
        ->and($fonte->foraDeCobertura(alvoTjdftPf()))->toBeNull()
        // Sem nome não roda, e o motivo aponta o campo.
        ->and($fonte->aplicavelPara(alvoTjdftPf(['nome' => '  '])))->toBeFalse()
        ->and($fonte->motivoIndisponivel(alvoTjdftPf(['nome' => ''])))->toContain('nome')
        // 🔴 O orçamento não carrega `nome`: julgar o nome aqui apagaria todo orçamento de CPF. A porta
        // dele é o requisito do catálogo.
        ->and($fonte->foraDeCobertura(['documento' => '08403652178', 'tipo_pessoa' => 'PF']))->toBeNull()
        ->and(config('advocacia.requisitos_pf.certidao_tjdft_civel'))->toBe(['nome'])
        ->and(App\Services\Relatorios\ComposicaoImovel::saiComNomeENascimento('certidao_tjdft_civel'))->toBeTrue();
});

it('params do CPF levam o nome; os do CNPJ seguem só com o documento', function () {
    config()->set('advocacia.fontes_pf_liberadas', ['certidao_tjdft_civel']);

    expect((new TjdftCivelFonte)->params(alvoTjdftPf()))
        ->toBe(['tipo_certidao' => 'CIVEL', 'documento' => '08403652178', 'nome' => 'Felipe de Tal'])
        ->and((new TjdftCivelFonte)->params(alvoTjdft()))
        ->toBe(['tipo_certidao' => 'CIVEL', 'documento' => '63112970000107']);
});

it('criminal, especial e falência seguem só PJ mesmo com a chave na lista de provadas', function () {
    // Criminal e especial pedem filiação; falência é de empresa. O ramo PF é só da cível.
    config()->set('advocacia.fontes_pf_liberadas', [
        'certidao_tjdft_civel', 'certidao_tjdft_falencia', 'certidao_tjdft_criminal', 'certidao_tjdft_especial',
    ]);

    foreach ([new TjdftFalenciaFonte, new TjdftCriminalFonte, new TjdftEspecialFonte] as $fonte) {
        expect($fonte->aceitaPessoa())->toBe(['PJ'], $fonte->chave())
            ->and($fonte->aplicavelPara(alvoTjdftPf()))->toBeFalse()
            ->and($fonte->foraDeCobertura(alvoTjdftPf()))->toContain('pessoa física');
    }
});

it('certidão PF em nome de outro CPF não vira veredito', function () {
    $bloco = (new TjdftCivelFonte)->normalizar(['data' => [dadosTjdft([
        'documento_certidao' => '11144477735',
        'documento_consultado' => '08403652178',
    ])]])['certidao_tjdft_civel'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['mensagem'])->toContain('outro documento')
        ->and($bloco['nada_consta'] ?? null)->toBeNull();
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
    $leitura = fn (string $chave) => implode(' ', App\Support\RessalvaDeLeitura::de($chave));

    expect($leitura('certidao_tjdft_civel'))->toContain('polo passivo')
        ->and($leitura('certidao_tjdft_falencia'))->toContain('polo passivo')
        ->and($leitura('certidao_tjdft_criminal'))->not->toContain('polo passivo')
        // a especial carrega, dizendo que vale só para a parte cível
        ->and($leitura('certidao_tjdft_especial'))->toContain('na parte cível, só o polo passivo');
});

it('🔴 a regra de CONDENAÇÃO vale nas duas que têm metade criminal, e só nelas', function () {
    $leitura = fn (string $chave) => implode(' ', App\Support\RessalvaDeLeitura::de($chave));

    expect($leitura('certidao_tjdft_criminal'))->toContain('transitada em julgado')
        ->and($leitura('certidao_tjdft_especial'))->toContain('transitada em julgado')
        ->and($leitura('certidao_tjdft_civel'))->not->toContain('transitada em julgado')
        ->and($leitura('certidao_tjdft_falencia'))->not->toContain('transitada em julgado');
});

it('🔴 a mensagem NÃO repete a ressalva — ela chega pela faixa "Como ler"', function () {
    // Enquanto a fonte também escrevia a ressalva na mensagem, o card a mostrava duas vezes: na
    // faixa âmbar e de novo no parágrafo em itálico (render de 2026-09-16). Dizer a mesma coisa
    // duas vezes no mesmo card treina o olho a pular as duas.
    $casos = [
        'certidao_tjdft_civel' => [new TjdftCivelFonte, 'A??ES C?VEIS'],
        'certidao_tjdft_criminal' => [new TjdftCriminalFonte, 'A??ES CRIMINAIS'],
        'certidao_tjdft_especial' => [new TjdftEspecialFonte, 'ESPECIAL - A??ES C?VEIS E CRIMINAIS'],
    ];

    foreach ($casos as $chave => [$fonte, $natureza]) {
        $mensagem = $fonte->normalizar(['data' => [dadosTjdft(['natureza' => $natureza])]])[$chave]['mensagem'];

        expect($mensagem)->toContain('NADA CONSTA')
            ->and($mensagem)->not->toContain('POLO PASSIVO')
            ->and($mensagem)->not->toContain('TRANSITADA EM JULGADO');
    }
});

it('🔴 todo chip de PESO 4 que é de LEITURA declara a frase curta que viaja com o resultado', function () {
    // O guard anti-divergência entre o card e o resultado: o que o card promete com peso máximo
    // sobre COMO LER o documento tem de chegar à tela, ao PDF e aos e-mails — e é o campo
    // `leitura` que leva. (Aviso de COMPRA — "contém a cível" — fica de fora de propósito.)
    $deLeitura = [
        'certidao_tjdft_civel' => 'Só o polo passivo',
        'certidao_tjdft_falencia' => 'Só o polo passivo',
        'certidao_tjdft_criminal' => 'Só condenação final',
        'certidao_tjdft_especial' => 'Só condenação final',
    ];

    foreach ($deLeitura as $chave => $rotulo) {
        $chip = collect(config("advocacia.catalogo_fontes.{$chave}.especificidades"))->firstWhere('rotulo', $rotulo);

        expect($chip['peso'])->toBe(4, "{$chave}: chip '{$rotulo}' deveria ser peso 4");
        expect(trim((string) ($chip['leitura'] ?? '')))->not->toBe('');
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
        'errors' => ['O TJDFT não emitiu a certidão na hora: o pedido foi encaminhado para análise de servidor do NUCER, que responde por e-mail em até 24 h. 🔴 Isso NÃO é um veredito, a análise existe para separar o consultado de homônimos, e pode terminar em certidão negativa. Nada foi cobrado.'],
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
            ->and($catalogo->precoDe($chave))->toBe(4.90)
            ->and(config("advocacia.custo_provedor_ciclo.{$chave}"))->toBe(0.00)
            ->and(config("advocacia.catalogo_fontes.{$chave}.uf_escopo"))->toBe(['DF'])
            // A cível planeja CPF (ramo pronto, venda com a prova); as outras três, só CNPJ.
            ->and(config("advocacia.catalogo_fontes.{$chave}.tipos_pessoa"))->toBe($chave === 'certidao_tjdft_civel' ? ['PF', 'PJ'] : ['PJ'])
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
