<?php

use App\Support\SiglaFonte;

it('separa CND Estadual de CND Municipal, que a derivação automática colapsava', function () {
    // As duas começam por "CND": a regra de sigla explícita devolvia o mesmo monograma, e dois
    // cards vizinhos ficavam com a mesma placa.
    expect(SiglaFonte::derivar('CND Estadual (SEFAZ)'))->toBe(SiglaFonte::derivar('CND Municipal'))
        ->and(SiglaFonte::de('cnd_estadual', 'CND Estadual (SEFAZ)'))->toBe('CNDE')
        ->and(SiglaFonte::de('cnd_municipal', 'CND Municipal'))->toBe('CNDM');
});

it('cai na derivação quando a fonte não tem sigla curada', function () {
    expect(SiglaFonte::de('fonte_inexistente_qualquer', 'Certidão de Distribuição Cível'))->toBe('CDC')
        ->and(SiglaFonte::de('fonte_inexistente_qualquer', 'SINTEGRA — cadastro'))->toBe('SINT');
});

it('respeita o teto de caracteres que cabe no slot de 44px', function () {
    foreach ((array) config('orgaos.siglas') as $chave => $sigla) {
        expect(mb_strlen((string) $sigla))->toBeLessThanOrEqual(SiglaFonte::MAX, "sigla de {$chave}");
    }
});

it('não repete sigla entre fontes distintas da mesma vitrine', function () {
    $siglas = (array) config('orgaos.siglas');
    // CND Municipal e a via direta são a MESMA certidão em canais diferentes: repetir é correto.
    // Vale idêntico para a estadual de MG, emitida no CDT da SEFAZ-MG em vez do provedor — quem
    // olha o card vê "CND Estadual", e a sigla tem de dizer a mesma coisa nos dois caminhos.
    unset($siglas['cnd_municipal_direta'], $siglas['cnd_estadual_direta_mg']);

    expect(array_values($siglas))->toBe(array_values(array_unique($siglas)));
});
