<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * Protesto de dívida ativa ESTADUAL de Minas Gerais (SEFAZ/MG).
 *
 * ⚠️ **Não confundir com protesto de cartório.** `cenprot_sp_protestos` e `ieptb/protestos` leem as
 * centrais de cartório; aqui quem protestou é a **Fazenda de Minas Gerais**, e o título é um PTA
 * (Processo Tributário Administrativo). São passivos diferentes: um alvo pode estar limpo numa base
 * e não na outra, e o card precisa dizer qual das duas foi consultada.
 *
 * Contrato colado do painel em 2026-08-23 (`docs/provedores/infosimples/README.md` §4.11):
 * `cnpj` | `cpf` | `ie`, mais `pta` opcional. `data[0]`: `lista_protestos[]{pta, tipo_tributo,
 * responsabilidade}` + `protesto_detalhes{}` + `pta` + `site_receipt`.
 *
 * 🔴 **`protesto_detalhes` pertence a UM protesto só** — o primeiro, quando `pta` não é informado
 * ("caso não seja informado, será retornado o primeiro protesto encontrado"). É a mesma armadilha
 * do `cvm_processo_administrativo` e do `trf5_processos`: a RELAÇÃO é completa, o DRILL não. Por
 * isso o resumo persiste a relação inteira e o detalhe fica fora — atribuí-lo ao conjunto diria
 * que todos os protestos têm o valor e o vencimento daquele único.
 */
class SefazMgProtestoFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'sefaz_mg_protesto';
    }

    public function slug(): string
    {
        return 'sefaz/mg/protesto';
    }

    /**
     * `infosimples` (a revenda) ou `siare_mg` (a consulta pública do SIARE, R$ 0), trocado por
     * `consultas.sefaz_mg_protesto_provider`. As duas entregam o mesmo envelope.
     */
    public function provider(): string
    {
        return (string) config('consultas.sefaz_mg_protesto_provider', 'infosimples');
    }

    /** No caminho próprio não há token de revenda a exigir — só a liberação ao público. */
    public function pronta(): bool
    {
        if ($this->provider() === 'siare_mg') {
            return $this->validadaParaPublico();
        }

        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.sefaz_mg_protesto', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['lista_protestos'];
    }

    protected function camposResumo(): array
    {
        return ['pta', 'tipo_tributo', 'responsabilidade'];
    }

    /**
     * O `pta` de topo vem preenchido mesmo quando a origem devolve um único protesto sem a relação
     * — é prova de que o bloco foi respondido, e evita que esse caso vire INDETERMINADO.
     */
    protected function chavesSinalRelacao(): array
    {
        return ['pta', 'protesto_detalhes'];
    }
}
