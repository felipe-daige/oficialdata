<?php

namespace App\Services\ListasPublicas\Importadores;

use XMLReader;

/**
 * Lista consolidada de sanções financeiras da União Europeia (XML completo, formato 1.1).
 *
 * Cada `sanctionEntity` é um registro e cada `nameAlias` um nome pesquisável dele. O primeiro nome
 * utilizável é o principal. Programa e data vêm do primeiro `regulation` da entidade.
 */
class ImportadorUe implements ImportadorLista
{
    use LeSancoesEmXml;

    public function lista(): string
    {
        return 'ue';
    }

    public function versao(array $arquivos): ?string
    {
        $r = new XMLReader;

        if (! $r->open($arquivos['ue.xml'])) {
            return null;
        }

        try {
            while ($r->read()) {
                if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'export') {
                    $data = (string) $r->getAttribute('generationDate');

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
        foreach ($this->registros($arquivos['ue.xml'], 'sanctionEntity') as $no) {
            $id = trim((string) $no['logicalId']);

            $nomes = [];
            foreach ($no->nameAlias as $alias) {
                $nomes[] = (string) $alias['wholeName'];
            }
            $nomes = $this->nomesLatinos($nomes);

            if ($id === '' || $nomes === []) {
                continue;
            }

            yield from $this->linhasDoRegistro($id, $nomes, [
                'tipo' => (string) $no->subjectType['code'] === 'person' ? 'Pessoa' : 'Empresa',
                'nome_principal' => $nomes[0],
                'referencia' => (string) $no['euReferenceNumber'] ?: null,
                'programa' => (string) $no->regulation['programme'] ?: null,
                'data_inclusao' => (string) $no->regulation['publicationDate'] ?: null,
                'apelidos' => implode('; ', array_slice($nomes, 1)) ?: null,
            ]);
        }
    }
}
