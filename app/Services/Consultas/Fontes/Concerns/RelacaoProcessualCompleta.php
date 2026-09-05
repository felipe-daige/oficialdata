<?php

namespace App\Services\Consultas\Fontes\Concerns;

/**
 * Fontes PROCESSUAIS (trf2/trf5/tse — "quantos/quais processos a parte tem") devolvem a relação
 * INTEIRA numa chamada, sem paginação (descoberta 2026-07-26, doc pública + painel). Diferente das
 * listas de sanção (CEIS/CNEP), que raramente passam de 20, aqui a relação de números não pode ser
 * truncada no default 20 do FonteListaInfoSimples. `total_registros` segue honesto (não afetado por
 * este teto); o corte é só na relação persistida/exibida.
 *
 * Também vale para relações NÃO processuais que a origem devolve inteiras numa chamada — caso da
 * dívida ativa PGE-SP (`cdas_lista`), onde devedor contumaz de ICMS passa de 20 CDAs.
 *
 * Ver docs/verticais/advocacia/expansao-endpoints-sp-brasil.md.
 */
trait RelacaoProcessualCompleta
{
    protected function maxRegistros(): int
    {
        return (int) config('consultas.lista_max_registros_processual', 200);
    }
}
