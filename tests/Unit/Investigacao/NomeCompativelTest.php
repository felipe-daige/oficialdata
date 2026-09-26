<?php

use App\Support\Investigacao\NomeCompativel;

// O caso real: a Receita publica a sócia abreviada, o agregador devolve a mãe por extenso — e o
// canvas desenhava duas mulheres onde há uma. Investigação 4, 2026-08-26.
it('reconhece a forma abreviada que a Receita publica', function () {
    expect(NomeCompativel::abreviacao('LENITA DE CAMPOS', 'LENITA ATANAZIO DE CAMPOS'))->toBeTrue()
        ->and(NomeCompativel::abreviacao('LENITA ATANAZIO DE CAMPOS', 'LENITA DE CAMPOS'))->toBeTrue()
        ->and(NomeCompativel::abreviacao('Lúcia Elizabete Devecchi', 'LUCIA DEVECCHI'))->toBeTrue();
});

// 🔴 O contraexemplo que manda na regra: `JOSE DA SILVA` está contido em `JOSE DA SILVA JUNIOR` e
// são PAI E FILHO. Fundir os dois inventaria um grafo de relações falso — pior que dois nós.
it('nunca casa pai com filho', function () {
    expect(NomeCompativel::abreviacao('JOSE DA SILVA', 'JOSE DA SILVA JUNIOR'))->toBeFalse()
        ->and(NomeCompativel::abreviacao('ANTONIO PEREIRA', 'ANTONIO PEREIRA NETO'))->toBeFalse()
        ->and(NomeCompativel::abreviacao('MARIA SOUZA', 'MARIA SOUZA FILHA'))->toBeFalse()
        ->and(NomeCompativel::abreviacao('JOSE DA SILVA JUNIOR', 'JOSE DA SILVA NETO'))->toBeFalse();
});

// Sobrenome de pai e de mãe invertidos são duas pessoas de famílias diferentes.
it('exige a mesma ordem dos sobrenomes', function () {
    expect(NomeCompativel::abreviacao('MARIA SILVA SOUZA', 'MARIA SOUZA SILVA'))->toBeFalse();
});

it('exige o mesmo primeiro nome e o mesmo último sobrenome', function () {
    expect(NomeCompativel::abreviacao('LENITA DE CAMPOS', 'LENITA DE ALMEIDA'))->toBeFalse()
        ->and(NomeCompativel::abreviacao('LENITA DE CAMPOS', 'MARIA DE CAMPOS'))->toBeFalse();
});

// "LENITA" casaria com toda Lenita do país: um nome só nunca identifica ninguém.
it('recusa nome de uma palavra', function () {
    expect(NomeCompativel::abreviacao('LENITA', 'LENITA ATANAZIO DE CAMPOS'))->toBeFalse()
        ->and(NomeCompativel::abreviacao('', 'LENITA DE CAMPOS'))->toBeFalse()
        ->and(NomeCompativel::abreviacao(null, null))->toBeFalse();
});

// Partícula e acento variam de grafia entre origens e não identificam ninguém.
it('ignora partícula e acento', function () {
    expect(NomeCompativel::abreviacao('JOAO DOS SANTOS', 'JOÃO SANTOS'))->toBeTrue()
        ->and(NomeCompativel::abreviacao('  maria   da  silva ', 'MARIA SILVA'))->toBeTrue();
});

it('explica a diferença só quando ela existe', function () {
    expect(NomeCompativel::explicar('LENITA DE CAMPOS', 'LENITA ATANAZIO DE CAMPOS'))
        ->toContain('forma abreviada')
        ->and(NomeCompativel::explicar('LENITA DE CAMPOS', 'lenita de campos'))->toBeNull();
});

it('escolhe o nome mais completo entre duas grafias da mesma pessoa', function () {
    expect(NomeCompativel::maisCompleto('Lucia', 'LUCIA ELIZABETE DEVECCHI'))->toBe('LUCIA ELIZABETE DEVECCHI')
        ->and(NomeCompativel::maisCompleto('LENITA ATANAZIO DE CAMPOS', 'LENITA DE CAMPOS'))->toBe('LENITA ATANAZIO DE CAMPOS');
});

it('não troca o nome por outro que não o estende', function () {
    // Primeiro nome diferente, geração diferente, ou sobrenomes fora de ordem: nome de outra pessoa.
    expect(NomeCompativel::maisCompleto('Beth', 'LUCIA ELIZABETE DEVECCHI'))->toBeNull()
        ->and(NomeCompativel::maisCompleto('JOSE DA SILVA', 'JOSE DA SILVA JUNIOR'))->toBeNull()
        ->and(NomeCompativel::maisCompleto('MARIA SOUZA SILVA', 'MARIA SILVA SOUZA COSTA'))->toBeNull();
});
