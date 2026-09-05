<?php

use App\Services\Consultas\Fontes\Advocacia\ObitoFonte;
use App\Services\Consultas\Fontes\Advocacia\ObitoParentescosFonte;
use App\Services\Consultas\ResultadoDetalhePresenter;

/**
 * Óbito por CPF — o par `obito` (Direct Data `Obito`, R$ 0,36) e `obito_parentescos`
 * (Direct Data `AML`, R$ 1,44). Contrato: docs/provedores/directdata/README.md §6.
 *
 * 🔴 Nada aqui foi validado contra a API real: nenhuma das duas teve smoke pago. Os payloads
 * vêm do OpenAPI de homologação, não são inventados — mesma disciplina do `DirectDataTest`.
 */
beforeEach(function () {
    config()->set('consultas.directdata_ativo', true);
    config()->set('consultas.providers.directdata.token', 'tok-test');
    config()->set('advocacia.fontes_publicas_liberadas', ['obito', 'obito_parentescos']);
    config()->set('advocacia.fontes_sensiveis.obito_parentescos', true);
});

// ───────────────────────────────────────────────────────────── obito

test('obito: consta com data e a linha do comprovante sai preenchida', function () {
    $b = (new ObitoFonte)->normalizar(['retorno' => [
        'cpf' => '529.982.247-25',
        'nome' => 'FULANO DE TAL',
        'constaObito' => true,
        'status' => 'Óbito confirmado',
        'dataObito' => '14/03/2019',
        'anoObito' => 2019,
    ]])['obito'];

    expect($b['status'])->toBe('Positiva')
        ->and($b['nada_consta'])->toBeFalse()
        ->and($b['consta_obito'])->toBeTrue()
        ->and($b['data_obito'])->toBe('14/03/2019')
        ->and($b['ano_obito'])->toBe(2019)
        // O `status` da origem é texto livre e colidiria com o NOSSO `status`, que o
        // `CertidaoBadge` lê. Renomeado, não descartado.
        ->and($b['situacao_origem'])->toBe('Óbito confirmado')
        ->and($b['total_registros'])->toBe(1)
        // Sem esta linha o comprovante NOSSO sai com a tabela vazia num achado.
        ->and($b['registros'][0]['data_obito'])->toBe('14/03/2019')
        // A consulta não é a certidão, e o card tem de dizer isso onde o cliente lê.
        ->and($b['mensagem'])->toContain('cartório de registro civil');
});

test('obito: `anoObito = 0` é VIVO, não ano zero — a armadilha que já mordeu o cadastro_pf', function () {
    // A Receita devolve `ano_obito = 0` para vivo (não `null`), e `filled(0)` é `true`: foi assim
    // que um smoke real de CPF vivo marcou "falecido: true" no `cadastro_pf`. Aqui o zero, sozinho,
    // não pode virar sinal de óbito — e, sem nenhum outro sinal, a resposta é INDETERMINADO.
    $b = (new ObitoFonte)->normalizar(['retorno' => ['cpf' => '1', 'anoObito' => 0]])['obito'];

    expect($b['status'])->toBe('INDETERMINADO')
        ->and($b)->not->toHaveKey('nada_consta');
});

test('obito: silêncio da origem é INDETERMINADO, nunca "nada consta"', function () {
    // 🔴 Num dossiê de antifraude, carimbar "não consta óbito" sobre ausência de resposta é vender
    // uma negativa que a origem não deu.
    //
    // O `status_consulta` acompanha o veredito, e não o HTTP: quem lê esse campo é a fita do
    // detalhe (`ResultadoDetalhePresenter::CONTAGEM_STRIP`, que pintava "Nenhum óbito registrado"
    // em teal) e o comprovante sintético do `ProcessarConsultaJob` — os dois disparam em
    // SUCESSO/NAO_ENCONTRADO. Com SUCESSO aqui, o silêncio da origem saía como chip e PDF
    // afirmando a negativa, que é exatamente o que o ramo `null` do `consta()` existe para impedir.
    $b = (new ObitoFonte)->normalizar(['retorno' => ['cpf' => '529.982.247-25']])['obito'];

    expect($b['status'])->toBe('INDETERMINADO')
        ->and($b['status_consulta'])->toBe('INDETERMINADO');
});

test('obito: só a data já afirma o óbito quando o booleano não vem', function () {
    $b = (new ObitoFonte)->normalizar(['retorno' => [
        'cpf' => '1', 'dataObito' => '2019-03-14',
    ]])['obito'];

    expect($b['consta_obito'])->toBeTrue()
        // Ano derivado da data ISO quando `anoObito` não veio.
        ->and($b['ano_obito'])->toBe(2019);
});

test('obito: nada consta não gera registro, e o veredito é Negativa', function () {
    $b = (new ObitoFonte)->normalizar(['retorno' => [
        'cpf' => '529.982.247-25', 'constaObito' => false,
    ]])['obito'];

    expect($b['status'])->toBe('Negativa')
        ->and($b['nada_consta'])->toBeTrue()
        ->and($b['registros'])->toBe([])
        ->and($b['total_registros'])->toBe(0);
});

test('obito: CPF é a única entrada — declarar PJ faria a chamada voltar 400', function () {
    expect((new ObitoFonte)->aceitaPessoa())->toBe(['PF'])
        ->and((new ObitoFonte)->slug())->toBe('Obito')
        ->and((new ObitoFonte)->custoCreditos())->toBe(0.36)
        ->and((new ObitoParentescosFonte)->aceitaPessoa())->toBe(['PF'])
        ->and((new ObitoParentescosFonte)->slug())->toBe('AML');
});

// ───────────────────────────────────────────────────────────── obito_parentescos

test('obito_parentescos: parentesco sai com CPF e GRAU — sem eles a fonte é inútil', function () {
    $b = (new ObitoParentescosFonte)->normalizar(['retorno' => [
        'cpf' => '529.982.247-25',
        'nome' => 'FULANO DE TAL',
        'dataNascimento' => '01/01/1940',
        'obito' => true,
        'dataObito' => '14/03/2019',
        'pep' => false,
        'parentescos' => [
            ['grauParentesco' => 'FILHO(A)', 'cpf' => '11144477735', 'nome' => 'BELTRANO', 'dataNascimento' => '02/02/1970'],
            ['grauParentesco' => 'FILHO(A)', 'cpf' => '22255588846', 'nome' => 'SICRANA', 'obito' => true, 'dataObito' => '10/10/2015'],
        ],
        'sociedades' => [
            ['cnpj' => '19131243000197', 'razaoSocial' => 'EMPRESA ALFA', 'dataAbertura' => '01/02/2010', 'baixada' => false],
        ],
    ]])['obito_parentescos'];

    $parentes = array_values(array_filter($b['registros'], fn ($r) => $r['papel'] === 'Parente'));

    expect($b['consta_obito'])->toBeTrue()
        ->and($b['data_obito'])->toBe('14/03/2019')
        ->and($b['total_parentescos'])->toBe(2)
        ->and($b['total_sociedades'])->toBe(1)
        // 🔴 O grau é o que ordena a sucessão legítima (art. 1.829 CC) e o CPF é o que permite
        // consultar o parente em seguida. Sem os dois, a lista é inconsultável.
        // `Filha(o)`, e não o `FILHO(A)` que a origem manda: o grau passa por `App\Support\Parentesco`
        // desde 2026-08-29 — a ficha investigativa escreve `FILHA(O)` para o mesmo parentesco, e as
        // duas grafias dividiam a tela do canvas.
        ->and($parentes[0]['grau_parentesco'])->toBe('Filha(o)')
        ->and($parentes[0]['documento'])->toBe('11144477735')
        // Pré-morto abre representação (art. 1.851 CC): a data do óbito dele importa.
        ->and($parentes[1]['situacao'])->toBe('Falecido')
        ->and($parentes[1]['data_obito'])->toBe('10/10/2015');
});

test('obito_parentescos: parente sem óbito NÃO é declarado vivo', function () {
    // 🔴 A ausência de registro de óbito não prova sobrevivência. Escrever "Vivo" faria uma base
    // revendida atestar o que ela não pode atestar.
    $b = (new ObitoParentescosFonte)->normalizar(['retorno' => [
        'cpf' => '1',
        'parentescos' => [['grauParentesco' => 'IRMÃO(Ã)', 'cpf' => '11144477735', 'nome' => 'BELTRANO']],
    ]])['obito_parentescos'];

    expect($b['registros'][0])->not->toHaveKey('situacao')
        // Sem o booleano e sem data, o óbito do TITULAR também fica em aberto.
        ->and($b['consta_obito'])->toBeNull()
        ->and($b['mensagem'])->toContain('não informou');
});

test('obito_parentescos: sociedade PODE afirmar Ativa/Baixada — `baixada` é fato positivo da RFB', function () {
    $b = (new ObitoParentescosFonte)->normalizar(['retorno' => [
        'cpf' => '1',
        'sociedades' => [
            ['cnpj' => '19131243000197', 'razaoSocial' => 'ALFA', 'baixada' => false],
            ['cnpj' => '11222333000181', 'razaoSocial' => 'BETA', 'baixada' => true],
            ['cnpj' => '99888777000166', 'razaoSocial' => 'GAMA'],
        ],
    ]])['obito_parentescos'];

    expect($b['registros'][0]['situacao'])->toBe('Ativa')
        ->and($b['registros'][1]['situacao'])->toBe('Baixada')
        ->and($b['registros'][2])->not->toHaveKey('situacao');
});

test('obito_parentescos: o teto corta a EXIBIÇÃO, não a contagem', function () {
    $parentescos = array_map(
        fn (int $i) => ['grauParentesco' => 'PRIMO(A)', 'cpf' => str_pad((string) $i, 11, '0', STR_PAD_LEFT), 'nome' => "P{$i}"],
        range(1, 200),
    );

    $b = (new ObitoParentescosFonte)->normalizar(['retorno' => [
        'cpf' => '1', 'parentescos' => $parentescos,
    ]])['obito_parentescos'];

    // Sem teto, uma família grande vira jsonb de megabytes no `resultado_dados`, que é lido
    // inteiro em toda abertura do dossiê. Mas o total apurado é o real, não o do corte.
    expect($b['registros'])->toHaveCount(120)
        ->and($b['total_parentescos'])->toBe(200)
        ->and($b['total_registros'])->toBe(200);
});

test('obito_parentescos é SENSÍVEL: ligar a Direct Data não pode ligar a rede familiar', function () {
    // Parente é terceiro que não é parte. O gate próprio existe para que
    // `CONSULTAS_DIRECTDATA_ATIVO=true` não publique dado de terceiro junto com o patrimonial.
    expect((new ObitoParentescosFonte)->pronta())->toBeTrue();

    config()->set('advocacia.fontes_sensiveis.obito_parentescos', false);

    expect((new ObitoParentescosFonte)->pronta())->toBeFalse()
        // A irmã barata fala só do titular consultado e não depende do safeguard.
        ->and((new ObitoFonte)->pronta())->toBeTrue();
});

// ───────────────────────────────────────────────────────────── card

test('o card mostra o fato: as duas estão em SEM_VEREDITO e sem os itens sairiam vazias', function () {
    $resultado = new \App\Models\ConsultaResultado(['resultado_dados' => [
        'obito' => [
            'status' => 'Positiva', 'nada_consta' => false, 'consta_obito' => true,
            'data_obito' => '14/03/2019', 'total_registros' => 1,
            'registros' => [['nome' => 'FULANO DE TAL', 'data_obito' => '14/03/2019']],
        ],
        'obito_parentescos' => [
            'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1,
            'total_parentescos' => 1, 'consta_obito' => true,
            'registros' => [[
                'papel' => 'Parente', 'grau_parentesco' => 'FILHO(A)',
                'nome' => 'BELTRANO', 'documento' => '11144477735',
            ]],
        ],
    ]]);

    $blocos = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))->keyBy('chave');

    // 🔴 Sem badge: `CertidaoBadge` leria `status: "Positiva"` como pendência e carimbaria
    // "Irregular" em vermelho sobre um falecimento.
    expect($blocos['obito']['badge'] ?? null)->toBeNull()
        ->and($blocos['obito_parentescos']['badge'] ?? null)->toBeNull();

    // `JSON_UNESCAPED_SLASHES` porque sem ele a data vira `14\/03\/2019` no dump e o
    // `toContain` falha por causa do encoder, não do card.
    $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    $obito = json_encode($blocos['obito'] ?? [], $json);
    $familia = json_encode($blocos['obito_parentescos'] ?? [], $json);

    // Sem os itens, o card do `obito` não teria uma única informação: ele não tem relação, só fato.
    expect($obito)->toContain('Consta óbito')
        ->and($obito)->toContain('14/03/2019')
        // 🔴 Chave sem rótulo é DESCARTADA pelo presenter: sem `grau_parentesco` no mapa, a linha
        // do parente sairia sem o grau — que é o que ordena a sucessão.
        ->and($familia)->toContain('Grau')
        ->and($familia)->toContain('Filha(o)');
});
