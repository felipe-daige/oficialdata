<?php

use App\Support\PapelParticipante;

it('expõe exatamente os três papéis da spec', function () {
    expect(PapelParticipante::valores())->toBe([
        'contraparte_comercial',
        'parte_processual',
        'investigado',
    ]);
});

it('a precedência do backfill é parte_processual > contraparte_comercial > investigado', function () {
    // Confirmada pelo Felipe em 2026-08-06 sobre o caso real da USINA CONQUISTA DO PONTAL
    // (1.078 notas + 25 processos): litígio é o fato mais específico e o balde que se lê.
    expect(PapelParticipante::derivar(temProcesso: true, temNota: true))->toBe('parte_processual');
    expect(PapelParticipante::derivar(temProcesso: true, temNota: false))->toBe('parte_processual');
    expect(PapelParticipante::derivar(temProcesso: false, temNota: true))->toBe('contraparte_comercial');
    expect(PapelParticipante::derivar(temProcesso: false, temNota: false))->toBe('investigado');
});

it('o padrão é investigado, para que a omissão de um escritor apareça na auditoria', function () {
    // Default statisticamente provável (contraparte_comercial) esconderia o escritor esquecido,
    // porque quase todo participante TEM nota. `investigado` faz a omissão gritar.
    expect(PapelParticipante::PADRAO)->toBe('investigado');
});

it('toda opção tem rótulo e cor de badge', function () {
    // Fix 5 do fix-wave F2: a opção carregava uma chave `ajuda` que nenhum template renderizava
    // (novo-participante.blade.php mostra uma linha de ajuda fixa; o filtro da listagem nem
    // exibe ajuda). Removida em vez de escrita-e-nunca-lida — compare com VinculoParticipante,
    // cuja `ajuda` É renderizada por opção (fontes.blade.php), onde a chave se justifica.
    $opcoes = PapelParticipante::opcoes();

    expect($opcoes)->toHaveCount(3);

    foreach ($opcoes as $opcao) {
        expect($opcao['valor'])->toBeIn(PapelParticipante::valores());
        expect($opcao['titulo'])->not->toBe('');
        expect($opcao)->not->toHaveKey('ajuda');
        // Design System DANFE: badge SEMPRE com hex inline, nunca classe Tailwind de cor.
        expect($opcao['hex'])->toMatch('/^#[0-9a-f]{6}$/i');
    }
});

it('rotulo e hex resolvem valor desconhecido sem quebrar a tela', function () {
    expect(PapelParticipante::rotulo('parte_processual'))->toBe('Parte processual');
    expect(PapelParticipante::rotulo(null))->toBe('-');
    expect(PapelParticipante::rotulo('lixo'))->toBe('-');
    expect(PapelParticipante::hex('lixo'))->toMatch('/^#[0-9a-f]{6}$/i');
});

it('a regra de validação aceita só os três valores', function () {
    expect(PapelParticipante::regraValidacao())
        ->toBe('in:contraparte_comercial,parte_processual,investigado');
});
