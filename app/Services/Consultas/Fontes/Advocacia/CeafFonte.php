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
    /**
     * Carrega o caminho do PDF que o RPA imprimiu do portal até o bloco, para o
     * `ProcessarConsultaJob` adotá-lo. Sem isto o arquivo é gravado no volume e ninguém o reclama.
     *
     * @param  array<string,mixed>  $raw
     * @return array<string,mixed>
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $out = parent::normalizar($raw, $status);

        $arquivo = $raw['arquivo_rpa'] ?? null;

        if (is_string($arquivo) && trim($arquivo) !== '' && isset($out[$this->chave()])) {
            $out[$this->chave()]['arquivo_rpa'] = trim($arquivo);
        }

        return $out;
    }

    /**
     * Onde o contêiner de RPA deixou a página de detalhe do Portal da Transparência impressa,
     * relativo a `storage/app` (começa em `rpa/`). O job adota o arquivo e ele VENCE o comprovante
     * sintético — é a peça da origem, não a nossa.
     *
     * `null` no ramo InfoSimples (lá o documento vem no `site_receipt`) e no desfecho Negativo,
     * onde a origem não tem página que afirme a ausência. Ver `ComprovanteOficialCgu`.
     */
    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }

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
