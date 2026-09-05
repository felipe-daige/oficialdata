<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\Concerns\RelacaoProcessualCompleta;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * TRF2 — Processos por parte no eproc (`tribunal/trf2/processo-eproc`). Lista os processos da 2ª
 * Região (RJ/ES) em que o CPF/CNPJ figura como parte. Chamada única, indexada por documento — não
 * é drill-down por número (≠ `trt/processo`, que exige `grau`+`numero_processo`).
 *
 * Por que eproc e não `tribunal/trf2/processo`: são acervos DIFERENTES. O eproc é o sistema
 * eletrônico atual (onde nasce o processo federal novo); o `/processo` genérico bate no acervo
 * antigo (Apolo). 1 chamada não enxerga a outra — cobertura total exigiria as duas fontes (custo
 * dobrado). Sem demanda (ver spec §0.4/D2), ficamos só com o eproc, que é o mais relevante hoje.
 *
 * Shape (doc pública InfoSimples, 2026-07-25, custo R$ 0,00): `data[0]` traz `processos_lista[]`
 * (a RELAÇÃO — `numero_processo`, `autor`, `reu`, `assunto`, `ultimo_evento`) e o drill do 1º
 * processo (31 campos: `situacao`, `relator`, `orgao_julgador`, `eventos`...), fora do resumo.
 * Sem `total` e sem paginação: a lista já vem inteira, então `count()` é a contagem honesta
 * (D1/undercount é específico do TJSP, que pagina 25/página).
 *
 * Gated: `pronta()` só libera quando a chave entra em `advocacia.fontes_publicas_liberadas`
 * (vitrine em manutenção, zero cobrança) — o smoke pago confirma params obrigatórios e o
 * `header.price` real antes de abrir. A doc pública não marca obrigatórios; enviamos só o
 * cpf/cnpj (chave natural de busca) — risco de 606 fica pro smoke, com a fonte ainda fechada.
 */
class Trf2ProcessosFonte extends FonteListaInfoSimples
{
    use RelacaoProcessualCompleta;

    public function chave(): string
    {
        return 'trf2_processos';
    }

    public function slug(): string
    {
        return 'tribunal/trf2/processo-eproc';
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
        return (float) config('consultas.fontes.trf2_processos', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['processos_lista'];
    }

    protected function camposResumo(): array
    {
        return ['numero_processo', 'autor', 'reu', 'assunto', 'ultimo_evento'];
    }
}
