<?php

use App\Support\TelefoneBr;

it('preenche a titularidade com o número canônico sem executar a consulta', function () {
    expect(TelefoneBr::linkTitularidade('+55 (67) 8162-5058', '529.982.247-25'))
        ->toBe('/app/consultas?fonte=titular_telefone&documento=52998224725&telefone=67981625058')
        ->and(TelefoneBr::linkTitularidade('(67) 3253-1418', '00000000000191'))
        ->toContain('telefone=6732531418')
        ->and(TelefoneBr::linkTitularidade('9999', '52998224725'))->toBeNull()
        ->and(TelefoneBr::linkTitularidade('(67) 98162-5058', null))->toBeNull();
});

// 🔴 O caso real que criou esta classe: a investigação 4 desenhou `(67) 98162-5058` (CLARO) e
// `(67) 8162-5058` (VIVO) como dois nós — o mesmo aparelho, antes e depois do nono dígito, com
// operadoras conflitantes. Um investigador ligaria duas vezes para a mesma pessoa.
it('reconhece o mesmo celular antes e depois do nono dígito', function () {
    expect(TelefoneBr::canonico('6781625058'))->toBe('67981625058')
        ->and(TelefoneBr::canonico('67981625058'))->toBe('67981625058')
        ->and(TelefoneBr::canonico('6799710175'))->toBe('67999710175')
        ->and(TelefoneBr::canonico('(67) 8162-5058'))->toBe(TelefoneBr::canonico('(67) 98162-5058'));
});

// 🔴 Fixo NÃO ganha o nono dígito: enfiar um 9 num 3253-1418 inventa um número que não existe.
it('não mexe em telefone fixo', function () {
    expect(TelefoneBr::canonico('6732531418'))->toBe('6732531418')
        ->and(TelefoneBr::canonico('6734210721'))->toBe('6734210721')
        ->and(TelefoneBr::canonico('1123456789'))->toBe('1123456789')
        ->and(TelefoneBr::ehCelular('6732531418'))->toBeFalse();
});

it('separa celular de fixo pela faixa do assinante, não pelo tamanho', function () {
    expect(TelefoneBr::ehCelular('6781625058'))->toBeTrue()
        ->and(TelefoneBr::ehCelular('67981625058'))->toBeTrue()
        ->and(TelefoneBr::ehCelular('6730321138'))->toBeFalse();
});

it('descarta o código do país quando ele vem colado', function () {
    expect(TelefoneBr::canonico('5567991234567'))->toBe('67991234567')
        ->and(TelefoneBr::canonico('+55 67 99123-4567'))->toBe('67991234567');
});

// Dado de origem externa: o que não tem forma de telefone volta como veio, porque descartar
// perderia informação que alguém ainda pode aproveitar.
it('devolve o que não é telefone sem inventar', function () {
    expect(TelefoneBr::canonico(''))->toBe('')
        ->and(TelefoneBr::canonico(null))->toBe('')
        ->and(TelefoneBr::canonico('123'))->toBe('123')
        ->and(TelefoneBr::formatar('não informado'))->toBe('não informado');
});

it('exibe o número antigo já na forma de hoje', function () {
    expect(TelefoneBr::formatar('6781625058'))->toBe('(67) 98162-5058')
        ->and(TelefoneBr::formatar('6732531418'))->toBe('(67) 3253-1418');
});
