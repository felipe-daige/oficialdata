<?php

use App\Services\Rfb\ImportadorEstabelecimentos;

function linhaEstabelecimento(array $substituicoes = []): string
{
    $campos = array_fill(0, 30, '');
    $campos[0] = '03361252';
    $campos[1] = '0001';
    $campos[2] = '34';

    foreach ($substituicoes as $indice => $valor) {
        $campos[$indice] = $valor;
    }

    return implode(';', array_map(static fn ($campo) => '"'.$campo.'"', $campos));
}

it('projeta cnpj email e telefones do layout oficial de estabelecimentos', function () {
    $linha = linhaEstabelecimento([
        21 => '11',
        22 => '36178400',
        23 => '11',
        24 => '999998888',
        27 => 'NAORESPONDER@MERCADOLIVRE.COM',
    ]);

    expect((new ImportadorEstabelecimentos)->transformarLinha($linha))
        ->toBe("03361252000134\t1136178400\t11999998888\tnaoresponder@mercadolivre.com");
});

it('descarta estabelecimento sem contato e rejeita mudanca silenciosa de layout', function () {
    $importador = new ImportadorEstabelecimentos;

    expect($importador->transformarLinha(linhaEstabelecimento()))->toBeNull();

    expect(fn () => $importador->transformarLinha('"campo";"curto"'))
        ->toThrow(RuntimeException::class, 'layout mudou');
});

it('recompõe registro com quebra de linha dentro de campo citado', function () {
    $linha = linhaEstabelecimento([
        15 => "SALA 1\nBLOCO A",
        27 => 'CONTATO@EXEMPLO.COM.BR',
    ]);
    [$primeira, $segunda] = explode("\n", $linha, 2);
    $importador = new ImportadorEstabelecimentos;
    $registros = iterator_to_array($importador->recomporRegistros([$primeira."\n", $segunda]));

    expect($registros)->toHaveCount(1)
        ->and($importador->transformarLinha($registros[0]))
        ->toBe("03361252000134\t\\N\t\\N\tcontato@exemplo.com.br");
});

/**
 * ── A barra invertida colada na aspa de fechamento (2026-08-30) ─────────────────────────────────
 *
 * Foi o defeito que matou as cargas 5 e 6 de 2026-08-24, com ~60 milhões de linhas descartadas.
 *
 * O parser declarava `\` como caractere de escape do CSV. Um endereço como `"RUA MARTACENIA\"` faz
 * a barra escapar a aspa de FECHAMENTO: o campo não fecha, engole o delimitador seguinte e funde
 * dois campos. Todos os índices posteriores andam — o e-mail do 27 vira o 26 — e, quando a
 * contagem cai abaixo de 28, a exceção aborta a carga inteira.
 *
 * O CSV da RFB não usa escape nenhum: aspa literal viria duplicada (`""`), padrão RFC 4180 que o
 * `str_getcsv` já trata. Declarar um escape só criava sequências venenosas que a origem nunca quis
 * emitir. Medido no dump 2026-08: 4 linhas em 1,34 milhão do `Estabelecimentos1.zip`, uma delas
 * abaixo de 28 campos.
 */
it('não deixa a barra invertida escapar a aspa de fechamento e fundir campos', function () {
    // Endereço REAL do dump 2026-08 (CNPJ 01737294/0003, Águas Claras/BA): o logradouro termina
    // em barra invertida, colada na aspa.
    $linha = linhaEstabelecimento([
        14 => 'MARTACENIA\\',
        15 => 'SN',
        21 => '71',
        22 => '33334444',
        27 => 'CONTATO@NORDESTEGAS.COM.BR',
    ]);

    // Não lança: com o escape declarado, esta linha perdia um campo e o e-mail saía do lugar.
    $projetada = (new ImportadorEstabelecimentos)->transformarLinha($linha);

    expect($projetada)->not->toBeNull();

    [$cnpj, $telefone1, , $email] = explode("\t", $projetada);

    expect($cnpj)->toBe('03361252000134')
        ->and($telefone1)->toBe('7133334444')
        // O que prova que os índices NÃO andaram: o e-mail continua sendo lido do campo 27.
        ->and($email)->toBe('contato@nordestegas.com.br');
});

/**
 * A mesma linha, sem contato nenhum — o caso do registro real, que só tinha o endereço. O que se
 * afirma aqui é o oposto do teste acima: ela precisa ser DESCARTADA em silêncio, não explodir.
 * Com o escape declarado ela chegava a 29 campos e passava adiante com os índices deslocados.
 */
it('descarta em silêncio a linha com barra invertida e sem contato, em vez de abortar', function () {
    $linha = linhaEstabelecimento([14 => 'MARTACENIA\\', 15 => 'SN']);

    expect((new ImportadorEstabelecimentos)->transformarLinha($linha))->toBeNull();
});

/**
 * Aspa literal dentro de campo vem DUPLICADA no padrão da RFB (RFC 4180). É o único escape que a
 * origem usa, e ele tem de continuar funcionando depois de remover o `\` — senão a correção de um
 * defeito criaria outro.
 */
it('continua lendo a aspa duplicada, que é o escape que a origem realmente usa', function () {
    $linha = linhaEstabelecimento([
        4 => 'BAR DO ""ZE""',
        21 => '11',
        22 => '36178400',
        27 => 'ZE@BAR.COM.BR',
    ]);

    $projetada = (new ImportadorEstabelecimentos)->transformarLinha($linha);

    expect($projetada)->not->toBeNull();

    [, $telefone1, , $email] = explode("\t", $projetada);

    expect($telefone1)->toBe('1136178400')
        ->and($email)->toBe('ze@bar.com.br');
});

/**
 * ── CNPJ alfanumérico (2026-08-30) ─────────────────────────────────────────────────────────────
 *
 * Pela IN RFB 2.229/2024, em vigor desde julho de 2026, a raiz (8) e a ordem (4) do CNPJ aceitam
 * LETRAS; só os dois dígitos verificadores continuam numéricos.
 *
 * O dump 2026-08 já traz esses registros. O primeiro é uma agência do Banco do Brasil aberta em
 * 31/07/2026 — raiz `00000000`, ordem `E08G`, DV `12`. Com o `\D` antigo a ordem virava `08`, o
 * documento saía com 12 caracteres e a exceção abortava a carga: foi o que matou as cargas 6 e 7
 * no `Estabelecimentos5.zip`, 1 registro em 4.753.435 e depois de 39,7 milhões já importados.
 */
it('aceita o CNPJ alfanumérico que a RFB passou a emitir', function () {
    // Registro REAL do dump 2026-08 (agência do Banco do Brasil, Asa Norte/DF).
    $linha = linhaEstabelecimento([
        0 => '00000000',
        1 => 'E08G',
        2 => '12',
        21 => '61',
        22 => '34939525',
        27 => 'age1606@bb.com.br',
    ]);

    $projetada = (new ImportadorEstabelecimentos)->transformarLinha($linha);

    expect($projetada)->not->toBeNull();

    [$cnpj, $telefone1, , $email] = explode("\t", $projetada);

    expect($cnpj)->toBe('00000000E08G12')
        ->and(strlen($cnpj))->toBe(14)
        ->and($telefone1)->toBe('6134939525')
        ->and($email)->toBe('age1606@bb.com.br');
});

/**
 * A caixa é normalizada na entrada: a origem publica em maiúscula, mas se um dia publicar
 * minúscula o MESMO estabelecimento viraria duas chaves no índice único de `cnpj`.
 */
it('normaliza a caixa do CNPJ alfanumérico, para não criar duas chaves do mesmo documento', function () {
    $linha = linhaEstabelecimento([0 => '00000000', 1 => 'e08g', 2 => '12', 21 => '61', 22 => '34939525']);

    [$cnpj] = explode("\t", (new ImportadorEstabelecimentos)->transformarLinha($linha));

    expect($cnpj)->toBe('00000000E08G12');
});

/**
 * O guard continua valendo para o que é lixo de verdade: documento incompleto segue abortando, e
 * é isso que impede uma mudança silenciosa de layout de entrar como dado bom.
 */
it('continua recusando documento que não fecha 14 caracteres', function () {
    $linha = linhaEstabelecimento([0 => '00000000', 1 => 'E08', 2 => '12', 21 => '61', 22 => '34939525']);

    expect(fn () => (new ImportadorEstabelecimentos)->transformarLinha($linha))
        ->toThrow(RuntimeException::class, 'sem CNPJ completo válido');
});
