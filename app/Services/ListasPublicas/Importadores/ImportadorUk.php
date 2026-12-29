<?php

namespace App\Services\ListasPublicas\Importadores;

use SimpleXMLElement;
use XMLReader;

/**
 * UK Sanctions List (FCDO). Cada `Designation` é um registro; o nome é a junção de `Name1` a `Name6`
 * e o principal é o primeiro "Primary Name" (a origem varia a caixa). Navios ficam fora e os nomes
 * em escrita não latina (`NonLatinNames`) são ignorados.
 */
class ImportadorUk implements ImportadorLista
{
    use LeSancoesEmXml;

    public function lista(): string
    {
        return 'uk';
    }

    public function versao(array $arquivos): ?string
    {
        $r = new XMLReader;

        if (! $r->open($arquivos['uk.xml'])) {
            return null;
        }

        try {
            while ($r->read()) {
                if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'DateGenerated') {
                    return self::data($r->readString());
                }
            }
        } finally {
            $r->close();
        }

        return null;
    }

    public function linhas(array $arquivos): iterable
    {
        foreach ($this->registros($arquivos['uk.xml'], 'Designation') as $no) {
            $id = trim((string) $no->UniqueID);
            $tipo = trim((string) $no->IndividualEntityShip);
            $nomes = $this->nomes($no);

            if ($id === '' || $tipo === 'Ship' || $nomes === []) {
                continue;
            }

            yield from $this->linhasDoRegistro($id, $nomes, [
                'tipo' => $tipo === 'Individual' ? 'Pessoa' : 'Empresa',
                'nome_principal' => $nomes[0],
                'referencia' => $id,
                'programa' => trim((string) $no->RegimeName) ?: null,
                'data_inclusao' => self::data((string) $no->DateDesignated),
                'apelidos' => implode('; ', array_slice($nomes, 1)) ?: null,
                'medidas' => trim((string) $no->SanctionsImposed) ?: null,
            ]);
        }
    }

    /** @return list<string> nomes utilizáveis, o principal primeiro */
    private function nomes(SimpleXMLElement $no): array
    {
        $principais = $demais = [];

        foreach ($no->Names->Name ?? [] as $n) {
            $partes = [];
            for ($i = 1; $i <= 6; $i++) {
                $partes[] = trim((string) $n->{"Name{$i}"});
            }
            $nome = implode(' ', array_filter($partes));

            if (strcasecmp(trim((string) $n->NameType), 'Primary Name') === 0) {
                $principais[] = $nome;
            } else {
                $demais[] = $nome;
            }
        }

        return $this->nomesLatinos([...$principais, ...$demais]);
    }

    /** `dd/mm/aaaa` para `aaaa-mm-dd`; o resto vira null. */
    private static function data(string $v): ?string
    {
        return preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', trim($v), $m) ? "{$m[3]}-{$m[2]}-{$m[1]}" : null;
    }
}
