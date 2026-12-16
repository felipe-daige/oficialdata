<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Gerador de QR Code em PHP puro — sem dependência de composer e sem GD.
 *
 * ## Por que existe
 *
 * O `vendor/` deste projeto vem de dentro da imagem Docker (`felipedaige/oficialdata:*`) e **não é
 * bind-mount**: só `app/`, `config/`, `database/`, `resources/`, `routes/` e alguns diretórios de
 * `public/` são montados do host. Ou seja, `composer require` de uma lib de QR não é edição de
 * código — é rebuild de imagem, push e recreate de app/worker/scheduler. Como o QR entra no rodapé
 * do PDF (uma peça de acabamento, não um sistema), o custo de deploy não se justificava. Aqui em
 * `app/` o arquivo sobe na hora.
 *
 * ## Escopo deliberadamente estreito
 *
 * Modo **byte** (ISO-8859-1/UTF-8 cru), correção de erro **M** (~15%), versões **1 a 10**
 * (até 213 bytes). É o que uma URL de conferência precisa e nada além. Modo numérico e
 * alfanumérico comprimiriam mais, mas exigiriam mais tabelas para ganhar bytes que não faltam.
 *
 * ## Saída
 *
 * `pngDataUri()` devolve um `data:image/png;base64,...` pronto para `<img src>` — o formato que o
 * dompdf lê sem `isRemoteEnabled`. O PNG é escrito à mão (paleta de 2 cores + `gzcompress`), então
 * não depende da extensão GD estar compilada na imagem.
 *
 * @see \Tests\Unit\Support\QrCodeTest — round-trip de decodificação e invariantes de Reed-Solomon
 */
final class QrCode
{
    /** Correção de erro M: ~15% de recuperação. Bits do nível no format info. */
    private const NIVEL_M_BITS = 0b00;

    /** Polinômio primitivo do GF(256) usado pelo QR (x^8 + x^4 + x^3 + x^2 + 1). */
    private const GF_PRIMITIVO = 0x11D;

    /** Máscara XOR aplicada ao format info, conforme a norma. */
    private const FORMATO_MASCARA = 0x5412;

    /** Gerador BCH(15,5) do format info. */
    private const FORMATO_GERADOR = 0x537;

    /** Gerador BCH(18,6) do version info (só versões 7+). */
    private const VERSAO_GERADOR = 0x1F25;

    /**
     * Estrutura de blocos por versão, nível M: [codewords de EC por bloco, [ [qtd de blocos,
     * codewords de dados por bloco], ... ] ].
     */
    private const BLOCOS_M = [
        1 => [10, [[1, 16]]],
        2 => [16, [[1, 28]]],
        3 => [26, [[1, 44]]],
        4 => [18, [[2, 32]]],
        5 => [24, [[2, 43]]],
        6 => [16, [[4, 27]]],
        7 => [18, [[4, 31]]],
        8 => [22, [[2, 38], [2, 39]]],
        9 => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]],
    ];

    /** Centros dos padrões de alinhamento por versão. */
    private const ALINHAMENTO = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
        7 => [6, 22, 38],
        8 => [6, 24, 42],
        9 => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    /** @var array<int,int>|null Tabela de exponenciais do GF(256). */
    private static ?array $gfExp = null;

    /** @var array<int,int>|null Tabela de logaritmos do GF(256). */
    private static ?array $gfLog = null;

    /**
     * PNG do QR como data-URI, pronto para `<img src>`.
     *
     * @param  int  $escala  pixels por módulo
     * @param  int  $margem  módulos de "quiet zone" (a norma exige 4; abaixo disso leitor falha)
     */
    /** @param  ?string  $tinta  cor dos módulos em `#rrggbb`; sem ela, o navy da OficialData (a Ficha usa o verde dela) */
    public static function pngDataUri(string $texto, int $escala = 4, int $margem = 4, ?string $tinta = null): string
    {
        return 'data:image/png;base64,'.base64_encode(
            self::png(self::matriz($texto), $escala, $margem, $tinta)
        );
    }

    /**
     * Matriz final do QR já mascarada: `true` = módulo escuro.
     *
     * @return array<int,array<int,bool>> indexada por [linha][coluna]
     */
    public static function matriz(string $texto): array
    {
        $versao = self::menorVersao($texto);
        $codewords = self::codewordsFinais($texto, $versao);

        $tamanho = 17 + 4 * $versao;
        [$matriz, $reservado] = self::esqueleto($versao, $tamanho);
        $matriz = self::distribuirDados($matriz, $reservado, $codewords, $tamanho);

        $melhor = null;
        $melhorPenalidade = PHP_INT_MAX;
        for ($mascara = 0; $mascara < 8; $mascara++) {
            $candidato = self::aplicarMascara($matriz, $reservado, $mascara, $tamanho);
            $candidato = self::gravarFormato($candidato, $mascara, $tamanho);
            if ($versao >= 7) {
                $candidato = self::gravarVersao($candidato, $versao, $tamanho);
            }
            $penalidade = self::penalidade($candidato, $tamanho);
            if ($penalidade < $melhorPenalidade) {
                $melhorPenalidade = $penalidade;
                $melhor = $candidato;
            }
        }

        return $melhor;
    }

    /** Menor versão (1..10) que comporta o texto em modo byte, nível M. */
    private static function menorVersao(string $texto): int
    {
        $bytes = strlen($texto);

        for ($versao = 1; $versao <= 10; $versao++) {
            if ($bytes <= self::capacidadeBytes($versao)) {
                return $versao;
            }
        }

        throw new InvalidArgumentException(
            "QR: {$bytes} bytes excedem o limite de ".self::capacidadeBytes(10).' do nível M até a versão 10.'
        );
    }

    /** Quantos bytes de payload cabem numa versão, descontando modo e contador. */
    public static function capacidadeBytes(int $versao): int
    {
        $bitsDisponiveis = self::totalCodewordsDados($versao) * 8;
        $cabecalho = 4 + self::bitsContador($versao);

        return intdiv($bitsDisponiveis - $cabecalho, 8);
    }

    /** Modo byte usa contador de 8 bits até a v9 e 16 bits da v10 em diante. */
    private static function bitsContador(int $versao): int
    {
        return $versao <= 9 ? 8 : 16;
    }

    private static function totalCodewordsDados(int $versao): int
    {
        [, $grupos] = self::BLOCOS_M[$versao];
        $total = 0;
        foreach ($grupos as [$qtd, $porBloco]) {
            $total += $qtd * $porBloco;
        }

        return $total;
    }

    /**
     * Bitstream de dados → codewords, divididos em blocos, com Reed-Solomon por bloco e
     * intercalados na ordem que a norma manda.
     *
     * @return array<int,int> sequência final de codewords (dados intercalados + EC intercalados)
     */
    private static function codewordsFinais(string $texto, int $versao): array
    {
        [$ecPorBloco, $grupos] = self::BLOCOS_M[$versao];

        $bits = '0100';                                                        // indicador de modo byte
        $bits .= str_pad(decbin(strlen($texto)), self::bitsContador($versao), '0', STR_PAD_LEFT);
        foreach (str_split($texto) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $totalBits = self::totalCodewordsDados($versao) * 8;
        // Terminador: até 4 zeros, o que couber.
        $bits .= str_repeat('0', min(4, $totalBits - strlen($bits)));
        // Alinha no byte.
        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - strlen($bits) % 8);
        }
        // Preenchimento alternado 0xEC / 0x11 até encher os codewords de dados.
        $preenchimento = ['11101100', '00010001'];
        $i = 0;
        while (strlen($bits) < $totalBits) {
            $bits .= $preenchimento[$i++ % 2];
        }

        $dados = array_map('bindec', str_split($bits, 8));

        $blocosDados = [];
        $blocosEc = [];
        $cursor = 0;
        foreach ($grupos as [$qtd, $porBloco]) {
            for ($b = 0; $b < $qtd; $b++) {
                $bloco = array_slice($dados, $cursor, $porBloco);
                $cursor += $porBloco;
                $blocosDados[] = $bloco;
                $blocosEc[] = self::reedSolomon($bloco, $ecPorBloco);
            }
        }

        // Intercala: coluna a coluna entre os blocos, dados primeiro, EC depois.
        $saida = [];
        $maiorDados = max(array_map('count', $blocosDados));
        for ($i = 0; $i < $maiorDados; $i++) {
            foreach ($blocosDados as $bloco) {
                if (isset($bloco[$i])) {
                    $saida[] = $bloco[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPorBloco; $i++) {
            foreach ($blocosEc as $bloco) {
                $saida[] = $bloco[$i];
            }
        }

        return $saida;
    }

    /** Inicializa (uma vez) as tabelas log/antilog do GF(256). */
    private static function iniciarGf(): void
    {
        if (self::$gfExp !== null) {
            return;
        }
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= self::GF_PRIMITIVO;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }
        self::$gfExp = $exp;
        self::$gfLog = $log;
    }

    private static function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        self::iniciarGf();

        return self::$gfExp[self::$gfLog[$a] + self::$gfLog[$b]];
    }

    /**
     * Polinômio gerador de grau `$grau`: produto de (x - α^i) para i em [0, grau).
     *
     * @return array<int,int> coeficientes do maior para o menor grau
     */
    public static function polinomioGerador(int $grau): array
    {
        self::iniciarGf();
        $g = [1];
        for ($i = 0; $i < $grau; $i++) {
            $novo = array_fill(0, count($g) + 1, 0);
            foreach ($g as $j => $coef) {
                $novo[$j] ^= $coef;
                $novo[$j + 1] ^= self::gfMul($coef, self::$gfExp[$i]);
            }
            $g = $novo;
        }

        return $g;
    }

    /**
     * Codewords de correção de erro de um bloco: resto da divisão do polinômio de dados
     * (deslocado) pelo gerador.
     *
     * @param  array<int,int>  $dados
     * @return array<int,int>
     */
    public static function reedSolomon(array $dados, int $ecCodewords): array
    {
        $gerador = self::polinomioGerador($ecCodewords);
        $resto = array_merge(array_values($dados), array_fill(0, $ecCodewords, 0));

        for ($i = 0; $i < count($dados); $i++) {
            $coef = $resto[$i];
            if ($coef === 0) {
                continue;
            }
            foreach ($gerador as $j => $g) {
                $resto[$i + $j] ^= self::gfMul($g, $coef);
            }
        }

        return array_slice($resto, count($dados));
    }

    /**
     * Monta os padrões fixos (localização, separadores, timing, alinhamento, módulo escuro) e o
     * mapa do que está reservado — tudo que a distribuição de dados não pode ocupar.
     *
     * @return array{0: array<int,array<int,bool>>, 1: array<int,array<int,bool>>}
     */
    private static function esqueleto(int $versao, int $tamanho): array
    {
        $m = array_fill(0, $tamanho, array_fill(0, $tamanho, false));
        $r = array_fill(0, $tamanho, array_fill(0, $tamanho, false));

        // Padrões de localização + separadores, nos três cantos.
        foreach ([[0, 0], [$tamanho - 7, 0], [0, $tamanho - 7]] as [$linha, $coluna]) {
            for ($y = -1; $y <= 7; $y++) {
                for ($x = -1; $x <= 7; $x++) {
                    $ly = $linha + $y;
                    $lx = $coluna + $x;
                    if ($ly < 0 || $ly >= $tamanho || $lx < 0 || $lx >= $tamanho) {
                        continue;
                    }
                    $borda = $y === -1 || $y === 7 || $x === -1 || $x === 7;
                    $anel = ($y === 0 || $y === 6) && $x >= 0 && $x <= 6
                         || ($x === 0 || $x === 6) && $y >= 0 && $y <= 6;
                    $miolo = $y >= 2 && $y <= 4 && $x >= 2 && $x <= 4;
                    $m[$ly][$lx] = ! $borda && ($anel || $miolo);
                    $r[$ly][$lx] = true;
                }
            }
        }

        // Timing: linha e coluna 6, alternando a partir de escuro.
        for ($i = 8; $i < $tamanho - 8; $i++) {
            $claro = $i % 2 === 0;
            $m[6][$i] = $claro;
            $r[6][$i] = true;
            $m[$i][6] = $claro;
            $r[$i][6] = true;
        }

        // Alinhamento: em todo cruzamento dos centros, menos onde colide com os localizadores.
        $centros = self::ALINHAMENTO[$versao];
        foreach ($centros as $cy) {
            foreach ($centros as $cx) {
                $colideLocalizador = ($cy <= 8 && $cx <= 8)
                    || ($cy <= 8 && $cx >= $tamanho - 9)
                    || ($cy >= $tamanho - 9 && $cx <= 8);
                if ($colideLocalizador) {
                    continue;
                }
                for ($y = -2; $y <= 2; $y++) {
                    for ($x = -2; $x <= 2; $x++) {
                        $m[$cy + $y][$cx + $x] = max(abs($y), abs($x)) !== 1;
                        $r[$cy + $y][$cx + $x] = true;
                    }
                }
            }
        }

        // Área do format info (reservada agora, escrita depois de escolher a máscara).
        for ($i = 0; $i < 9; $i++) {
            $r[8][$i] = true;
            $r[$i][8] = true;
        }
        for ($i = 0; $i < 8; $i++) {
            $r[8][$tamanho - 1 - $i] = true;
            $r[$tamanho - 1 - $i][8] = true;
        }

        // Módulo escuro: sempre em (4*versao + 9, 8).
        $m[4 * $versao + 9][8] = true;
        $r[4 * $versao + 9][8] = true;

        // Área do version info (v7+): dois blocos 3×6.
        if ($versao >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $r[$i][$tamanho - 11 + $j] = true;
                    $r[$tamanho - 11 + $j][$i] = true;
                }
            }
        }

        return [$m, $r];
    }

    /**
     * Percurso em zigue-zague: colunas de duas em duas, da direita para a esquerda, subindo e
     * descendo alternadamente, pulando a coluna 6 (timing vertical).
     *
     * @param  array<int,array<int,bool>>  $matriz
     * @param  array<int,array<int,bool>>  $reservado
     * @param  array<int,int>  $codewords
     * @return array<int,array<int,bool>>
     */
    private static function distribuirDados(array $matriz, array $reservado, array $codewords, int $tamanho): array
    {
        $bits = '';
        foreach ($codewords as $codeword) {
            $bits .= str_pad(decbin($codeword), 8, '0', STR_PAD_LEFT);
        }

        $cursor = 0;
        $subindo = true;
        for ($direita = $tamanho - 1; $direita > 0; $direita -= 2) {
            if ($direita === 6) {
                $direita = 5;   // pula a coluna de timing
            }
            for ($passo = 0; $passo < $tamanho; $passo++) {
                $linha = $subindo ? $tamanho - 1 - $passo : $passo;
                foreach ([$direita, $direita - 1] as $coluna) {
                    if ($reservado[$linha][$coluna]) {
                        continue;
                    }
                    $matriz[$linha][$coluna] = isset($bits[$cursor]) && $bits[$cursor] === '1';
                    $cursor++;
                }
            }
            $subindo = ! $subindo;
        }

        return $matriz;
    }

    /**
     * @param  array<int,array<int,bool>>  $matriz
     * @param  array<int,array<int,bool>>  $reservado
     * @return array<int,array<int,bool>>
     */
    private static function aplicarMascara(array $matriz, array $reservado, int $mascara, int $tamanho): array
    {
        for ($y = 0; $y < $tamanho; $y++) {
            for ($x = 0; $x < $tamanho; $x++) {
                if ($reservado[$y][$x]) {
                    continue;
                }
                if (self::condicaoMascara($mascara, $y, $x)) {
                    $matriz[$y][$x] = ! $matriz[$y][$x];
                }
            }
        }

        return $matriz;
    }

    private static function condicaoMascara(int $mascara, int $y, int $x): bool
    {
        return match ($mascara) {
            0 => ($y + $x) % 2 === 0,
            1 => $y % 2 === 0,
            2 => $x % 3 === 0,
            3 => ($y + $x) % 3 === 0,
            4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
            5 => ($y * $x) % 2 + ($y * $x) % 3 === 0,
            6 => (($y * $x) % 2 + ($y * $x) % 3) % 2 === 0,
            7 => (($y + $x) % 2 + ($y * $x) % 3) % 2 === 0,
            default => throw new InvalidArgumentException("Máscara inválida: {$mascara}"),
        };
    }

    /** Format info: 5 bits (nível + máscara) + BCH(15,5), com XOR fixo. */
    public static function formatoBits(int $mascara): int
    {
        $dados = (self::NIVEL_M_BITS << 3) | $mascara;
        $resto = $dados << 10;
        for ($i = 14; $i >= 10; $i--) {
            if ($resto & (1 << $i)) {
                $resto ^= self::FORMATO_GERADOR << ($i - 10);
            }
        }

        return (($dados << 10) | $resto) ^ self::FORMATO_MASCARA;
    }

    /**
     * @param  array<int,array<int,bool>>  $matriz
     * @return array<int,array<int,bool>>
     */
    private static function gravarFormato(array $matriz, int $mascara, int $tamanho): array
    {
        $formato = self::formatoBits($mascara);

        // ⚠️ A cópia 1 é VERTICAL nos primeiros bits (coluna 8, descendo) e horizontal no fim —
        // não o contrário. A primeira versão desta classe trocou os eixos: gravava `[8][$i]` onde
        // a norma manda `[$i][8]`. O resultado passava em todos os testes de round-trip (o
        // decodificador do teste lia com a mesma troca) e a área de dados saía perfeita — mas
        // nenhum leitor de celular abria o código, porque o format info é o primeiro campo que o
        // scanner lê para descobrir nível de correção e máscara.
        //
        // Conferido módulo a módulo contra a implementação de referência do Nayuki
        // (QR-Code-generator, `_draw_format_bits`), que indexa por (x, y) — a fonte da confusão.
        for ($i = 0; $i < 15; $i++) {
            $bit = (bool) (($formato >> $i) & 1);

            // Cópia 1: desce a coluna 8, vira no canto do localizador e segue pela linha 8.
            if ($i < 6) {
                $matriz[$i][8] = $bit;
            } elseif ($i === 6) {
                $matriz[7][8] = $bit;
            } elseif ($i === 7) {
                $matriz[8][8] = $bit;
            } elseif ($i === 8) {
                $matriz[8][7] = $bit;
            } else {
                $matriz[8][14 - $i] = $bit;
            }

            // Cópia 2, e aqui os eixos são o INVERSO da cópia 1: os 8 primeiros bits correm na
            // LINHA 8, da direita para a esquerda (ao lado do localizador superior direito), e os
            // 7 últimos descem a COLUNA 8 até a base (ao lado do localizador inferior esquerdo).
            if ($i < 8) {
                $matriz[8][$tamanho - 1 - $i] = $bit;
            } else {
                $matriz[$tamanho - 15 + $i][8] = $bit;
            }
        }

        // Módulo escuro obrigatório em (4·versão + 9, 8) = (tamanho - 8, 8). Fica logo acima do
        // trecho vertical da cópia 2 e não colide com nenhum bit de formato.
        $matriz[$tamanho - 8][8] = true;

        return $matriz;
    }

    /** Version info: 6 bits da versão + BCH(18,6). Só existe da versão 7 em diante. */
    public static function versaoBits(int $versao): int
    {
        $resto = $versao << 12;
        for ($i = 17; $i >= 12; $i--) {
            if ($resto & (1 << $i)) {
                $resto ^= self::VERSAO_GERADOR << ($i - 12);
            }
        }

        return ($versao << 12) | $resto;
    }

    /**
     * @param  array<int,array<int,bool>>  $matriz
     * @return array<int,array<int,bool>>
     */
    private static function gravarVersao(array $matriz, int $versao, int $tamanho): array
    {
        $bits = self::versaoBits($versao);

        for ($i = 0; $i < 18; $i++) {
            $bit = (bool) (($bits >> $i) & 1);
            $linha = intdiv($i, 3);
            $coluna = $i % 3;
            $matriz[$linha][$tamanho - 11 + $coluna] = $bit;
            $matriz[$tamanho - 11 + $coluna][$linha] = $bit;
        }

        return $matriz;
    }

    /**
     * Penalidade das quatro regras da norma — quanto menor, melhor o contraste de leitura.
     *
     * @param  array<int,array<int,bool>>  $m
     */
    private static function penalidade(array $m, int $tamanho): int
    {
        $total = 0;

        // Regra 1: sequências de 5+ módulos iguais, em linha e em coluna.
        for ($i = 0; $i < $tamanho; $i++) {
            foreach ([true, false] as $porLinha) {
                $corrida = 1;
                for ($j = 1; $j < $tamanho; $j++) {
                    $atual = $porLinha ? $m[$i][$j] : $m[$j][$i];
                    $anterior = $porLinha ? $m[$i][$j - 1] : $m[$j - 1][$i];
                    if ($atual === $anterior) {
                        $corrida++;

                        continue;
                    }
                    if ($corrida >= 5) {
                        $total += 3 + ($corrida - 5);
                    }
                    $corrida = 1;
                }
                if ($corrida >= 5) {
                    $total += 3 + ($corrida - 5);
                }
            }
        }

        // Regra 2: blocos 2×2 de cor uniforme.
        for ($y = 0; $y < $tamanho - 1; $y++) {
            for ($x = 0; $x < $tamanho - 1; $x++) {
                if ($m[$y][$x] === $m[$y][$x + 1]
                    && $m[$y][$x] === $m[$y + 1][$x]
                    && $m[$y][$x] === $m[$y + 1][$x + 1]) {
                    $total += 3;
                }
            }
        }

        // Regra 3: padrão 1:1:3:1:1 com 4 claros de um dos lados (imita o localizador).
        $alvoA = [true, false, true, true, true, false, true, false, false, false, false];
        $alvoB = array_reverse($alvoA);
        for ($i = 0; $i < $tamanho; $i++) {
            for ($j = 0; $j <= $tamanho - 11; $j++) {
                $linha = array_slice($m[$i], $j, 11);
                $coluna = [];
                for ($k = 0; $k < 11; $k++) {
                    $coluna[] = $m[$j + $k][$i];
                }
                foreach ([$linha, $coluna] as $janela) {
                    if ($janela === $alvoA || $janela === $alvoB) {
                        $total += 40;
                    }
                }
            }
        }

        // Regra 4: desvio da proporção 50/50 entre escuro e claro.
        $escuros = 0;
        foreach ($m as $linha) {
            foreach ($linha as $modulo) {
                $escuros += $modulo ? 1 : 0;
            }
        }
        $percentual = $escuros * 100 / ($tamanho * $tamanho);
        $total += (int) (abs($percentual - 50) / 5) * 10;

        return $total;
    }

    /**
     * PNG 1-bit (paleta de duas cores) escrito à mão. Evita depender da extensão GD, que não é
     * garantida em toda imagem onde os testes rodam.
     *
     * @param  array<int,array<int,bool>>  $matriz
     */
    private static function png(array $matriz, int $escala, int $margem, ?string $tinta = null): string
    {
        $modulos = count($matriz);
        $lado = ($modulos + 2 * $margem) * $escala;

        // Uma linha de scanline por pixel: filtro 0 + 1 byte de índice de paleta por pixel.
        $bruto = '';
        for ($y = 0; $y < $lado; $y++) {
            $linhaModulo = intdiv($y, $escala) - $margem;
            $bruto .= "\x00";
            if ($linhaModulo < 0 || $linhaModulo >= $modulos) {
                $bruto .= str_repeat("\x00", $lado);

                continue;
            }
            $linha = '';
            for ($x = 0; $x < $lado; $x++) {
                $colunaModulo = intdiv($x, $escala) - $margem;
                $escuro = $colunaModulo >= 0
                    && $colunaModulo < $modulos
                    && $matriz[$linhaModulo][$colunaModulo];
                $linha .= $escuro ? "\x01" : "\x00";
            }
            $bruto .= $linha;
        }

        $ihdr = pack('NNCCCCC', $lado, $lado, 8, 3, 0, 0, 0);   // 8 bits, color type 3 (paleta)
        $plte = "\xff\xff\xff".($tinta !== null && preg_match('/^#[0-9a-f]{6}$/i', $tinta) === 1 ? (string) hex2bin(substr($tinta, 1)) : self::TINTA); // 0 = branco, 1 = tinta

        return "\x89PNG\r\n\x1a\n"
            .self::chunkPng('IHDR', $ihdr)
            .self::chunkPng('PLTE', $plte)
            .self::chunkPng('IDAT', gzcompress($bruto, 9))
            .self::chunkPng('IEND', '');
    }

    /** Tinta dos módulos escuros: o mesmo navy da caixa da marca (`#14294a`). */
    private const TINTA = "\x14\x29\x4a";

    private static function chunkPng(string $tipo, string $dados): string
    {
        return pack('N', strlen($dados))
            .$tipo
            .$dados
            .pack('N', crc32($tipo.$dados));
    }
}
