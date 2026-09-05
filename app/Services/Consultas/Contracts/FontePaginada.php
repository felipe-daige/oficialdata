<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte cuja origem devolve a resposta em PÁGINAS, e não inteira numa chamada — hoje TJSP
 * (25 processos por página) e SIGEF (10 parcelas por página, até a página 5). Interface ortogonal a `Fonte`, como `FonteDuasEtapas` e
 * `FonteEntregaEmail`: quem a implementa aceita ser expandida sob demanda pelo
 * `ExpansaoPaginasService` (docs/plataforma/camada-consultas/paginacao-sob-demanda.md).
 *
 * Contrato que a implementadora assume:
 *
 * - `params()` honra `$alvo['pagina']` (default 1) — é assim que o motor pede a página N;
 * - o bloco normalizado expõe `pagina_atual`, `total_paginas` e `tem_mais_paginas`;
 * - a fonte preserva a semântica documentada de `total_registros` ao mesclar (TJSP = coletados;
 *   SIGEF = total informado pela origem, com `total_recebidos` separado).
 *
 * O lote normal jamais busca além da página 1: cada página é uma chamada cobrada, e só o usuário
 * autoriza gastar mais — depois de ver o preço exato, que só existe quando `total_paginas` chega.
 */
interface FontePaginada
{
    /** Quantos registros a origem entrega por página. */
    public function paginasPorChamada(): int;

    public function itemPaginadoSingular(): string;

    public function itemPaginadoPlural(): string;

    /** Última página que a API aceita consultar; null quando não existe teto próprio da origem. */
    public function paginaMaximaConsultavel(): ?int;

    /**
     * Mescla uma página normalizada no bloco persistido e devolve o bloco pronto para salvar.
     * A fonte conhece a chave da coleção, a identidade de deduplicação e a mensagem correta.
     *
     * @param  array<string,mixed>  $bloco
     * @param  array<string,mixed>  $novo
     * @return array<string,mixed>
     */
    public function mesclarPagina(array $bloco, array $novo, int $pagina): array;
}
