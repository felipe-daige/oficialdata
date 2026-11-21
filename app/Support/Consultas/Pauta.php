<?php

namespace App\Support\Consultas;

/**
 * Intenção de negócio ("avaliar um futuro sócio") como sequência ORDENADA de chaves de pergunta.
 * A chave pode levar o token `{uf}`, resolvido por `CatalogoPautas::resolver()`.
 */
final readonly class Pauta
{
    /**
     * @param  list<string>  $perguntas  chaves na ordem curada, com o token `{uf}` cru
     * @param  ?string  $tipoPessoa  `PF|PJ` quando só serve a um tipo de alvo; null serve aos dois
     */
    public function __construct(
        public string $chave,
        public string $rotulo,
        public string $texto,
        public array $perguntas,
        public ?string $tipoPessoa = null,
    ) {}
}
