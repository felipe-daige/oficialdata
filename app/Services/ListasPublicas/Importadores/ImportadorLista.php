<?php

namespace App\Services\ListasPublicas\Importadores;

/**
 * Lê os arquivos baixados de UMA lista e devolve as linhas da base local.
 *
 * Cada linha é um nome pesquisável: `origem_id` agrupa as variantes do mesmo registro (nome
 * principal e apelidos), `documento` só existe onde a origem publica CPF/CNPJ completo, e
 * `dados` é o que vai ao resultado, já com as chaves que a fonte espera da revenda.
 */
interface ImportadorLista
{
    /** Chave da lista (`ofac`, `onu`, `icij`, `mte_escravo`, `pep`, `ue`, `uk`). */
    public function lista(): string;

    /**
     * @param  array<string,string>  $arquivos  nome do arquivo da origem => caminho local
     * @return iterable<array{origem_id:string, nome:string, documento:?string, dados:array<string,mixed>}>
     */
    public function linhas(array $arquivos): iterable;

    /**
     * Versão legível da origem (data de publicação), ou null se o arquivo não diz.
     *
     * @param  array<string,string>  $arquivos
     */
    public function versao(array $arquivos): ?string;
}
