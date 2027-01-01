<?php

namespace App\Services\VendasItbi;

use Generator;
use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Leitura em fluxo de um XLSX grande (a planilha de São Paulo tem 45 MB e 220 mil linhas): devolve o valor cru da
 * célula, com a data no número de série do Excel.
 */
final class PlanilhaXlsx
{
    /** @return Generator<string, Generator<int, array<int, string>>> nome da aba => linhas */
    public static function abas(string $arquivo): Generator
    {
        $zip = new ZipArchive;
        if ($zip->open($arquivo) !== true) {
            throw new RuntimeException('A planilha do ITBI não abriu.');
        }
        $livro = simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'));
        $relacoes = simplexml_load_string((string) $zip->getFromName('xl/_rels/workbook.xml.rels'));
        $temTextos = $zip->locateName('xl/sharedStrings.xml') !== false;
        $zip->close();
        if (! $livro || ! $relacoes) {
            throw new RuntimeException('A planilha do ITBI veio incompleta.');
        }
        $alvos = [];
        foreach ($relacoes->Relationship as $r) {
            $alvo = ltrim((string) $r['Target'], '/');
            $alvos[(string) $r['Id']] = str_starts_with($alvo, 'xl/') ? $alvo : 'xl/'.$alvo;
        }
        $textos = $temTextos ? self::textos($arquivo) : [];
        foreach ($livro->sheets->sheet as $aba) {
            $id = (string) $aba->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            yield (string) $aba['name'] => self::linhas($arquivo, $alvos[$id], $textos);
        }
    }

    /** @return list<string> */
    private static function textos(string $arquivo): array
    {
        $x = self::abrir($arquivo, 'xl/sharedStrings.xml');
        $saida = [];
        $atual = '';
        while ($x->read()) {
            if ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'si') {
                $atual = '';
                if ($x->isEmptyElement) {
                    $saida[] = '';
                }
            } elseif ($x->nodeType === XMLReader::ELEMENT && $x->localName === 't') {
                $atual .= $x->readString();
            } elseif ($x->nodeType === XMLReader::END_ELEMENT && $x->localName === 'si') {
                $saida[] = $atual;
            }
        }
        $x->close();

        return $saida;
    }

    /** @param list<string> $textos */
    private static function linhas(string $arquivo, string $parte, array $textos): Generator
    {
        $x = self::abrir($arquivo, $parte);
        $linha = [];
        $coluna = 0;
        $tipo = '';
        while ($x->read()) {
            if ($x->nodeType === XMLReader::ELEMENT) {
                if ($x->localName === 'row') {
                    $linha = [];
                    $coluna = -1;
                } elseif ($x->localName === 'c') {
                    $ref = (string) $x->getAttribute('r');
                    $coluna = $ref !== '' ? self::coluna($ref) : $coluna + 1;
                    $tipo = (string) $x->getAttribute('t');
                } elseif ($x->localName === 'v') {
                    $v = $x->readString();
                    $linha[$coluna] = $tipo === 's' ? ($textos[(int) $v] ?? '') : $v;
                } elseif ($x->localName === 't' && $tipo === 'inlineStr') {
                    $linha[$coluna] = ($linha[$coluna] ?? '').$x->readString();
                }
            } elseif ($x->nodeType === XMLReader::END_ELEMENT && $x->localName === 'row' && $linha !== []) {
                yield $linha;
            }
        }
        $x->close();
    }

    private static function abrir(string $arquivo, string $parte): XMLReader
    {
        $x = new XMLReader;
        if (! $x->open("zip://{$arquivo}#{$parte}", null, LIBXML_NONET | LIBXML_PARSEHUGE)) {
            throw new RuntimeException('Uma parte da planilha do ITBI não abriu.');
        }

        return $x;
    }

    private static function coluna(string $ref): int
    {
        $n = 0;
        for ($i = 0; isset($ref[$i]) && ctype_alpha($ref[$i]); $i++) {
            $n = $n * 26 + ord($ref[$i]) - 64;
        }

        return $n - 1;
    }
}
