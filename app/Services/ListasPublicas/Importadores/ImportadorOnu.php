<?php

namespace App\Services\ListasPublicas\Importadores;

use SimpleXMLElement;
use XMLReader;

/**
 * Lista consolidada de sanções do Conselho de Segurança da ONU (`consolidated.xml`).
 *
 * Lida em streaming: cada `INDIVIDUAL`/`ENTITY` vira um `SimpleXMLElement` só dele. O nome principal
 * é a junção de `FIRST_NAME` a `FOURTH_NAME`; cada `ALIAS_NAME` vira mais uma linha pesquisável do
 * mesmo `DATAID`. `dados` usa as chaves que a revenda devolvia (minúsculas do XML).
 */
class ImportadorOnu implements ImportadorLista
{
    public function lista(): string
    {
        return 'onu';
    }

    public function versao(array $arquivos): ?string
    {
        $r = new XMLReader;

        if (! $r->open($arquivos['consolidated.xml'])) {
            return null;
        }

        try {
            while ($r->read()) {
                if ($r->nodeType === XMLReader::ELEMENT && $r->name === 'CONSOLIDATED_LIST') {
                    $data = (string) $r->getAttribute('dateGenerated');

                    return preg_match('/^\d{4}-\d{2}-\d{2}/', $data, $m) ? $m[0] : null;
                }
            }
        } finally {
            $r->close();
        }

        return null;
    }

    public function linhas(array $arquivos): iterable
    {
        $r = new XMLReader;

        if (! $r->open($arquivos['consolidated.xml'])) {
            throw new \RuntimeException('Não abriu o XML consolidado da ONU.');
        }

        try {
            while ($r->read()) {
                if ($r->nodeType !== XMLReader::ELEMENT || ! in_array($r->name, ['INDIVIDUAL', 'ENTITY'], true)) {
                    continue;
                }

                $tipo = $r->name === 'INDIVIDUAL' ? 'Individual' : 'Entity';
                $no = new SimpleXMLElement($r->readOuterXml());

                yield from $this->doRegistro($no, $tipo);
            }
        } finally {
            $r->close();
        }
    }

    /** @return \Generator<int, array{origem_id:string, nome:string, documento:?string, dados:array<string,mixed>}> */
    private function doRegistro(SimpleXMLElement $no, string $tipo): \Generator
    {
        $id = trim((string) $no->DATAID);

        if ($id === '') {
            return;
        }

        $nomes = array_map(fn ($n) => self::texto($no->{$n}), ['FIRST_NAME', 'SECOND_NAME', 'THIRD_NAME', 'FOURTH_NAME']);
        $principal = trim(implode(' ', array_filter($nomes)));
        $tagAlias = $tipo === 'Individual' ? 'INDIVIDUAL_ALIAS' : 'ENTITY_ALIAS';

        $aliases = [];
        foreach ($no->{$tagAlias} as $a) {
            if (($nome = self::texto($a->ALIAS_NAME)) !== null) {
                $aliases[] = $nome;
            }
        }

        $documentos = [];
        foreach ($no->INDIVIDUAL_DOCUMENT as $d) {
            if (($numero = self::texto($d->NUMBER)) !== null) {
                $documentos[] = $numero;
            }
        }

        $dados = array_filter([
            'type' => $tipo,
            'data_id' => $id,
            'first_name' => $nomes[0],
            'second_name' => $nomes[1],
            'third_name' => $nomes[2],
            'fourth_name' => $nomes[3],
            'un_list_type' => self::texto($no->UN_LIST_TYPE),
            'reference_number' => self::texto($no->REFERENCE_NUMBER),
            'listed_on' => self::texto($no->LISTED_ON),
            'gender' => self::texto($no->GENDER),
            'comments1' => self::texto($no->COMMENTS1),
            'nationality' => self::valores($no->NATIONALITY),
            'title' => self::valores($no->TITLE),
            'designation' => self::valores($no->DESIGNATION),
            'list_type' => self::valores($no->LIST_TYPE),
            'last_day_updated' => self::valores($no->LAST_DAY_UPDATED),
            'aliases' => $aliases === [] ? null : implode('; ', $aliases),
            'document_number' => $documentos === [] ? null : implode('; ', $documentos),
        ], fn ($v) => $v !== null);

        if ($principal !== '') {
            yield ['origem_id' => $id, 'nome' => $principal, 'documento' => null, 'dados' => $dados];
        }

        foreach (array_unique($aliases) as $alias) {
            yield ['origem_id' => $id, 'nome' => $alias, 'documento' => null, 'dados' => $dados];
        }
    }

    private static function texto(?SimpleXMLElement $no): ?string
    {
        $v = trim((string) $no);

        return $v === '' ? null : $v;
    }

    private static function valores(?SimpleXMLElement $no): ?string
    {
        if ($no === null) {
            return null;
        }

        $vals = [];
        // Tag ausente no registro chega como elemento vazio, sem `VALUE`.
        foreach ($no->VALUE ?? [] as $v) {
            if (($t = self::texto($v)) !== null) {
                $vals[] = $t;
            }
        }

        return $vals === [] ? null : implode('; ', $vals);
    }
}
