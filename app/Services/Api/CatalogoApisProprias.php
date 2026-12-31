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
        EspecificacaoRegistradoresCadeiaDominial::class,
        // RI Digital além das três (30/11/2026): em breve é card e documentação, sem endpoint (`EspecificacaoOnrEmBreve`).
        // A nacional (05/12/2026), o monitor (06/12/2026) e o e-Protocolo (07/12/2026) já têm rotas próprias.
        EspecificacaoPesquisaQualificada::class,
        EspecificacaoMonitorRegistral::class,
        EspecificacaoProtocoloEletronico::class,
        EspecificacaoPesquisaPreviaNacional::class,
        EspecificacaoIndisponibilidadeBens::class,

        // Certidões: origem gratuita, o preço paga a automação e o arquivamento.
        EspecificacaoCertidaoTjmgCivel::class,
        EspecificacaoCertidaoTjmgCriminal::class,
        EspecificacaoCndt::class,
        // CND Federal pelo robô da Receita (23/12/2026), nunca pela revenda.
        EspecificacaoCndFederal::class,
        EspecificacaoCndMunicipalDireta::class,
        // Certidão de IPTU do imóvel (28/11/2026): a GERAL, canônica da chave. Os endpoints por
        // cidade saem do mapa de cidades em `especificacoes()`.
        EspecificacaoCertidaoIptu::class,

        // CND estadual: a UNIFICADA primeiro (a UF é parâmetro dela) e depois um endpoint por UF,
        // todos sobre a MESMA chave `cnd_estadual`. 🔴 A ordem importa aqui, e não é estética: a
        // unificada é a spec CANÔNICA da chave (`canonicaDaFonte()`), e é ela que os sete mapas de
        // chave → slug devem encontrar. Desenho da família, derivação de `integravel()` e por que
        // dez UFs ficam de fora: `EspecificacaoCndEstadualPorUfBase`.
        EspecificacaoCndEstadual::class,
        EspecificacaoCndEstadualDiretaMg::class,
        EspecificacaoCndEstadualRs::class,
        EspecificacaoCndEstadualAl::class,
        EspecificacaoCndEstadualAm::class,
        EspecificacaoCndEstadualAp::class,
        EspecificacaoCndEstadualBa::class,
        EspecificacaoCndEstadualCe::class,
        EspecificacaoCndEstadualDf::class,
        EspecificacaoCndEstadualGo::class,
        EspecificacaoCndEstadualMa::class,
        EspecificacaoCndEstadualMs::class,
        EspecificacaoCndEstadualMt::class,
        EspecificacaoCndEstadualPb::class,
        EspecificacaoCndEstadualRr::class,
        EspecificacaoCndEstadualSc::class,
        EspecificacaoCndEstadualSe::class,
        EspecificacaoCndEstadualSp::class,

        // 🔴 As DEZ UFs sem caminho nosso, abertas em 10/11/2026 por decisão do Felipe, pela
        // REVENDA e na faixa de revenda (R$ 0,66 / R$ 0,39). É exceção explícita a duas regras
        // desta casa — a de que fonte revendida não entra no catálogo e a de que a API própria
        // nunca executa o provider herdado. Ver `EspecificacaoCndEstadualRevendaPorUfBase`.
        EspecificacaoCndEstadualAc::class,
        EspecificacaoCndEstadualEs::class,
        EspecificacaoCndEstadualPa::class,
        EspecificacaoCndEstadualPr::class,
        EspecificacaoCndEstadualPe::class,
        EspecificacaoCndEstadualPi::class,
        EspecificacaoCndEstadualRj::class,
        EspecificacaoCndEstadualRn::class,
        EspecificacaoCndEstadualRo::class,
        EspecificacaoCndEstadualTo::class,

        // Ambiental: leitura estruturada de portal público, sem documento emitido.
        EspecificacaoCetesbLicenciamento::class,
        EspecificacaoCetesbAreasContaminadas::class,
        // AVCB pelo endereço do imóvel (07/12/2026): fechada até a prova real.
        EspecificacaoAvcbImovel::class,
        // Situação fiscal do imóvel (07/12/2026): fechada até a prova real.
        EspecificacaoSituacaoFiscalImovel::class,
        // CIB do imóvel (22/12/2026): aberta depois da prova real do atendente.
        EspecificacaoCibImovel::class,
        EspecificacaoSiamProcessos::class,

        // KYC de empresa (23/12/2026): multi-fonte, só admin até o smoke pago.
        EspecificacaoKycEmpresa::class,

        // Rural: SICAR lido por nós (2026-10-20). `integravel()` de cada uma segue o provider da
        // fonte — voltar à revenda fecha a porta.
        EspecificacaoCarImovel::class,
        EspecificacaoCarDemonstrativo::class,

        // Processual: leitura direta do e-SAJ público, sem provedor. Uma por tribunal E por grau —
        // acervos distintos, com smoke próprio (ver `EspecificacaoEsajProcessos`).
        EspecificacaoProcessosTjgoPrimeiroGrau::class,
        EspecificacaoProcessosTjgoSegundoGrau::class,
        EspecificacaoProcessosTjspPrimeiroGrau::class,
        EspecificacaoProcessosTjspSegundoGrau::class,
        // eproc do TJSP por CPF/CNPJ, uma por grau (01/12/2026): o número continua nas duas de cima.
        EspecificacaoProcessosTjspEprocPrimeiroGrau::class,
        EspecificacaoProcessosTjspEprocSegundoGrau::class,
        EspecificacaoProcessosTjalPrimeiroGrau::class,
        EspecificacaoProcessosTjcePrimeiroGrau::class,
        EspecificacaoProcessosTjacPrimeiroGrau::class,
        EspecificacaoProcessosTjamPrimeiroGrau::class,

        // Processual pelo eproc: mesmo envelope do e-SAJ (a fonte herda dele), mais o prazo escrito
        // no evento e o teto declarado pela origem. Ver `EspecificacaoEprocProcessos`.
        EspecificacaoProcessosTjmgPrimeiroGrau::class,
        EspecificacaoProcessosTrf6PrimeiroGrau::class,
        EspecificacaoBuscaProcessualNacional::class,

        EspecificacaoProtestos::class,

        // Base nossa, sem origem externa no caminho da chamada: as duas respondem de dado que já
        // está no nosso banco. A `devedores-pgfn` lê o retrato TRIMESTRAL de dados abertos da PGFN
        // — a data do retrato é contrato dela, ver a spec.
        EspecificacaoParticipacaoSocietaria::class,
        EspecificacaoDevedoresPgfn::class,

        // Investigativas (ponte de Telegram). Todas sensíveis: liberadas conta a conta
        // (`FonteSensivel::liberadaPara`), desde que `finalidade` saiu da API em 2026-11-09.
        EspecificacaoInvestigativaCpf::class,
        EspecificacaoBuscaCpfPorNome::class,
        EspecificacaoTitularTelefone::class,
        EspecificacaoTitularEmail::class,
        EspecificacaoConfirmacaoVeicular::class,
    ];

    /**
     * Famílias das APIs cadastradas por LINHA em `config/api_tribunais.php` (21/11/2026): uma API
     * por tribunal e grau, sem uma classe por tribunal. A chave é o `familia` da linha.
     *
     * @var array<string, class-string<\App\Services\Api\Tabela\EspecificacaoPorLinha&EspecificacaoApi>>
     */
    public const FAMILIAS = [
        'esaj' => EspecificacaoEsajProcessosPorLinha::class,
        'eproc' => EspecificacaoEprocProcessosPorLinha::class,
        'pje' => EspecificacaoPjeProcessosPorLinha::class,
        'avulsa' => EspecificacaoProcessosAvulsaPorLinha::class,
        // Certidão de tribunal, uma API por certidão (`api_tribunais.certidoes`, 22/11/2026).
        'certidao' => EspecificacaoCertidaoTribunalPorLinha::class,
    ];

    /** @var array<string, EspecificacaoApi>|null */
    private ?array $memo = null;

    /** @var array<string, EspecificacaoApi>|null Memo de {@see canonicas()}, chave de fonte → spec. */
    private ?array $canonicasMemo = null;

    /** Todas as specs, indexadas por slug. @return array<string, EspecificacaoApi> */
    public function todas(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        $out = [];
        foreach ($this->especificacoes() as [$classe, $spec]) {

            // 🔴 Slug repetido ESTOURA, e isto não é zelo: este mapa é indexado por slug e é o
            // ROTEADOR de `/v1/consultas/{slug}`, então a segunda spec com o mesmo slug apagaria a
            // primeira **em silêncio** — o endpoint responderia pela outra, com outro contrato, e
            // nada acusaria. Entrou em 10/11/2026, junto dos dezessete endpoints por UF da CND
            // estadual, em que um `strtolower(UF)` repetido é um erro de uma letra.
            if (isset($out[$spec->slug()])) {
                throw new \LogicException(sprintf(
                    'Slug de API repetido: "%s" é devolvido por %s e por %s. O catálogo é indexado por '
                    .'slug e roteia `/v1/consultas/{slug}`, então duas specs no mesmo slug fariam uma '
                    .'apagar a outra sem aviso.',
                    $spec->slug(),
                    $out[$spec->slug()]::class,
                    $classe,
                ));
            }

            $out[$spec->slug()] = $spec;
        }

        return $this->memo = $out;
    }

    /**
     * As classes de `ESPECIFICACOES` e, depois delas, uma spec por linha da tabela de tribunais.
     *
     * @return iterable<array{0: string, 1: EspecificacaoApi}>
     */
    private function especificacoes(): iterable
    {
        foreach (self::ESPECIFICACOES as $classe) {
            yield [$classe, app($classe)];
        }

        // Certidões por tipo do RI Digital (05/12/2026): uma spec por certidão, aberta junto com a tela.
        foreach (array_keys(EspecificacaoCertidaoRiTipo::TIPOS) as $slug) {
            yield [EspecificacaoCertidaoRiTipo::class." ({$slug})", app(EspecificacaoCertidaoRiTipo::class)->comTipo($slug)];
        }

        $linhas = array_merge(
            (array) config('api_tribunais.processos', []),
            (array) config('api_tribunais.certidoes', []),
        );

        foreach ($linhas as $linha) {
            $linha = \App\Services\Api\Tabela\LinhaApiTribunal::deArray((array) $linha);
            $familia = self::FAMILIAS[$linha->familia]
                ?? throw new \LogicException("Família \"{$linha->familia}\" desconhecida em config/api_tribunais.php.");

            yield [$familia.' ('.$linha->tribunal.' '.$linha->grau.'º grau)', app($familia)->comLinha($linha)];
        }

        // Certidão de IPTU, um endpoint por cidade ABERTA no mapa (28/11/2026), a mesma lista da
        // tela. Cidade fechada não ganha endpoint, para a doc pública não anunciar "em breve" uma
        // prefeitura sem data; aberta, o endpoint nasce fechado até a prova pela API.
        foreach (\App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte::opcoesPrefeitura() as $opcao) {
            yield [EspecificacaoCertidaoIptuPorCidade::class.' ('.$opcao['valor'].')', app(EspecificacaoCertidaoIptuPorCidade::class)->comCidade($opcao['valor'])];
        }
    }

    /**
     * A spec que REPRESENTA cada chave de fonte, indexada pela chave.
     *
     * 🔴 Existe porque dezessete endpoints por UF dividem a chave `cnd_estadual` desde 10/11/2026.
     * Sete lugares precisam ir de chave de fonte para UMA spec (peça comercial, PDF do catálogo,
     * vitrine pública, portal de chamadas, consumo, webhook e acompanhamento de protocolo) e todos
     * faziam `$mapa[$chave] = $spec` dentro de um laço — com irmãs na mesma chave, vencia a última.
     * Aqui a escolha é explícita: vale quem declara {@see EspecificacaoApiBase::canonicaDaFonte()}.
     *
     * Nenhuma canônica na chave (possível se um dia só as irmãs existirem) devolve a PRIMEIRA, para
     * o chamador nunca receber `null` onde antes recebia uma spec qualquer.
     *
     * @return array<string, EspecificacaoApi>
     */
    public function canonicas(): array
    {
        if ($this->canonicasMemo !== null) {
            return $this->canonicasMemo;
        }

        $out = [];
        foreach ($this->todas() as $spec) {
            $chave = $spec->chaveFonte();

            if ($chave === null) {
                continue;
            }

            $canonica = ! $spec instanceof EspecificacaoApiBase || $spec->canonicaDaFonte();

            if ($canonica || ! isset($out[$chave])) {
                $out[$chave] ??= $spec;

                if ($canonica) {
                    $out[$chave] = $spec;
                }
            }
        }

        return $this->canonicasMemo = $out;
    }

    public function canonicaDe(?string $chaveFonte): ?EspecificacaoApi
    {
        return $chaveFonte === null ? null : ($this->canonicas()[$chaveFonte] ?? null);
    }

    /** O slug a que se manda um cliente que quer esta fonte. @return array<string, string> */
    public function slugsCanonicos(): array
    {
        return array_map(fn (EspecificacaoApi $spec) => $spec->slug(), $this->canonicas());
    }

    /** Specs divulgáveis sem login; o catálogo interno e as rotas de execução permanecem intactos. */
    public function publicas(): array
    {
        return array_filter($this->todas(), fn (EspecificacaoApi $spec) => $spec->chaveFonte() === null || \App\Support\EsferaFonte::publicavel($spec->chaveFonte()));
    }

    /** Slugs com endpoint ABERTO, indexados pela chave de fonte do motor. @return array<string, string> */
    public function abertasNaVitrine(): array
    {
        $abertos = [];
        $publicas = $this->publicas();

        // 🔴 A spec CANÔNICA da chave (ver `CatalogoApisProprias::canonicas()`): a `cnd_estadual`
        // tem dezessete endpoints por UF desde 10/11/2026, e a vitrine precisa mandar o visitante
        // à unificada — a que aceita qualquer UF por parâmetro —, não à última UF do laço.
        foreach ($this->canonicas() as $chave => $spec) {
            if ($spec->integravel() && isset($publicas[$spec->slug()])) {
                $abertos[$chave] = $spec->slug();
            }
        }

        return $abertos;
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
