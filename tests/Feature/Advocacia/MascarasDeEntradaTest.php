<?php

use App\Support\Telegram\ComandoSkynet;

/**
 * Toda entrada de parâmetro do usuário tem máscara, e o erro de digitação é dito NO CAMPO.
 *
 * 🔴 O caso que originou este arquivo (2026-08-27): o usuário digitou `AT01C35` numa consulta por
 * placa — um zero no lugar da letra `O`, engano de quem lê placa de foto. O campo aceitou (a
 * máscara `codigo` deixa passar qualquer alfanumérico), o `Executar` recusou com "Complete os dados
 * do alvo", e ele reescreveu o mesmo valor duas vezes sem ver qual caractere estava errado. O gasto
 * foi zero (a fonte ficou INDISPONÍVEL, que é o desenho certo), mas a venda não aconteceu.
 *
 * São dois defeitos, e os dois têm teste aqui:
 *   1. campo de parâmetro sem máscara aceita o caractere impossível;
 *   2. o problema do valor só aparecia no POST, longe do input que o causou.
 *
 * ⚠️ As duas telas — `/app/consultas` (`consulta-fontes.js`) e o drawer do canvas
 * (`investigacao.js`) — consomem o MESMO registro (`campos-consulta.js`). Regra escrita à mão em
 * uma delas volta a divergir da outra, que é como a checagem de UF acabou existindo só na vitrine.
 */
function jsCampos(): string
{
    return (string) file_get_contents(public_path('js/campos-consulta.js'));
}

/** Os campos declarados no registro, com os atributos que este teste precisa ler. */
function camposDeclarados(): array
{
    $js = jsCampos();
    $campos = [];

    preg_match_all("/\{\s*chave:\s*'([a-z_]+)'(.*?)\},?\r?\n/s", $js, $m, PREG_SET_ORDER);

    foreach ($m as $achado) {
        $campos[$achado[1]] = $achado[2];
    }

    return $campos;
}

/**
 * 🔴 Campo livre = campo que aceita o caractere que a origem vai recusar. E recusa da origem, em
 * fonte paga, não é erro: é "não encontrado" DEPOIS de cobrar.
 *
 * `rg` é a única exceção declarada, e por um motivo real: o formato varia por estado (há UFs com
 * letra no número), então qualquer filtro mutilaria documento válido de alguém.
 */
it('todo campo de parâmetro declara máscara, controle ou tipo — nenhum é texto livre', function () {
    // `inscricao_imobiliaria` (28/11/2026): cada prefeitura tem o seu formato e a fonte normaliza
    // por sistema; a cidade já vem de lista, e a inscrição vai como no carnê.
    $livrePorDesenho = ['rg', 'inscricao_imobiliaria'];

    foreach (camposDeclarados() as $chave => $atributos) {
        if (in_array($chave, $livrePorDesenho, true)) {
            continue;
        }

        $temGuarda = str_contains($atributos, 'mascara:')
            || str_contains($atributos, 'controle:')
            || str_contains($atributos, 'opcoes:')
            || str_contains($atributos, "tipo: 'date'")
            || str_contains($atributos, "tipo: 'email'");

        expect($temGuarda)->toBeTrue(
            "O campo `{$chave}` aceita texto livre: sem máscara, sem controle e sem tipo. ".
            'Erro de digitação chega à origem e, em fonte paga, volta cobrado.'
        );
    }
});

/**
 * A máscara da placa corrige POR POSIÇÃO, e é isso que resolve o caso real.
 *
 * As duas formas brasileiras têm as mesmas casas fixas: 1ª–3ª sempre letra, 4ª sempre dígito, 6ª e
 * 7ª sempre dígito. Só a 5ª aceita as duas (dígito no antigo `ABC1234`, letra no Mercosul
 * `ABC1D23`). Logo, `0` numa casa de letra SÓ pode ser um `O` mal lido — a troca é lossless, não
 * chute.
 */
it('a máscara da placa conhece as casas fixas e corrige os pares visualmente idênticos', function () {
    $js = jsCampos();

    expect($js)->toContain("PARA_LETRA = { '0': 'O', '1': 'I' }")
        ->toContain("PARA_DIGITO = { 'O': '0', 'Q': '0', 'I': '1' }")
        // As casas: 1ª–3ª letra (`i < 3`), 4ª/6ª/7ª dígito (`i === 3 || i > 4`). A 5ª fica de fora
        // de propósito — corrigi-la escolheria entre `ABC1D23` e `ABC1234` no lugar do usuário.
        ->toContain('if (i < 3) { c = PARA_LETRA[c] || c; }')
        ->toContain('else if (i === 3 || i > 4) { c = PARA_DIGITO[c] || c; }');
});

/**
 * ⚠️ O contrato entre a tela e o backend: o que a máscara PRODUZ, o normalizador PHP tem de
 * aceitar. Divergindo, a tela mostraria um campo verde e o `Executar` recusaria o mesmo valor.
 */
it('o que a máscara da placa produz é aceito pelo normalizador do bot', function () {
    // `ATO1C35` é o resultado de digitar `AT01C35` — o engano real, já corrigido pela máscara.
    expect(ComandoSkynet::Placa->normalizar('ATO1C35'))->toBe('ATO1C35')
        ->and(ComandoSkynet::Placa->normalizar('ABC1D23'))->toBe('ABC1D23')
        ->and(ComandoSkynet::Placa->normalizar('ABC1234'))->toBe('ABC1234')
        // E o que ela NÃO consegue corrigir continua sendo recusado de graça, antes de gastar:
        // `P` é letra válida na 1ª–3ª casa e `0` é dígito válido na 4ª, então trocar um pelo outro
        // seria a tela inventando placa. Quem orienta esse caso é a mensagem de `valida()`.
        ->and(ComandoSkynet::Placa->normalizar('AT01C35'))->toBeNull();
});

/**
 * 🔴 A mensagem tem que dizer QUAL caractere está errado. "Formato inválido" foi exatamente o que
 * o usuário leu por dois minutos sem conseguir achar o zero no meio das letras.
 */
it('o aviso da placa nomeia a posição e o caractere digitado', function () {
    $js = jsCampos();

    expect($js)->toContain("'ª posição deve ser LETRA: você digitou \"'")
        ->toContain("'ª posição deve ser NÚMERO: você digitou \"'")
        // E conta quanto falta, em vez de só dizer que está incompleto.
        ->toContain("'Faltam ' + (7 - v.length)");
});

/** Os campos que, digitados errado, viram chamada paga sem resposta útil. */
it('tem validação inline para todo campo cujo erro custa dinheiro', function () {
    $campos = camposDeclarados();

    foreach (['placa', 'telefone', 'email', 'nome_busca', 'sql', 'imovel_cartorio', 'uf', 'imovel_uf', 'uf_sede'] as $chave) {
        expect($campos)->toHaveKey($chave);

        test()->assertStringContainsString(
            'valida:',
            $campos[$chave],
            "O campo `{$chave}` não avisa nada enquanto é digitado: o erro só aparece no POST, ".
            'longe do input que o causou.'
        );
    }
});

/**
 * 🔴 O ponto ÚNICO. Enquanto cada tela escreveu a própria regra, só a vitrine checava UF — e só UF.
 * Uma regra nova precisa valer nos dois lugares sem ninguém lembrar de copiar.
 */
it('as duas telas delegam a validação ao registro compartilhado', function () {
    $vitrine = (string) file_get_contents(public_path('js/consulta-fontes.js'));
    $canvas = (string) file_get_contents(public_path('js/investigacao.js'));

    expect($vitrine)->toContain('REGISTRO_CAMPOS.validarCampo(campo.chave, input.value)')
        ->and($canvas)->toContain('REGISTRO_CAMPOS.validarCampo(chave, valor)')
        // E a checagem de UF escrita à mão não pode voltar a nenhuma das duas.
        ->and($vitrine)->not->toContain("erro.textContent = invalido ? 'UF inexistente.' : ''")
        ->and($canvas)->not->toContain("reprovar(chave, 'UF inexistente. Use a sigla de duas letras.')");
});

/** O registro é a fonte única: quem valida e quem desenha o campo são o mesmo arquivo. */
it('o registro exporta validarCampo para as duas telas', function () {
    expect(jsCampos())->toContain('validarCampo: validarCampo')
        ->toContain('VALIDACOES: VALIDACOES');
});
