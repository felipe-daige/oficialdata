<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\Concerns\RelacaoProcessualCompleta;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * TRF5 — Processos por parte (`tribunal/trf5/processo`). Lista os processos da 5ª Região
 * (AL/CE/PB/PE/RN/SE) em que o CPF/CNPJ figura como parte. Chamada única, por documento.
 *
 * Shape (doc pública InfoSimples, 2026-07-25, custo R$ 0,00): `data[0]` traz
 * `lista_processos_encontrados[]` (a RELAÇÃO — `processo`, `classe`, `partes`, `ultimo_movimento`,
 * `datahora_movimento`) e `primeiro_processo_listado{}` (drill do 1º item, fora do resumo). Sem
 * `total` e sem paginação: `count()` é a contagem honesta.
 *
 * Gated por `advocacia.fontes_publicas_liberadas` (ver `Trf2ProcessosFonte`). Params extras da doc
 * (`oab_uf`, `originario`, `parte_advogado`) não são enviados no MVP — o cpf/cnpj é a chave de
 * busca. Nenhum foi marcado obrigatório; 606 fica pro smoke, com a fonte ainda fechada.
 */
class Trf5ProcessosFonte extends FonteListaInfoSimples
{
    use RelacaoProcessualCompleta;

    public function chave(): string
    {
        return 'trf5_processos';
    }

    public function slug(): string
    {
        return 'tribunal/trf5/processo';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.trf5_processos', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['lista_processos_encontrados'];
    }

    protected function camposResumo(): array
    {
        return ['processo', 'classe', 'partes', 'ultimo_movimento', 'datahora_movimento'];
    }
}
