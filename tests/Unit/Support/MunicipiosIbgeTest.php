<?php

use App\Support\MunicipiosIbge;

it('lista os municípios da UF na grafia do IBGE', function () {
    $sp = MunicipiosIbge::daUf('sp');

    expect($sp)->toContain('São Paulo')
        ->and($sp)->toContain('Embu-Guaçu')
        ->and(count($sp))->toBe(645)
        ->and(MunicipiosIbge::daUf('DF'))->toBe(['Brasília'])
        ->and(MunicipiosIbge::daUf('XX'))->toBe([]);
});

it('resolve a grafia canônica sem acento, caixa ou pontuação', function () {
    expect(MunicipiosIbge::canonico('SP', 'SAO PAULO'))->toBe('São Paulo')
        ->and(MunicipiosIbge::canonico('sp', 'embu guacu'))->toBe('Embu-Guaçu')
        ->and(MunicipiosIbge::canonico('PA', 'pau d arco'))->toBe("Pau D'Arco");
});

it('recusa município que não existe na UF', function () {
    expect(MunicipiosIbge::canonico('MG', 'São Paulo'))->toBeNull()
        ->and(MunicipiosIbge::canonico('SP', 'Cidade Inventada'))->toBeNull()
        ->and(MunicipiosIbge::canonico('SP', ''))->toBeNull()
        ->and(MunicipiosIbge::canonico(null, 'São Paulo'))->toBeNull();
});

it('compara nomes pela mesma chave', function () {
    expect(MunicipiosIbge::mesmoNome('SAO PAULO', 'São Paulo'))->toBeTrue()
        ->and(MunicipiosIbge::mesmoNome('Santos', 'São Paulo'))->toBeFalse()
        ->and(MunicipiosIbge::mesmoNome('', ''))->toBeFalse();
});
