<?php

use App\Support\QrCode;

/**
 * O `QrCode` é implementação própria (ver o docblock da classe: `vendor/` vem da imagem Docker,
 * então lib de QR custaria rebuild). Sem uma lib de referência para comparar, estes testes cobrem
 * o encoder por três frentes independentes:
 *
 *  1. **invariantes matemáticos** do Reed-Solomon, que não dependem de eu ter lido a norma certo;
 *  2. **constantes conhecidas** da especificação (format info do nível M, máscara 0);
 *  3. **round-trip**: um decodificador escrito aqui, de trás para frente, que lê a matriz e
 *     devolve o texto. Pega erro de posicionamento, de intercalação e de máscara.
 */

/** Divide um polinômio pelo gerador no GF(256) e devolve o resto. */
function qrResto(array $mensagem, int $grau): array
{
    $gerador = QrCode::polinomioGerador($grau);
    $resto = $mensagem;
    $limite = count($mensagem) - $grau;

    for ($i = 0; $i < $limite; $i++) {
        $coef = $resto[$i];
        if ($coef === 0) {
            continue;
        }
        foreach ($gerador as $j => $g) {
            $resto[$i + $j] ^= qrGfMul($g, $coef);
        }
    }

    return array_slice($resto, $limite);
}

function qrGfMul(int $a, int $b): int
{
    $p = 0;
    for ($i = 0; $i < 8; $i++) {
        if ($b & 1) {
            $p ^= $a;
        }
        $alto = $a & 0x80;
        $a = ($a << 1) & 0xFF;
        if ($alto) {
            $a ^= 0x1D;
        }
        $b >>= 1;
    }

    return $p;
}

it('multiplicação do GF(256) da classe bate com uma implementação independente', function () {
    // `polinomioGerador(1)` = (x - α^0) = [1, 1]; grau 2 já exercita a multiplicação.
    expect(QrCode::polinomioGerador(2))->toBe([1, 3, 2]);
});

it('Reed-Solomon devolve resto zero — a mensagem completa é divisível pelo gerador', function () {
    $dados = array_map(fn ($i) => ($i * 37 + 11) % 256, range(0, 15));
    $ec = QrCode::reedSolomon($dados, 10);

    expect($ec)->toHaveCount(10);

    $mensagem = array_merge($dados, $ec);
    expect(qrResto($mensagem, 10))->toBe(array_fill(0, 10, 0));
});

it('format info do nível M com máscara 0 é a constante da norma', function () {
    // Bits de dados 00000 → BCH 0 → só a máscara XOR sobra.
    expect(QrCode::formatoBits(0))->toBe(0x5412);
});

it('version info tem os 6 bits de versão intactos e 18 bits no total', function () {
    foreach ([7, 8, 9, 10] as $versao) {
        $bits = QrCode::versaoBits($versao);
        expect($bits >> 12)->toBe($versao);
        expect($bits)->toBeLessThan(1 << 18);
    }
});

it('a matriz tem o lado da versão e os três padrões de localização', function () {
    $m = QrCode::matriz('https://oficialdata.com.br/v/A1B2C3D4E5F6');
    $lado = count($m);

    expect(($lado - 17) % 4)->toBe(0);

    foreach ([[0, 0], [0, $lado - 7], [$lado - 7, 0]] as [$ly, $lx]) {
        // Anel externo escuro, anel interno claro, miolo 3×3 escuro.
        expect($m[$ly][$lx])->toBeTrue();
        expect($m[$ly + 1][$lx + 1])->toBeFalse();
        expect($m[$ly + 3][$lx + 3])->toBeTrue();
    }

    // Timing alterna a partir de escuro na linha e coluna 6.
    for ($i = 8; $i < $lado - 8; $i++) {
        expect($m[6][$i])->toBe($i % 2 === 0);
        expect($m[$i][6])->toBe($i % 2 === 0);
    }
});

/** Decodificador independente: desfaz máscara, lê os codewords e reconstrói o payload. */
function qrDecodificar(array $m): string
{
    $lado = count($m);
    $versao = ($lado - 17) / 4;

    // 1. Lê o format info da primeira cópia e recupera a máscara.
    $formato = 0;
    for ($i = 0; $i < 15; $i++) {
        if ($i < 6) {
            $bit = $m[$i][8];
        } elseif ($i === 6) {
            $bit = $m[7][8];
        } elseif ($i === 7) {
            $bit = $m[8][8];
        } elseif ($i === 8) {
            $bit = $m[8][7];
        } else {
            $bit = $m[8][14 - $i];
        }
        $formato |= ($bit ? 1 : 0) << $i;
    }
    $mascara = (($formato ^ 0x5412) >> 10) & 0b111;

    // 2. Remonta o mapa de reservados do mesmo jeito que o encoder.
    $r = array_fill(0, $lado, array_fill(0, $lado, false));
    foreach ([[0, 0], [$lado - 7, 0], [0, $lado - 7]] as [$linha, $coluna]) {
        for ($y = -1; $y <= 7; $y++) {
            for ($x = -1; $x <= 7; $x++) {
                $ly = $linha + $y;
                $lx = $coluna + $x;
                if ($ly >= 0 && $ly < $lado && $lx >= 0 && $lx < $lado) {
                    $r[$ly][$lx] = true;
                }
            }
        }
    }
    for ($i = 8; $i < $lado - 8; $i++) {
        $r[6][$i] = true;
        $r[$i][6] = true;
    }
    $centros = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
        6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]][$versao];
    foreach ($centros as $cy) {
        foreach ($centros as $cx) {
            if (($cy <= 8 && $cx <= 8) || ($cy <= 8 && $cx >= $lado - 9) || ($cy >= $lado - 9 && $cx <= 8)) {
                continue;
            }
            for ($y = -2; $y <= 2; $y++) {
                for ($x = -2; $x <= 2; $x++) {
                    $r[$cy + $y][$cx + $x] = true;
                }
            }
        }
    }
    for ($i = 0; $i < 9; $i++) {
        $r[8][$i] = true;
        $r[$i][8] = true;
    }
    for ($i = 0; $i < 8; $i++) {
        $r[8][$lado - 1 - $i] = true;
        $r[$lado - 1 - $i][8] = true;
    }
    $r[4 * $versao + 9][8] = true;
    if ($versao >= 7) {
        for ($i = 0; $i < 6; $i++) {
            for ($j = 0; $j < 3; $j++) {
                $r[$i][$lado - 11 + $j] = true;
                $r[$lado - 11 + $j][$i] = true;
            }
        }
    }

    // 3. Percorre em zigue-zague desfazendo a máscara.
    $condicao = fn (int $y, int $x): bool => match ($mascara) {
        0 => ($y + $x) % 2 === 0,
        1 => $y % 2 === 0,
        2 => $x % 3 === 0,
        3 => ($y + $x) % 3 === 0,
        4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
        5 => ($y * $x) % 2 + ($y * $x) % 3 === 0,
        6 => (($y * $x) % 2 + ($y * $x) % 3) % 2 === 0,
        7 => (($y + $x) % 2 + ($y * $x) % 3) % 2 === 0,
    };

    $bits = '';
    $subindo = true;
    for ($direita = $lado - 1; $direita > 0; $direita -= 2) {
        if ($direita === 6) {
            $direita = 5;
        }
        for ($passo = 0; $passo < $lado; $passo++) {
            $linha = $subindo ? $lado - 1 - $passo : $passo;
            foreach ([$direita, $direita - 1] as $coluna) {
                if ($r[$linha][$coluna]) {
                    continue;
                }
                $valor = $m[$linha][$coluna];
                if ($condicao($linha, $coluna)) {
                    $valor = ! $valor;
                }
                $bits .= $valor ? '1' : '0';
            }
        }
        $subindo = ! $subindo;
    }

    // 4. Desfaz a intercalação para recuperar os codewords de dados na ordem original.
    $blocosM = [1 => [10, [[1, 16]]], 2 => [16, [[1, 28]]], 3 => [26, [[1, 44]]],
        4 => [18, [[2, 32]]], 5 => [24, [[2, 43]]], 6 => [16, [[4, 27]]], 7 => [18, [[4, 31]]],
        8 => [22, [[2, 38], [2, 39]]], 9 => [22, [[3, 36], [2, 37]]], 10 => [26, [[4, 43], [1, 44]]]];
    [, $grupos] = $blocosM[$versao];
    $tamanhos = [];
    foreach ($grupos as [$qtd, $porBloco]) {
        for ($i = 0; $i < $qtd; $i++) {
            $tamanhos[] = $porBloco;
        }
    }
    $codewords = array_map('bindec', str_split(substr($bits, 0, (int) (floor(strlen($bits) / 8) * 8)), 8));

    $blocos = array_map(fn () => [], $tamanhos);
    $cursor = 0;
    for ($i = 0; $i < max($tamanhos); $i++) {
        foreach ($tamanhos as $b => $tamanho) {
            if ($i < $tamanho) {
                $blocos[$b][] = $codewords[$cursor++];
            }
        }
    }
    $dados = array_merge(...$blocos);

    // 5. Lê modo, contador e payload.
    $fluxo = '';
    foreach ($dados as $codeword) {
        $fluxo .= str_pad(decbin($codeword), 8, '0', STR_PAD_LEFT);
    }
    $modo = bindec(substr($fluxo, 0, 4));
    if ($modo !== 0b0100) {
        return '';
    }
    $bitsContador = $versao <= 9 ? 8 : 16;
    $quantidade = bindec(substr($fluxo, 4, $bitsContador));

    $texto = '';
    for ($i = 0; $i < $quantidade; $i++) {
        $texto .= chr(bindec(substr($fluxo, 4 + $bitsContador + $i * 8, 8)));
    }

    return $texto;
}

/**
 * Regressão de 2026-08-20. O round-trip abaixo passava com o QR ILEGÍVEL por câmera: ele lê só a
 * cópia 1 do format info, e o bug estava na cópia 2 — o laço ia até 8 na vertical e escrevia por
 * cima do módulo escuro obrigatório (linha `tamanho-8` = 4·versão+9). São 7 módulos na vertical.
 *
 * Módulo escuro sumido + cópia 2 deslocada = leitor sem âncora para se orientar. Estes dois
 * asserts são justamente o que o decodificador do round-trip NÃO exercita.
 */
it('as duas cópias do format info são idênticas e o módulo escuro sobrevive', function (string $texto) {
    $m = QrCode::matriz($texto);
    $n = count($m);
    $versao = ($n - 17) / 4;

    $copia1 = 0;
    for ($i = 0; $i < 15; $i++) {
        $bit = match (true) {
            $i < 6 => $m[$i][8],
            $i === 6 => $m[7][8],
            $i === 7 => $m[8][8],
            $i === 8 => $m[8][7],
            default => $m[8][14 - $i],
        };
        $copia1 |= ($bit ? 1 : 0) << $i;
    }

    $copia2 = 0;
    for ($i = 0; $i < 15; $i++) {
        $bit = $i < 8 ? $m[8][$n - 1 - $i] : $m[$n - 15 + $i][8];
        $copia2 |= ($bit ? 1 : 0) << $i;
    }

    expect($copia2)->toBe($copia1);
    expect($m[4 * $versao + 9][8])->toBeTrue();

    // O nível gravado tem de ser M (bits 00) e a máscara, uma das oito.
    $dados = $copia1 ^ 0x5412;
    expect(($dados >> 13) & 0b11)->toBe(0b00);
    expect(($dados >> 10) & 0b111)->toBeLessThan(8);
})->with([
    'v1' => 'OD',
    'v5 (url de conferência)' => 'https://oficialdata.com.br/v/bi-79D4B6EFBCF5-20260820-725f95413e',
    'v10' => 'https://oficialdata.com.br/v/'.str_repeat('-abcdefghij', 15),
]);

it('round-trip: o que a matriz devolve é o que foi codificado', function (string $texto) {
    expect(qrDecodificar(QrCode::matriz($texto)))->toBe($texto);
})->with([
    'url de conferência' => 'https://oficialdata.com.br/v/A1B2C3D4E5F6',
    'curto' => 'OD',
    'domínio nu' => 'oficialdata.com.br',
    'v10 (contador de 16 bits)' => 'https://oficialdata.com.br/v/'.'X8K2M9P4Q7R1'.str_repeat('-abcdefghij', 15),
]);

it('a versão escolhida é a menor que comporta o texto', function () {
    // 14 bytes é o teto da v1-M; 15 tem de subir para a v2 (lado 21 → 25).
    expect(count(QrCode::matriz(str_repeat('a', 14))))->toBe(21);
    expect(count(QrCode::matriz(str_repeat('a', 15))))->toBe(25);
});

it('recusa texto acima do que a versão 10 comporta', function () {
    QrCode::matriz(str_repeat('a', QrCode::capacidadeBytes(10) + 1));
})->throws(InvalidArgumentException::class);

it('pngDataUri devolve PNG válido com assinatura e IEND', function () {
    $uri = QrCode::pngDataUri('https://oficialdata.com.br/v/A1B2C3D4E5F6');

    expect($uri)->toStartWith('data:image/png;base64,');

    $png = base64_decode(substr($uri, strlen('data:image/png;base64,')));
    expect(substr($png, 0, 8))->toBe("\x89PNG\r\n\x1a\n");
    // Chunk IEND completo: 4 bytes de tamanho (zero) + tipo + CRC.
    expect(substr($png, -12))->toBe(pack('N', 0).'IEND'.pack('N', crc32('IEND')));
});

/**
 * VETOR DE OURO — a prova externa que fica versionada no repositório.
 *
 * Geradas pela implementação de referência de Nayuki (QR-Code-generator, `python/qrcodegen.py`),
 * modo byte, nível M, e conferidas módulo a módulo contra a nossa em 2026-08-20. Foi assim que
 * dois bugs de EIXO apareceram: a cópia 1 do format info estava transposta (`[8][i]` onde a norma
 * manda `[i][8]`) e a cópia 2 estava transposta no sentido inverso. Nenhum dos dois quebrava o
 * round-trip — o decodificador do teste lia com a mesma troca. Quem reprovava era a câmera.
 *
 * Se este teste ficar vermelho, NÃO conserte o vetor: é o encoder que saiu da norma.
 */
it('a matriz é idêntica à da implementação de referência', function (string $texto, array $esperado) {
    $obtida = array_map(
        fn (array $linha) => implode('', array_map(fn (bool $b) => $b ? '1' : '0', $linha)),
        QrCode::matriz($texto),
    );

    expect($obtida)->toBe($esperado);
})->with([
    'HELLO (v1-M)' => ['HELLO', [
        '111111101101001111111',
        '100000100110101000001',
        '101110100111101011101',
        '101110101001001011101',
        '101110101000101011101',
        '100000101011001000001',
        '111111101010101111111',
        '000000001111100000000',
        '100010111111011111001',
        '000111001011100101111',
        '101100101011001110010',
        '111001000100011010000',
        '001011100100111000110',
        '000000001110111001011',
        '111111101100110001010',
        '100000100001100100010',
        '101110101001001110101',
        '101110100001100001011',
        '101110100111001111000',
        '100000100100011000000',
        '111111101000111110101',
    ]],
    'OD (v1-M)' => ['OD', [
        '111111100110101111111',
        '100000100110001000001',
        '101110101110001011101',
        '101110101010001011101',
        '101110101101101011101',
        '100000101110101000001',
        '111111101010101111111',
        '000000001001100000000',
        '101111100110101111100',
        '001101000110100101100',
        '111011101101010010110',
        '001000011100000110111',
        '101100110101010010111',
        '000000001001111001000',
        '111111100100101100010',
        '100000101101111001001',
        '101110101000100100100',
        '101110101010100100100',
        '101110101111010011100',
        '100000100000000110100',
        '111111101001010011110',
    ]],
]);
