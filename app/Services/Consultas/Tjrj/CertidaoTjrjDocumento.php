<?php

namespace App\Services\Consultas\Tjrj;

use App\Support\Documento;

/**
 * Leitura da certidão que o CJE do TJRJ entrega em `/CJE/certidao/judicial/fazerdownload`.
 *
 * Medido sobre o PDF REAL do requerimento `2026.6932155.102-1` (2026-09-17, cível, Comarca da
 * Capital, CNPJ da casa, NADA CONSTA), guardado em `tests/Fixtures/Tjrj/civel_capital_negativa.pdf`.
 *
 * ## 🔴 O texto não existe sem o `ToUnicode`
 *
 * As três fontes do documento (Arimo Regular/Bold, DejaVu Sans) são `Type0` com
 * `Encoding/Identity-H`: cada caractere viaja como um GLIFO de 2 bytes, e o que um leitor ingênuo
 * de `Tj` extrai é `&?H?U?W?L?G?m?R` no lugar de "Certidão". A primeira versão desta classe lia
 * assim e devolvia `null` em TUDO — toda certidão do TJRJ sairia INDETERMINADA, inclusive a
 * negativa mais limpa. O mapa glifo→Unicode está no próprio PDF (`/ToUnicode`, blocos `bfchar` e
 * `bfrange`), e é ele que {@see self::extrair()} aplica, fonte a fonte, seguindo o operador `Tf`.
 *
 * Sem biblioteca de propósito ([[feedback-dependencia-nova-quebra-prod]]): o `vendor/` vem da
 * imagem e o `pdftotext` não existe no contêiner do app. O PDF é pequeno e bem-comportado —
 * objetos soltos, sem `ObjStm`, streams `FlateDecode` —, e é isso que este leitor suporta.
 *
 * ## 🔴 O veredito mora numa JANELA do modelo, não no documento inteiro
 *
 * O CJE preenche um modelo fixo:
 *
 * > *…(14/09/2006 a 14/09/2026) dele(s) -.-.-.- **NADA CONSTA** .-.-.-. no nome de F. DEVECCHI…*
 *
 * {@see self::janela()} lê só o que está entre `dele(s)` e `no nome de`, sem os separadores. É o
 * que impede o erro clássico desta família: o documento inteiro contém a palavra "CONSTA" em
 * outros lugares, e a lista de competências do rodapé varia por comarca.
 *
 * ⚠️ **Só a NEGATIVA foi vista.** Uma janela que diga `CONSTA(M)` sem `NADA` é lida como positiva,
 * mas nenhuma certidão positiva do CJE foi aberta até aqui. Qualquer outro conteúdo — inclusive uma
 * lista de feitos sem a palavra — devolve `null`, e a fonte entrega o PDF como INDETERMINADO em vez
 * de afirmar o que não leu ([[feedback-flag-nada-consta-mente]]).
 */
final class CertidaoTjrjDocumento
{
    /** O que o documento imprime: "Certidão válida por 90 (noventa) dias a contar de sua emissão". */
    public const VALIDADE_DIAS = 90;

    private function __construct(private readonly string $texto) {}

    public static function de(string $pdf): self
    {
        return new self(trim((string) preg_replace('/\s+/u', ' ', self::extrair($pdf))));
    }

    public function texto(): string
    {
        return $this->texto;
    }

    /**
     * O conteúdo do espaço do veredito, sem os separadores `-.-.-`, ou `null` quando o modelo não
     * foi reconhecido.
     */
    public function janela(): ?string
    {
        if (! preg_match('/dele\(s\)(.*?)no nome de/isu', $this->texto, $m)) {
            return null;
        }

        return trim((string) preg_replace('/[\s.\-]+/u', ' ', $m[1]));
    }

    /**
     * `true` com `NADA CONSTA` na janela; `false` com `CONSTA`/`CONSTAM` sem o `NADA`; `null` em
     * qualquer outro caso — e `null` NÃO é "nada consta".
     */
    public function nadaConsta(): ?bool
    {
        $janela = $this->janela();

        if ($janela === null || $janela === '') {
            return null;
        }

        if (preg_match('/^NADA\s+CONSTA$/iu', $janela)) {
            return true;
        }

        return preg_match('/(?<!NADA\s)\bCONSTAM?\b/iu', $janela) === 1 && ! preg_match('/\bNADA\b/iu', $janela)
            ? false
            : null;
    }

    /** O CIC — Código Identificador de Certidão (`CADQ66207-ADK`), que valida o documento. */
    public function codigo(): ?string
    {
        return preg_match('/Identificador de Certid.o\s+([A-Z0-9]{4,}-[A-Z0-9]{2,})/u', $this->texto, $m) ? $m[1] : null;
    }

    /** O número do requerimento impresso sob o título (`2026.6932155.102-1`). */
    public function numeroRequerimento(): ?string
    {
        return preg_match('/\b(\d{4}\.\d{5,9}\.\d{2,5}-\d)\b/', $this->texto, $m) ? $m[1] : null;
    }

    /** Data de emissão em `d/m/Y` — de "Emitida em 17/09/2026 01:23:42". */
    public function emissao(): ?string
    {
        return preg_match('/Emitida em\s+(\d{2}\/\d{2}\/\d{4})/u', $this->texto, $m) ? $m[1] : null;
    }

    /**
     * O CNPJ/CPF PESQUISADO, só dígitos.
     *
     * 🔴 Não é o primeiro documento do texto: o PDF também imprime o do REQUERENTE ("SOLICITADO POR
     * CNPJ CNPJ: …"), num stream anterior. Aqui se lê o que vem depois de "no nome de", que é o
     * item da pesquisa.
     */
    public function documento(): ?string
    {
        if (! preg_match('/no nome de .*?(?:CNPJ|CPF)\s*:\s*([\d.\/-]{14,18})/isu', $this->texto, $m)) {
            return null;
        }

        return Documento::normalizar($m[1]) ?: null;
    }

    /** O modelo que o documento declara (`Cível`), de "Modelo Cível". */
    public function natureza(): ?string
    {
        return preg_match('/\bModelo\s+([\p{L} ]{3,40}?)\s+CERTID/u', $this->texto, $m) ? trim($m[1]) : null;
    }

    /**
     * A comarca pesquisada, como o CABEÇALHO a escreve (`Capital`).
     *
     * ⚠️ `[^.]` no grupo não é enfeite: o rodapé do documento também diz "COMARCA DA CAPITAL" (no
     * aviso sobre a Justiça Militar), e sem essa trava o casamento preguiçoso engolia meio
     * documento — a comarca saía com três frases do rodapé grudadas nela.
     */
    public function comarca(): ?string
    {
        return preg_match('/COMARCA D[AEO]S?\s+([^.]{2,60}?)\s+Poder Judici/iu', $this->texto, $m)
            ? mb_convert_case(trim($m[1]), MB_CASE_TITLE, 'UTF-8')
            : null;
    }

    /** O período pesquisado, `d/m/Y a d/m/Y` — o fim é a data-base do acervo, não a emissão. */
    public function periodo(): ?string
    {
        return preg_match('/\((\d{2}\/\d{2}\/\d{4}) a (\d{2}\/\d{2}\/\d{4})\)/u', $this->texto, $m)
            ? $m[1].' a '.$m[2]
            : null;
    }

    /**
     * O texto do PDF, com o `ToUnicode` de cada fonte aplicado.
     *
     * Percorre os streams na ordem em que aparecem; em cada um acompanha o `Tf` para saber com que
     * mapa decodificar. Fonte sem `ToUnicode` (a marca d'água, por exemplo) cai no byte a byte,
     * com o que não for ASCII imprimível virando `?`.
     */
    private static function extrair(string $pdf): string
    {
        $objetos = self::objetos($pdf);
        $mapas = self::mapasPorNome($objetos);
        $partes = [];

        foreach ($objetos as $corpo) {
            $stream = self::stream($corpo);

            if ($stream === null || (! str_contains($stream, 'Tj') && ! str_contains($stream, 'TJ'))) {
                continue;
            }

            $mapa = null;
            $padrao = '/\/([A-Za-z0-9_.+-]+)\s+[\d.]+\s+Tf|\[((?:[^\]\\\\]|\\\\.)*)\]\s*TJ|<([0-9A-Fa-f\s]*)>\s*Tj|\(((?:[^()\\\\]|\\\\.)*)\)\s*Tj/s';

            preg_match_all($padrao, $stream, $tokens, PREG_SET_ORDER);

            foreach ($tokens as $t) {
                if (($t[1] ?? '') !== '') {
                    $mapa = $mapas[$t[1]] ?? null;

                    continue;
                }

                if (($t[2] ?? '') !== '') {
                    $partes[] = self::doArray($t[2], $mapa);
                } elseif (isset($t[3]) && $t[3] !== '' || (($t[0][0] ?? '') === '<')) {
                    $partes[] = self::doHex((string) ($t[3] ?? ''), $mapa);
                } elseif (isset($t[4])) {
                    $partes[] = self::doBytes(stripcslashes($t[4]), $mapa);
                }
            }
        }

        return implode(' ', $partes);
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
    private static function mapasPorNome(array $objetos): array
    {
        $porObjeto = [];

        foreach ($objetos as $numero => $corpo) {
            if (preg_match('/\/ToUnicode\s+(\d+)\s+0\s+R/', $corpo, $ref) && isset($objetos[(int) $ref[1]])) {
                $porObjeto[$numero] = self::cmap((string) self::stream($objetos[(int) $ref[1]]));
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
                preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $bloco, $faixas, PREG_SET_ORDER);

                foreach ($faixas as [, $de, $ate, $base]) {
                    $inicio = (int) hexdec($de);
                    $fim = min((int) hexdec($ate), $inicio + 0xFFFF);
                    $ponto = (int) hexdec($base);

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
     * Bytes de uma string do PDF → texto. Com mapa, lê de 2 em 2 (`Identity-H`); sem mapa, byte a
     * byte, com o não-imprimível virando `?`.
     *
     * @param  array<int, string>|null  $mapa
     */
    private static function doBytes(string $bytes, ?array $mapa): string
    {
        if ($mapa === null || $mapa === []) {
            return (string) preg_replace('/[^\x20-\x7E]/', '?', $bytes);
        }

        $texto = '';

        for ($i = 0, $n = strlen($bytes) - 1; $i < $n; $i += 2) {
            $texto .= $mapa[(ord($bytes[$i]) << 8) | ord($bytes[$i + 1])] ?? '?';
        }

        return $texto;
    }
}
