<?php

use App\Support\LimiteMemoria;

/** Roda `$teste` com o `memory_limit` em `$limite` e devolve o limite que sobrou. */
function limiteDepoisDe(string $limite, Closure $teste): string
{
    $antes = ini_get('memory_limit');
    ini_set('memory_limit', $limite);

    try {
        $teste();

        return (string) ini_get('memory_limit');
    } finally {
        ini_set('memory_limit', $antes);
    }
}

it('nunca abaixa um limite maior', function () {
    expect(limiteDepoisDe('4G', fn () => LimiteMemoria::garantir('1024M')))->toBe('4G');
});

it('mantém o processo sem limite', function () {
    expect(limiteDepoisDe('-1', fn () => LimiteMemoria::garantir('512M')))->toBe('-1');
});

it('sobe um limite menor até o mínimo pedido', function () {
    // Base acima do uso atual: o PHP recusa limite abaixo do que o processo já usa.
    $base = (int) ceil(memory_get_usage(true) / 1048576) + 64;
    $alvo = ($base + 128).'M';

    expect(limiteDepoisDe($base.'M', fn () => LimiteMemoria::garantir($alvo)))->toBe($alvo);
});

it('converte as unidades do php.ini em bytes', function () {
    expect(LimiteMemoria::bytes('512M'))->toBe(536870912)
        ->and(LimiteMemoria::bytes('1G'))->toBe(1073741824)
        ->and(LimiteMemoria::bytes('2048K'))->toBe(2097152)
        ->and(LimiteMemoria::bytes('-1'))->toBe(-1);
});
