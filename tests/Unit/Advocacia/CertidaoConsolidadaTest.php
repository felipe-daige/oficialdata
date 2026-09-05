<?php

use App\Services\Consultas\Fontes\Advocacia\CertidaoTcuFonte;
use App\Services\Consultas\Fontes\Advocacia\CguCncFonte;

/**
 * Certidões CONSOLIDADAS (CGU CNC e TCU): a origem devolve uma lista de BASES CONSULTADAS, não de
 * apontamentos. Estes testes travam a regressão que fazia o TCU acusar todo CNPJ consultado.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

/** `data[0].certidoes[]` real do `tcu/consolidada-pj` (acervo, resultado 1021). */
function tcuBases(array $situacoes): array
{
    $nomes = [
        ['TCU', 'Licitantes Inidôneos'],
        ['CNJ', 'CNIA - Cadastro Nacional de Condenações Cíveis por Ato de Improbidade Administrativa'],
        ['Portal da Transparência', 'Cadastro Nacional de Empresas Inidôneas e Suspensas'],
        ['Portal da Transparência', 'CNEP - Cadastro Nacional de Empresas Punidas'],
    ];

    return array_map(fn ($i) => [
        'emissor' => $nomes[$i][0],
        'descricao' => $nomes[$i][1],
        'observacao' => null,
        'tempo_geracao' => 0.02,
        'resultado_consulta' => $situacoes[$i],
        'certidao_orgao_original_url' => 'https://exemplo/base'.$i,
    ], array_keys($situacoes));
}

test('REGRESSÃO: TCU com as 4 bases limpas é Negativa, não Positiva', function () {
    // Antes da correção de 2026-07-29 isto devolvia Positiva com "4 registros": as bases
    // consultadas eram contadas como se fossem apontamentos. Toda consulta acusava o alvo.
    $bloco = (new CertidaoTcuFonte)->normalizar(['data' => [[
        'certidoes' => tcuBases(array_fill(0, 4, 'Nada Consta')),
    ]]])['certidao_tcu'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['total_bases'])->toBe(4)
        ->and($bloco['bases_com_apontamento'])->toBe([])
        ->and($bloco['mensagem'])->toContain('Nada consta nas 4 bases');
});

test('TCU: uma base com apontamento torna a certidão Positiva e nomeia a base', function () {
    $bloco = (new CertidaoTcuFonte)->normalizar(['data' => [[
        'certidoes' => tcuBases(['Nada Consta', 'Nada Consta', 'Consta 1 registro', 'Nada Consta']),
    ]]])['certidao_tcu'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['bases_com_apontamento'])
        ->toBe(['Cadastro Nacional de Empresas Inidôneas e Suspensas'])
        ->and($bloco['mensagem'])->toContain('Consta apontamento em 1 de 4');
});

test('base ilegível NÃO acusa o alvo — vira "não classificada" e o veredito não conclui', function () {
    // O risco real não é a grafia do apontamento (o classificador é uma negação): é a base que
    // responde "Indisponível". Tratá-la como apontamento acusaria de irregular quem está limpo.
    $bloco = (new CertidaoTcuFonte)->normalizar(['data' => [[
        'certidoes' => tcuBases(['Nada Consta', 'Serviço indisponível', 'Nada Consta', 'Nada Consta']),
    ]]])['certidao_tcu'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['status'])->not->toBe('Positiva')
        ->and($bloco['bases_com_apontamento'])->toBe([])
        ->and($bloco['bases_nao_classificadas'])->toBe(['CNIA - Cadastro Nacional de Condenações Cíveis por Ato de Improbidade Administrativa'])
        ->and($bloco['mensagem'])->toContain('não retornaram resultado legível');
});

test('na CNC, a certidão emitida pela CGU vence uma base ilegível', function () {
    // Diferença de contrato: a CNC informa `conseguiu_emitir_certidao_negativa`. Se a própria CGU
    // emitiu a negativa, uma base com texto estranho não derruba o documento que ela assinou.
    $bloco = (new CguCncFonte)->normalizar(['data' => [[
        'bases_dados_consultas' => [
            ['nome' => 'CEIS', 'situacao' => 'Nada Consta'],
            ['nome' => 'CNEP', 'situacao' => 'Em manutenção'],
        ],
        'conseguiu_emitir_certidao_negativa' => true,
        'codigo_controle' => 'ABC123',
        'data_validade' => '28/08/2026',
    ]]])['cgu_cnc'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['bases_nao_classificadas'])->toBe(['CNEP']);
});

test('sem emissão confirmada, base ilegível na CNC não vira Positiva', function () {
    $bloco = (new CguCncFonte)->normalizar(['data' => [[
        'bases_dados_consultas' => [
            ['nome' => 'CEIS', 'situacao' => 'Nada Consta'],
            ['nome' => 'CNEP', 'situacao' => 'Em manutenção'],
        ],
        'conseguiu_emitir_certidao_negativa' => false,
    ]]])['cgu_cnc'];

    expect($bloco['status'])->toBe('INDETERMINADO');
});

test('apontamento vence a emissão: base que acusa torna Positiva mesmo com certidão emitida', function () {
    $bloco = (new CguCncFonte)->normalizar(['data' => [[
        'bases_dados_consultas' => [['nome' => 'CEIS', 'situacao' => 'Constam 2 registros']],
        'conseguiu_emitir_certidao_negativa' => true,
    ]]])['cgu_cnc'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['bases_com_apontamento'])->toBe(['CEIS']);
});

test('lista de bases vazia não afirma nada', function () {
    $tcu = (new CertidaoTcuFonte)->normalizar(['data' => [['certidoes' => []]]])['certidao_tcu'];

    expect($tcu['status'])->toBe('INDETERMINADO')
        ->and($tcu['total_bases'])->toBe(0);
});
