<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\Concerns\RelacaoProcessualCompleta;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * TSE/PJe — Processos por parte (`tribunal/tse/pje`). Lista os processos eleitorais no PJe do
 * Tribunal Superior Eleitoral em que o CPF/CNPJ figura como parte. Chamada única, por documento.
 *
 * Shape (doc pública InfoSimples, 2026-07-25, custo R$ 0,00): `data[0]` traz `processos[]`
 * (`numero_processo`, `classe_judicial`, `assunto_principal`, `partes`, `uf`, `instancia`,
 * `data_hora_ultimo_movimento`, `normalizado_numero_processo`, `detalhes_ambas_instancias`).
 * Sem `total` e sem paginação documentada: `count()` é a contagem honesta.
 *
 * Gated por `advocacia.fontes_publicas_liberadas` (ver `Trf2ProcessosFonte`). Todos os params da
 * doc são opcionais; enviamos só o cpf/cnpj (chave de busca), demais filtros (uf, ano_eleicao,
 * classe_judicial...) ficam para uma iteração futura se o resultado vier largo demais.
 *
 * ⚠️ RESTRITO: o painel marca `tribunal/tse/pje` como serviço "Restrito" — pode exigir habilitação
 * especial do token InfoSimples. Confirmar disponibilidade no contrato ANTES do smoke; a falha
 * provável é de autorização, não de param. Preço adicional R$ 0,06 (mais caro que os R$ 0,04 dos
 * TRFs). Shape `processos[]` veio da doc pública — NÃO confirmado no painel (resposta não colada).
 */
class TseProcessosFonte extends FonteListaInfoSimples
{
    use RelacaoProcessualCompleta;

    public function chave(): string
    {
        return 'tse_processos';
    }

    public function slug(): string
    {
        return 'tribunal/tse/pje';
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
        return (float) config('consultas.fontes.tse_processos', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['processos'];
    }

    protected function camposResumo(): array
    {
        return [
            'numero_processo', 'classe_judicial', 'assunto_principal',
            'instancia', 'uf', 'data_hora_ultimo_movimento',
        ];
    }
}
