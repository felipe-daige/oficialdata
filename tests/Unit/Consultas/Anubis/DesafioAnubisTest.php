<?php

use App\Services\Consultas\Anubis\DesafioAnubis;

/**
 * O desafio do Anubis (techaro) medido no TRT23 em 2026-10-16 — `fast`, dificuldade 8. A prova é
 * `sha256(randomData . nonce)` com `dificuldade` dígitos hex zero no início.
 */
if (! function_exists('anubisNonceValido')) {
    function anubisNonceValido(string $random, int $dificuldade): int
    {
        for ($n = 0; ; $n++) {
            if (str_starts_with(hash('sha256', $random.$n), str_repeat('0', $dificuldade))) {
                return $n;
            }
        }
    }
}

it('lê o desafio real do HTML', function () {
    $html = file_get_contents(base_path('tests/Fixtures/Anubis/desafio.html'));

    $d = DesafioAnubis::doHtml($html);

    expect(DesafioAnubis::ehDesafio($html))->toBeTrue()
        ->and($d)->not->toBeNull()
        ->and($d->id)->toBe('01a142b1-fd5b-7780-a29b-f4d8b5b547f8')
        ->and($d->randomData)->toHaveLength(128)
        ->and($d->dificuldade)->toBe(8)
        ->and($d->algoritmo)->toBe('fast')
        ->and($d->suportado())->toBeTrue();
});

it('não vê desafio em JSON da API', function () {
    $json = '[{"id":625401,"numero":"0000011-88.2026.5.23.0022"}]';

    expect(DesafioAnubis::ehDesafio($json))->toBeFalse()
        ->and(DesafioAnubis::doHtml($json))->toBeNull();
});

it('devolve null quando o bloco do desafio está quebrado', function () {
    $html = '<script id="anubis_challenge" type="application/json">{"rules":{}}</script>';

    expect(DesafioAnubis::ehDesafio($html))->toBeTrue()
        ->and(DesafioAnubis::doHtml($html))->toBeNull();
});

it('não suporta algoritmo que não é sha256', function () {
    expect((new DesafioAnubis('x', 'abc', 4, 'argon2id'))->suportado())->toBeFalse()
        ->and((new DesafioAnubis('x', 'abc', 4, 'slow'))->suportado())->toBeTrue();
});

it('aceita só a prova que confere', function () {
    $d = new DesafioAnubis('x', str_repeat('ab', 64), 2, 'fast');
    $nonce = anubisNonceValido($d->randomData, 2);
    $hash = hash('sha256', $d->randomData.$nonce);

    expect($d->aceita($nonce, $hash))->toBeTrue()
        ->and($d->aceita($nonce, strtoupper($hash)))->toBeTrue()
        ->and($d->aceita($nonce + 1, $hash))->toBeFalse()
        ->and($d->aceita($nonce, str_repeat('0', 64)))->toBeFalse();
});

it('exige o nibble alto zero em dificuldade ímpar', function () {
    $d = new DesafioAnubis('x', 'semente', 3, 'fast');
    // procura um nonce com exatamente 2 zeros e o 3º dígito ≠ 0
    for ($n = 0; ; $n++) {
        $h = hash('sha256', 'semente'.$n);
        if (str_starts_with($h, '00') && $h[2] !== '0') {
            break;
        }
    }

    expect($d->aceita($n, $h))->toBeFalse();
});
