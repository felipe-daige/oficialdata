<?php

namespace App\Services\ListasPublicas\Importadores;

use ZipArchive;

/**
 * Offshore Leaks Database do ICIJ (Panama, Paradise, Pandora Papers e as demais), pelo zip CSV
 * público (`full-oldb.LATEST.zip`, ~73 MB, ~1,6 mi de nomes medidos em 07/12/2026).
 *
 * Só os NÓS com nome entram: entidades, pessoas vinculadas (officers), intermediários e "outros".
 * Endereços e relações ficam de fora: a fonte responde "o nome aparece no vazamento?", e o link
 * do nó no site do ICIJ mostra o grafo. `dados` usa as chaves da revenda: `descricao`,
 * `endereco_pais`, `origem`, `url`.
 *
 * Licença ODbL: o resultado cita a origem (`origem` + `url`), que é a atribuição exigida.
 */
class ImportadorIcij implements ImportadorLista
{
    private const NOS = [
        'nodes-entities.csv' => 'Entidade offshore',
        'nodes-officers.csv' => 'Pessoa ou empresa vinculada',
        'nodes-intermediaries.csv' => 'Intermediário',
        'nodes-others.csv' => 'Outro registro',
    ];

    public function lista(): string
    {
        return 'icij';
    }

    public function versao(array $arquivos): ?string
    {
        $zip = new ZipArchive;

        if ($zip->open($arquivos['full-oldb.zip']) !== true) {
            return null;
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (preg_match('/GENERATED_ON_(\d{4})(\d{2})(\d{2})/', (string) $zip->getNameIndex($i), $m)) {
                    return "{$m[1]}-{$m[2]}-{$m[3]}";
                }
            }
        } finally {
            $zip->close();
        }

        return null;
    }

    public function linhas(array $arquivos): iterable
    {
        $zip = $arquivos['full-oldb.zip'];

        foreach (self::NOS as $arquivo => $tipo) {
            yield from $this->doArquivo($zip, $arquivo, $tipo);
        }
    }

    /** @return \Generator<int, array{origem_id:string, nome:string, documento:?string, dados:array<string,mixed>}> */
    private function doArquivo(string $zip, string $arquivo, string $tipo): \Generator
    {
        $f = @fopen('zip://'.$zip.'#'.$arquivo, 'rb');

        if ($f === false) {
            throw new \RuntimeException("O zip do ICIJ não tem {$arquivo}.");
        }

        try {
            $cabecalho = fgetcsv($f, 0, ',', '"', '');

            if (! is_array($cabecalho) || ! in_array('node_id', $cabecalho, true) || ! in_array('name', $cabecalho, true)) {
                throw new \RuntimeException("Cabeçalho inesperado em {$arquivo}.");
            }

            $cabecalho = array_map('trim', $cabecalho);
            $largura = count($cabecalho);

            while (($c = fgetcsv($f, 0, ',', '"', '')) !== false) {
                if (count($c) !== $largura) {
                    continue;
                }

                $r = array_combine($cabecalho, $c);
                $id = trim((string) $r['node_id']);
                $nome = trim((string) $r['name']);

                if ($id === '' || $nome === '') {
                    continue;
                }

                $jurisdicao = trim((string) ($r['jurisdiction_description'] ?? ''));

                yield [
                    'origem_id' => $id,
                    'nome' => $nome,
                    'documento' => null,
                    'dados' => array_filter([
                        'descricao' => $nome.' ('.$tipo.($jurisdicao !== '' ? ', '.$jurisdicao : '').')',
                        'endereco_pais' => trim((string) ($r['countries'] ?? '')) ?: null,
                        // A licença (ODbL no banco, CC BY-SA no conteúdo) exige atribuição em todo
                        // resultado produzido a partir dele: vai junto do vazamento de origem.
                        'origem' => trim(trim((string) ($r['sourceID'] ?? '')).' (ICIJ Offshore Leaks Database, licença ODbL)'),
                        'url' => 'https://offshoreleaks.icij.org/nodes/'.$id,
                        'tipo' => $tipo,
                    ], fn ($v) => $v !== null),
                ];
            }
        } finally {
            fclose($f);
        }
    }
}
