<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\Concerns\AdotaComprovanteOficialCgu;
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
    use AdotaComprovanteOficialCgu;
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

    /**
     * De onde vem HOJE. Flip STAGED reversível sem deploy: `infosimples` (a revenda, default) até
     * o caminho nativo estar provado, então `CONSULTAS_CEAF_PROVIDER=portal_transparencia` — mesmo
     * padrão das outras 4 fontes da família (`docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md` §6).
     */
    public function provider(): string
    {
        return (string) config('consultas.ceaf_provider', 'infosimples');
    }

    /** Preserva o gate extra `validadaParaPublico()` nas DUAS pontas (fonte inteiramente nova). */
    public function pronta(): bool
    {
        if ($this->provider() === 'portal_transparencia') {
            $temChave = trim((string) config('consultas.providers.portal_transparencia.api_key', '')) !== '';

            return $temChave && $this->validadaParaPublico();
        }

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
     * Ramo nativo: a API da CGU entrega 1 item = 1 punição (`data[]` do topo), não um `data[0]`
     * com `sancoes[]` de escalares — mesmo caso de CEPIM/leniência (`SancaoPortalTransparencia`
     * fica inerte). Confirmado no recon de 2026-09-04 (15 itens reais, sem CPF de terceiro).
     */
    protected function relacaoNoTopo(): bool
    {
        return $this->provider() === 'portal_transparencia';
    }

    protected function tetoRegistrosOrigem(): ?int
    {
        return $this->provider() === 'portal_transparencia'
            ? (int) config('consultas.providers.portal_transparencia.max_registros', 2000)
            : null;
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
     * Colunas do comprovante SINTÉTICO — a rede de segurança para quando o print da origem
     * (`AdotaComprovanteOficialCgu` + `ComprovanteOficialCgu`) não sai e o job monta o PDF a partir
     * do bloco já normalizado. As chaves espelham o registro que `SancaoPortalTransparencia` monta:
     * a relação vem como lista de escalares (vira `descricao`) e o que qualifica a expulsão é o
     * contexto do `data[0]`.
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
