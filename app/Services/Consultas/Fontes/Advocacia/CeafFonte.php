<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\Concerns\SancaoPortalTransparencia;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * Portal da Transparência — CEAF (Cadastro de Expulsões da Administração Federal).
 *
 * Demissões, cassações de aposentadoria e destituições de servidor federal. É o par avulso da
 * `cgu/cnc-tipo2` (agentes públicos), que consolida CGU-PAD/ePAD/Banco de Sanções em certidão.
 *
 * PF-only por natureza da base: expulsão recai sobre servidor, nunca sobre CNPJ. Não é gate
 * nosso — é o que a base cadastra. Por isso `aceitaPessoa()` é fixo e NÃO usa
 * `tiposPessoaComPfValidado()`, que serve para fonte PJ ganhando ramo PF.
 *
 * Smoke de 2026-07-29: `612` billable (R$ 0,24) com comprovante — caminho NEGATIVO provado, param
 * `cpf` certo. A primeira tentativa devolveu `600` ("erro inesperado") NÃO billable e a repetição
 * passou: `600` é instabilidade, e o auto-retry já cobre. Shape do POSITIVO vem por analogia da
 * irmã `leniencia` (`200` lido no mesmo dia); se falhar, `relacaoAusente()` dá INDETERMINADO.
 */
class CeafFonte extends FonteListaInfoSimples implements FonteSemComprovanteDaOrigem
{
    use SancaoPortalTransparencia;

    public function chave(): string
    {
        return 'ceaf';
    }

    public function slug(): string
    {
        return 'portal-transparencia/ceaf';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.ceaf', 1.00);
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    /** `sancoes` primeiro: é a chave que o `200` da irmã `leniencia` confirmou. O resto é hedge. */
    protected function chavesLista(): array
    {
        return ['sancoes', 'expulsoes', 'punicoes', 'registros', 'ocorrencias'];
    }

    /**
     * Vazio de propósito: a relação da família vem como lista de escalares e o que qualifica o
     * registro chega no nível do `data[0]` — `SancaoPortalTransparencia` faz o merge. Filtrar por
     * nome de campo aqui devolveria registro vazio.
     */
    protected function camposResumo(): array
    {
        return [];
    }

    /**
     * Rede de segurança, e não substituto do `site_receipt`: hoje esta é a única das cinco fontes
     * da CGU que segue na revenda (não tem `provider()`), então o documento normalmente vem da
     * própria InfoSimples e o comprovante sintético nem chega a ser gerado — o job só o monta
     * quando `comprovante` está vazio.
     *
     * Ela é a irmã que ficou de fora quando as outras quatro migraram, e sem isto o dia em que o
     * `site_receipt` faltar (ou em que a chave virar `portal_transparencia`) é o dia em que uma
     * consulta paga sai sem papel nenhum — exatamente o que o contrato existe para impedir.
     *
     * As chaves espelham o registro que `SancaoPortalTransparencia` monta: a relação vem como
     * lista de escalares (vira `descricao`) e o que qualifica a expulsão é o contexto do `data[0]`.
     */
    public function colunasComprovante(): array
    {
        return [
            'descricao' => 'Penalidade',
            'orgao_sancionador' => 'Órgão',
            'motivo' => 'Motivo',
            'uf' => 'UF',
            'convenio' => 'Convênio',
        ];
    }
}
