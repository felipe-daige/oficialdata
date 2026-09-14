<?php

use App\Services\Consultas\ClassificadorCodigo;

/**
 * O `612` que MENTE — pendência #22.
 *
 * 🔴 `612` significa "a origem não devolveu dados", e isso tem DOIS sentidos opostos. No normal é a
 * resposta boa: não há valor a receber, não há empresa do sócio, não há imóvel do responsável — a
 * ausência É o dado. Mas a origem devolve o mesmo `612` quando a MÁQUINA dela falhou, e aí nada foi
 * descoberto sobre o alvo — só que o badge escrevia **"Não encontrada"**, que numa certidão de
 * ações trabalhistas se lê como *"não há ações"*, e o cliente pagava R$ 1,00 sem estorno.
 *
 * ⚠️ **O que este teste protege não é o conserto — é o ESCOPO dele.** Transformar resposta boa em
 * falha é o erro simétrico, e mais caro: 20 fontes em produção dependem do `612` legítimo (medido
 * em `provedor_custos`: CEIS, CNEP, PGFN devedores, BCB, INPI, JUCESP, SPU, SIGEF, CEAF...). Por
 * isso metade dos casos abaixo são de "nada consta" REAL, com as frases exatas colhidas de
 * `consulta_resultados` em produção.
 */
beforeEach(function () {
    // O default do config, explícito: assinatura nova em produção não muda o veredito do teste.
    config()->set('consultas.falha_tecnica_612', [
        'erro ao ', 'falha no servico', 'falha na consulta',
        'erro interno', 'servico indisponivel', 'tente novamente mais tarde',
    ]);
});

/** O corpo como a InfoSimples manda: `code_message` genérico + `errors[]` específico. */
function corpo612(array $errors): array
{
    return [
        'code' => 612,
        'code_message' => 'A consulta não retornou dados no site ou aplicativo de origem no qual a automação foi executada.',
        'errors' => $errors,
    ];
}

test('🔴 o 612 técnico medido no TRT18/GO vira retry, não "não encontrada"', function () {
    // Medido em 2026-09-11, `/tmp/ceat-smoke/trt18.json` — `612` BILLABLE, R$ 0,20 cobrados.
    $corpo = corpo612(['Atenção!Erro ao pesquisar CPF/CNPJ na Receita Federal.', 'Erro ao pesquisar CPF/CNPJ na Receita Federal.']);

    expect((new ClassificadorCodigo)->classificarResposta(612, $corpo))->toBe('retry');
});

test('🔴 é a MESMA falha que o TRT3 devolveu como 615 — a origem é que é inconsistente', function () {
    // `/tmp/ceat-smoke/trt3.json`: code 615 (já `retry`), "Falha no serviço de consulta de nomes
    // por CPF/CNPJ". Mesma avaria, outro código. Depois do conserto os dois desfechos coincidem.
    $classificador = new ClassificadorCodigo;

    expect($classificador->classificar(615))->toBe('retry')
        ->and($classificador->classificarResposta(612, corpo612(['Falha no serviço de consulta de nomes por CPF/CNPJ'])))->toBe('retry');
});

test('retry é estornável e o 612 cru não era — é o que fecha o "cobra sem estornar"', function () {
    // `ResultadoFonte::ehFalhaEstornavel()` = fatal|retry. `nao_encontrado` nunca entrou ali, e era
    // por isso que a falha técnica ficava paga. Não se repete a lista aqui: pergunta-se ao dono.
    $tecnico = new App\Services\Consultas\Dto\ResultadoFonte('ceat_trt', [], 'retry', 1.00, codigo: 612);
    $nadaConsta = new App\Services\Consultas\Dto\ResultadoFonte('ceis', [], 'nao_encontrado', 0.24, codigo: 612);

    expect($tecnico->ehFalhaEstornavel())->toBeTrue()
        ->and($nadaConsta->ehFalhaEstornavel())->toBeFalse();
});

/**
 * 🔴 O outro lado, e o que decide se o conserto presta.
 *
 * As três frases são as EXATAS de produção (`consulta_resultados.mensagem`), e as três chegam
 * dentro de `errors[]` — prova de que "tem `errors[]` → falha" reprovaria as 20 fontes de uma vez.
 */
test('🔴 o 612 legítimo de "nada consta" NÃO é tocado — as frases reais de produção', function (string $fonte, string $erro) {
    expect((new ClassificadorCodigo)->classificarResposta(612, corpo612([$erro])))
        ->toBe('nao_encontrado', "O `612` legítimo da fonte `{$fonte}` virou falha — é o erro simétrico.");
})->with([
    ['bcb_valores_receber', 'Não foram encontrados valores a receber para os dados informados.'],
    ['jucesp_nire_socio', 'Não encontrou nenhuma empresa correspondente'],
    ['spu_dados_imoveis', 'Não existe imóvel cadastrado para este responsável.'],
    ['sigef_parcelas', 'Nenhuma parcela certificada encontrada para este detentor.'],
    ['registradores', 'Em Aberto'],
]);

test('612 sem errors[] continua sendo nada consta — é a forma mais comum', function () {
    $classificador = new ClassificadorCodigo;

    expect($classificador->classificarResposta(612, ['code' => 612]))->toBe('nao_encontrado')
        ->and($classificador->classificarResposta(612, corpo612([])))->toBe('nao_encontrado');
});

test('⚠️ ALLOWLIST: assinatura técnica desconhecida mantém o comportamento de hoje', function () {
    // A direção do erro é escolhida. Uma avaria que ainda não sabemos nomear continua sendo lida
    // como "nada consta" — errado, mas conhecido e limitado. O contrário (reprovar o que não
    // reconhecemos) transformaria resposta boa em estorno, que é o dano caro.
    expect((new ClassificadorCodigo)->classificarResposta(612, corpo612(['Bazinga inesperada do portal'])))
        ->toBe('nao_encontrado');
});

test('a comparação ignora acento e caixa — a origem escreve dos dois jeitos', function () {
    $classificador = new ClassificadorCodigo;

    expect($classificador->classificarResposta(612, corpo612(['ERRO AO CONSULTAR A BASE'])))->toBe('retry')
        ->and($classificador->classificarResposta(612, corpo612(['Falha no serviço de nomes'])))->toBe('retry')
        ->and($classificador->classificarResposta(612, corpo612(['Falha no servico de nomes'])))->toBe('retry');
});

test('nenhum outro código muda de veredito por causa do errors[]', function () {
    $classificador = new ClassificadorCodigo;
    $erroTecnico = ['errors' => ['Erro ao pesquisar CPF/CNPJ na Receita Federal.']];

    // 200 é sucesso mesmo com ruído no corpo; 611 segue INDETERMINADO (a origem respondeu sobre o
    // alvo); 608 segue erro_participante. A porta nova é do 612 e só dele.
    expect($classificador->classificarResposta(200, $erroTecnico))->toBe('sucesso')
        ->and($classificador->classificarResposta(611, $erroTecnico))->toBe('indeterminado')
        ->and($classificador->classificarResposta(608, $erroTecnico))->toBe('erro_participante')
        ->and($classificador->classificarResposta(615, $erroTecnico))->toBe('retry');
});

test('a lista vazia devolve o comportamento anterior — o gate é desligável sem deploy', function () {
    config()->set('consultas.falha_tecnica_612', []);

    expect((new ClassificadorCodigo)->classificarResposta(612, corpo612(['Erro ao pesquisar CPF/CNPJ na Receita Federal.'])))
        ->toBe('nao_encontrado');
});
