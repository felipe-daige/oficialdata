<?php

use App\Support\Parentesco;

/**
 * Grau de parentesco: UMA grafia em todo o produto.
 *
 * O defeito que este arquivo tranca (2026-08-29): o mesmo grau saía `MAE` no card do canvas — cru
 * da ficha investigativa — e `Mãe` no relatório da consulta, porque o mapa vivia privado no
 * `ResultadoDetalhePresenter`. O inventário (`obito_parentescos`) ainda acrescentava uma terceira
 * grafia, `Irmão(A)`, ao lado do `IRMA(O)` da outra fonte.
 */
it('faz as grafias das origens convergirem na mesma forma canônica', function (array $variantes, string $esperado) {
    foreach ($variantes as $bruto) {
        expect(Parentesco::rotulo($bruto))->toBe($esperado, "grafia da origem: [{$bruto}]");
    }
})->with([
    'mãe' => [['MAE', 'Mãe', 'mae', 'MÃE'], 'Mãe'],
    // As três grafias que a produção realmente tinha guardado no jsonb.
    'irmã(o)' => [['IRMA(O)', 'Irmão(A)', 'IRMAO', 'irma'], 'Irmã(o)'],
    'filha(o)' => [['FILHA(O)', 'FILHO(A)', 'Filho'], 'Filha(o)'],
    'tia(o)' => [['TIA(O)', 'TIO(A)', 'tio'], 'Tia(o)'],
    'prima(o)' => [['PRIMA(O)', 'PRIMO(A)'], 'Prima(o)'],
    'sobrinha(o)' => [['SOBRINHA(O)', 'SOBRINHO(A)'], 'Sobrinha(o)'],
    'neta(o)' => [['NETA(O)', 'NETO'], 'Neta(o)'],
    'cônjuge' => [['CONJUGE', 'Cônjuge', 'ESPOSA'], 'Cônjuge'],
    'pai' => [['PAI', 'Pai'], 'Pai'],
]);

it('não escolhe gênero que a origem não informou', function () {
    // `AVO` sem acento serve para avó e avô — decidir qual seria afirmar o que ninguém disse.
    expect(Parentesco::rotulo('AVO'))->toBe('Avó/Avô')
        ->and(Parentesco::rotulo('BISAVO'))->toBe('Bisavó/Bisavô');
});

it('deixa passar intacto o grau que não conhece', function () {
    // Inventar acento em palavra desconhecida erra mais do que não mexer, e recasear às cegas é a
    // mesma aposta com outro nome. O caminho para deixar um grau bonito é entrar no mapa.
    expect(Parentesco::rotulo('GRAU QUE NAO CONHECEMOS'))->toBe('GRAU QUE NAO CONHECEMOS')
        ->and(Parentesco::rotulo('Ex-cônjuge'))->toBe('Ex-cônjuge');
});

it('trata ausência como ausência, e não como texto vazio', function () {
    expect(Parentesco::rotulo(null))->toBeNull()
        ->and(Parentesco::rotulo(''))->toBeNull()
        ->and(Parentesco::rotulo('   '))->toBeNull();
});
