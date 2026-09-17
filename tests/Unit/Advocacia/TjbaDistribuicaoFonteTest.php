<?php

use App\Services\Consultas\Fontes\Advocacia\TjbaCivelFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaCriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaCriminalSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaFalenciaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaJuizadoCivelFonte;
use App\Services\Consultas\Providers\TjbaCertidoesProvider;

beforeEach(function () {
    // O `.env` de produção é montado no app-test e a env real vence o Dotenv: o teste declara o
    // mundo que descreve — [[project-teste-dispara-rpa-producao]].
    config()->set('advocacia.fontes_publicas_liberadas', [
        'certidao_tjba_civel', 'certidao_tjba_falencia', 'certidao_tjba_criminal', 'certidao_tjba_criminal_2g',
        'certidao_tjba_juizado_civel',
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

it('🔴 NÃO registra certidão criminal de juizado — a origem ignora o modelo ali', function () {
    // Medido em 2026-09-17: no endpoint do juizado, `modeloCertidao` 1 e 2 devolveram os MESMOS
    // 5.310 processos, todos cíveis, no mesmo alvo e no mesmo polo. Vender isso como "certidão
    // criminal" listaria ações de consumo como criminais. O controle prova que não é do portal
    // inteiro: no 1º grau o modelo 2 devolve a relação criminal corretamente.
    $chaves = array_merge(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        array_keys((array) config('consultas.fontes', [])),
    );

    expect(collect($chaves)->filter(fn ($c) => str_contains((string) $c, 'juizado'))->unique()->values()->all())
        ->toBe(['certidao_tjba_juizado_civel']);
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

it('não atende pessoa física — recorte NOSSO, e declarado antes do débito', function () {
    $alvo = alvoTjba(['cnpj' => null, 'documento' => '52998224725', 'tipo_pessoa' => 'PF']);

    expect((new TjbaCivelFonte)->aceitaPessoa())->toBe(['PJ'])
        ->and((new TjbaCivelFonte)->aplicavelPara($alvo))->toBeFalse()
        ->and((new TjbaCivelFonte)->foraDeCobertura($alvo))->toContain('pessoa física');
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
        ->and($positiva['mensagem'])->toContain('CONSTAR');
});

it('não acusa ninguém quando a positiva não mostra o que consta', function () {
    // `situacao=1` sem processo listado é resposta que não se pode exibir: vira INDETERMINADO,
    // não "Positiva" ([[feedback-flag-nada-consta-mente]]).
    $bloco = normalizarTjba(dadosTjba(['situacao' => TjbaCertidoesProvider::POSITIVA, 'processos' => []]));

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['mensagem'])->toContain('não listou nenhum processo');
});

it('🔴 no 2º grau, positiva SEM relação é veredito — ali a ausência é o contrato', function () {
    // Medido em 2026-09-17, e pego pelo primeiro smoke ponta a ponta: o endpoint de 2º grau devolve
    // `processoList` nulo no POST e `[]` na recuperação, mesmo com `situacao = 1`. A trava do 1º
    // grau aplicada ali transformava TODA positiva de 2º grau em INDETERMINADO.
    $bloco = (new TjbaCriminalSegundoGrauFonte)->normalizar(
        ['data' => [dadosTjba([
            'instancia' => 'segundo_grau',
            'situacao' => TjbaCertidoesProvider::POSITIVA,
            'processos' => [],
        ])]],
    )['certidao_tjba_criminal_2g'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['nada_consta'])->toBeFalse()
        // …e o card DIZ que a origem não detalha, senão o cliente procura uma lista inexistente.
        ->and($bloco['mensagem'])->toContain('não publica a relação de processos');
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

it('as cinco fontes são gratuitas de provedor e custam R$ 1,00 de produto', function () {
    foreach ([
        'certidao_tjba_civel', 'certidao_tjba_falencia', 'certidao_tjba_criminal',
        'certidao_tjba_criminal_2g', 'certidao_tjba_juizado_civel',
    ] as $chave) {
        expect(config('advocacia.custo_provedor_ciclo.'.$chave))->toBe(0.00)
            ->and(config('consultas.fontes.'.$chave))->toBe(1.00);
    }
});
