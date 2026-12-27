<?php

// tests/Unit/Support/TextoOficialNomePessoaTest.php
use App\Support\TextoOficial;

it('capitaliza nome digitado em caixa baixa', function () {
    // O caso que motivou o método: quem se cadastra digita o próprio nome em minúscula, e a
    // primeira mensagem da empresa saía "Olá, isaac!".
    expect(TextoOficial::nomePessoa('isaac'))->toBe('Isaac');
    expect(TextoOficial::nomePessoa('isaac da silva'))->toBe('Isaac da Silva');
});

it('mantém as ligações em minúscula no meio, e capitaliza a que abre', function () {
    expect(TextoOficial::nomePessoa('maria dos santos e souza'))->toBe('Maria dos Santos e Souza');
    // Posição 0 nunca é ligação de verdade — se vier, capitaliza em vez de sair "e Silva".
    expect(TextoOficial::nomePessoa('e silva'))->toBe('E Silva');
});

it('normaliza também o nome GRITADO', function () {
    expect(TextoOficial::nomePessoa('ISAAC DA SILVA'))->toBe('Isaac da Silva');
});

it('não estraga nome já bem escrito', function () {
    expect(TextoOficial::nomePessoa('Felipe Daige'))->toBe('Felipe Daige');
    expect(TextoOficial::nomePessoa('Ana-Maria Souza'))->toBe('Ana-Maria Souza');
});

it('capitaliza dos dois lados do hífen', function () {
    expect(TextoOficial::nomePessoa('ana-maria'))->toBe('Ana-Maria');
});

it('colapsa espaço repetido e devolve null para vazio', function () {
    // `null` e não `''`: string vazia viraria rótulo órfão na tela, e no modelo de mensagem
    // derrubaria a frase inteira pela regra do placeholder sem buraco.
    expect(TextoOficial::nomePessoa('  isaac   silva '))->toBe('Isaac Silva');
    expect(TextoOficial::nomePessoa('   '))->toBeNull();
    expect(TextoOficial::nomePessoa(null))->toBeNull();
});

it('não aplica sigla nem UF, ao contrário do nomeProprio', function () {
    // 🔴 É a diferença deliberada entre os dois métodos: `nomeProprio` serve razão social e
    // endereço, onde `SA` vira `S.A.` e `BA` vira `BA`. Em nome de gente isso é dano — alguém
    // chamado Sá, ou com sobrenome de duas letras, viraria sigla.
    expect(TextoOficial::nomePessoa('joao sa'))->toBe('Joao Sa');
    expect(TextoOficial::nomePessoa('maria ba souza'))->toBe('Maria Ba Souza');
});

it('preserva a grafia da pessoa jurídica mesmo com CNPJ alfanumérico', function () {
    expect(TextoOficial::nomeEntidade(' OFICIALDATA  TECNOLOGIA LTDA ', '12.ABC.345/01DE-35'))
        ->toBe('OFICIALDATA TECNOLOGIA LTDA')
        ->and(TextoOficial::nomeEntidade('Empresa EXEMPLO S.A.', 'pj_04252011000110'))
        ->toBe('Empresa EXEMPLO S.A.')
        ->and(TextoOficial::nomeEntidade(' ANA  DA SILVA ', '529.982.247-25'))
        ->toBe('Ana da Silva');
});
