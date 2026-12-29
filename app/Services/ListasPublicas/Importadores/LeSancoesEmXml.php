<?php

namespace App\Services\ListasPublicas\Importadores;

use RuntimeException;
use SimpleXMLElement;
use XMLReader;

/** O que as listas de sanções em XML (UE e Reino Unido) têm em comum. */
trait LeSancoesEmXml
{
    /**
     * Cada `$elemento` do arquivo, lido em fluxo. O `XMLReader` só avisa que o XML veio cortado ao
     * chegar no fim, sem lançar: por isso o erro fatal é conferido depois do último registro.
     *
     * @return \Generator<int, SimpleXMLElement>
     */
    private function registros(string $arquivo, string $elemento): \Generator
    {
        $r = new XMLReader;

        if (! $r->open($arquivo)) {
            throw new RuntimeException("Não abriu o XML da lista {$this->lista()}.");
        }

        $antes = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            while ($r->read()) {
                if ($r->nodeType === XMLReader::ELEMENT && $r->localName === $elemento) {
                    // Registro cortado dá XML vazio ou inválido.
                    $xml = $r->readOuterXml();
                    $no = $xml === '' ? false : simplexml_load_string($xml);

                    if ($no === false) {
                        throw $this->xmlCortado();
                    }

                    yield $no;
                }
            }

            if (libxml_get_last_error() !== false && libxml_get_last_error()->level === LIBXML_ERR_FATAL) {
                throw $this->xmlCortado();
            }
        } finally {
            $r->close();
            libxml_clear_errors();
            libxml_use_internal_errors($antes);
        }
    }

    private function xmlCortado(): RuntimeException
    {
        return new RuntimeException("O XML da lista {$this->lista()} veio cortado ou inválido.");
    }

    /**
     * Data de geração do arquivo: `$ler` recebe o leitor parado no primeiro `$elemento`.
     *
     * @param  callable(XMLReader): ?string  $ler
     */
    private function versaoNoElemento(string $arquivo, string $elemento, callable $ler): ?string
    {
        $r = new XMLReader;

        if (! $r->open($arquivo)) {
            return null;
        }

        try {
            while ($r->read()) {
                if ($r->nodeType === XMLReader::ELEMENT && $r->localName === $elemento) {
                    return $ler($r);
                }
            }
        } finally {
            $r->close();
        }

        return null;
    }

    /**
     * Nomes que a busca consegue achar, sem repetição. O teste é no texto original: a transliteração
     * faria cirílico e árabe passarem por letra latina.
     *
     * @param  list<string>  $nomes
     * @return list<string>
     */
    private function nomesLatinos(array $nomes): array
    {
        return array_values(array_unique(array_filter(
            array_map('trim', $nomes),
            fn (string $n) => preg_match('/\p{Latin}/u', $n) === 1,
        )));
    }

    /**
     * Uma linha por nome do mesmo registro; o primeiro é o principal.
     *
     * @param  list<string>  $nomes  saída de {@see self::nomesLatinos()}
     * @param  array<string,mixed>  $dados
     * @return \Generator<int, array{origem_id:string, nome:string, documento:?string, dados:array<string,mixed>}>
     */
    private function linhasDoRegistro(string $id, array $nomes, array $dados): \Generator
    {
        foreach ($nomes as $nome) {
            yield ['origem_id' => $id, 'nome' => $nome, 'documento' => null, 'dados' => $dados];
        }
    }
}
