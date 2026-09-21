<?php

use App\Services\Consultas\Eproc\ParteConsultada;

/**
 * O eproc não estampa o documento consultado na linha, ao contrário do e-SAJ — quem descobre o
 * polo do alvo é este resolvedor. O que ele NÃO pode fazer é chutar: dizer que o cliente é o autor
 * quando ele é o réu inverte o sentido do processo, e isso é pior que a coluna vazia de antes.
 */
function resolver(array $processo, string $alvo): ?array
{
    return (new ParteConsultada)->resolver($processo, $alvo);
}

it('acha o alvo no polo e devolve o rótulo legível', function () {
    $processo = [
        'partes_rotulos' => ['exequente', 'executado'],
        'exequente' => 'NORIVAL DOMINGOS MACHADO Advogado: AUGUSTO DA ROSA ROCHA SC045350',
        'executado' => 'INSTITUTO NACIONAL DO SEGURO SOCIAL - INSS Advogado: DIPREV',
    ];

    // Medido no TJSC: a Receita publica o nome sem a sigla e o tribunal estampa com ela.
    expect(resolver($processo, 'INSTITUTO NACIONAL DO SEGURO SOCIAL'))
        ->toBe(['INSTITUTO NACIONAL DO SEGURO SOCIAL - INSS', 'Executado']);
});

it('corta a cauda de advogados antes de comparar', function () {
    // Sem o corte, o nome do alvo nunca casaria com a célula, que traz advogado e OAB coladas.
    expect(resolver([
        'partes_rotulos' => ['autor'],
        'autor' => 'NORIVAL DOMINGOS MACHADO Advogado: AUGUSTO DA ROSA ROCHA SC045350',
    ], 'Norival Domingos Machado'))->toBe(['NORIVAL DOMINGOS MACHADO', 'Autor']);
});

it('encontra o alvo entre litisconsortes empilhados', function () {
    expect(resolver([
        'partes_rotulos' => ['reu'],
        'reu' => 'BANCO ALFA S/A | INSTITUTO NACIONAL DO SEGURO SOCIAL',
    ], 'Instituto Nacional do Seguro Social'))
        ->toBe(['INSTITUTO NACIONAL DO SEGURO SOCIAL', 'Reu']);
});

it('ignora pontuação e acento, que não decidem identidade', function () {
    expect(resolver([
        'partes_rotulos' => ['autor'],
        'autor' => 'CONSTRUÇÕES SÃO JOSÉ S.A.',
    ], 'Construcoes Sao Jose SA'))->not->toBeNull();
});

it('🔴 não casa nome que apenas COMEÇA igual, sem fronteira de palavra', function () {
    // O contraexemplo que manda na regra do prefixo: sem fronteira, uma empresa levaria os
    // processos da outra, e o cliente leria o polo de um terceiro como se fosse o dele.
    expect(resolver([
        'partes_rotulos' => ['reu'],
        'reu' => 'TRANSPORTES SILVEIRA LTDA',
    ], 'TRANSPORTES SILVA'))->toBeNull();
});

it('🔴 devolve null quando o alvo aparece em DOIS polos', function () {
    // Atribuição errada não é recuperável; ausência é. Mesma regra do CnpjMascaradoResolver.
    expect(resolver([
        'partes_rotulos' => ['autor', 'reu'],
        'autor' => 'INSTITUTO NACIONAL DO SEGURO SOCIAL',
        'reu' => 'INSTITUTO NACIONAL DO SEGURO SOCIAL - INSS',
    ], 'INSTITUTO NACIONAL DO SEGURO SOCIAL'))->toBeNull();
});

it('devolve null sem nome do alvo ou sem partes', function () {
    expect(resolver(['partes_rotulos' => ['reu'], 'reu' => 'FULANO'], ''))->toBeNull()
        ->and(resolver(['partes_rotulos' => []], 'FULANO'))->toBeNull()
        // Rótulo declarado mas célula ausente não pode virar erro.
        ->and(resolver(['partes_rotulos' => ['reu']], 'FULANO'))->toBeNull();
});
