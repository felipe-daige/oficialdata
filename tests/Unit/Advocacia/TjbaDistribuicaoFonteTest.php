<?php

use App\Services\Consultas\Fontes\Advocacia\TjbaCivelFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaCriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaCriminalSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaEleitoralSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaFalenciaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaInterdicaoFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaInventarioFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaJuizadoCivelFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaJuizadoCriminalFonte;
use App\Services\Consultas\Providers\TjbaCertidoesProvider;
use App\Support\EstadoCivilTjba;

beforeEach(function () {
    // O `.env` de produção é montado no app-test e a env real vence o Dotenv: o teste declara o
    // mundo que descreve — [[project-teste-dispara-rpa-producao]].
    config()->set('advocacia.fontes_publicas_liberadas', [
        'certidao_tjba_civel', 'certidao_tjba_falencia', 'certidao_tjba_criminal', 'certidao_tjba_criminal_2g',
        'certidao_tjba_juizado_civel', 'certidao_tjba_inventario', 'certidao_tjba_interdicao',
        'certidao_tjba_eleitoral_2g', 'certidao_tjba_juizado_criminal',
    ]);
    config()->set('consultas.providers.tjba_certidoes.url', 'https://portalcertidoesws.tjba.jus.br');
});

function alvoTjba(array $extra = []): array
{
    // ⚠️ `$extra` PRIMEIRO — o `+` de array não sobrescreve chave existente
    // ([[feedback-array-mais-nao-sobrescreve]]).
    return $extra + [
        'cnpj' => '15139629000194',
        'documento' => '15139629000194',
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'COMPANHIA DE ELETRICIDADE DO ESTADO DA BAHIA COELBA',
        'municipio' => 'SALVADOR',
        'uf' => 'BA',
    ];
}

function dadosTjba(array $extra = []): array
{
    return $extra + [
        'certidao_numero' => '01384761E',
        'situacao' => TjbaCertidoesProvider::NEGATIVA,
        'emissao_data' => '17/09/2026',
        'documento_certidao' => '15139629000194',
        'documento_consultado' => '15139629000194',
        'instancia' => 'primeiro_grau',
        'modelo' => '1',
        'tipo_participacao' => '3',
        'polo_degradado' => false,
        'quantidade_processos' => 0,
        'processos' => [],
    ];
}

function normalizarTjba(array $dados, string $status = 'sucesso'): array
{
    return (new TjbaCivelFonte)->normalizar(['data' => [$dados]], $status)['certidao_tjba_civel'];
}

it('declara o modelo e o ACERVO que a API do TJBA publica para cada certidão', function () {
    // Medidos em 2026-09-17. São TRÊS endpoints, não dois graus: o juizado é porta própria.
    expect((new TjbaCivelFonte)->params(alvoTjba()))
        ->toMatchArray(['modelo' => '1', 'instancia' => 'primeiro_grau'])
        ->and((new TjbaFalenciaFonte)->params(alvoTjba()))
        ->toMatchArray(['modelo' => '4', 'instancia' => 'primeiro_grau'])
        ->and((new TjbaCriminalFonte)->params(alvoTjba()))
        ->toMatchArray(['modelo' => '2', 'instancia' => 'primeiro_grau'])
        ->and((new TjbaCriminalSegundoGrauFonte)->params(alvoTjba()))
        ->toMatchArray(['modelo' => '2', 'instancia' => 'segundo_grau'])
        ->and((new TjbaJuizadoCivelFonte)->params(alvoTjba()))
        ->toMatchArray(['modelo' => '1', 'instancia' => 'juizado']);
});

it('🔴 a criminal de juizado NUNCA atende PJ — lá a origem ignora o modelo', function () {
    // Medido em 2026-09-17: no ramo de PESSOA JURÍDICA do juizado, `modeloCertidao` 1 e 2
    // devolveram os MESMOS 5.310 processos, todos cíveis, no mesmo alvo e polo. Vender aquilo
    // como certidão criminal acusaria de crime quem só tem ação de consumo.
    //
    // 🟢 Em PF o defeito não aparece: cível e criminal miram campos distintos
    // (`viewCertidaoCivelList` x `viewCertidaoCriminalList`). Por isso a fonte EXISTE, e existe
    // só para PF. Este teste trava a metade que não pode voltar.
    $fonte = new TjbaJuizadoCriminalFonte;

    expect($fonte->aceitaPessoa())->toBe(['PF'])
        ->and($fonte->aceitaPessoa())->not->toContain('PJ')
        ->and($fonte->aplicavelPara(alvoTjba()))->toBeFalse();
});

it('pede os DOIS polos, que é o que diferencia esta praça do Distrito Federal', function () {
    expect((new TjbaCivelFonte)->params(alvoTjba())['tipo_participacao'])->toBe('3');
});

it('monta o endereço com município e UF do cadastro, que é o que a origem aceita', function () {
    // Medido: endereço vazio devolve `400`; `CANAPOLIS/MG` devolve `200`.
    expect((new TjbaCivelFonte)->params(alvoTjba())['endereco'])->toBe('SALVADOR/BA');
});

it('fica INDISPONÍVEL sem razão social, em vez de emitir documento com nome inventado', function () {
    // 🔴 A origem imprime o que recebe e diz, no próprio documento, que não confere o nome contra
    // a Receita. Emitir sem o nome do cadastro produziria uma certidão com fé pública
    // identificando outra pessoa.
    $alvo = alvoTjba(['razao_social' => '']);

    expect((new TjbaCivelFonte)->aplicavelPara($alvo))->toBeFalse()
        ->and((new TjbaCivelFonte)->foraDeCobertura($alvo))->toContain('sem conferir na Receita');
});

it('fica INDISPONÍVEL sem município, porque o endereço é obrigatório na origem', function () {
    $alvo = alvoTjba(['municipio' => '']);

    expect((new TjbaCivelFonte)->aplicavelPara($alvo))->toBeFalse();
});

function alvoTjbaPf(array $extra = []): array
{
    return $extra + [
        'documento' => '08403652178',
        'cpf' => '08403652178',
        'tipo_pessoa' => 'PF',
        'nome' => 'FELIPE DEVECCHI DAIGE',
        'municipio' => 'CAMPO GRANDE',
        'uf' => 'MS',
        'rg' => '2410267',
        'orgao_expedidor' => 'SEJUSP/MS',
        'nacionalidade' => 'BRASILEIRO',
        'estado_civil' => 'Solteiro',
        'nome_mae' => 'SAMIRA DEVECCHI DAIGE',
    ];
}

it('aceitaPessoa DERIVA do que a origem oferece, não de lista à mão', function () {
    // As 4 de PF não têm modelo de PJ; a criminal de juizado é PF por DEFEITO do ramo PJ (§3.3).
    expect((new TjbaCivelFonte)->aceitaPessoa())->toBe(['PJ', 'PF'])
        ->and((new TjbaInventarioFonte)->aceitaPessoa())->toBe(['PF'])
        ->and((new TjbaInterdicaoFonte)->aceitaPessoa())->toBe(['PF'])
        ->and((new TjbaEleitoralSegundoGrauFonte)->aceitaPessoa())->toBe(['PF'])
        ->and((new TjbaJuizadoCriminalFonte)->aceitaPessoa())->toBe(['PF']);
});

it('🔴 a falência troca de MODELO conforme o tipo de pessoa', function () {
    // PJ "quebra" (modelo 4); pessoa fica "insolvente" (modelo 5). Mesma pergunta, número diferente
    // — o `4` não existe no rol de PF. Medido em 2026-09-17.
    expect((new TjbaFalenciaFonte)->params(alvoTjba())['modelo'])->toBe('4')
        ->and((new TjbaFalenciaFonte)->params(alvoTjbaPf())['modelo'])->toBe('5');
});

it('estado civil vira CÓDIGO, inclusive na flexão de gênero do cadastro', function () {
    // 🔴 Mandar a palavra derruba o INSERT do tribunal com erro de banco que não nomeia o campo.
    expect(EstadoCivilTjba::codigo('Solteiro'))->toBe('4')
        ->and(EstadoCivilTjba::codigo('solteira'))->toBe('4')
        ->and(EstadoCivilTjba::codigo('União Estável'))->toBe('5')
        ->and(EstadoCivilTjba::codigo('Viúva'))->toBe('6')
        ->and(EstadoCivilTjba::codigo(null))->toBe('7');
});

it('PF fica INDISPONÍVEL sem RG, órgão, nacionalidade ou nome da mãe — e DIZ qual falta', function () {
    // 🔴 Tudo isso vai IMPRESSO e o tribunal não confere nada. Sem o dado, não se emite.
    foreach (['rg' => 'RG', 'orgao_expedidor' => 'órgão expedidor',
        'nacionalidade' => 'nacionalidade', 'nome_mae' => 'nome da mãe'] as $campo => $rotulo) {
        $alvo = alvoTjbaPf([$campo => '']);

        expect((new TjbaCivelFonte)->aplicavelPara($alvo))->toBeFalse()
            ->and((new TjbaCivelFonte)->foraDeCobertura($alvo))->toContain($rotulo);
    }
});

it('PF manda nome, CPF e os campos do documento; PJ manda razão social e CNPJ', function () {
    $pf = (new TjbaCivelFonte)->params(alvoTjbaPf());

    expect($pf)->toMatchArray([
        'tipo_pessoa' => 'PF',
        'documento' => '08403652178',
        'razao_social' => 'FELIPE DEVECCHI DAIGE',
        'rg' => '2410267',
        'orgao_expedidor' => 'SEJUSP/MS',
        'nome_mae' => 'SAMIRA DEVECCHI DAIGE',
    ]);

    expect((new TjbaCivelFonte)->params(alvoTjba()))->toMatchArray([
        'tipo_pessoa' => 'PJ',
        'documento' => '15139629000194',
        'razao_social' => 'COMPANHIA DE ELETRICIDADE DO ESTADO DA BAHIA COELBA',
    ]);
});

it('as 4 de PF recusam pessoa jurídica, dizendo que o modelo é exclusivo', function () {
    foreach ([new TjbaInventarioFonte, new TjbaInterdicaoFonte,
        new TjbaEleitoralSegundoGrauFonte, new TjbaJuizadoCriminalFonte] as $fonte) {
        expect($fonte->aplicavelPara(alvoTjba()))->toBeFalse()
            ->and($fonte->foraDeCobertura(alvoTjba()))->toContain('exclusivo de PF');
    }
});

it('atende CNPJ alfanumérico, que a API aceita e só o formulário destruía', function () {
    // Medido em 2026-09-17: `12ABC34501DE35` devolveu `200` ([[project-cnpj-alfanumerico]]).
    $alvo = alvoTjba(['cnpj' => '12ABC34501DE35', 'documento' => '12ABC34501DE35']);

    expect((new TjbaCivelFonte)->aplicavelPara($alvo))->toBeTrue()
        ->and((new TjbaCivelFonte)->params($alvo)['documento'])->toBe('12ABC34501DE35');
});

it('lê o veredito de `situacao`, nunca do tamanho das relações', function () {
    // 🔴 As relações vêm `null` quando o acervo não se aplica ao modelo. Deduzir "nada consta" de
    // relação ausente é o falso negativo de [[project-falso-nada-consta-lista]].
    expect(normalizarTjba(dadosTjba())['status'])->toBe('Negativa')
        ->and(normalizarTjba(dadosTjba())['nada_consta'])->toBeTrue();

    $positiva = normalizarTjba(dadosTjba([
        'situacao' => TjbaCertidoesProvider::POSITIVA,
        'processos' => [['processo' => '80008796320228050201', 'classe' => 'Recuperação Judicial', 'comarca' => 'PORTO SEGURO']],
    ]));

    expect($positiva['status'])->toBe('Positiva')
        ->and($positiva['nada_consta'])->toBeFalse()
        ->and($positiva['quantidade_processos'])->toBe(1)
        ->and($positiva['mensagem'])->toContain('CONSTAM, em nome da parte, possíveis registros de ações cíveis');
});

it('não acusa ninguém quando a positiva não mostra o que consta', function () {
    // `situacao=1` sem processo listado é resposta que não se pode exibir: vira INDETERMINADO,
    // não "Positiva" ([[feedback-flag-nada-consta-mente]]).
    $bloco = normalizarTjba(dadosTjba(['situacao' => TjbaCertidoesProvider::POSITIVA, 'processos' => []]));

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['mensagem'])->toContain('não listou nenhum processo');
});

it('🔴 a "positiva" de 2º grau é ENCAMINHAMENTO, não atestado — sai INDETERMINADO', function () {
    // Lido no PDF real (2026-09-18): "FORAM APONTADOS possíveis recursos […] Favor comparecer ao
    // Tribunal de Justiça setor SECOMGE […] para análise". Carimbar isso de Positiva, em vermelho,
    // acusaria alguém do que o próprio tribunal não afirma.
    $bloco = (new TjbaCriminalSegundoGrauFonte)->normalizar(
        ['data' => [dadosTjba([
            'instancia' => 'segundo_grau',
            'situacao' => TjbaCertidoesProvider::POSITIVA,
            'processos' => [],
        ])]],
    )['certidao_tjba_criminal_2g'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco)->not->toHaveKey('nada_consta')
        ->and($bloco['mensagem'])->toContain('SECOMGE')
        ->and($bloco['mensagem'])->toContain('pode ser homônimo');
});

it('PDF que veio junto e conferiu é entregue ao motor para ADOÇÃO', function () {
    $bloco = normalizarTjba(dadosTjba(['documento_estado' => 'pronto', 'arquivo_rpa' => 'rpa/tjba/x.pdf']));

    expect($bloco['arquivo_rpa'])->toBe('rpa/tjba/x.pdf')
        ->and((new TjbaCivelFonte)->arquivoDoRpa($bloco))->toBe('rpa/tjba/x.pdf')
        ->and($bloco)->not->toHaveKey('comprovante_pendente');
});

it('PDF que não veio no prazo deixa o botão PENDENTE e guarda o que o job precisa', function () {
    $esperado = ['instancia' => 'primeiro_grau', 'tipo_pessoa' => 'PJ', 'documento' => '15139629000194',
        'numero' => '01384761E', 'situacao' => '0', 'natureza' => '/x/u'];
    $bloco = normalizarTjba(dadosTjba(['documento_estado' => 'pendente', 'documento_tribunal' => $esperado]));

    expect($bloco['comprovante_pendente'])->toBeTrue()
        ->and($bloco['documento_tribunal'])->toBe($esperado)
        ->and($bloco['status'])->toBe('Negativa');
});

it('certidão grande demais para o portal diz POR QUE não há PDF, com a contagem', function () {
    $processos = array_fill(0, 7000, ['processo' => '1', 'classe' => 'x']);
    $bloco = normalizarTjba(dadosTjba([
        'situacao' => TjbaCertidoesProvider::POSITIVA,
        'processos' => $processos,
        'documento_estado' => 'grande_demais',
    ]));

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['comprovante_indisponivel'])->toContain('7.000 processos')
        ->and($bloco['comprovante_indisponivel'])->toContain('nem para quem acessa pelo site');
});

it('🔴 PDF que contradiz a API derruba o veredito para INDETERMINADO', function () {
    $bloco = normalizarTjba(dadosTjba([
        'documento_estado' => 'divergente',
        'documento_divergencia' => 'A API do TJBA disse que NADA CONSTA, e o PDF oficial não diz o mesmo.',
    ]));

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco)->not->toHaveKey('nada_consta')
        ->and($bloco['mensagem'])->toContain('não confere');
});

it('🔴 toda saída de sucesso marca o documento como do TRIBUNAL — o motor não gera sintético', function () {
    // Sem esta flag o motor gerava a evidência NOSSA de "nada consta" e o botão nascia ativo.
    foreach (['pronto', 'pendente', 'grande_demais', 'divergente', null] as $estado) {
        expect(normalizarTjba(dadosTjba(['documento_estado' => $estado]))['comprovante_do_tribunal'])->toBeTrue();
    }
});

it('a natureza do PDF troca com o tipo de pessoa na falência', function () {
    // PJ: "CONCORDATA, FALÊNCIA, RECUPERAÇÃO…"; PF: "INSOLVÊNCIA CIVIL PESSOA FÍSICA" — os dois lidos
    // em PDF real. O modelo também troca (4 / 5).
    expect((new TjbaFalenciaFonte)->params(alvoTjba())['natureza'])->toContain('CONCORDATA')
        ->and((new TjbaFalenciaFonte)->params(alvoTjbaPf())['natureza'])->toContain('INSOLV');
});

it('recusa certidão emitida em nome de outro documento', function () {
    $bloco = normalizarTjba(dadosTjba(['documento_certidao' => '51093616000195']));

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['mensagem'])->toContain('outro documento');
});

it('declara no card quando a pesquisa foi recortada ao polo passivo', function () {
    // 🔴 Sem isto, "nada consta" sobre metade da pergunta parece resposta inteira.
    $bloco = normalizarTjba(dadosTjba(['polo_degradado' => true]));

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['mensagem'])->toContain('POLO PASSIVO');
});

it('soma os 30 dias que o documento declara', function () {
    expect(normalizarTjba(dadosTjba())['data_validade'])->toBe('17/10/2026');
});

it('nenhum não-sucesso vira veredito, e nenhum cobra', function () {
    foreach (['retry', 'fatal', 'nao_aplicavel'] as $status) {
        $bloco = (new TjbaCivelFonte)->normalizar(
            ['errors' => ['O TJBA não concluiu a pesquisa no tempo da requisição.'], '_motivo' => 'x'],
            $status,
        )['certidao_tjba_civel'];

        expect($bloco['status'])->toBe('INDISPONIVEL')
            ->and($bloco)->not->toHaveKey('nada_consta');
    }
});

it('sai da venda sem deploy quando a URL da origem é esvaziada', function () {
    config()->set('consultas.providers.tjba_certidoes.url', '');

    expect((new TjbaCivelFonte)->pronta())->toBeFalse();
});

it('as nove fontes são gratuitas de provedor e custam R$ 1,00 de produto', function () {
    foreach ([
        'certidao_tjba_civel', 'certidao_tjba_falencia', 'certidao_tjba_criminal',
        'certidao_tjba_criminal_2g', 'certidao_tjba_juizado_civel', 'certidao_tjba_inventario',
        'certidao_tjba_interdicao', 'certidao_tjba_eleitoral_2g', 'certidao_tjba_juizado_criminal',
    ] as $chave) {
        expect(config('advocacia.custo_provedor_ciclo.'.$chave))->toBe(0.00)
            ->and(config('consultas.fontes.'.$chave))->toBe(1.00);
    }
});
