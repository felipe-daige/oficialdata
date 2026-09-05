<?php

use App\Services\Consultas\CnjImprobidade\CnjResultadoParser;
use App\Services\Consultas\Dto\ImprobidadeClasse;

/**
 * Contrato medido na Fase 0: docs/plataforma/rpa/cnj-improbidade.md.
 * A entrada de `analisar()` é o CORPO sajax de `pesquisarRequeridoGetTabela`
 * (`+:var res = '<table ...>'; res;`), já em UTF-8 — não a página `?validar=form`.
 */
$fx = fn (string $n): string => file_get_contents(base_path("tests/Fixtures/CnjImprobidade/{$n}.sajax.txt"));

it('nada consta (CPF) → NEGATIVA, zero registros', function () use ($fx) {
    $r = (new CnjResultadoParser)->analisar($fx('nada-consta-cpf'));

    expect($r['classe'])->toBe(ImprobidadeClasse::NEGATIVA)
        ->and($r['total'])->toBe(0)
        ->and($r['registros'])->toBe([])
        ->and($r['mensagem'])->toContain('Nada consta');
});

it('nada consta (CNPJ) → NEGATIVA, zero registros', function () use ($fx) {
    $r = (new CnjResultadoParser)->analisar($fx('nada-consta-cnpj'));

    expect($r['classe'])->toBe(ImprobidadeClasse::NEGATIVA)
        ->and($r['total'])->toBe(0)
        ->and($r['registros'])->toBe([])
        ->and($r['mensagem'])->toContain('Nada consta');
});

it('objeto de erro do sajax (não é tabela) → INDETERMINADO, nunca NEGATIVA por omissão', function () use ($fx) {
    $r = (new CnjResultadoParser)->analisar($fx('verificar-erro'));

    expect($r['classe'])->toBe(ImprobidadeClasse::INDETERMINADO)
        ->and($r['total'])->toBe(0)
        ->and($r['registros'])->toBe([]);
});

it('corpo "ok" do verificarCamposPesquisa (sem tabela) → INDETERMINADO', function () use ($fx) {
    $r = (new CnjResultadoParser)->analisar($fx('verificar-ok'));

    expect($r['classe'])->toBe(ImprobidadeClasse::INDETERMINADO)
        ->and($r['total'])->toBe(0)
        ->and($r['registros'])->toBe([]);
});

it('positivo por busca de NOME (2 colunas) → POSITIVA, total do rodapé, registros no shape documentado', function () use ($fx) {
    $r = (new CnjResultadoParser)->analisar($fx('positivo-busca-nome'));

    expect($r['classe'])->toBe(ImprobidadeClasse::POSITIVA)
        ->and($r['total'])->toBe(11344)
        ->and($r['registros'])->not->toBe([]);

    $primeiro = $r['registros'][0];

    expect($primeiro)->toHaveKeys(['cpf_cnpj', 'nome', 'processo', 'condenacao'])
        ->and($primeiro['cpf_cnpj'])->toBeNull()
        ->and($primeiro['condenacao'])->toBeNull()
        ->and($primeiro['nome'])->toBeString()->not->toBe('')
        ->and($primeiro['processo'])->toBeString()->not->toBe('')
        ->and($primeiro['nome'])->toBe(trim($primeiro['nome']))
        ->and($primeiro['processo'])->toBe(trim($primeiro['processo']));
});

it('positivo sem o rodapé "Número de registros" → total cai para a contagem de registros', function () use ($fx) {
    // recorta a 2ª <table> (rodapé de paginação), preservando o envelope `'; res;`
    $semRodape = preg_replace("/<br><table width=100%.*<\\/table>('; res;\\s*)\$/s", '$1', $fx('positivo-busca-nome'));

    expect($semRodape)->not->toContain('Número de registros');

    $r = (new CnjResultadoParser)->analisar($semRodape);

    expect($r['classe'])->toBe(ImprobidadeClasse::POSITIVA)
        ->and($r['registros'])->not->toBe([])
        ->and($r['total'])->toBe(count($r['registros']));
});

it('positivo por DOCUMENTO REAL (3 colunas, smoke 2026-09-03) → veredito, CNPJ e processo', function () use ($fx) {
    // Corpo sajax capturado da origem viva no smoke positivo (CNPJ de PJ com condenação
    // transitada em julgado, JF/RN). É a prova do shape de 3 colunas — o `-SINTETICO` abaixo
    // segue só para cobrir a variante de CPF/CNPJ SEM pontuação, que a origem também devolve.
    $r = (new CnjResultadoParser)->analisar($fx('positivo-doc-real'));

    expect($r['classe'])->toBe(ImprobidadeClasse::POSITIVA)
        ->and($r['total'])->toBe(1)
        ->and($r['registros'])->toHaveCount(1)
        ->and($r['registros'][0]['cpf_cnpj'])->toBe('03303400000164')  // origem devolve 03.303.400/0001-64
        ->and($r['registros'][0]['nome'])->toBe('ACUMULADORES MAX LIGHT LTDA')
        ->and($r['registros'][0]['processo'])->toBe('00111873420094058400')
        ->and($r['registros'][0]['condenacao'])->toBeNull();
});

it('positivo por DOCUMENTO (3 colunas) → CPF/CNPJ só com dígitos, formatado ou cru', function () use ($fx) {
    // fixture sintético — cobre a variante de documento CRU na coluna (a real vem formatada)
    $r = (new CnjResultadoParser)->analisar($fx('positivo-doc-SINTETICO'));

    expect($r['classe'])->toBe(ImprobidadeClasse::POSITIVA)
        ->and($r['registros'][0]['cpf_cnpj'])->toBe('12345678900')  // veio formatado 123.456.789-00
        ->and($r['registros'][1]['cpf_cnpj'])->toBe('08403652178')  // veio cru, sem pontuação
        ->and($r['registros'][0]['nome'])->toBeString()->not->toBe('')
        ->and($r['registros'][0]['processo'])->toBeString()->not->toBe('');
});

it('string de lixo sem envelope sajax → INDETERMINADO', function () {
    $r = (new CnjResultadoParser)->analisar('isto não é uma resposta do CNJ <table><tr><td>oi</td></tr></table>');

    expect($r['classe'])->toBe(ImprobidadeClasse::INDETERMINADO)
        ->and($r['total'])->toBe(0)
        ->and($r['registros'])->toBe([]);
});
