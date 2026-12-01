<?php

namespace App\Services\Consultas\Pdf;

/**
 * Texto visível de um PDF, com o `ToUnicode` de cada fonte aplicado — sem biblioteca nova.
 *
 * 🔴 **Existe porque o leitor ingênuo devolve VAZIO, não texto errado, e vazio vira veredito
 * perdido em silêncio.** Um PDF cujas fontes são `Type0`/`Encoding Identity-H` escreve cada
 * caractere como um GLIFO de 2 bytes em string hexadecimal (`<0026003F>Tj`), não como literal
 * entre parênteses. Quem só lê `(...)` extrai nada, e toda certidão daquele tribunal sai
 * INDETERMINADA — inclusive a negativa mais limpa. O mapa glifo→Unicode está DENTRO do próprio
 * PDF (`/ToUnicode`, blocos `bfchar` e `bfrange`), e é ele que {@see self::extrair()} aplica,
 * fonte a fonte, seguindo o operador `Tf`.
 *
 * Medido em duas famílias que geram de maneiras diferentes:
 *
 * | Origem | Gerador | Fontes |
 * |---|---|---|
 * | CJE do TJRJ (`tests/Fixtures/Tjrj/`) | — | Arimo Regular/Bold + DejaVu Sans, todas `Identity-H` |
 * | certidões do eproc (`tests/Fixtures/EprocCertidoes/`) | wkhtmltopdf 0.12.4 / Qt 4.8.7 | `CIDFontType2` dentro de `Type0` |
 *
 * 🔴 **Este código nasceu dentro do `CertidaoTjrjDocumento` e foi movido para cá em 2026-09-18,
 * quando as certidões do eproc do TJSP bateram na mesma parede.** Copiá-lo teria criado a segunda
 * versão de um extrator cheio de armadilhas medidas (o zero apagado pelo `?:`, o ajuste de
 * espaçamento do `TJ`, a fonte sem `ToUnicode`), e cada cópia envelhece torta em separado
 * ([[feedback-fonte-unica-entre-features]]). Quem lê PDF de certidão lê por aqui.
 *
 * ⚠️ **Escopo declarado:** objetos soltos, sem `ObjStm`, streams `FlateDecode` ou crus. É o que as
 * origens medidas produzem. PDF fora disso devolve o que conseguir — nunca exceção —, e quem
 * consome trata texto insuficiente como "não li", jamais como veredito
 * ([[feedback-flag-nada-consta-mente]]).
 */
final class TextoPdf
{
    /** Abaixo disto o texto não dá para decidir nada, e vale tentar o poppler ({@see self::melhorEsforco()}). */
    private const MINIMO_LEGIVEL = 200;

    /**
     * O texto do PDF, com o `ToUnicode` de cada fonte aplicado.
     *
     * Percorre os streams na ordem em que aparecem; em cada um acompanha o `Tf` para saber com que
     * mapa decodificar. Fonte sem `ToUnicode` (a marca d'água, por exemplo) cai no byte a byte,
     * com o que não for ASCII imprimível virando `?`.
     */
    public static function identityH(string $pdf, bool $winAnsi = false): string
    {
        $objetos = self::objetos($pdf);
        $mapas = self::mapasPorNome($objetos, $winAnsi);
        $partes = [];

        foreach ($objetos as $corpo) {
            $stream = self::stream($corpo);

            if ($stream === null || ! self::ehConteudo($corpo, $stream)) {
                continue;
            }

            $mapa = null;
            $padrao = '/\/([A-Za-z0-9_.+-]+)\s+[\d.]+\s+Tf|\[((?:[^\]\\\\]|\\\\.)*)\]\s*TJ|<([0-9A-Fa-f\s]*)>\s*Tj|\(((?:[^()\\\\]|\\\\.)*)\)\s*Tj/s';

            preg_match_all($padrao, $stream, $tokens, PREG_SET_ORDER);

            $trechos = [];

            foreach ($tokens as $t) {
                if (($t[1] ?? '') !== '') {
                    $mapa = $mapas[$t[1]] ?? null;

                    continue;
                }

                if (($t[2] ?? '') !== '') {
                    $trechos[] = self::doArray($t[2], $mapa);
                } elseif (isset($t[3]) && $t[3] !== '' || (($t[0][0] ?? '') === '<')) {
                    $trechos[] = self::doHex((string) ($t[3] ?? ''), $mapa);
                } elseif (isset($t[4])) {
                    $trechos[] = self::doBytes(stripcslashes($t[4]), $mapa);
                }
            }

            $partes[] = implode(self::emenda($trechos), $trechos);
        }

        return implode(' ', $partes);
    }

    /**
     * Este stream é o CONTEÚDO da página, ou um anexo binário que só parece texto?
     *
     * 🔴 **Perguntar "contém `Tj`?" não basta, e a diferença é texto contra lixo.** O programa da
     * fonte embutida é um TrueType comprimido em `FlateDecode`: ele infla, e os bytes dele contêm
     * `Tj`/`TJ` por acaso. Nas certidões do eproc do TJSP isso colava 22 KB de binário na frente da
     * certidão (medido em 2026-09-18, objeto 23 do PDF do pedido 2515707), e nenhum padrão de
     * leitura encontrava mais nada. Os PDFs do CJE do TJRJ não tinham a colisão — por sorte do
     * subsetting, não por desenho.
     *
     * Dois crivos, medidos nas duas famílias: o objeto não pode se declarar programa de fonte ou
     * imagem, e o stream tem de abrir um bloco de texto (`BT`). Nos PDFs medidos todo conteúdo real
     * traz `BT` **e** `Tf`; o programa de fonte não traz nenhum dos dois.
     */
    /**
     * O texto do PDF por MELHOR ESFORÇO: {@see self::identityH()} e, se ele vier insuficiente, o
     * `pdftotext` do poppler.
     *
     * 🔴 **Existe porque `identityH()` devolve ZERO — não texto errado — em PDF com fluxo de objetos
     * (`ObjStm`/xref stream), que é o escopo declarado dele.** Medido em 2026-10-30 na primeira
     * certidão da SEFAZ-BA (Crystal Reports, `RelCertidaoNegativa.rpt`): `identityH` leu 0
     * caracteres e o `pdftotext -layout` leu 2.026 — ou seja, toda certidão da BA sairia
     * INDETERMINADA, sem situação e sem validade, com o documento certinho anexado.
     *
     * ⚠️ **O poppler é opcional por ambiente.** A imagem de produção tem `/usr/bin/pdftotext`
     * (conferido em app e worker em 2026-10-30), o contêiner de TESTE não tem. Sem o binário, isto
     * devolve o que o `identityH` conseguiu — nunca exceção —, e quem consome continua tratando
     * texto insuficiente como "não li", jamais como veredito.
     */
    public static function melhorEsforco(string $pdf, bool $winAnsi = false): string
    {
        $nativo = self::identityH($pdf, $winAnsi);

        if (mb_strlen(trim((string) preg_replace('/\s+/u', ' ', $nativo))) >= self::MINIMO_LEGIVEL) {
            return $nativo;
        }

        $poppler = self::poppler($pdf);

        return mb_strlen(trim($poppler)) > mb_strlen(trim($nativo)) ? $poppler : $nativo;
    }

    /**
     * `pdftotext -layout` num arquivo temporário. Sem o binário, ou sem permissão, devolve vazio.
     *
     * Público para o PDF cujo texto nativo passa do mínimo e ainda assim é ilegível: fonte embutida sem
     * mapa de caracteres sai como `?` (Sorocaba/DSF, iText 2.0.7, 01/12/2026: 1.265 caracteres, nenhum
     * número). Quem chama decide pelo conteúdo que espera achar; o critério daqui não muda.
     */
    public static function poppler(string $pdf): string
    {
        if (! function_exists('shell_exec') || trim((string) @shell_exec('command -v pdftotext 2>/dev/null')) === '') {
            return '';
        }

        $tmp = tempnam(sys_get_temp_dir(), 'pdf');

        if ($tmp === false) {
            return '';
        }

        try {
            file_put_contents($tmp, $pdf);

            return (string) @shell_exec('pdftotext -layout '.escapeshellarg($tmp).' - 2>/dev/null');
        } catch (\Throwable) {
            return '';
        } finally {
            @unlink($tmp);
        }
    }

    private static function ehConteudo(string $corpo, string $stream): bool
    {
        if (preg_match('#/Length1\b|/Subtype\s*/Image|/Type\s*/Font(Descriptor)?\b#', $corpo) === 1) {
            return false;
        }

        return str_contains($stream, 'BT')
            && (str_contains($stream, 'Tj') || str_contains($stream, 'TJ'));
    }

    /**
     * O que separa dois trechos de texto do MESMO stream: nada, ou um espaço.
     *
     * 🔴 **A resposta muda com o gerador, e errar junta palavras ou parte as letras.** Há dois
     * estilos entre as origens medidas:
     *
     * | Origem | Um operador de texto carrega | Espaço entre palavras |
     * |---|---|---|
     * | CJE do TJRJ | a linha ou a palavra inteira | vem do salto entre operadores |
     * | eproc (wkhtmltopdf) | **um glifo**, posicionado por `Td` próprio | é um GLIFO no texto |
     *
     * Emendar o TJRJ sem separador cola frase em frase (o rodapé inteiro virava "comarca"); separar
     * o eproc com espaço devolve `C E R T I D Ã O`, que nenhum padrão reconhece. Quem decide é o
     * próprio stream: se TODO trecho legível tem um caractere só, o documento já traz os espaços
     * dele e a emenda é vazia.
     *
     * @param  list<string>  $trechos
     */
    private static function emenda(array $trechos): string
    {
        foreach ($trechos as $trecho) {
            if (mb_strlen($trecho) > 1) {
                return ' ';
            }
        }

        return '';
    }

    /** @return array<int, string> número do objeto => corpo */
    private static function objetos(string $pdf): array
    {
        preg_match_all('/(\d+)\s+0\s+obj(.*?)endobj/s', $pdf, $m, PREG_SET_ORDER);

        $objetos = [];

        foreach ($m as $o) {
            $objetos[(int) $o[1]] = $o[2];
        }

        return $objetos;
    }

    private static function stream(string $corpo): ?string
    {
        if (! preg_match('/stream\r?\n(.*?)\r?\nendstream/s', $corpo, $m)) {
            return null;
        }

        $inflado = @gzuncompress($m[1]);

        return $inflado !== false ? $inflado : $m[1];
    }

    /**
     * Nome do recurso de fonte (`F1`) => mapa glifo→texto.
     *
     * ⚠️ O nome é resolvido GLOBALMENTE, não por página: no documento medido a página e o XObject
     * `Fm2` apontam `F1` para o MESMO objeto. Se um dia dois recursos homônimos apontarem para
     * fontes diferentes, vale o primeiro — e o texto do outro sai trocado, não inventado, o que
     * desce para `null` no veredito em vez de virar afirmação.
     *
     * @param  array<int, string>  $objetos
     * @return array<string, array<int, string>>
     */
    private static function mapasPorNome(array $objetos, bool $winAnsi = false): array
    {
        $porObjeto = [];

        foreach ($objetos as $numero => $corpo) {
            if (preg_match('/\/ToUnicode\s+(\d+)\s+0\s+R/', $corpo, $ref) && isset($objetos[(int) $ref[1]])) {
                $porObjeto[$numero] = self::cmap((string) self::stream($objetos[(int) $ref[1]]));
                // Fontes simples usam códigos de um byte; Type0/Identity-H usa dois.
                $porObjeto[$numero][-1] = preg_match('~/Subtype\s*/Type0\b~', $corpo) ? '2' : '1';
            } elseif ($winAnsi && preg_match('~/Encoding\s*/WinAnsiEncoding\b~', $corpo)
                && preg_match('~/Subtype\s*/Type1\b~', $corpo) && ! str_contains($corpo, '/Differences')) {
                // Opt-in para a família TJGO medida: fonte simples com encoding explícito.
                // Não inferir WinAnsi para fonte desconhecida nem alterar os leitores existentes.
                $porObjeto[$numero] = [-1 => '1'];
                for ($c = 32; $c <= 255; $c++) {
                    $porObjeto[$numero][$c] = mb_convert_encoding(chr($c), 'UTF-8', 'Windows-1252');
                }
            }
        }

        $porNome = [];

        foreach ($objetos as $corpo) {
            if (! preg_match_all('/\/Font\s*<<(.*?)>>/s', $corpo, $dicionarios)) {
                continue;
            }

            foreach ($dicionarios[1] as $dicionario) {
                preg_match_all('/\/([A-Za-z0-9_.+-]+)\s+(\d+)\s+0\s+R/', $dicionario, $refs, PREG_SET_ORDER);

                foreach ($refs as [, $nome, $objeto]) {
                    if (! isset($porNome[$nome]) && isset($porObjeto[(int) $objeto])) {
                        $porNome[$nome] = $porObjeto[(int) $objeto];
                    }
                }
            }
        }

        return $porNome;
    }

    /** @return array<int, string> código do glifo => texto Unicode */
    private static function cmap(string $cmap): array
    {
        $mapa = [];

        if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap, $blocos)) {
            foreach ($blocos[1] as $bloco) {
                preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $bloco, $pares, PREG_SET_ORDER);

                foreach ($pares as [, $codigo, $unicode]) {
                    $mapa[(int) hexdec($codigo)] = self::utf16($unicode);
                }
            }
        }

        if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap, $blocos)) {
            foreach ($blocos[1] as $bloco) {
                // 🔴 **`bfrange` tem DUAS formas, e ler só uma corrompe o texto em silêncio.**
                //   `<de> <ate> <base>`          — corrida consecutiva a partir de `base`
                //   `<de> <ate> [<d1> <d2> …]`   — um destino EXPLÍCITO por código
                // Os PDFs do CJE do TJRJ usam a primeira; o wkhtmltopdf das certidões do eproc usa
                // a segunda, e o parser que só conhecia a primeira casava `<0001> <003A> [<0043>`
                // tomando `0043` por base — devolvia `R S T Î Ï Í…` no lugar de "CERTIDÃO". Não
                // falha nem avisa: entrega outro texto (medido em 2026-09-18, obj 25 do PDF 2515707).
                $padrao = '/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(?:\[((?:\s*<[0-9A-Fa-f]*>)*)\s*\]|<([0-9A-Fa-f]+)>)/s';
                preg_match_all($padrao, $bloco, $faixas, PREG_SET_ORDER);

                foreach ($faixas as $faixa) {
                    $inicio = (int) hexdec($faixa[1]);
                    $fim = min((int) hexdec($faixa[2]), $inicio + 0xFFFF);

                    if (($faixa[3] ?? '') !== '') {
                        preg_match_all('/<([0-9A-Fa-f]*)>/', $faixa[3], $destinos);

                        foreach ($destinos[1] as $i => $hex) {
                            if ($inicio + $i > $fim) {
                                break;
                            }

                            $mapa[$inicio + $i] = self::utf16($hex);
                        }

                        continue;
                    }

                    $ponto = (int) hexdec((string) ($faixa[4] ?? '0'));

                    for ($c = $inicio; $c <= $fim; $c++) {
                        $char = mb_chr($ponto + ($c - $inicio), 'UTF-8');

                        // 🔴 `?: '?'` aqui apagava o dígito ZERO, e só ele: `"0"` é falsy em PHP.
                        // O sintoma era uma certidão legível com `63.112.97?/???1-?7` no lugar do
                        // CNPJ e `17/?9/2?26` na emissão — dado corrompido em silêncio, que é pior
                        // que erro. Comparação estrita com `false`, que é o que `mb_chr` devolve.
                        $mapa[$c] = $char === false ? '?' : $char;
                    }
                }
            }
        }

        return $mapa;
    }

    private static function utf16(string $hex): string
    {
        $bytes = (string) @hex2bin(strlen($hex) % 2 === 0 ? $hex : '0'.$hex);
        $texto = @mb_convert_encoding($bytes, 'UTF-8', 'UTF-16BE');

        return is_string($texto) && $texto !== '' ? $texto : '?';
    }

    /**
     * Um array de `TJ`: strings e ajustes de espaçamento. Ajuste bem negativo é espaço entre
     * palavras que o gerador escreveu como deslocamento — sem ele, "NADA" e "CONSTA" colam.
     *
     * @param  array<int, string>|null  $mapa
     */
    private static function doArray(string $conteudo, ?array $mapa): string
    {
        preg_match_all('/<([0-9A-Fa-f\s]*)>|\(((?:[^()\\\\]|\\\\.)*)\)|(-?\d+(?:\.\d+)?)/s', $conteudo, $itens, PREG_SET_ORDER);

        $texto = '';

        foreach ($itens as $item) {
            if (($item[3] ?? '') !== '') {
                $texto .= (float) $item[3] < -200 ? ' ' : '';
            } elseif (($item[2] ?? '') !== '' || str_starts_with($item[0], '(')) {
                $texto .= self::doBytes(stripcslashes((string) ($item[2] ?? '')), $mapa);
            } else {
                $texto .= self::doHex((string) ($item[1] ?? ''), $mapa);
            }
        }

        return $texto;
    }

    /** @param  array<int, string>|null  $mapa */
    private static function doHex(string $hex, ?array $mapa): string
    {
        $limpo = (string) preg_replace('/\s+/', '', $hex);

        return self::doBytes((string) @hex2bin(strlen($limpo) % 2 === 0 ? $limpo : $limpo.'0'), $mapa);
    }

    /**
     * Bytes de uma string do PDF → texto. Com mapa, respeita a largura da fonte (um byte nas
     * fontes simples, dois em Type0/Identity-H); sem mapa, byte a byte, com o não-imprimível
     * virando `?`.
     *
     * @param  array<int, string>|null  $mapa
     */
    private static function doBytes(string $bytes, ?array $mapa): string
    {
        if ($mapa === null || $mapa === []) {
            return (string) preg_replace('/[^\x20-\x7E]/', '?', $bytes);
        }

        $texto = '';

        $largura = (int) ($mapa[-1] ?? 2);
        for ($i = 0, $n = strlen($bytes) - $largura + 1; $i < $n; $i += $largura) {
            $codigo = $largura === 1 ? ord($bytes[$i]) : (ord($bytes[$i]) << 8) | ord($bytes[$i + 1]);
            $texto .= $mapa[$codigo] ?? '?';
        }

        return $texto;
    }
}
