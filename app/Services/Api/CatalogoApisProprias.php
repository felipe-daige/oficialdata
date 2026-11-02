<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoApi;

/**
 * Registro das APIs PRÓPRIAS — as que integramos direto na origem, com a nossa conta e o nosso
 * saldo. É o que o marketplace da área logada mostra.
 *
 * 🔴 **Fonte revendida não entra aqui.** 83 das 93 fontes do catálogo são InfoSimples por baixo:
 * expor aquilo como "nossa API" é vender intermediação no contrato de outro, e o cliente compara e
 * vai direto. O marketplace lista o que tem margem e o que a gente controla ponta a ponta.
 *
 * ⚠️ **O critério é a OPERAÇÃO, não o transporte** — decidido em 2026-08-31, ao publicar as duas do
 * RI Digital ({@see EspecificacaoRegistradoresMatricula}, {@see EspecificacaoRegistradoresCertidao}),
 * que falam com a InfoSimples por baixo e ainda assim entram. A diferença delas para as 83: o
 * emolumento sai da NOSSA conta pré-paga no portal, o bloqueio de duplicata é da nossa conta PJ, o
 * PDF é arquivado por nós antes de a URL da origem expirar em 7 dias, o timeout ambíguo é
 * reconciliado pelo nosso motor e a espera de horas úteis é acompanhada pela nossa fila. Quem
 * comprasse o slug direto teria de montar tudo isso. O teste continua sendo o mesmo: **um cliente
 * consegue trocar a nossa base URL pela do provedor e obter o mesmo resultado?** Se sim, é revenda
 * e fica de fora.
 *
 * API nova = uma classe implementando `EspecificacaoApi` + uma linha em `ESPECIFICACOES`.
 *
 * 🔴 **Registrar aqui publica o CARD, não o endpoint.** Quem abre a porta é `integravel()`, que
 * nasce `false` em `EspecificacaoApiBase`: as rotas de consulta são genéricas
 * (`/v1/consultas/{slug}`), então este catálogo É o roteador, e antes dessa separação uma linha
 * acrescentada aqui ligava a COBRANÇA junto com o card. Card em prospecção responde 404.
 */
class CatalogoApisProprias
{
    /**
     * @var list<class-string<EspecificacaoApi>>
     *
     * 🔴 Ordem = ordem de leitura da doc, não de venda. Quem ordena o marketplace é `estado()`,
     * na view. Aqui as APIs ficam agrupadas por natureza para que uma família (as duas do TJMG,
     * as duas ambientais, as cinco investigativas) não se espalhe pelo arquivo.
     */
    private const ESPECIFICACOES = [
        // Repasse de emolumento de cartório. As três do registro de imóveis encadeiam: a Pesquisa
        // Prévia acha o imóvel pelo CPF/CNPJ e devolve matrícula+cartório, que são exatamente os
        // campos que as duas seguintes exigem.
        EspecificacaoPesquisaPreviaBens::class,
        EspecificacaoRegistradoresMatricula::class,
        EspecificacaoRegistradoresCertidao::class,

        // Certidões: origem gratuita, o preço paga a automação e o arquivamento.
        EspecificacaoCertidaoTjmgCivel::class,
        EspecificacaoCertidaoTjmgCriminal::class,
        EspecificacaoCndt::class,
        EspecificacaoCndEstadualDiretaMg::class,
        EspecificacaoCndEstadual::class,
        EspecificacaoCndMunicipalDireta::class,

        // Ambiental: leitura estruturada de portal público, sem documento emitido.
        EspecificacaoCetesbLicenciamento::class,
        EspecificacaoCetesbAreasContaminadas::class,
        EspecificacaoSiamProcessos::class,

        // Rural: SICAR lido por nós (2026-10-20). `integravel()` de cada uma segue o provider da
        // fonte — voltar à revenda fecha a porta.
        EspecificacaoCarImovel::class,
        EspecificacaoCarDemonstrativo::class,

        // Processual: leitura direta do e-SAJ público, sem provedor. Uma por tribunal E por grau —
        // acervos distintos, com smoke próprio (ver `EspecificacaoEsajProcessos`).
        EspecificacaoProcessosTjgo::class,
        EspecificacaoProcessosTjspPrimeiroGrau::class,
        EspecificacaoProcessosTjspSegundoGrau::class,
        EspecificacaoProcessosTjalPrimeiroGrau::class,
        EspecificacaoProcessosTjcePrimeiroGrau::class,
        EspecificacaoProcessosTjacPrimeiroGrau::class,
        EspecificacaoProcessosTjamPrimeiroGrau::class,

        // Base nossa, sem origem externa no caminho.
        EspecificacaoParticipacaoSocietaria::class,

        // Investigativas (ponte de Telegram). Todas sensíveis: `finalidade` obrigatória.
        EspecificacaoInvestigativaCpf::class,
        EspecificacaoBuscaCpfPorNome::class,
        EspecificacaoTitularTelefone::class,
        EspecificacaoTitularEmail::class,
        EspecificacaoConfirmacaoVeicular::class,
    ];

    /** @var array<string, EspecificacaoApi>|null */
    private ?array $memo = null;

    /** Todas as specs, indexadas por slug. @return array<string, EspecificacaoApi> */
    public function todas(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        $out = [];
        foreach (self::ESPECIFICACOES as $classe) {
            /** @var EspecificacaoApi $spec */
            $spec = app($classe);
            $out[$spec->slug()] = $spec;
        }

        return $this->memo = $out;
    }

    /** Specs divulgáveis sem login; o catálogo interno e as rotas de execução permanecem intactos. */
    public function publicas(): array
    {
        return array_filter($this->todas(), fn (EspecificacaoApi $spec) => $spec->chaveFonte() === null || \App\Support\EsferaFonte::publicavel($spec->chaveFonte()));
    }

    public function porSlug(string $slug): ?EspecificacaoApi
    {
        return $this->todas()[$slug] ?? null;
    }

    /**
     * A rota `/v1/consultas/{slug}` existe? Aberta a todos (`integravel()`) ou só a admin
     * (`EspecificacaoApiBase::somenteAdmin()`, 2026-10-16: API em teste interno). Lido pelo
     * `routes/api_publica.php` — a rota precisa existir para a conta de admin testar.
     */
    public function roteavel(EspecificacaoApi $spec): bool
    {
        return $spec->integravel() || $this->somenteAdmin($spec);
    }

    /** Esta conta pode chamar a API? Fora de admin, API `somenteAdmin` é "em breve" e responde 404. */
    public function abertaPara(EspecificacaoApi $spec, ?\App\Models\Account $conta): bool
    {
        return $spec->integravel()
            || ($this->somenteAdmin($spec) && (bool) ($conta?->owner?->is_admin ?? false));
    }

    private function somenteAdmin(EspecificacaoApi $spec): bool
    {
        return $spec instanceof EspecificacaoApiBase && $spec->somenteAdmin();
    }
}
