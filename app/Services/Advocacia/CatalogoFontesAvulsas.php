<?php

namespace App\Services\Advocacia;

use App\Models\MonitoramentoAssinatura;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Contracts\FonteVendaBloqueada;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Monitoramento\VigilanciaPartes;
use App\Support\Consultas\FontesInclusasResolver;
use App\Support\Consultas\FontesRetiradas;
use App\Support\Consultas\MetadadosFonte;

/**
 * Catálogo da consulta à la carte (vertical advocacia): quais fontes podem ser selecionadas
 * avulsas, com preço de venda por fonte (config advocacia.php, default R$ 1,00) e grupo de
 * apresentação. O lote avulso reusa o motor inteiro (ProcessarConsultaJob + FecharLoteService):
 * a seleção vira `consultasIncluidas` = união dos fornece() das fontes escolhidas + cadastro.
 *
 * Spec: docs/verticais/advocacia/certidoes.md (fase 1).
 */
class CatalogoFontesAvulsas
{
    private array $acordosMemo = [];

    private array $capsMemo = [];

    private function capsPara(?int $userId): array
    {
        return $this->capsMemo[$userId ?? 0] ??= \App\Support\Planos\EscadaPlanos::caps($userId);
    }

    private function regraComercial(string $chave, ?int $userId): array
    {
        if (in_array($chave, ['serasa', 'quod_restritivo_acoes'], true)) {
            return ['modo' => 'tabela'];
        }

        if ($chave === \App\Support\Consultas\CndEstadualAdministrativa::CHAVE) {
            return $this->regraComercial('cnd_estadual', $userId);
        }
        $id = $userId ?? 0;
        if (! array_key_exists($id, $this->acordosMemo)) {
            $this->acordosMemo[$id] = \App\Support\Consultas\AcordoComercial::para($userId);
            if ($this->acordosMemo[$id] === null && $userId !== null) {
                // O trial resolve enterprise como benefício, mas não cria assinatura.
                if (\App\Support\Consultas\AcordoComercial::corporativoAssinado($userId)) {
                    // 🔴 Dentro da franquia é CORTESIA; acima dela, CUSTO (D1, D12, D13 —
                    // 2026-09-14). Acima do teto o modo volta a ser exatamente o que este tier já
                    // praticava antes de a franquia existir: ela não constrói um caminho novo,
                    // desliga o caminho novo e cai no atual.
                    //
                    // A cortesia entrega DUAS coisas, e a segunda sai de graça:
                    // `AcordoComercial::regra()` degrada cortesia para `custo` em toda
                    // `FontePrecoDinamico`, então matrícula, inteiro teor, pesquisa prévia e
                    // certidão de óbito saem pelo emolumento PURO, margem 0 — a regra de
                    // emolumento pedida (D5), sem tocar em `margem_onr_pct` nem listar cartório.
                    //
                    // ⚠️ Sem franquia declarada, `dentro` é FALSE (`FranquiaConsumo::eixo()`):
                    // ausência de capability nunca vira cortesia por omissão.
                    //
                    // `origem` marca que a condição é do TIER, não negociada — é o que mantém a
                    // Direct Data fora dela (D7). Quem escreve cortesia num ACORDO está decidindo
                    // pagar aquele fornecedor, e a salvaguarda não pode trancar a exceção.
                    $dentro = \App\Support\Consultas\FranquiaConsumo::paraUsuario($userId)['consultas']['dentro'];

                    $this->acordosMemo[$id] = [
                        'modo_consultas' => $dentro ? 'cortesia' : 'custo',
                        'origem' => \App\Support\Consultas\AcordoComercial::ORIGEM_TIER,
                    ];
                }

                // Escada 2026-10: plano com `margem_avulsa` vende acima da cota a CUSTO + margem.
                // A cota em si é decidida por célula no lote (`FranquiaCota`), não aqui: esta
                // regra é o preço de FORA da cota. A vitrine indica separadamente a inclusão
                // disponível, e o orçamento distribui a cota entre os alvos antes de cobrar.
                // `User::find` pode vir nulo (id sem linha): sem comprador, sem margem — nunca erro.
                // 🔴 `margemAvulsa()` lê o plano CONTRATADO: trial não compra a custo + margem.
                // Cota diária (08/12/2026): sem margem sobre a consulta — fora da cota, R$ 0,50 na
                // cota e preço do Gratuito no resto (`precoDe`).
                $comprador = $this->acordosMemo[$id] === null && $this->excedentePara($userId) === null ? \App\Support\Monitoramento\LeituraProcessos::usuario($userId) : null;
                if ($comprador !== null) {
                    $margem = app(\App\Services\Entitlements\EntitlementService::class)->margemAvulsa($comprador);
                    if ($margem !== null) {
                        $this->acordosMemo[$id] = [
                            'modo_consultas' => 'custo_mais',
                            'margem' => $margem,
                            'origem' => \App\Support\Consultas\AcordoComercial::ORIGEM_TIER,
                        ];
                    }
                }
            }
        }

        $caps = $this->capsPara($userId);
        // Consulta da cota DIÁRIA fora da cota (08/12/2026): excedente fixo. Fonte de localização
        // fica fora da cota (`EixoFranquia::de`) e segue o preço de tabela.
        $excedente = $this->excedentePara($userId);
        if ($excedente !== null && ! isset($this->acordosMemo[$id]['fontes'][$chave])
            && \App\Support\Consultas\EixoFranquia::de($chave, true, false, false, true) === \App\Support\Consultas\EixoFranquia::CONSULTAS) {
            return ['modo' => 'cota_diaria', 'excedente' => $excedente];
        }
        if (($caps['escada_ordinarias'] ?? false) && isset($caps['extraordinarias_margem_centavos'])
            && ! isset($this->acordosMemo[$id]['fontes'][$chave])
            && ! \App\Support\Consultas\AcordoComercial::ehRepasse($chave)) {
            return ['modo' => 'ordinarias', 'margem_centavos' => $caps['extraordinarias_margem_centavos']];
        }

        return \App\Support\Consultas\AcordoComercial::regra($this->acordosMemo[$id], $chave);
    }

    /** @var array<string, list<string>> Memo por tipo (TODOS|PF|PJ). */
    private array $chavesDisponiveisMemo = [];

    private bool $somenteRegistro = false;

    /** Cópia usada para enumerar dependências, incluindo as fontes que estão fora. */
    public function paraComporDependencias(): self
    {
        $catalogo = clone $this;
        $catalogo->somenteRegistro = true;

        return $catalogo;
    }

    /** @var array<string, bool> `cobreFonte()` da Vigilância por chave, nesta instância. */
    private array $vigilanciaCobreMemo = [];

    /** @var array<string, list<string>> Memo das monitoráveis por tipo (TODOS|PF|PJ). */
    private array $chavesMonitoraveisMemo = [];

    /** @var array<int, \Illuminate\Support\Collection<int, \App\Models\ConsultaKit>> Memo dos kits ativos por usuário. */
    private array $kitsAtivosMemo = [];

    /** @var \Illuminate\Support\Collection<string, \App\Models\FontePreco>|null Memo dos overrides de preço. */
    private ?\Illuminate\Support\Collection $precosDbMemo = null;

    /** @var array<int, float> Memo do desconto do plano por usuário (pontos percentuais). */
    private array $descontoPlanoMemo = [];

    /** @var array<string, float|null> Memo da escada por fonte+plano (`precos_por_plano`). */
    private array $precoPorPlanoMemo = [];

    /** @var array<int, float> Memo do preço fixo por plano (`preco_avulsa_infosimples`). */
    private array $precoFixoPlanoMemo = [];

    /** @var array<int, bool> userId => o plano dele paga ao custo. Mesmo motivo de memo do acima. */
    private array $aoCustoMemo = [];

    /** @var array<int, list<string>> Memo das fontes inclusas no plano, por usuário. */
    private array $fontesInclusasMemo = [];

    /** @var list<string>|null Memo (processo) das chaves publicadas como API própria. */
    private static ?array $chavesApiMemo = null;

    public function __construct(private FonteRegistry $registry) {}

    /**
     * A instância registrada de uma chave, ou `null` quando a chave não existe.
     *
     * Existe para quem precisa perguntar à FONTE o que só ela sabe responder — hoje a matriz de
     * aplicabilidade, que testa `instanceof FonteCoberturaAlvo`. Sem este acessor o chamador teria
     * de injetar o `FonteRegistry` por fora e passaria a existir uma segunda porta para o catálogo,
     * que é justamente o que a matriz veio eliminar.
     */
    public function fonteDe(string $chave): ?\App\Services\Consultas\Contracts\Fonte
    {
        return $this->registry->get($chave);
    }

    /**
     * Kits GLOBAIS ativos VISÍVEIS pro usuário (publico='todos' + os 'selecionados' atribuídos a
     * ele), carregados UMA vez por usuário/instância. Fonte única da segmentação — vitrine
     * (kits) e precificação (kitPara/precificar) leem daqui, então quem não recebeu o kit
     * segmentado nem vê o card nem leva o preço/desconto dele.
     */
    private function kitsAtivosPara(int $userId): \Illuminate\Support\Collection
    {
        return $this->kitsAtivosMemo[$userId] ??= \App\Models\ConsultaKit::globais()->ativos()
            ->paraUsuario($userId)->get()
            ->reject(fn ($kit) => array_filter((array) $kit->fontes, \App\Support\FonteSensivel::somenteAdmin(...)) !== []);
    }

    /**
     * Desconto do plano de assinatura do usuário, em pontos percentuais (0 quando não há plano
     * ou o tier não dá desconto). Memo por usuário: `precificar()` é chamado uma vez por ALVO
     * num lote de N alvos, e cada chamada resolveria a assinatura de novo.
     */
    private function descontoPlanoPara(int $userId): float
    {
        // Cota diária (08/12/2026): o plano não dá desconto percentual — fora da cota a revenda sai
        // pelo preço do Gratuito.
        if ($this->excedentePara($userId) !== null) {
            return 0.0;
        }

        return $this->descontoPlanoMemo[$userId] ??= (function () use ($userId): float {
            $user = \App\Support\Monitoramento\LeituraProcessos::usuario($userId);

            return $user === null
                ? 0.0
                : app(\App\Services\Entitlements\EntitlementService::class)->descontoPercentual($user);
        })();
    }

    /** @var array<int, float|null> Memo do excedente da cota diária por usuário. */
    private array $excedenteMemo = [];

    /**
     * Excedente da cota DIÁRIA do comprador (R$ por consulta da cota além do dia, 08/12/2026), ou
     * `null` quando ele não está num plano de cota diária. Acordo personalizado não tem: segue o acordo.
     */
    private function excedentePara(?int $userId): ?float
    {
        if ($userId === null) {
            return null;
        }
        if (! array_key_exists($userId, $this->excedenteMemo)) {
            $user = \App\Support\Monitoramento\LeituraProcessos::usuario($userId);
            $this->excedenteMemo[$userId] = $user === null || \App\Support\Consultas\AcordoComercial::para($user) !== null
                ? null
                : app(\App\Services\Entitlements\EntitlementService::class)->excedenteCota($user);
        }

        return $this->excedenteMemo[$userId];
    }

    /** Overrides de preço/ativo por fonte (tabela fonte_precos), UMA query por instância. */
    private function precosDb(): \Illuminate\Support\Collection
    {
        return $this->precosDbMemo ??= \App\Models\FontePreco::all()->keyBy('chave');
    }

    /**
     * A fonte está fora de venda por decisão comercial nossa (`advocacia.fontes_em_manutencao`)?
     *
     * Estático e público porque não depende de instância e porque quem executa a consulta precisa
     * fazer a mesma pergunta: a vitrine some com o checkbox, mas quem posta uma chave direto no
     * `executarFontes` não passa pela vitrine.
     */
    public static function emManutencao(string $chave): bool
    {
        return in_array($chave, (array) config('advocacia.fontes_em_manutencao', []), true);
    }

    /** True se o admin desativou a fonte comercialmente (linha fonte_precos com ativo=false). */
    public function desativadaNoAdmin(string $chave): bool
    {
        $row = $this->precosDb()->get($chave);

        return $row !== null && ! $row->ativo;
    }

    /**
     * Fonte elegível ao preço FIXO por plano (`preco_avulsa_infosimples`, decisão 2026-08-22)?
     * Duas exclusões: fonte de repasse (`FontePrecoDinamico` — o preço vem do cartório, não do
     * plano) e chave explícita em `config('advocacia.preco_plano_excecoes')` (fonte cara de
     * provedor que não é InfoSimples, ex. `vinculos_societarios`/Direct Data). Autoridade única —
     * `precoDe()`, `precificar()` e `grupos()` leem daqui, nunca duplicam a checagem.
     */
    /**
     * O plano do comprador INCLUI esta fonte (preço R$ 0)?
     *
     * 🔴 Fonte de repasse nunca é inclusa, mesmo listada na capability: `FontePrecoDinamico` é
     * emolumento cotado no cartório, e dar de brinde é pagar o cartório do nosso caixa a cada
     * pedido. O resto da regra (quais chaves, em qual plano) é comercial e vive em
     * `SubscriptionPlan.capabilities.fontes_inclusas`, editável sem deploy.
     */
    /**
     * A fonte é publicada como API NOSSA ({@see \App\Services\Api\CatalogoApisProprias})?
     *
     * 🔴 O preço único do canal só vale para estas. Fonte revendida não é vendável por API — o
     * catálogo É o roteador de `/v1/consultas/{slug}` —, mas sem este guard uma linha nova naquele
     * arquivo passaria a vender por R$ 0,15 uma fonte que nos custa R$ 3,00 de repasse, e o
     * prejuízo só apareceria no fechamento. O guard é a rede: preço de canal para o que é nosso,
     * preço de tabela para o resto.
     *
     * Memo estático: o catálogo instancia ~20 specs, e `precificar()` roda dentro do laço de fontes.
     */
    /**
     * Piso de toda consulta pela API (faixa de `FaixaPrecoApi`, Felipe, 2026-10-16 e 2026-11-08): cortesia, inclusão
     * no plano e preço ao custo zeram a TELA, nunca a chamada — cada uma custa captcha, robô e
     * servidor nossos. Vem por último, depois de acordo e piso de fonte, para nada derrubá-lo.
     *
     * Só fonte publicada como API e de preço de tabela: a de cartório tem o piso na NOSSA parte,
     * dentro de `PrecoOnr::condicao` (o emolumento é de terceiro), e a `cadastro` que o lote injeta
     * não é pedido do cliente.
     *
     * @param  array<string, float>  $precos
     * @return array<string, float>
     */
    /**
     * @param  array<string, mixed>  $alvo  🔴 vai junto desde 10/11/2026: a FAIXA de algumas chaves
     *                                      depende da UF (`api.faixa_por_uf_chaves`), e sem o alvo
     *                                      a `cnd_estadual` precificaria toda UF pelo pior caminho.
     */
    private function comPisoDaApi(array $precos, bool $canalApi, ?array &$condicoes = null, bool $comDocumento = false, ?int $userId = null, array $alvo = []): array
    {
        if (! $canalApi) {
            return $precos;
        }

        foreach ($precos as $chave => $preco) {
            if ($this->publicadaNaApi($chave) && ! ($this->registry->get($chave) instanceof FontePrecoDinamico)) {
                // 🔴 Desde 2026-11-08 a FAIXA da fonte não é piso, é O PREÇO do canal: R$ 0,19 em
                // caminho nosso, R$ 0,39 quando a chamada sai por provedor que fatura, elevada pelo
                // preço próprio quando houver. Antes isto era `max(tabela, piso)`, e a tabela da
                // TELA vazava para a API — `certidao_tjmg_criminal` e as cinco investigativas não
                // têm preço próprio em `advocacia.precos`, caíam no `preco_fonte_default` de
                // R$ 1,00 e eram cobradas assim pela API, contra a faixa anunciada. Canal vence
                // tier e vence tabela: é o mesmo eixo do `MargemOnrResolver`.
                // 🔴 ...MENOS quando o preço veio de uma decisão TOMADA PARA AQUELA CONTA. Acordo
                // com valor fixo (`preco_negociado`) e taxa de atacado são decisão comercial
                // explícita: ali a faixa volta a ser só piso, senão um acordo de R$ 1,25 passaria a
                // cobrar R$ 0,19 porque o canal mudou de preço — o oposto de honrar o acordo.
                $faixa = \App\Support\Api\FaixaPrecoApi::precoDe($chave, $comDocumento, $userId, $alvo);
                $negociado = in_array(
                    (string) ($condicoes[$chave]['motivo'] ?? ''),
                    ['preco_negociado', 'taxa_integrador', 'taxa_do_plano'],
                    true,
                );

                // 🔴 ...e MENOS em fonte SENSÍVEL, que tem piso próprio acima da faixa. As cinco
                // investigativas declaram `custoCreditos() = 1,00` e a faixa de revenda é R$ 0,39:
                // deixar a faixa vencer venderia a chamada abaixo do custo. Os dois guardas que
                // rodam antes deste passo (`precoDe()` e `precificar()`) preservam o piso sensível
                // no canal de propósito — este passo não pode desfazer o que eles fizeram.
                //
                // ⚠️ **Exceção escrita, não inferida** (`api.faixa_vence_piso_sensivel`, 09/11/2026):
                // fonte sensível cuja origem é GRATUITA não tem custo para o piso proteger. A
                // `certidao_tjmg_criminal` saía a R$ 1,00 contra R$ 0,33 da cível — mesma origem,
                // mesmo robô — só porque o piso preservava o `preco_fonte_default`. O motivo de ser
                // lista está no comentário da config: nenhum número declarado distingue aquele custo
                // zero do custo real das investigativas.
                $sensivel = self::pisoSensivelVale($chave);

                if ($condicoes !== null && (float) $preco < $faixa) {
                    $condicoes[$chave]['piso_minimo_aplicado'] = true;
                }
                $precos[$chave] = round($negociado || $sensivel ? max((float) $preco, $faixa) : $faixa, 2);
            }
        }

        return $precos;
    }

    public function publicadaNaApi(string $chave): bool
    {
        self::$chavesApiMemo ??= array_values(array_filter(array_map(
            fn ($spec) => $spec->chaveFonte(),
            app(\App\Services\Api\CatalogoApisProprias::class)->todas(),
        )));

        return in_array($chave, self::$chavesApiMemo, true);
    }

    /** @var array<int, bool> Resolução por comprador durante esta instância do catálogo. */
    private array $consumoGratuitoMemo = [];

    private function consumoGratuitoPara(?int $userId): bool
    {
        return $userId !== null && ($this->consumoGratuitoMemo[$userId]
            ??= \App\Support\Consultas\ConsumoPlano::gratuito($userId));
    }

    private function inclusaNoPlano(string $chave, ?int $userId): bool
    {
        if (in_array($chave, ['serasa', 'quod_restritivo_acoes'], true)) {
            return false;
        }
        if ($chave === \App\Support\Consultas\CndEstadualAdministrativa::CHAVE) {
            return $this->inclusaNoPlano('cnd_estadual', $userId);
        }
        $regra = $this->regraComercial($chave, $userId);
        if ($regra['modo'] === 'cortesia') {
            return true;
        }
        if ($regra['modo'] === 'fixo') {
            return (float) $regra['valor'] === 0.0;
        }
        if ($regra['modo'] === 'custo') {
            return ! ($this->registry->get($chave) instanceof FontePrecoDinamico)
                && \App\Support\Consultas\CustoFonte::de($chave) === 0.0;
        }

        if ($userId === null) {
            return false;
        }

        if ($this->registry->get($chave) instanceof FontePrecoDinamico) {
            return false;
        }

        return in_array($chave, $this->fontesInclusasPara($userId), true);
    }

    /**
     * Preço fixo do tier para esta fonte, **com piso no custo** (D20, 2026-09-14).
     *
     * 🔴 O piso no custo virou necessário quando o piso de R$ 1,00 saiu para quem assina (D21).
     * Enquanto ele existia, cobria este caso por acidente. `elegivelPrecoFixoPlano()` é largo de
     * propósito — aceita toda fonte que não seja repasse nem esteja nas 10 chaves de
     * `preco_plano_excecoes` (todas da Direct Data) —, e as 14 certidões de distribuição custam por
     * CICLO, R$ 0,44 a R$ 0,66. No Equipe (R$ 0,40) seriam −R$ 0,26 por consulta.
     *
     * Piso e não lista de exceção: lista esquece, e fonte cara nova nasceria no prejuízo. Mesmo
     * raciocínio de {@see \App\Support\Consultas\AcordoComercial::regra()}, que degrada cortesia
     * para repasse sem enumerar cartório.
     *
     * ⚠️ Custo `null` (fonte não mapeada) é "sem piso", jamais zero — devolver 0 daria a fonte de
     * graça, que é o erro inverso e mais caro.
     *
     * 🔴 Memo obrigatório, não otimização de gosto: os dois resolvers fazem `User::find` +
     * `EntitlementService` (que carrega account, membership e assinatura), e `grupos()` os chama
     * DENTRO do laço das ~94 fontes. Medido em 2026-08-25: uma renderização do catálogo disparava
     * **237 resoluções de assinatura — 1.508 queries e 1,06s**, na vitrine de `/app/consultas` e em
     * qualquer tela que leia o catálogo. Mesmo tempo de vida de `descontoPlanoMemo`, que já existia
     * exatamente por isso. O memo continua por usuário; só o piso do custo é por fonte.
     */
    private function precoFixoPlanoPara(int $userId, string $chave): float
    {
        $doPlano = $this->precoFixoPlanoMemo[$userId]
            ??= \App\Support\Consultas\PrecoAvulsaInfosimplesResolver::paraUsuario($userId);

        $custo = \App\Support\Consultas\CustoFonte::de($chave);

        return $custo === null ? $doPlano : round(max($doPlano, $custo), 2);
    }

    /**
     * Preço AO CUSTO desta fonte para este comprador, ou `null` quando não se aplica.
     *
     * Vale quando o plano está em `advocacia.planos_ao_custo` E o custo da fonte é CONHECIDO na
     * InfoSimples (`custo_provedor`/`custo_provedor_ciclo` de {@see \App\Support\Consultas\CustoFonte}).
     * Três condições, as três necessárias: sem a segunda, "ao custo" viraria "de graça" em toda
     * fonte nova — o erro que o plano ao custo veio corrigir no outro sentido; sem a terceira, ver
     * o bloco da Direct Data abaixo.
     */
    private function precoAoCustoPara(string $chave, int $userId): ?float
    {
        // `CustoFonte` conhece as três tabelas: a medida na InfoSimples, a da fonte de DUAS ETAPAS
        // (pedido + conferências, que a medição por chamada não enxerga) e a de contrato do
        // provedor que não é InfoSimples. Sem as duas primeiras a fonte cairia no preço fixo de
        // R$ 0,40 — que é MENOS do que ela custa.
        $custo = \App\Support\Consultas\CustoFonte::de($chave);

        if ($custo === null) {
            return null;
        }

        // 🔴 Direct Data (`custo_provedor_tabela`) NÃO entra no preço ao custo — decisão do Felipe,
        // 2026-09-14 (D21). "Ao custo" nasceu em 2026-09-02 sobre o custo homogêneo (~R$0,24) da
        // InfoSimples; `planos_ao_custo` ganhando o `corporativo` (Escritório) expôs que ele também
        // capturava a Direct Data, que tem custo próprio e mais alto com escada DEDICADA em
        // `precos_por_plano` desenhada sobre aquele número — "ao custo" pulava essa escada e vendia
        // por MENOS do que ela cobraria (medido: `protestos` de R$4,50 para R$3,50, -R$1,00;
        // `historico_veicular` de R$3,50 para R$1,80, -R$1,70; `obito_parentescos` de R$2,50 para
        // R$1,44, -R$1,06 — margem perdida, não repasse). Vale para os dois tiers de
        // `planos_ao_custo` (`corporativo` e `enterprise`): a decisão é por PROVEDOR, não por tier.
        // Devolver `null` aqui deixa a decisão cair nos blocos de baixo — escada de
        // `precos_por_plano`, e por fim a tabela — sem precisar de uma segunda lista de chaves: a
        // origem do custo já diz de qual provedor a fonte é.
        if (\App\Support\Consultas\CustoFonte::tabela($chave) === 'custo_provedor_tabela') {
            return null;
        }

        $aoCusto = $this->aoCustoMemo[$userId] ??= (function () use ($userId): bool {
            $user = \App\Support\Monitoramento\LeituraProcessos::usuario($userId);

            return $user !== null && app(\App\Services\Entitlements\EntitlementService::class)->planoAoCusto($user);
        })();

        return $aoCusto ? $custo : null;
    }

    /**
     * Preço da fonte no tier do comprador (`advocacia.precos_por_plano`), ou `null` quando a fonte
     * não tem escada própria ou o plano dele não está nela. Memo por (chave, usuário): a vitrine
     * chama `precoDe()` uma vez por fonte, e sem memo cada card viraria uma consulta de plano.
     */
    private function precoPorPlanoPara(string $chave, int $userId): ?float
    {
        $memo = "{$chave}|{$userId}";

        if (! array_key_exists($memo, $this->precoPorPlanoMemo)) {
            $this->precoPorPlanoMemo[$memo] = \App\Support\Consultas\PrecoFontePorPlanoResolver::paraUsuario($chave, $userId);
        }

        return $this->precoPorPlanoMemo[$memo];
    }

    /** @return list<string> */
    private function fontesInclusasPara(int $userId): array
    {
        return $this->fontesInclusasMemo[$userId] ??= FontesInclusasResolver::paraUsuario($userId);
    }

    /**
     * A fonte tem escada de preço PRÓPRIA por tier (`advocacia.precos_por_plano`)?
     *
     * 🔴 Quem responde `true` aqui **não leva desconto percentual do plano nem desconto de kit**,
     * pelo mesmo motivo que a fonte de preço fixo por plano não leva: o número da escada **já é** o
     * preço daquele tier. Aplicar o `desconto_pct` por cima conta o benefício de assinatura duas
     * vezes.
     *
     * Foi exatamente o defeito achado em produção em 2026-08-27, minutos depois do go-live de
     * `protestos`: a vitrine anunciava **R$ 4,43** (= 5,90 × 0,75, o desconto do Corporativo sobre o
     * preço CHEIO) onde a escada dizia R$ 4,00, e o `precificar()` teria cobrado **R$ 3,00**
     * (= 4,00 × 0,75) — abaixo do piso decidido, numa fonte que custa R$ 3,50 de repasse. Margem de
     * R$ 0,50 virando prejuízo sem ninguém mexer em preço.
     *
     * Note que **não depende do usuário**: fonte com escada é regida pela escada para todo mundo.
     * Quem não tem tier na tabela paga o preço cheio de `precos` — e paga cheio mesmo, sem
     * percentual por cima. Era essa a decisão comercial ("R$ 5,90 para os demais").
     */
    private function temEscadaPorPlano(string $chave): bool
    {
        return (array) config("advocacia.precos_por_plano.{$chave}", []) !== [];
    }

    /**
     * O preço unitário desta fonte JÁ é preço de plano — por piso fixo da categoria
     * (`preco_avulsa_infosimples`) ou por escada própria (`precos_por_plano`)?
     *
     * Existe para os três lugares que precisam da mesma resposta não divergirem: a vitrine
     * (`grupos()`), a cobrança (`precificar()`) e o kit (`precosComKit()`). Enquanto a pergunta
     * ficou escrita três vezes, a escada nova entrou em um só e a tela passou a anunciar um preço
     * que a cobrança não praticava.
     */
    private function precoJaEDoPlano(string $chave): bool
    {
        return $this->elegivelPrecoFixoPlano($chave) || $this->temEscadaPorPlano($chave);
    }

    private function elegivelPrecoFixoPlano(string $chave): bool
    {
        if ($this->registry->get($chave) instanceof FontePrecoDinamico) {
            return false;
        }

        return ! in_array($chave, (array) config('advocacia.preco_plano_excecoes', []), true);
    }

    /**
     * Fonte cujo preço de tabela é absoluto: não leva desconto percentual nem kit.
     * Uma inclusão explícita no plano ainda vence e pode zerá-la.
     */
    private function precoSemDesconto(string $chave): bool
    {
        return in_array($chave, (array) config('advocacia.precos_sem_desconto', []), true);
    }

    /**
     * Catálogo público agrupado. Fontes futuras/pausadas continuam visíveis como manutenção, mas
     * `selecionavel=false` impede checkbox, preço no carrinho e execução. `fonte_precos.ativo`
     * controla a PUBLICAÇÃO: false oculta tanto fonte pronta quanto futura.
     *
     * @return array<string, array{label: string, fontes: list<array<string, mixed>>}>
     */
    /**
     * `$userId` (opcional): quem está vendo a vitrine. Só quando informado o card mostra o preço
     * JÁ COM o desconto do plano de assinatura — sem ele (API pública, admin) o preço fica cheio,
     * que é o único que faz sentido sem comprador. Fonte de repasse (`FontePrecoDinamico`, ONR)
     * nunca desconta aqui, mesma regra de `precificar()`: o piso já é o mais barato que existe.
     *
     * `$comReservas`: inclui no grupo processual o PDPJ de reserva (18/11/2026), que não tem card e
     * só a composição da varredura usa onde falta fonte própria. Só `chavesDisponiveis()` pede.
     */
    public function grupos(?string $tipoPessoa = null, ?int $userId = null, bool $comReservas = false): array
    {
        // Conta e plano do comprador são perguntados uma vez por fonte: lidos UMA vez por chamada,
        // em qualquer rota (fora do `GET /app/consultas` eram ~20 releituras, 06/12/2026).
        return \App\Support\Monitoramento\LeituraProcessos::durante(fn () => $this->montarGrupos($tipoPessoa, $userId, $comReservas));
    }

    /** Os atalhos usam as regras da vitrine inteira, mas só precisam das fontes que oferecem. */
    public function gruposPorChave(int $userId, array $chaves): array
    {
        return $chaves === [] ? [] : \App\Support\Monitoramento\LeituraProcessos::durante(
            fn () => $this->montarGrupos(null, $userId, false, array_fill_keys($chaves, true)),
        );
    }

    public const QUOD_AVULSA_ESTUDIO = 'quod_restritivo_acoes';

    public function quodAvulsaEstudio(int $conta, ?string $tipo = null): ?array
    {
        return \App\Support\Monitoramento\LeituraProcessos::durante(fn () => $this->montarGrupos(
            $tipo, $conta, false, [self::QUOD_AVULSA_ESTUDIO => true], quodEstudio: true,
        )['credito']['fontes'][0] ?? null);
    }

    /** Só os critérios de presença na vitrine. A autorização para comprar continua em montarGrupos. */
    private function fontesVisiveis(array $chavesGrupo, ?\App\Models\User $usuario, ?array $apenas = null, bool $comReservas = false, bool $vitrineLogada = false): \Generator
    {
        foreach (FontesRetiradas::filtrar($chavesGrupo) as $chave) {
            if ($apenas !== null && ! isset($apenas[$chave])) {
                continue;
            }
            if ($chave === \App\Support\Consultas\CndEstadualAdministrativa::CHAVE
                && ! \App\Support\Consultas\CndEstadualAdministrativa::permitida()) {
                continue;
            }
            if (! $vitrineLogada && \App\Support\FonteSensivel::somenteAdmin($chave)
                && ((! $usuario && ! $comReservas) || ! \App\Support\FonteSensivel::liberada($chave))) {
                continue;
            }
            $fonte = $this->registry->get($chave);
            // Cadeia dominial (BETA) só aparece com o portão ligado: fechada, não é "em manutenção", não existe.
            if ($fonte instanceof \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte && ! $fonte->pronta()) {
                continue;
            }
            // Produtos da TELA PRÓPRIA (certidões por tipo, pesquisa qualificada, pesquisa nacional, monitor registral,
            // e-Protocolo): "Em breve" para quem ainda não pode pedir (portão fechado ou piloto só de admin); para quem
            // pode, o card leva à tela e nunca ao carrinho genérico. Sem usuário (vitrine pública) vale "aberto a todos".
            if ($fonte instanceof \App\Services\Consultas\Contracts\FonteDaTelaPropria && ! $fonte->habilitadaPara($usuario)) {
                $fonte = null;
            }
            if ($this->desativadaNoAdmin($chave)) {
                continue;
            }

            yield $chave => $fonte;
        }
    }

    /** Índice de busca das consultas já realizadas, sem calcular preço, disponibilidade ou cota. */
    public function indiceHistorico(\App\Models\User $usuario, bool $detalhar): array
    {
        $itens = [];
        foreach ((array) config('advocacia.grupos', []) as $id => $grupo) {
            foreach ($this->fontesVisiveis((array) ($grupo['fontes'] ?? []), $usuario) as $chave => $fonte) {
                $itens[$chave] = $detalhar ? [
                    'chave' => $chave, 'nome' => \App\Support\NomeFonte::de($chave),
                    'grupo' => (string) ($grupo['label'] ?? $id),
                    'esfera' => \App\Support\EsferaFonte::label(\App\Support\EsferaFonte::de($chave)),
                    'tipos' => array_values(array_unique(array_map('strtoupper',
                        $fonte?->aceitaPessoa() ?: (array) config("advocacia.catalogo_fontes.{$chave}.tipos_pessoa", [])))),
                ] : true;
            }
        }

        return $itens;
    }

    /**
     * As decisões de disponibilidade são as da vitrine pública. A API usa apenas
     * as fontes dos produtos do parceiro e dispensa as contas de preço e cota de cada card.
     *
     * @param  list<string>  $chaves
     * @return array<string, array{label: string, fontes: list<array<string, mixed>>}>
     */
    public function gruposParaStatus(array $chaves): array
    {
        return $chaves === [] ? [] : \App\Support\Monitoramento\LeituraProcessos::durante(
            fn () => $this->montarGrupos(null, null, false, array_fill_keys($chaves, true), somenteEstados: true),
        );
    }

    /**
     * @param  array<string, true>|null  $apenas
     * @return array<string, array{label: string, fontes: list<array<string, mixed>>}>
     */
    private function montarGrupos(
        ?string $tipoPessoa,
        ?int $userId,
        bool $comReservas,
        ?array $apenas = null,
        bool $somenteEstados = false,
        bool $quodEstudio = false,
    ): array {
        $tipoPessoa = $tipoPessoa !== null ? strtoupper($tipoPessoa) : null;
        $descontoPlano = $userId !== null ? $this->descontoPlanoPara($userId) : 0.0;
        $fatorPlano = (100.0 - $descontoPlano) / 100;
        $usuario = $userId !== null ? \App\Support\Monitoramento\LeituraProcessos::usuario($userId) : null;
        $vitrineLogada = $usuario !== null && ! $comReservas && \App\Support\FonteSensivel::ator() !== null;
        $caps = $this->capsPara($userId);
        $ordinarias = ($caps['escada_ordinarias'] ?? false) === true;
        $investigativo = ($caps['categoria'] ?? null) === \App\Models\SubscriptionPlan::CATEGORIA_INVESTIGATIVO;
        $cartorioNaCota = \App\Support\Planos\EscadaPlanos::cartorioNaCota($caps);
        $cotasRestantes = [];
        $pricing = app(\App\Services\PricingCatalogService::class);
        $capGratuito = $usuario !== null && $pricing->gratuitoCapSeAplica($usuario)
            ? $pricing->gratuitoCapStatus($usuario)
            : null;
        $out = [];
        $condicoesOnr = [];
        foreach ((array) config('advocacia.grupos', []) as $chaveGrupo => $grupo) {
            $fontes = [];
            $chavesGrupo = (array) ($grupo['fontes'] ?? []);
            if ($quodEstudio && $chaveGrupo === 'credito') {
                $chavesGrupo[] = self::QUOD_AVULSA_ESTUDIO;
            }
            if ($comReservas && $chaveGrupo === 'processual') {
                $chavesGrupo = [
                    ...$chavesGrupo,
                    ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::reservas(),
                    ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::reservasPorGrau(),
                    // Combinadas fora da vitrine que a busca nacional usa (TJMT, PDPJ de card), 02/12/2026.
                    ...(array) config('advocacia.fontes_internas_busca_nacional', []),
                ];
            }
            foreach ($this->fontesVisiveis($chavesGrupo, $usuario, $apenas, $comReservas, $vitrineLogada) as $chave => $fonte) {
                $meta = (array) config("advocacia.catalogo_fontes.{$chave}", []);
                $tiposOperacionais = $fonte
                    ? array_values(array_unique(array_map('strtoupper', $fonte->aceitaPessoa())))
                    : [];
                $tiposPlanejados = array_values(array_unique(array_map(
                    'strtoupper',
                    (array) ($meta['tipos_pessoa'] ?? $tiposOperacionais),
                )));

                // Filtro da vitrine: uma fonte em construção continua aparecendo para o tipo que
                // ela planeja atender. O checkbox só será habilitado quando o tipo também estiver
                // no contrato OPERACIONAL da classe.
                if ($tipoPessoa !== null && ! in_array($tipoPessoa, $tiposPlanejados, true)) {
                    continue;
                }

                // Pausada por env OU derrubada pelo breaker automático: a vitrine trata igual —
                // some da seleção e aparece como indisponível, nunca vendida com a origem fora.
                // Cenprot Nacional e RI Digital: só depois do primeiro depósito (`ExigeDeposito`).
                $semDeposito = \App\Support\Consultas\ExigeDeposito::bloqueada($chave, $userId);
                $pausada = $this->registry->indisponivel($chave) || $semDeposito;
                // Manutenção comercial (`advocacia.fontes_em_manutencao`) vence o `pronta()`: é
                // decisão nossa de não vender, e o gate de lançamento não pode revogá-la sozinho.
                $integrada = $fonte !== null && $fonte->pronta();
                $pronta = $integrada && ! $pausada && ! self::emManutencao($chave);
                // 🔴 Janela fechada: o card aparece, mas não dá para marcar sem ser admin. É o
                // ÚNICO ponto que precisa da trava — `chavesDisponiveis()` sai daqui, e são ela e
                // só ela que os 4 pontos de validação do `ConsultaController` conferem antes de
                // cobrar. Ver `App\Support\JanelaFonte`.
                $emJanela = ! \App\Support\JanelaFonte::liberada($chave);
                // 🔴 Fonte sensível não liberada PARA ESTA CONTA. Segundo eixo, com outra pergunta:
                // a janela acima mede a maturidade do produto (vale igual para todo mundo), esta
                // nomeia quem responde pela consulta de dado pessoal de terceiro. O card também
                // continua aparecendo — anunciar o produto e conceder o acesso são coisas
                // diferentes. Ver `App\Support\FonteSensivel`.
                $semLiberacao = $userId === null && ! $comReservas
                    ? ! \App\Support\FonteSensivel::liberadaNaVitrinePublica($chave)
                    : \App\Support\FonteSensivel::restrita($chave);
                $selecionavel = $pronta
                    // Cadeia dominial e certidões por tipo: pedidas pela tela própria, nunca pelo carrinho genérico.
                    && ! $fonte instanceof \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte
                    && ! $fonte instanceof \App\Services\Consultas\Contracts\FonteDaTelaPropria
                    && ! $emJanela
                    && ! $semLiberacao
                    && ($tipoPessoa === null || in_array($tipoPessoa, $tiposOperacionais, true));
                $orcamento = ($fonte instanceof \App\Services\Consultas\Fontes\Advocacia\TjgoCertidaoAssistidaFonte
                    // Cadeia: só com a tela no cache de rotas; portão ligado antes do `route:cache` não derruba a vitrine.
                    || ($fonte instanceof \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte && $fonte->pronta()
                        && \Illuminate\Support\Facades\Route::has('app.consulta.cadeia-dominial'))
                    || ($fonte instanceof \App\Services\Consultas\Contracts\FonteDaTelaPropria
                        && \Illuminate\Support\Facades\Route::has($fonte->rotaDaTela())))
                    && ! $pausada && ! self::emManutencao($chave) && ! $emJanela && ! $semLiberacao;
                $estado = $orcamento ? 'orcamento' : $this->estadoDe($selecionavel, $pausada, $fonte !== null);
                $nome = \App\Support\NomeFonte::de($chave);
                // Uma restrição da conta não é um defeito da fonte.
                $soFaltaLiberarConta = $pronta && ! $emJanela && $semLiberacao;
                // Sem o primeiro depósito a restrita também aparece: pedir acesso vem antes.
                $restrita = $vitrineLogada && $semLiberacao && $integrada && ! $emJanela
                    && ! $this->registry->indisponivel($chave) && ! self::emManutencao($chave)
                    && ($tipoPessoa === null || in_array($tipoPessoa, $tiposOperacionais, true))
                    && ! $fonte instanceof \App\Services\Consultas\Contracts\FonteDaTelaPropria;
                $ofertaRestrita = $restrita ? \App\Support\FonteSensivel::ofertaRestrita($nome) : [];
                $estado = $ofertaRestrita['estado'] ?? $estado;
                $motivo = $orcamento || $restrita ? null : ($semDeposito
                    ? \App\Support\Consultas\ExigeDeposito::MOTIVO
                    : $this->motivoManutencao($chave, $integrada, $meta, $pausada));
                if ($somenteEstados) {
                    $fontes[] = [
                        'chave' => $chave,
                        'nome' => $nome,
                        'estado' => $estado,
                        'so_falta_liberar_conta' => $soFaltaLiberarConta,
                        'motivo_manutencao' => $motivo,
                    ];

                    continue;
                }

                $marcaOrgao = $this->marcaOrgao($chave);
                $tiposEmManutencao = array_values(array_diff($tiposPlanejados, $tiposOperacionais));
                $labelDocumentos = (string) ($meta['documentos_label']
                    ?? $this->rotuloDocumentosAceitos(
                        $tiposOperacionais !== [] ? $tiposOperacionais : $tiposPlanejados
                    ));

                // `preco_cheio` é sempre o preço de TABELA (sem userId) — é o que o card risca.
                // `precoDe($chave, [], $userId)` já embute o piso do plano quando a fonte é
                // elegível (2026-08-22); sem isso o card mostraria o preço cheio duas vezes.
                $precoCheio = $restrita ? 0.0 : $this->precoDe($chave);
                // Inclusa ≠ grátis: `cadastro` é R$ 0 para todo mundo, esta é R$ 0 porque o PLANO
                // paga. A inclusão explícita é a primeira precedência comercial: vence inclusive
                // uma fonte de preço absoluto (`precos_sem_desconto`), como as Skynet no
                // Corporativo desde 2026-09-01.
                $inclusaNoPlano = ! $restrita && $this->inclusaNoPlano($chave, $userId);
                // `precoJaEDoPlano` cobre as DUAS formas de preço por tier: o piso fixo da
                // categoria InfoSimples e a escada própria da fonte cara. Enquanto aqui só olhava a
                // primeira, `protestos` caía no ramo do percentual abaixo e o card anunciava
                // R$ 4,43 (5,90 × 0,75) onde a escada diz R$ 4,00.
                $elegivelPrecoFixo = $userId !== null && $this->precoJaEDoPlano($chave);
                if ($restrita || $inclusaNoPlano) {
                    $precoAnunciado = 0.0;
                } elseif ($this->precoSemDesconto($chave)) {
                    $precoAnunciado = $precoCheio;
                } elseif ($elegivelPrecoFixo) {
                    $precoAnunciado = $this->precoDe($chave, [], $userId);
                } elseif ($this->temEscadaPorPlano($chave)) {
                    // Tier fora da escada paga o CHEIO, sem percentual por cima — foi a decisão
                    // comercial ("R$ 5,90 para os demais"). Sem este ramo, Pro e Essencial cairiam
                    // no desconto genérico e a escada teria degraus que ninguém desenhou.
                    $precoAnunciado = $precoCheio;
                } elseif ($fonte instanceof FontePrecoDinamico && in_array($chave, \App\Support\Consultas\PrecoOnr::FONTES, true)) {
                    // Repasse de cartório: o "a partir de" do card tem de levar a TAXA de quem
                    // olha — a do plano ou a combinada com a conta. Caindo no ramo do preço cheio,
                    // o card anunciava R$ 37,62 (taxa de tabela, R$ 30) para a conta que paga R$ 2
                    // de taxa, e o valor certo só aparecia na cotação do pedido.
                    $precoAnunciado = $this->precoDe($chave, [], $userId);
                } elseif ($descontoPlano > 0.0 && ! ($fonte instanceof FontePrecoDinamico)) {
                    $precoAnunciado = round($precoCheio * $fatorPlano, 2);
                } else {
                    $precoAnunciado = $precoCheio;
                }
                if (! $restrita) {
                    $precoAnunciado = $this->regraComercial($chave, $userId)['modo'] !== 'normal'
                        ? $this->precoDe($chave, [], $userId)
                        : \App\Support\Consultas\AcordoComercial::piso($chave, $precoAnunciado, $userId);
                }
                $temDescontoPlano = ! ($fonte instanceof FontePrecoDinamico) && $precoAnunciado < $precoCheio;
                // 🔴 R$ 0 por PREÇO AO CUSTO conta como incluso no plano (2026-09-06). O ramo
                // `planos_ao_custo` zera a fonte cujo provedor de hoje não cobra (robô próprio,
                // Portal da Transparência/CGU, e-SAJ de 2º grau), mas `inclusaNoPlano()` só olha
                // `fontes_inclusas` — então o card caía no ramo "preço zero" do `$precoLabel` e
                // exibia "Incluso" NU, sem o preço de tabela riscado nem o tooltip. O argumento do
                // tier sumia justamente onde o desconto é de 100%, e irmãs da mesma família
                // divergiam na tela: `ceaf` (na capability) riscava R$ 1,00, e `ceis`/`cnep`/
                // `cepim`/`leniencia` (zeradas pelo custo) não riscavam nada.
                //
                // ⚠️ `$precoCheio > 0` é o que separa das duas coisas: fonte de tabela ZERO é
                // grátis para TODO MUNDO (`cadastro`, minhareceita.org) e continua com o "Incluso"
                // nu — ela não é benefício de plano nenhum, e riscar R$ 0,00 seria mentira.
                $inclusoNoCard = $inclusaNoPlano || ($precoAnunciado <= 0.0 && $precoCheio > 0.0);
                $eixo = \App\Support\Consultas\EixoFranquia::de($chave, $ordinarias, $investigativo, $cartorioNaCota, \App\Support\Planos\EscadaPlanos::diaria($caps));
                $pesoCota = \App\Support\Consultas\EixoFranquia::unidades($chave, $ordinarias, $investigativo);
                // Contador no lugar do preço (16/12/2026). Só onde a cota de fato poupa o cliente: repasse,
                // tela própria e orçamento seguem com preço; incluída no plano e grátis para todos, com "Incluso".
                $porBloco = $eixo === \App\Support\Consultas\EixoFranquia::CONSULTAS
                    && \App\Support\Consultas\BuscaProcessual::abrange($chave);
                $cota = $restrita || $usuario === null || $eixo === null || $fonte === null || $inclusoNoCard || $precoCheio <= 0.0
                    || $fonte instanceof FontePrecoDinamico || $fonte instanceof \App\Services\Consultas\Contracts\FonteDaTelaPropria
                    || ($meta['solicita_orcamento'] ?? false)
                    ? null
                    : \App\Support\Consultas\ContadorCota::de($usuario, $eixo, $pesoCota,
                        // Na busca processual a próxima consulta é um BLOCO de tribunais, não um tribunal.
                        $porBloco && $this->regraComercial($chave, $userId)['modo'] === 'cota_diaria' ? $this->precoDoBloco([$chave], (int) $userId) : $precoAnunciado,
                        $porBloco, $cotasRestantes[$eixo] ??= app(\App\Services\Consultas\FranquiaCota::class)->restante($usuario, $eixo));
                // Mantém o preço avulso para o orçamento distribuir a cota entre os alvos.
                $inclusoNaCota = $cota !== null && ! $cota['cheia'];
                // O cartório consome uma unidade apenas para dispensar a taxa. O emolumento
                // continua na cotação e nunca pode cair na soma das consultas a custo zero.
                $cotaCartorio = $usuario !== null && $eixo !== null && $selecionavel
                    && in_array($chave, \App\Support\Consultas\PrecoOnr::FONTES, true)
                    ? \App\Support\Consultas\ContadorCota::de($usuario, $eixo, $pesoCota, $precoAnunciado,
                        restante: $cotasRestantes[$eixo] ??= app(\App\Services\Consultas\FranquiaCota::class)->restante($usuario, $eixo), cartorio: true)
                    : null;
                $fontes[] = $ofertaRestrita + [
                    'chave' => $chave,
                    'ordinaria' => \App\Support\Planos\EscadaPlanos::ordinaria($chave),
                    // Selo "Na cota" / "À parte" (18/12/2026): segue o contador do card. Quando o
                    // plano de quem vê tem cota para a fonte (localização e crédito no investigativo,
                    // especiais na escada), o selo diz "Na cota"; antes ele lia só a regra da cota
                    // diária da escada e dizia "À parte" em cima de um contador "0/15 hoje".
                    'na_cota_diaria' => ! $restrita && ($cota !== null || $cotaCartorio !== null),
                    'selo_cota_titulo' => match (true) {
                        $restrita => null,
                        $cotaCartorio !== null => 'A cota cobre a taxa. Os emolumentos continuam devidos.',
                        $cota === null => null,
                        (bool) $cota['diaria'] => 'Consulta da cota do dia',
                        $cota['eixo'] === \App\Support\Consultas\EixoFranquia::ESPECIAIS => 'Consulta da cota especial do mês',
                        default => 'Consulta da cota do plano',
                    },
                    'incluso_na_cota' => ! $restrita && $inclusoNaCota,
                    // A tela soma a seleção antes de cotar no servidor (rodapé e faixa da etapa 2).
                    // Com o eixo, o que sobra dele e o peso, ela aloca a cota como `FranquiaCota::alocar`
                    // e não anuncia "R$ 6,45 por alvo" para o que a revisão vai dar R$ 0,00.
                    'cota_eixo' => ! $restrita && $inclusoNaCota ? $eixo : null,
                    'cota_restante' => ! $restrita && $inclusoNaCota ? (int) $cotasRestantes[$eixo] : null,
                    'cartorio_na_localizacao' => $eixo === \App\Support\Consultas\EixoFranquia::LOCALIZACAO
                        && in_array($chave, (array) config('planos.cartorio_na_localizacao', []), true),
                    'cota' => $restrita ? null : $cota,
                    'cota_cartorio' => $restrita ? null : $cotaCartorio,
                    'incluso_no_plano' => ! $restrita && $inclusoNoCard,
                    'cap_gratuito' => ! $restrita && $precoAnunciado <= 0.0 && ! ($meta['solicita_orcamento'] ?? false) ? $capGratuito : null,
                    'nome' => $nome,
                    // Preço que o card ANUNCIA: já com o desconto do plano do usuário logado (ou o
                    // piso fixo do plano, para fonte elegível), para não prometer R$ 1,00 na vitrine
                    // e cobrar R$ 0,88 só no resumo da etapa 3 (2026-08-22). `preco_cheio` fica para
                    // o card riscar o valor de tabela.
                    'preco' => $restrita ? null : $precoAnunciado,
                    'preco_cheio' => $restrita ? null : $precoCheio,
                    // Quanto esta fonte consome da FRANQUIA do plano (2026-09-14, D18). Aparece no
                    // card, ANTES do clique: certidão que gasta 3 sem avisar é a mesma pegadinha
                    // que a franquia veio evitar, só que com outro nome.
                    //
                    // `peso_label` fica NULO no peso 1 de propósito — é a esmagadora maioria do
                    // catálogo, e um rótulo "consome 1" em cada card seria ruído que ensina o
                    // usuário a ignorar justamente o aviso que importa.
                    'peso' => $pesoCota,
                    // Fonte fora das duas cotas (repasse, sensível) não consome franquia nenhuma.
                    'peso_label' => $pesoCota > 1 && $eixo !== null
                        ? "Consome {$pesoCota} consultas da franquia" : null,
                    // Percentual DERIVADO da razão preco/preco_cheio (não do `desconto_pct` bruto):
                    // fonte elegível ao preço fixo pode ter economia diferente do `desconto_pct` do
                    // tier (ex. R$0,40/R$1,00 = 60% no Corporativo, contra 25% de `desconto_pct`) —
                    // o tooltip da vitrine tem que bater com o número real cobrado.
                    'desconto_plano_percentual' => ! $restrita && $temDescontoPlano && $precoCheio > 0
                        ? round((1 - $precoAnunciado / $precoCheio) * 100, 2)
                        : 0.0,
                    // Fonte de repasse não tem preço fixo: o valor acima é o PISO (cartório mais
                    // barato conhecido), e a UI precisa dizer "a partir de". Anunciar como preço
                    // fechado faria o cliente ver R$ 31 na vitrine e R$ 73 no checkout do Rio.
                    'preco_a_partir_de' => $fonte instanceof FontePrecoDinamico,
                    'tipos_pessoa' => $tiposOperacionais,
                    'tipos_pessoa_planejados' => $tiposPlanejados,
                    'tipos_pessoa_em_manutencao' => $tiposEmManutencao,
                    'documentos_aceitos_label' => $labelDocumentos,
                    'selecionavel' => $selecionavel,
                    'orcamento_disponivel' => $orcamento,
                    'preco_sob_consulta' => (bool) ($meta['solicita_orcamento'] ?? false),
                    'beta' => (bool) ($meta['beta'] ?? false),
                    // Destino do "Solicitar orçamento": cada produto sob orçamento tem a sua tela.
                    'orcamento_url' => $orcamento ? match (true) {
                        $fonte instanceof \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte => route('app.consulta.cadeia-dominial'),
                        $fonte instanceof \App\Services\Consultas\Contracts\FonteDaTelaPropria => route($fonte->rotaDaTela()),
                        default => route('app.consulta.tjgo-assistidas', ['fonte' => $chave]),
                    } : null,
                    'estado' => $estado,
                    'estado_label' => self::ESTADO_LABEL[$estado],
                    'em_manutencao' => ! $pronta && ! $orcamento,
                    'so_falta_liberar_conta' => $soFaltaLiberarConta,
                    'pausada' => $pausada,
                    'requer_autenticacao' => (bool) ($meta['requer_autenticacao'] ?? false),
                    'motivo_manutencao' => $motivo,
                    'descricao' => $meta['descricao'] ?? null,
                    'orgao_nome' => $marcaOrgao['nome'],
                    'orgao_logo' => $marcaOrgao['logo'],
                    'orgao_logo_fundo' => $marcaOrgao['logo_fundo'],
                    'requisitos_pf' => (array) config("advocacia.requisitos_pf.{$chave}", []),
                    'requisitos_alvo' => (array) config("advocacia.requisitos_alvo.{$chave}", []),
                    // Grupos alternativos de documento de identidade (RG × CIN) — ver
                    // `AplicabilidadeMatriz::documentoIdentidadeSatisfeito()`. `requisitos_pf`
                    // sozinho é uma lista E e não expressa OU; isto é o que falta pra tela pedir
                    // (e travar) o mesmo que o backend cobra antes de aceitar o pedido.
                    'requisitos_pf_alternativos' => $this->requisitosPfAlternativosDe($chave),
                    'sensivel' => in_array($chave, $this->chavesSensiveis(), true),
                    'especificidades' => $this->especificidades($chave, $fonte),
                    // Base própria × integração direta × fornecedor externo — rodapé e selo do card.
                    // Lida da fonte que RODA (caminho direto ativo vence a revenda registrada).
                    'origem_execucao' => \App\Support\Consultas\OrigemExecucao::de($chave, $fonte, $marcaOrgao['nome']),
                    // Contagem por faixa da cobertura por estado, ou `null` na fonte sem recorte
                    // de UF — é o que decide se o card ganha o botão do mapa do Brasil. Memoizado
                    // por processo em `CoberturaUf`, então as 260 fontes da grade não pagam 260
                    // varreduras das 27 UFs.
                    'cobertura_uf' => \App\Support\Consultas\CoberturaUf::resumo($chave),
                    // Selo "Receita" do cabeçalho do card. Null na maioria das fontes — quem o
                    // recebe é medido, não opinado (ver `seloDadosReceita`).
                    'dados_receita' => $this->seloDadosReceita($chave, $fonte),
                    // Esfera do órgão emissor: o filtro que fica ACIMA das categorias. Categoria
                    // diz "que assunto?", esfera diz "quem manda nisso?" — e é por esfera que uma
                    // due diligence é montada (federal, estadual e municipal são certidões
                    // independentes, e faltar uma é o furo mais comum de um dossiê).
                    'esfera' => \App\Support\EsferaFonte::de($chave),
                    'esfera_label' => \App\Support\EsferaFonte::label(\App\Support\EsferaFonte::de($chave)),
                    // Campos de "onde consultar" que esta fonte honra. A tela mostra o bloco de
                    // escopo no card do alvo quando QUALQUER fonte marcada devolve algo aqui.
                    'escopo_territorial' => \App\Support\EscopoConsulta::campos($chave),
                    // UFs em que o município deixa de ser escopo e vira obrigatório (`[]` = todas).
                    'municipio_obrigatorio' => \App\Support\EscopoConsulta::municipioObrigatorioEm($chave),
                ];
                // Nosso preço no card do RI Digital (Felipe, 02/12/2026): a TAXA, com o valor do cartório à
                // parte e informado depois do pedido. Vale para o em breve e para a certidão por tipo aberta
                // (que vai à tela própria, nunca ao carrinho). `preco` guarda o "a partir de" com o cartório.
                if (! $restrita && ! $selecionavel && ($fonte === null || $fonte instanceof \App\Services\Consultas\Contracts\FonteDaTelaPropria)
                    && ($previsto = \App\Support\Onr\PrecoPrevistoOnr::paraVitrine($chave, $userId, $fonte !== null, $condicoesOnr)) !== null) {
                    $fontes[array_key_last($fontes)] = [
                        ...$fontes[array_key_last($fontes)],
                        'preco' => $previsto['a_partir_de'],
                        'preco_cheio' => $previsto['a_partir_de'],
                        'preco_a_partir_de' => $previsto['cartorio'],
                        'preco_sob_consulta' => false,
                        'preco_previsto' => $previsto['texto'],
                        'preco_taxa' => $previsto['taxa'],
                        'preco_cartorio' => $previsto['cartorio'],
                    ];
                    // Aberta com preço: o selo não diz mais "Sob consulta" (o card já mostra a taxa).
                    if ($estado === 'orcamento') {
                        $fontes[array_key_last($fontes)]['estado_label'] = self::ESTADO_LABEL['disponivel'];
                    }
                }
            }
            if ($fontes !== []) {
                $out[$chaveGrupo] = ['label' => (string) ($grupo['label'] ?? $chaveGrupo), 'fontes' => $fontes];
            }
        }

        return $out;
    }

    /**
     * Marca institucional local associada à fonte. Fontes multi-origem ou ainda sem uma marca
     * confiável retornam nulo e a view usa seu monograma determinístico como fallback.
     *
     * @return array{nome: string|null, logo: string|null, logo_fundo: string|null}
     */
    public function marcaOrgao(string $chave): array
    {
        if (\App\Support\RegistroImoveisApresentacao::fonte($chave)) {
            return \App\Support\RegistroImoveisApresentacao::marca();
        }

        $chaveMarca = config("orgaos.por_fonte.{$chave}");
        $marca = is_string($chaveMarca)
            ? config("orgaos.marcas.{$chaveMarca}", [])
            : [];

        return [
            'nome' => is_string($marca['nome'] ?? null) ? $marca['nome'] : null,
            'logo' => is_string($marca['logo'] ?? null) ? $marca['logo'] : null,
            'logo_fundo' => is_string($marca['logo_fundo'] ?? null) ? $marca['logo_fundo'] : null,
        ];
    }

    /**
     * Estados da vitrine. O eixo é QUEM DESTRAVA — sem isso, "em manutenção" acumula situações com
     * donos opostos e o operador não consegue gerenciar: fonte pausada pelo provedor (volta
     * sozinha, nada a fazer) ficava indistinguível de fonte esperando trabalho nosso.
     *
     * - `disponivel`   : vendável agora.
     * - `indisponivel` : íntegra, mas fora do ar por decisão EXTERNA (a InfoSimples pausa o
     *                    endpoint quando o site oficial cai). Volta sozinha; controle operacional
     *                    em `CONSULTAS_FONTES_PAUSADAS`, sem deploy.
     * - `manutencao`   : depende de trabalho NOSSO — smoke pendente, fluxo de input inexistente,
     *                    liberação de gate, decisão de LGPD.
     * - `em_breve`     : ainda não tem integração escrita (sem classe no `FonteRegistry`). É o
     *                    "o que vem por aí": a vitrine esconde por padrão e `?roadmap=1` revela,
     *                    no topo da grade.
     */
    public const ESTADO_LABEL = [
        'disponivel' => 'Disponível',
        'restrita' => 'Restrita',
        'indisponivel' => 'Indisponível',
        'manutencao' => 'Em manutenção',
        'em_breve' => 'Em breve',
        'orcamento' => 'Sob consulta',
    ];

    private function estadoDe(bool $selecionavel, bool $pausada, bool $temIntegracao = true): string
    {
        if ($selecionavel) {
            return 'disponivel';
        }

        if (! $temIntegracao) {
            return 'em_breve';
        }

        return $pausada ? 'indisponivel' : 'manutencao';
    }

    /**
     * Quantas fontes do catálogo ainda NÃO têm integração escrita — as que a vitrine esconde por
     * padrão. Não conta as que estão em manutenção mas já possuem classe: essas aparecem na tela
     * (voltam a vender em dias) e não fazem parte do "o que vem por aí".
     */
    public function totalSemIntegracao(?string $tipoPessoa = null): int
    {
        $total = 0;
        foreach ($this->grupos($tipoPessoa) as $grupo) {
            foreach ($grupo['fontes'] as $fonte) {
                $classe = $this->registry->get((string) $fonte['chave']);
                if ($classe === null || ($classe instanceof \App\Services\Consultas\Contracts\FonteDaTelaPropria && ! $classe->pronta())) {
                    $total++;
                }
            }
        }

        return $total;
    }

    /**
     * Rótulo público do contrato efetivamente liberado no OficialData. Não representa apenas a
     * capacidade teórica do endpoint: uma fonte só vira "CPF e CNPJ" depois de ambos os fluxos
     * estarem implementados e validados.
     *
     * @param  list<string>  $tiposPessoa
     */
    public function rotuloDocumentosAceitos(array $tiposPessoa): string
    {
        $tipos = array_values(array_unique(array_map('strtoupper', $tiposPessoa)));
        $aceitaPf = in_array('PF', $tipos, true);
        $aceitaPj = in_array('PJ', $tipos, true);

        if ($aceitaPf && $aceitaPj) {
            return 'CPF e CNPJ';
        }

        if ($aceitaPf) {
            return 'CPF';
        }

        return $aceitaPj ? 'CNPJ' : 'Identificador próprio';
    }

    /**
     * Mensagem curta da vitrine. O detalhe técnico fica no admin; o usuário só precisa saber por
     * que ainda não consegue marcar a consulta.
     *
     * @param  array<string, mixed>  $meta
     */
    private function motivoManutencao(
        string $chave,
        bool $integrada,
        array $meta,
        bool $pausada,
    ): ?string {
        // Janela fechada vem ANTES do `pronta()`: com os gates públicos já ligados a fonte ESTÁ
        // pronta, e sem esta linha o card sairia com cara de normal e checkbox morto — o pior dos
        // dois mundos. A frase é sobre o PRODUTO, não sobre quem olha: o admin, que consegue
        // marcar, também a lê, e é assim que ele lembra que ainda não abriu para os clientes.
        if (\App\Support\JanelaFonte::emJanelaFechada($chave)) {
            return (string) ($meta['motivo_janela'] ?? 'Em preparação: abrimos assim que a entrega estiver validada ponta a ponta.');
        }

        // Manutenção comercial vem ANTES do `pronta()` pelo mesmo motivo da janela fechada: a
        // integração está pronta, e sem esta linha o card sairia sem frase nenhuma e com o
        // checkbox morto — o cliente veria a fonte apagada sem saber por quê.
        if (self::emManutencao($chave) && filled($meta['motivo_manutencao'] ?? null)) {
            return (string) $meta['motivo_manutencao'];
        }

        if ($integrada && ! $pausada) {
            return null;
        }

        if (filled($meta['motivo_manutencao'] ?? null)) {
            return (string) $meta['motivo_manutencao'];
        }

        if ($pausada) {
            return 'A fonte oficial está temporariamente indisponível.';
        }

        if ((bool) ($meta['requer_autenticacao'] ?? false)) {
            return 'Integração com certificado digital ou conta externa prevista para a próxima etapa.';
        }

        return 'Integração em desenvolvimento.';
    }

    /**
     * Preço de venda da fonte em R$.
     *
     * Hierarquia: **preço dinâmico da fonte (quando há alvo)** → inclusa no plano (R$ 0) → preço
     * fixo do tier (`preco_avulsa_infosimples`) → escada por fonte+tier (`precos_por_plano`) →
     * override no admin (`fonte_precos`) → `config('advocacia.precos.{chave}')` →
     * `config('advocacia.preco_fonte_default')`.
     *
     * 🔴 O ramo dinâmico vem PRIMEIRO por causa de um defeito real (2026-08-11): a
     * `RegistradoresMatriculaFonte` foi ao ar com preço por cartório implementado, mas este método
     * não o consultava — a fonte era anunciada e cobrada a **R$ 1,00** (o default) para um documento
     * de R$ 23,08 de emolumento. Fonte de repasse tem que ser precificada por quem conhece o custo,
     * e quem conhece é a fonte com o alvo em mãos.
     *
     * Sem `$alvo` (vitrine, listagem, estimativa antes de escolher o imóvel) usa-se
     * `precoReferencia()`, que é um PISO — a UI o mostra como "a partir de".
     *
     * `$userId` (opcional): quem está comprando, para a margem ONR por tier (`MargemOnrResolver`).
     * Só `precificar()` — o caminho que efetivamente cobra — o passa; os outros chamadores (vitrine,
     * estimativa admin, abatimento) seguem sem contexto de comprador e caem no piso conservador.
     */
    public function precoDe(string $chave, array $alvo = [], ?int $userId = null, ?array &$condicao = null): float
    {
        FontesRetiradas::validar([$chave]);
        if ($chave === \App\Support\Consultas\CndEstadualAdministrativa::CHAVE) {
            return $this->precoDe('cnd_estadual', $alvo, $userId, $condicao);
        }
        // A decisão acompanha o cálculo; o orçamento não deduz a regra pelo valor final.
        $condicao = ['motivo' => 'cobranca_avulsa', 'piso_minimo_aplicado' => false];
        if (in_array($chave, ['serasa', 'quod_restritivo_acoes'], true)) {
            return max($this->precoGratuitoDe($chave), $this->custoDe($chave));
        }
        unset($alvo['_fonte_acordo']);
        // 🔴 O `user_id` entra TAMBÉM no alvo vazio (card do catálogo, vitrine do plano): é por ele
        // que `PrecoOnr::condicao` acha a cota, o acordo e a taxa combinada com a conta. Sem isto o
        // card da Pesquisa Prévia anunciava R$ 37,62 (taxa de tabela, R$ 30) para quem paga R$ 2 de
        // taxa — e o valor só aparecia certo na cotação do pedido, depois de três cliques.
        if ($userId !== null) {
            $alvo['user_id'] = $userId;
        }
        $regra = $this->regraComercial($chave, $userId);
        // Cota diária, tela (08/12/2026): a consulta da cota fora dela sai pelo excedente fixo, nunca
        // acima do preço do Gratuito. Fonte sensível guarda o piso. Pela API vale o canal (abaixo).
        if ($regra['modo'] === 'cota_diaria' && ($alvo['canal'] ?? null) !== \App\Support\Consultas\MargemOnrResolver::CANAL_API) {
            if ($this->gratuitaNaTabela($chave)) {
                $condicao['motivo'] = 'fonte_gratuita';

                return 0.0;
            }
            $condicao['motivo'] = 'excedente_cota';

            return \App\Support\Consultas\AcordoComercial::piso($chave, min((float) $regra['excedente'], $this->precoGratuitoDe($chave)), $userId);
        }
        if ($regra['modo'] === 'ordinarias' && $this->gratuitaNaTabela($chave)) {
            $condicao['motivo'] = 'fonte_gratuita';

            return 0.0;
        }
        if ($regra['modo'] === 'ordinarias' && ($alvo['canal'] ?? null) !== \App\Support\Consultas\MargemOnrResolver::CANAL_API) {
            $custo = config("advocacia.custo_maximo.{$chave}") ?? \App\Support\Consultas\CustoFonte::de($chave);
            if ($custo !== null) {
                return \App\Support\Planos\EscadaPlanos::comImpostos((float) $custo + (int) $regra['margem_centavos'] / 100);
            }

            return $this->precoBaseDe($chave, $alvo, $userId, $condicao);
        }
        if ($regra['modo'] === 'cortesia') {
            $condicao['motivo'] = 'cortesia';

            return 0.0;
        }
        if ($regra['modo'] === 'fixo') {
            $condicao['motivo'] = 'preco_negociado';

            return (float) $regra['valor'];
        }
        if ($regra['modo'] === 'custo') {
            if ($this->registry->get($chave) instanceof FontePrecoDinamico) {
                $alvo['_fonte_acordo'] = $chave;

                return $this->precoBaseDe($chave, $alvo, $userId, $condicao);
            }
            $custo = \App\Support\Consultas\CustoFonte::de($chave);
            if ($custo !== null) {
                $condicao['motivo'] = 'preco_ao_custo';

                // `fator` = imposto e taxa da venda, quando o acordo os inclui no custo.
                return round($custo * ($regra['fator'] ?? 1.0), 2);
            }
        }
        // ONR possui taxa por produto/canal; não usa o desconto das consultas ordinárias.
        if (in_array($chave, \App\Support\Consultas\PrecoOnr::FONTES, true)) {
            return $this->precoBaseDe($chave, $alvo, $userId, $condicao);
        }

        // Custo + margem do plano (`margem_avulsa`). Canal API e fonte inclusa no plano seguem
        // pelo `precoBaseDe()`: o preço único do canal vence o tier, e inclusão é R$ 0. Custo
        // desconhecido também cai lá — nunca vira margem sobre zero.
        //
        // 🔴 Fonte que a TABELA dá de graça a todo mundo (`cadastro`, `ccc_ie`, `analise_fiscal`:
        // `advocacia.precos.<chave> = 0`) também fica fora: a margem fixa a transformaria na única
        // fonte grátis do catálogo que só quem ASSINA paga.
        if ($regra['modo'] === 'custo_mais'
            && ($alvo['canal'] ?? null) !== \App\Support\Consultas\MargemOnrResolver::CANAL_API
            && ! $this->inclusaNoPlano($chave, $userId)
            && ! $this->gratuitaNaTabela($chave)) {
            $custo = \App\Support\Consultas\CustoFonte::de($chave);
            // 🔴 Escada PERCENTUAL (Felipe, 2026-10-05): % de desconto sobre o preço do Gratuito,
            // piso no custo. Vale também com custo desconhecido — aí o piso é só o da fonte.
            if ($regra['margem']['tipo'] === 'desconto') {
                $valor = round($this->precoGratuitoDe($chave) * (1 - $regra['margem']['valor'] / 100), 2);
                // Piso de MARGEM, não só de custo (Felipe, 2026-10-08): nenhuma consulta sai sem
                // lucro, nem no plano de 80%. Fonte de custo variável (TJBA PJe: 1 a 40 captchas)
                // usa o custo MÁXIMO declarado, senão a busca grande sairia no prejuízo.
                $custoPiso = (float) (config("advocacia.custo_maximo.{$chave}") ?? $custo ?? 0.0);
                if ($custoPiso > 0.0) {
                    $valor = max($valor, round($custoPiso * (1 + (float) config('advocacia.margem_minima_pct', 20) / 100), 2));
                }

                return \App\Support\Consultas\AcordoComercial::piso($chave, $valor, $userId);
            }
            if ($custo !== null) {
                $m = $regra['margem'];
                $valor = $m['tipo'] === 'pct' ? $custo * (1 + $m['valor'] / 100) : $custo + $m['valor'];

                // O piso de fonte sensível continua valendo na margem fixa (decisão de 2026-09-10);
                // no plano percentual (Comercial) a fonte sai a custo + %, como o antigo "ao custo".
                // Nunca abaixo do custo (custo pode ter mais de 2 casas), e nunca abaixo de R$ 0,10:
                // robô nosso custa 0, e 0 × 1,05 venderia de graça a célula que a cota já não cobre.
                return $m['tipo'] === 'pct'
                    ? round(max($valor, $custo, self::PISO_MARGEM_PCT), 2)
                    : \App\Support\Consultas\AcordoComercial::piso($chave, $valor, $userId);
            }
        }

        $base = $this->precoBaseDe($chave, $alvo, $userId, $condicao);

        // Pela API, sem o piso de R$ 1,00 de quem não assina (2026-10-16) — ver `precificar()`.
        if (($alvo['canal'] ?? null) === \App\Support\Consultas\MargemOnrResolver::CANAL_API
            && ! self::pisoSensivelVale($chave)) {
            return round(max($base, \App\Support\Consultas\CustoFonte::de($chave) ?? 0.0), 2);
        }

        return \App\Support\Consultas\AcordoComercial::piso($chave, $base, $userId);
    }

    /**
     * O piso de fonte SENSÍVEL vale para esta chave no canal API?
     *
     * O piso existe para não vender abaixo do custo: as cinco investigativas declaram
     * `custoCreditos() = 1,00` contra uma faixa de R$ 0,39. Mas fonte sensível de origem GRATUITA
     * não tem custo para proteger — e era o caso da `certidao_tjmg_criminal`, que saía a R$ 1,00
     * pela API contra R$ 0,33 da cível, mesma origem e mesmo robô, só porque o piso preservava o
     * `preco_fonte_default`. Decisão do Felipe em 09/11/2026.
     *
     * 🔴 **Um lugar só, de propósito.** O piso é testado em TRÊS pontos (`precoDe()`,
     * `precificar()` e `comPisoDaApi()`), e a razão de eles concordarem hoje é não repetirem a
     * lista. Exceção nova entra em `api.faixa_vence_piso_sensivel`, nunca num `if` novo — o
     * comentário daquela config explica por que ela não pode ser inferida de número declarado.
     */
    private static function pisoSensivelVale(string $chave): bool
    {
        return \App\Support\Consultas\AcordoComercial::ehSensivel($chave)
            && ! in_array($chave, (array) config('api.faixa_vence_piso_sensivel', []), true);
    }

    /**
     * O preço que o Gratuito paga por esta fonte — a BASE do desconto percentual dos planos.
     *
     * Ordem: override do admin (`fonte_precos`) vence; `precos` = 0 é grátis para todos; senão o
     * MAIOR entre o preço próprio de `precos`, o da categoria (`preco_gratuito_por_categoria`) e o
     * custo. Decisão do Felipe (2026-10-06): R$ 1 era barato demais frente aos concorrentes.
     */
    public function precoGratuitoDe(string $chave): float
    {
        FontesRetiradas::validar([$chave]);
        $row = $this->precosDb()->get($chave);
        if ($row !== null) {
            return (float) $row->preco;
        }
        $tabela = config("advocacia.precos.{$chave}");
        if ($tabela !== null && (float) $tabela <= 0.0) {
            return 0.0;
        }

        // Tribunal da busca processual de preço único (10/11/2026): um preço só, em toda porta.
        $categoria = \App\Support\Consultas\BuscaProcessual::abrange($chave)
            ? (float) config('advocacia.busca_processual.preco_tribunal', 0.25)
            : (float) config('advocacia.preco_gratuito_por_categoria.'.$this->categoriaDePreco($chave), 2.99);

        return round(max(
            (float) ($tabela ?? 0.0),
            $categoria,
            \App\Support\Consultas\CustoFonte::de($chave) ?? 0.0,
        ), 2);
    }

    /** investigacao | certidoes | processos | simples — ver `preco_gratuito_por_categoria`. */
    public function categoriaDePreco(string $chave): string
    {
        // Bureau de crédito (2026-10-07) é sensível pela FINALIDADE, não é "localizar pessoa": sem
        // esta linha a categoria `investigacao` (R$ 9,90) passaria por cima do preço decidido
        // (R$ 4,90 o score, R$ 2,99 o cadastro). O preço próprio de `precos` continua valendo.
        if (config("consultas.fonte_etapa.{$chave}") === 'credito') {
            return 'simples';
        }
        $etapa = (string) config("consultas.fonte_etapa.{$chave}", '');
        // Certidão de TRIBUNAL sensível (hoje só a criminal do TJMG) paga o preço das certidões, não o
        // da investigação: a finalidade declarada continua exigida, o que muda é o preço (Felipe,
        // 01/12/2026; na API ela já tinha o preço da cível desde 09/11). Antecedentes da polícia
        // seguem na investigação.
        if (str_starts_with($chave, 'certidao_') && str_starts_with($etapa, 'certidoes')) {
            return 'certidoes';
        }
        if (array_key_exists($chave, (array) config('advocacia.fontes_sensiveis', []))) {
            return 'investigacao';
        }

        return match (true) {
            str_starts_with($etapa, 'certidoes') => 'certidoes',
            // Fonte de processo por tribunal (e-SAJ, eproc, PJe, Projudi, TRTs) quase nunca está em
            // `fonte_etapa`: quem a identifica é o contrato.
            $etapa === 'processual',
            $this->registry->get($chave) instanceof \App\Services\Consultas\Contracts\FonteProcessual => 'processos',
            default => 'simples',
        };
    }

    /** @var array<int, bool> */
    private array $compradorGratuitoMemo = [];

    /**
     * Quem compra sem assinatura paga o preço do Gratuito: visitante, conta Gratuita. Trial legado
     * segue o caminho de antes (tabela do Corporativo com margem) — ver memória de planos.
     */
    private function compradorGratuito(?int $userId): bool
    {
        if ($userId === null) {
            return true;
        }

        return $this->compradorGratuitoMemo[$userId] ??= (function () use ($userId): bool {
            $user = \App\Support\Monitoramento\LeituraProcessos::usuario($userId);
            if ($user === null) {
                return true;
            }
            if ($user->accountOwner()->hasActiveTrial()) {
                return false;
            }

            return app(\App\Services\Entitlements\EntitlementService::class)->planoContratado($user)->codigo === 'free';
        })();
    }

    /** Piso do preço acima da cota no plano de margem PERCENTUAL (escada 2026-10). */
    private const PISO_MARGEM_PCT = 0.10;

    /**
     * A tabela (override do admin em `fonte_precos`, senão `advocacia.precos`) vende esta fonte a
     * R$ 0 para qualquer um? É o sinal de "grátis para todos" — custo 0 sozinho não basta, porque
     * todo robô nosso custa 0 e continua sendo vendido.
     */
    private function gratuitaNaTabela(string $chave): bool
    {
        $row = $this->precosDb()->get($chave);
        $tabela = $row !== null ? $row->preco : config("advocacia.precos.{$chave}");

        return $tabela !== null && (float) $tabela <= 0.0;
    }

    private function precoBaseDe(string $chave, array $alvo = [], ?int $userId = null, ?array &$condicao = null): float
    {

        $fonte = $this->registry->get($chave);

        if ($fonte instanceof FontePrecoDinamico) {
            $condicao = ['motivo' => 'emolumentos_e_servico', 'piso_minimo_aplicado' => false];
            if (($alvo['canal'] ?? null) === \App\Support\Consultas\MargemOnrResolver::CANAL_API
                && in_array($chave, \App\Support\Consultas\PrecoOnr::FONTES, true)) {
                \App\Support\Consultas\PrecoOnr::condicao($chave, $alvo, $condicao);
            }
            if ($alvo !== []) {
                if ($userId !== null) {
                    $alvo['user_id'] ??= $userId;
                }

                $dinamico = $fonte->precoPara($alvo);

                // `null` = não deu para cotar. Não cair no preço de tabela: num produto de repasse,
                // cobrar tabela com custo desconhecido é apostar dinheiro nosso. `aplicavelPara()`
                // já barra a execução; aqui devolvemos a referência só para a tela ter um número.
                if ($dinamico !== null) {
                    return $dinamico;
                }
            }

            // O alvo vai junto: o piso do cartório depende do CANAL (taxa da API ≠ da tela). Fonte
            // cuja referência não lê alvo simplesmente ignora o argumento.
            return $fonte->precoReferencia($alvo);
        }

        // Canal API (2026-09-02): preço de CANAL, igual para todo
        // plano. Vem ANTES de `inclusaNoPlano()` de propósito — o Corporativo recebe estas fontes
        // de graça NA TELA, e sem esta linha o mesmo cliente com um token teria consulta ilimitada
        // a custo zero para revender. O eixo é o mesmo de `MargemOnrResolver`: canal vence tier.
        //
        // Fonte de repasse não chega aqui: o bloco de `FontePrecoDinamico` acima já devolveu o
        // emolumento com a margem de canal (`api.margem_onr_pct`).
        if (($alvo['canal'] ?? null) === \App\Support\Consultas\MargemOnrResolver::CANAL_API
            && $this->publicadaNaApi($chave)) {
            // Faixa da fonte (2026-11-08) com o preço próprio (`api.precos_por_fonte`, 2026-10-20)
            // por cima — aquele só SOBE. Quem decide a faixa é o provider: ver `FaixaPrecoApi`.
            $faixa = \App\Support\Api\FaixaPrecoApi::de($chave, $userId, $alvo);
            $condicao['piso_minimo_aplicado'] = (float) config("api.precos_por_fonte.{$chave}", $faixa) < $faixa;

            return \App\Support\Api\FaixaPrecoApi::precoDe($chave, ! empty($alvo['documento_oficial']), $userId, $alvo);
        }

        // Inclusa no plano (2026-08-23): R$ 0 e ponto final — vence o preço fixo, o `fonte_precos`
        // e a tabela. É o caso de `participacao_societaria` no Corporativo: a fonte sai do dump da
        // RFB que roda aqui dentro, custo marginal zero, então incluir é dar margem, não dinheiro.
        if ($this->inclusaNoPlano($chave, $userId)) {
            return 0.0;
        }

        // Plano de cota DIÁRIA (08/12/2026): o que não é da cota sai pelo preço do Gratuito — sem ao
        // custo, sem preço fixo por plano, sem escada por fonte.
        if ($this->excedentePara($userId) !== null) {
            return $this->precoGratuitoDe($chave);
        }

        // Plano AO CUSTO (2026-09-02): o topo da escada paga o repasse da fonte, medido, em vez de
        // qualquer tabela. Vem ANTES do preço fixo e da escada por fonte porque é o mesmo eixo —
        // o tier — com o número mais verdadeiro dos três. Custo não medido devolve `null` e a
        // decisão cai nos blocos de baixo, nunca em zero.
        if ($userId !== null && ($aoCusto = $this->precoAoCustoPara($chave, $userId)) !== null) {
            return $aoCusto;
        }

        // Sem assinatura (visitante ou conta Gratuita): preço do Gratuito por categoria.
        if ($this->compradorGratuito($userId)) {
            return $this->precoGratuitoDe($chave);
        }

        // Preço FIXO por plano (2026-08-22): substitui o lookup de tabela/override quando há
        // comprador conhecido e a fonte é elegível. Vem ANTES do `fonte_precos` de propósito — o
        // plano é o eixo novo de preço para esta categoria, e vence até override manual do admin.
        if ($userId !== null && $this->elegivelPrecoFixoPlano($chave)) {
            return $this->precoFixoPlanoPara($userId, $chave);
        }

        // Escada por plano da fonte CARA (2026-08-27): mesma precedência do bloco acima — o tier
        // vence o override do admin e a tabela —, mas com valores próprios por fonte. Existe porque
        // quem está em `preco_plano_excecoes` escapa do piso de R$ 0,40 e, sem isto, escapava também
        // do benefício de assinatura: o cliente do plano mais caro pagaria o mesmo que o gratuito
        // justamente na fonte mais cara do catálogo.
        if ($userId !== null && ($porPlano = $this->precoPorPlanoPara($chave, $userId)) !== null) {
            return $porPlano;
        }

        $row = $this->precosDb()->get($chave);
        if ($row !== null) {
            return (float) $row->preco;
        }

        return (float) (config("advocacia.precos.{$chave}") ?? config('advocacia.preco_fonte_default', 1.00));
    }

    /**
     * Fontes que NÃO podem ser vendidas para este alvo porque não deu para cotar o preço real.
     *
     * 🔴 Existe porque `precoDe()` devolve o `precoReferencia()` nesse caso — um PISO de vitrine,
     * não um preço. Cobrar por ele é cobrar um chute: no lote 297 o município veio digitado errado,
     * a cotação falhou, e o cliente pagou R$ 31 (o piso de Belo Horizonte) por um documento que
     * nunca foi pedido. Quem cobra chama isto ANTES de debitar e recusa a venda.
     *
     * @param  list<string>  $chaves
     * @return array<string, string> chave da fonte => motivo a mostrar ao usuário
     */
    public function fontesSemPrecoPara(array $chaves, array $alvo): array
    {
        if ($alvo === []) {
            return [];
        }

        $semPreco = [];
        foreach (array_unique($chaves) as $chave) {
            $fonte = $this->registry->get($chave);

            if ($fonte instanceof FontePrecoDinamico && $fonte->precoPara($alvo) === null) {
                $semPreco[$chave] = method_exists($fonte, 'motivoIndisponivel')
                    ? $fonte->motivoIndisponivel($alvo)
                    : 'Não foi possível calcular o preço desta consulta agora.';
            }
        }

        return $semPreco;
    }

    /**
     * Fontes cuja venda a ORIGEM já recusaria — pedido vigente do mesmo documento na nossa conta.
     *
     * Preço indeterminado (acima) é só um dos jeitos de a venda ser impossível. O outro, medido nos
     * lotes #298 a #300: a origem recusa com `620` faturado e o cliente paga, apanha e é estornado
     * sem receber nada. Quem cobra chama isto ANTES de debitar.
     *
     * 🔴 Deliberadamente **não** usa `aplicavelPara()` genérico. Aquele predicado pressupõe o alvo
     * já enriquecido pelo job — a CND Municipal, por exemplo, só recebe a inscrição municipal lá
     * dentro, e chamá-lo aqui recusaria uma venda perfeitamente válida. Só fonte que declara
     * `FonteVendaBloqueada` sabe responder essa pergunta cedo.
     *
     * @param  list<string>  $chaves
     * @return array<string, string> chave da fonte => motivo a mostrar ao usuário
     */
    public function fontesComVendaBloqueada(array $chaves, array $alvo): array
    {
        if ($alvo === []) {
            return [];
        }

        $bloqueadas = [];
        foreach (array_unique($chaves) as $chave) {
            $fonte = $this->registry->get($chave);

            if ($fonte instanceof FonteVendaBloqueada
                && ($motivo = $fonte->motivoVendaBloqueada($alvo)) !== null) {
                $bloqueadas[$chave] = $motivo;
            }
        }

        return $bloqueadas;
    }

    /**
     * A seleção tem alguma fonte cujo preço depende do alvo (emolumento por cartório)?
     *
     * Quem mostra número na tela precisa saber disto: sem alvo, `precoDe()` devolve o piso da
     * vitrine, e um piso exibido como se fosse total vira promessa que o checkout não cumpre.
     *
     * @param  list<string>  $chaves
     */
    public function temPrecoDinamico(array $chaves): bool
    {
        foreach (array_unique($chaves) as $chave) {
            if ($this->registry->get($chave) instanceof FontePrecoDinamico) {
                return true;
            }
        }

        return false;
    }

    /** Rótulo humano dos campos extras exigidos por fonte (requisitos_pf/alvo). */
    private const LABEL_REQUISITO = [
        'birthdate' => 'data de nascimento',
        'nome' => 'nome completo',
        'nome_mae' => 'nome da mãe',
        'rg' => 'RG',
        'orgao_expedidor' => 'órgão expedidor',
        'nome_pai' => 'nome do pai',
        'uf_nascimento' => 'UF de nascimento',
        'nacionalidade' => 'nacionalidade',
        'estado_civil' => 'estado civil',
        'uf' => 'UF de domicílio',
        'ano' => 'ano-base',
    ];

    /**
     * Peso do chip na vitrine. O rodapé do card comporta DOIS rótulos, e sem prioridade explícita
     * quem aparecia era simplesmente quem foi montado primeiro — a entrega assíncrona roubava o
     * lugar do requisito de entrada, e o usuário só descobria que precisava do número da matrícula
     * depois de marcar a consulta. Ordem: o que muda a decisão de compra vem antes.
     */
    public const PESO_ACAO = 4;        // exige algo do usuário ANTES de comprar (certificado, LGPD)

    public const PESO_REQUISITO = 3;   // exige um dado que ele pode não ter, ou limita a cobertura

    public const PESO_ENTREGA = 2;     // o resultado não sai na hora (2 etapas, e-mail)

    public const PESO_NOTA = 1;        // natureza/limite do que vem no resultado

    /**
     * Prazo da 2ª etapa MEDIDO nas entregas reais (`certidao_pedidos`, solicitado_em → concluido_em),
     * no lugar do "alguns dias úteis" genérico, que é o prazo que o tribunal publica e espantava quem
     * precisa da certidão no dia. Medição de 24/11/2026: criminal SAJ 3, 6, 30 e 61 min (2 de CPF);
     * criminal eproc 1 e 1 min. Só entra aqui fonte com medição que sustente a frase: a cível e a
     * `certidao_tjsp_direta` do mesmo tribunal já levaram de 18 h a 147 h e seguem no genérico.
     */
    private const PRAZO_DUAS_ETAPAS_MEDIDO = [
        'certidao_tjsp_criminal' => 'Costuma sair em minutos, no máximo em algumas horas. Avisamos quando ficar pronta.',
        'certidao_tjsp_criminal_direta' => 'Costuma sair em minutos, no máximo em algumas horas. Avisamos quando ficar pronta.',
        'certidao_tjsp_criminal_eproc' => 'Costuma sair em minutos, no máximo em algumas horas. Avisamos quando ficar pronta.',
        'certidao_tjsp_criminal_eproc_direta' => 'Costuma sair em minutos, no máximo em algumas horas. Avisamos quando ficar pronta.',
    ];

    /**
     * Especificidades da fonte a mostrar EXPLICITAMENTE ao usuário — o que ela tem de particular
     * além do preço: entrega assíncrona (2 etapas / e-mail), autenticação GOV.BR, dado sensível
     * (LGPD), campos extras p/ CPF e notas livres do config (ex.: restrição de UF). Fonte ÚNICA
     * consumida pela tela de consulta (antes de pagar) e pelo resultado. `nivel` colore o aviso:
     * `atencao` (âmbar, exige ação/consentimento) × `info` (neutro, expectativa); `peso` ordena.
     *
     * Cada item carrega DUAS formas do mesmo aviso: `rotulo` (chip curto, ≤ ~20 chars, usado na
     * vitrine — onde texto corrido serrilhava a altura dos cards) e `texto` (frase inteira, usada
     * no tooltip e no resultado). O rótulo NUNCA substitui o texto: quem tem espaço mostra a frase.
     *
     * @return list<array{nivel:string,peso:int,rotulo:string,texto:string,modal?:string}>
     */
    public function especificidades(string $chave, ?\App\Services\Consultas\Contracts\Fonte $fonte = null): array
    {
        $fonte ??= $this->registry->get($chave);
        $out = [];

        // Entrega assíncrona: o resultado NÃO sai na hora. E-mail × 2-etapas (polling).
        if ($fonte instanceof \App\Services\Consultas\Contracts\FonteEntregaEmail) {
            // Rótulo diz o que o usuário PERDE (não sai na hora) e o teto do prazo; "E-mail 3d"
            // sozinho parecia nome de canal, não de espera. Dia abrevia com D MAIÚSCULO.
            $dias = $fonte->prazoEmailDias();
            $out[] = ['nivel' => 'info', 'peso' => self::PESO_ENTREGA, 'rotulo' => "Chega em até {$dias}D", 'texto' => "Não sai na hora: o resultado chega por e-mail em até {$dias} ".($dias === 1 ? 'dia' : 'dias').'. Fica arquivado em Meus Arquivos e avisamos quando chegar.'];
        } elseif ($fonte instanceof \App\Services\Consultas\Contracts\FonteDuasEtapas) {
            // Texto GENÉRICO de propósito: nem toda fonte de 2 etapas entrega certidão. A matrícula
            // do RI Digital sai carimbada "não vale como certidão" — prometer "certidão emitida"
            // aqui contradizia o chip vizinho da própria fonte.
            $prazo = self::PRAZO_DUAS_ETAPAS_MEDIDO[$chave] ?? 'Pode levar alguns dias úteis, avisamos quando ficar pronto.';
            $out[] = ['nivel' => 'info', 'peso' => self::PESO_ENTREGA, 'rotulo' => '2 etapas', 'texto' => 'Sai em 2 etapas: o pedido é protocolado e o documento é emitido depois. '.$prazo];
        }

        // Autenticação do solicitante. O produto NÃO retém credencial GOV.BR de usuário — a
        // custódia é de certificado digital —, então a vitrine não pode sugerir login gov.br.
        if ((bool) config("advocacia.catalogo_fontes.{$chave}.requer_autenticacao", false)) {
            // "Certificado" sozinho lia como CERTIDÃO no meio de um catálogo cheio delas — e são
            // coisas opostas: uma é o documento que o usuário RECEBE, a outra é a credencial que
            // ele precisa TER antes de comprar. Cabe nos 20 chars do rodapé com um de sobra.
            $out[] = ['nivel' => 'atencao', 'peso' => self::PESO_ACAO, 'rotulo' => 'Certificado digital', 'texto' => 'Exige certificado digital do solicitante.'];
        }

        // 🔴 Pesquisa processual NÃO é certidão, e o catálogo inteiro em volta é de certidão.
        // O que a origem devolve é a relação de processos mais o ESPELHO da tela de consulta do
        // tribunal — sem número de certidão, sem validade, sem fé pública. O usuário 533 comprou
        // `tjsp_primeiro_grau` (lote 324, 2026-08-17) esperando a certidão do TJSP e recebeu o
        // print do e-SAJ. O chip é derivado do GRUPO (`advocacia.grupos.processual`), não de uma
        // segunda lista: fonte processual nova nasce avisada sem ninguém lembrar de declarar.
        // PESO_REQUISITO porque muda a decisão de compra — quem quer certidão não quer esta.
        if (in_array($chave, (array) config('advocacia.grupos.processual.fontes', []), true)) {
            $out[] = [
                'nivel' => 'atencao',
                // PESO_ACAO, acima de PESO_REQUISITO: no empate com `CPF indisponível` (que também
                // é 3 e é declarado antes) o aviso caía dentro do "+N", que é `span` e não abre
                // nada — foi o que aconteceu no card do TJRJ/eproc no print de 2026-08-19. Os
                // demais pesos respondem "dá para comprar?"; este responde "é isto que você quer
                // comprar?", que é a pergunta anterior a todas — e a única cujo erro só aparece
                // depois de pago.
                'peso' => self::PESO_ACAO,
                'rotulo' => 'Não é certidão',
                'texto' => 'Esta é uma PESQUISA no acervo do órgão: devolve a relação de '
                    .'processos em que o CPF/CNPJ figura como parte, mais o espelho da tela de '
                    .'consulta. Não é certidão, não tem número de certidão, validade nem fé '
                    .'pública, e não serve para instruir processo, licitação ou cartório.',
            ];
        }

        // Dado sensível de terceiro (LGPD art. 11) — declaração de finalidade obrigatória.
        if (in_array($chave, $this->chavesSensiveis(), true)) {
            $out[] = ['nivel' => 'atencao', 'peso' => self::PESO_ACAO, 'rotulo' => 'LGPD', 'texto' => 'Dado sensível de terceiro: exige declaração de finalidade (LGPD).'];
        }

        // (Removido em 2026-07-28: o aviso "Para CPF, informe também: ..." na vitrine. Ao escolher
        // o alvo, o painel já abre o formulário com exatamente esses campos marcados com * — o
        // aviso antecipava, em texto, uma informação que a própria tela pede logo em seguida.
        // A EXIGÊNCIA continua: `requisitos_pf` segue validado no controller e no submit do JS.)

        // Notas livres específicas da fonte (ex.: restrição de UF), declaradas no config. Aceita
        // duas formas: string solta (legado — sem rótulo curto, cai no genérico) ou
        // ['rotulo' => 'Só RJ', 'texto' => '...'] quando a nota precisa virar chip na vitrine.
        // `peso` é opcional: nota que exige um dado do usuário (ou restringe a UF coberta) declara
        // PESO_REQUISITO para ganhar o slot de quem só descreve o resultado.
        // `modal` (opcional) nomeia um painel de detalhe que a vitrine abre no clique do chip —
        // para cobertura que é LISTA (o usuário quer procurar a UF dele, e tooltip não se pesquisa).
        // `nivel` (opcional, default `info`): nota que LIMITA o documento entregue (não só descreve
        // o resultado) declara `atencao` pra sair em âmbar — mesmo tratamento visual do LGPD e do
        // "Não é certidão", que também respondem "isto muda o que você recebe". Sem o override, uma
        // ressalva de cobertura real (ex. "Sem eproc") ficava visualmente igual a uma nota neutra.
        // Quem não conhece o campo cai no `info` de sempre.
        foreach ((array) config("advocacia.catalogo_fontes.{$chave}.especificidades", []) as $nota) {
            $texto = is_array($nota) ? (string) ($nota['texto'] ?? '') : (string) $nota;
            if ($texto === '') {
                continue;
            }
            $out[] = [
                'nivel' => is_array($nota) && ($nota['nivel'] ?? null) === 'atencao' ? 'atencao' : 'info',
                'peso' => is_array($nota) ? (int) ($nota['peso'] ?? self::PESO_NOTA) : self::PESO_NOTA,
                'rotulo' => is_array($nota) ? (string) ($nota['rotulo'] ?? 'Observação') : 'Observação',
                'texto' => $texto,
                'modal' => is_array($nota) ? (string) ($nota['modal'] ?? '') : '',
            ];
        }

        return $out;
    }

    /**
     * O selo "Receita" deste card — ou `null` quando a consulta não depende do cadastro.
     *
     * 🔴 **Existe porque a busca extra é invisível e o usuário paga a conta do que ela não achar.**
     * Uma consulta que precisa do município da sede não pergunta nada na tela: se o cadastro do
     * alvo estiver vazio, o motor busca de graça na Receita antes de rodar; se nem lá houver, a
     * fonte sai INDISPONÍVEL e o usuário descobre depois de esperar o lote. Foi o desfecho dos
     * lotes #653 e #658 (2026-09-15) — `cnd_municipal` e `ceat_trt` em `nao_aplicavel` por falta de
     * município. O selo antecipa o que decide a compra: de que dado esta consulta depende.
     *
     * A lista vive em `config/dados_receita.php` e é MEDIDA pelo `DadosDaReceitaCoberturaTest`,
     * que remove cada grupo do alvo e pergunta `aplicavelPara()`. Fonte nova que passe a depender e
     * não seja declarada quebra o teste — não sai vendida sem aviso.
     *
     * ⚠️ **"Para CNPJ" abre a frase quando a fonte também aceita CPF.** O Valores a Receber é as
     * duas coisas, e no CPF o dado equivalente é a data de NASCIMENTO, que não vem da Receita:
     * sem o recorte, o selo prometeria à consulta de CPF uma busca que não acontece ali.
     *
     * @return array{rotulo:string,texto:string}|null
     */
    public function seloDadosReceita(string $chave, ?\App\Services\Consultas\Contracts\Fonte $fonte = null): ?array
    {
        $grupos = (array) config("dados_receita.fontes.{$chave}", []);

        if ($grupos === []) {
            return null;
        }

        // `endereco` ABSORVE `municipio`: quem precisa do logradouro precisa da cidade, e listar os
        // dois sai "o município e a UF da sede e o endereço da sede (município, logradouro e
        // número)" — a mesma palavra duas vezes na mesma frase.
        if (in_array('endereco', $grupos, true)) {
            $grupos = array_values(array_diff($grupos, ['municipio']));
        }

        $frases = (array) config('dados_receita.grupos', []);
        $lista = implode(' e ', array_values(array_filter(array_map(
            static fn (string $grupo): string => (string) ($frases[$grupo] ?? ''),
            $grupos,
        ))));

        if ($lista === '') {
            return null;
        }

        $fonte ??= $this->registry->get($chave);
        $aceitaPf = $fonte !== null
            && in_array('PF', array_map('strtoupper', $fonte->aceitaPessoa()), true);

        return [
            // Curto porque divide a linha do cabeçalho com a tarja de documentos aceitos
            // ("CNPJ e CPF"). O órgão é o recado; o campo exato fica no tooltip.
            'rotulo' => 'Receita',
            'texto' => ($aceitaPf ? 'Para CNPJ, esta' : 'Esta')
                ." consulta depende {$lista}. Se o cadastro do alvo não tiver, buscamos na "
                .'Receita Federal antes, sem consumir saldo.',
        ];
    }

    /** Chaves de fonte marcadas como sensíveis (dado pessoal sensível LGPD art. 11). */
    public function chavesSensiveis(): array
    {
        return array_keys((array) config('advocacia.fontes_sensiveis', []));
    }

    /** A seleção contém alguma fonte sensível? (dispara a exigência da declaração LGPD). */
    public function selecaoTemSensivel(array $chaves): bool
    {
        return array_intersect(array_unique($chaves), $this->chavesSensiveis()) !== [];
    }

    /**
     * A fonte pede o motivo da consulta mesmo sobre CNPJ? Dado sensível e ato de cartório pedem. Nas
     * demais, só o CPF pede: dado público de empresa não precisa de finalidade declarada (31/12/2026).
     */
    public function pedeMotivoDeEmpresa(string $chave): bool
    {
        return in_array($chave, $this->chavesSensiveis(), true)
            || $chave === 'pesquisa_previa_bens' || str_starts_with($chave, 'registradores_');
    }

    /**
     * A fonte aceita este tipo de pessoa como alvo? (PF | PJ). Fonte inexistente/não registrada
     * => false. Autoridade única do gate PF x PJ, lida pela validação do lote avulso e pela tela.
     */
    public function aceitaTipo(string $chave, string $tipoPessoa): bool
    {
        return $this->registry->aceitaTipo($chave, $tipoPessoa);
    }

    /**
     * Fontes da seleção que NÃO aceitam o tipo do alvo — o lote avulso rejeita (422) quando
     * não-vazio. Ex.: alvo CPF com `sintegra`/`cadastro` (PJ-only) na seleção.
     *
     * @return list<string>
     */
    public function fontesIncompativeis(array $chaves, string $tipoPessoa): array
    {
        return array_values(array_filter(
            array_unique($chaves),
            fn (string $c) => ! $this->aceitaTipo($c, $tipoPessoa),
        ));
    }

    /**
     * Campos complementares exigidos pelas fontes PF selecionadas. Esses dados viajam apenas no
     * payload do lote; não criam uma segunda entidade de pessoa física.
     *
     * @return list<string>
     */
    public function requisitosPf(array $chaves): array
    {
        $requisitos = [];
        foreach (array_unique($chaves) as $chave) {
            $requisitos = array_merge($requisitos, $this->requisitosPfDe($chave));
        }

        return array_values(array_unique($requisitos));
    }

    /**
     * Requisitos PF de UMA fonte.
     *
     * A versão plural une os requisitos de todas as fontes da seleção, e essa união é ela mesma um
     * colapso: se a fonte A pede `birthdate` e a B pede `rg`, exigir os dois de todo alvo PF
     * bloqueia a A por falta de um dado que só a B usa. Quem raciocina por CÉLULA
     * (`Aplicabilidade\AplicabilidadeMatriz`) precisa do requisito da fonte isolada.
     *
     * @return list<string>
     */
    public function requisitosPfDe(string $chave): array
    {
        return array_values((array) config("advocacia.requisitos_pf.{$chave}", []));
    }

    /**
     * Grupos alternativos de documento de identidade PF (RG × CIN) de UMA fonte — o OU exclusivo
     * que `requisitosPfDe()`, sendo uma lista única (E), não consegue expressar.
     *
     * @return list<list<string>>
     */
    public function requisitosPfAlternativosDe(string $chave): array
    {
        return array_values((array) config("advocacia.requisitos_pf_alternativos.{$chave}", []));
    }

    /**
     * Campos complementares exigidos de qualquer alvo pelas fontes selecionadas. Ex.: `ano` na
     * consulta de autuações do IBAMA, independentemente de o documento ser CPF ou CNPJ.
     *
     * @return list<string>
     */
    public function requisitosAlvo(array $chaves): array
    {
        $requisitos = [];
        foreach (array_unique($chaves) as $chave) {
            $requisitos = array_merge($requisitos, $this->requisitosAlvoDe($chave));
        }

        return array_values(array_unique($requisitos));
    }

    /**
     * Requisitos de alvo (PF e PJ) de UMA fonte — ver `requisitosPfDe()` para o porquê do singular.
     *
     * @return list<string>
     */
    public function requisitosAlvoDe(string $chave): array
    {
        return array_values((array) config("advocacia.requisitos_alvo.{$chave}", []));
    }

    /** Chaves válidas para seleção avulsa (registradas + prontas). Memoizado por instância. */
    public function chavesDisponiveis(?string $tipoPessoa = null, ?int $userId = null): array
    {
        if ($this->somenteRegistro) {
            $chaves = array_keys($this->registry->todas());

            return $tipoPessoa === null ? $chaves : array_values(array_filter($chaves, fn ($chave) => $this->aceitaTipo($chave, $tipoPessoa)));
        }

        $ator = \App\Support\Consultas\CndEstadualAdministrativa::ator();
        $memo = ($tipoPessoa !== null ? strtoupper($tipoPessoa) : 'TODOS').'|'.($userId ?? 'publico')
            .'|'.($ator?->id ?? 'sem-ator').'|'.(int) ($ator?->is_admin ?? false);
        if ($ator !== null && isset($this->chavesDisponiveisMemo[$memo])) {
            return $this->chavesDisponiveisMemo[$memo];
        }

        $chaves = [];
        foreach ($this->grupos($tipoPessoa, $userId, true) as $grupo) {
            foreach ($grupo['fontes'] as $fonte) {
                if ($fonte['selecionavel']) {
                    $chaves[] = $fonte['chave'];
                }
            }
        }

        return $this->chavesDisponiveisMemo[$memo] = $chaves;
    }

    /**
     * Por que a fonte ficou de fora da assinatura, em português, para quem está comprando.
     *
     * Mora aqui, e não no controller, porque desde 2026-08-17 três telas dizem a mesma frase: a
     * etapa 3 de `/app/consultas` (antes do débito), a resposta do `executarFontes` e o painel.
     *
     * @var array<string, string>
     */
    public const MOTIVO_NAO_MONITORAVEL_LABEL = [
        'sensivel' => 'Dado sensível: exige declaração de finalidade a cada consulta',
        'requer_dados' => 'Precisa de um dado do alvo (matrícula, CAR, ano, nascimento) que a assinatura ainda não guarda',
        'indisponivel' => 'Indisponível para consulta no momento',
        'repasse' => 'Paga emolumento de cartório a cada ciclo. Faça a consulta quando precisar.',
        'tem_vigilancia' => 'Acompanhamento de processos é na Vigilância',
        'muda' => 'Esta fonte não produz veredito comparável: o ciclo não teria o que avisar.',
    ];

    /**
     * Para onde a recusa manda o cliente. Mora junto do rótulo para os dois nunca divergirem: a
     * tela lê `destino_url`/`destino_label` do `descreverNaoMonitoraveis`, sem segunda cópia em
     * Blade. Só `tem_vigilancia` tem destino hoje; os demais motivos não têm onde ir (repasse
     * é consulta avulsa, e nada a destrava na tela). Motivo ausente aqui = recusa sem botão.
     *
     * @var array<string, array{url: string, label: string}>
     */
    public const MOTIVO_NAO_MONITORAVEL_DESTINO = [
        'tem_vigilancia' => ['url' => '/app/vigilancia', 'label' => 'Abrir a Vigilância'],
    ];

    /**
     * Aceita só os dois modos conhecidos; qualquer outro valor (typo) lança, em vez de ser
     * coagido. Coagir para frequência faria a Renovação recusar o que vende. Também limita o memo
     * de `chavesMonitoraveis` às duas chaves válidas.
     *
     * @throws \InvalidArgumentException
     */
    private static function normalizarModo(string $modo): string
    {
        if ($modo !== MonitoramentoAssinatura::MODO_FREQUENCIA && $modo !== MonitoramentoAssinatura::MODO_VENCIMENTO) {
            throw new \InvalidArgumentException(sprintf(
                'Modo de monitoramento inválido "%s": use "%s" ou "%s".',
                $modo, MonitoramentoAssinatura::MODO_FREQUENCIA, MonitoramentoAssinatura::MODO_VENCIMENTO,
            ));
        }

        return $modo;
    }

    /**
     * A Vigilância está ligada E cobre a fonte? Um só `app()` por chamada (cada build arrasta o
     * `TribunalRouter` e um provider) e `cobreFonte()` memoizado por chave nesta instância: este
     * gate roda a cada clique de `calcular-custo-fontes`, uma vez por fonte processual.
     */
    private function vigilanciaCobre(string $chave): bool
    {
        $vigilancia = app(VigilanciaPartes::class);
        if (! $vigilancia->habilitada()) {
            return false;
        }

        return $this->vigilanciaCobreMemo[$chave] ??= $vigilancia->cobreFonte($chave);
    }

    /**
     * Por que esta fonte NÃO entra em monitoramento recorrente, ou null se entra.
     *
     * Autoridade única do gate de CRIAÇÃO: a tela de monitoramento, o `criarAssinatura`, a
     * contratação (`ContratarRecorrencia`, `ConsultaController`) e a Renovação leem daqui. O gate
     * guarda a criação, NÃO o ciclo: o disparo do ciclo não o consulta, então assinatura já criada
     * não é reavaliada. Sem isso a regra vivia espalhada — o controller barrava só o sensível e a tela
     * só oferecia kit, então "o que dá pra monitorar" não tinha resposta em lugar nenhum.
     *
     * Quatro motivos, e a diferença entre eles importa porque os donos são diferentes:
     *
     * - `indisponivel` : não é vendável nem avulsa hoje (fonte em manutenção, pausada na origem ou
     *                    despublicada pelo admin). Volta junto com a consulta avulsa, nada a fazer
     *                    aqui.
     * - `repasse`      : fonte `FontePrecoDinamico` — o valor cobrado é emolumento de terceiro que a
     *                    NOSSA conta paga, com margem fina por cima. Barrada em AMBOS os modos, de
     *                    propósito: a regra "nenhum robô gasta emolumento sem pedido de usuário"
     *                    (CLAUDE.md) não admite que o pedido aconteça uma vez e o gasto se repita
     *                    sozinho. Medido em produção: `cetesb_cnd` custa R$ 165,68 por ciclo — em
     *                    cadência diária (mínimo permitido) são R$ 4.970/mês numa só assinatura,
     *                    quase tudo dinheiro de terceiro; `certidao_florestal_mg` R$ 79,80,
     *                    `certidao_obito` R$ 29,50, `obito_registro` R$ 8,00. Também é absurdo
     *                    semântico: óbito é fato imutável, renová-lo é pagar taxa em loop.
     *                    Decisão do dono do produto, sabendo que ela tira uma capacidade:
     *                    `certidao_florestal_mg` era renovável (validade default 120 dias) e deixa
     *                    de ser na Renovação. A decisão é pela interface, nunca por lista de chaves:
     *                    fonte de repasse nova nasce barrada.
     * - `sensivel`     : dado sensível (LGPD art. 11) SEM finalidade declarada para acompanhar a
     *                    assinatura. O safeguard do `executarFontes` exige declaração POR consulta
     *                    e o disparo agendado não tem humano digitando — então quem destrava é
     *                    `$finalidadeDeclarada`: a declaração feita na contratação fica congelada
     *                    em `monitoramento_assinaturas.sensivel_finalidade` e o ciclo a carimba no
     *                    lote de cada execução. Sem declaração (ou com ela vencida, ver
     *                    `advocacia.sensivel.monitoramento_validade_dias`), continua barrada.
     * - `requer_dados` : a fonte precisa de um campo que o alvo não carrega (nº da matrícula, CAR,
     *                    ano, nascimento). O ciclo só conhece `cnpj/uf/crt`, e a assinatura não tem
     *                    onde guardar esse campo congelado — falta a coluna. Destravável: é trabalho
     *                    nosso, não decisão de terceiro.
     *
     * `$modo` (`MonitoramentoAssinatura::MODO_FREQUENCIA` | `MODO_VENCIMENTO`) diz de qual produto
     * se pergunta: a repetição por frequência ou a Renovação por vencimento. Hoje todos os motivos
     * valem nos dois modos, exceto `tem_vigilancia` e `muda`, que são
     * só da frequência. Valor desconhecido lança `InvalidArgumentException`.
     *
     * Exceção por config (`monitoramento.gate.excecoes`, lista de chaves): reabre para a frequência
     * uma fonte barrada por `tem_vigilancia` ou `muda` (juízos de produto), sem deploy — mesmo
     * mecanismo de `CONSULTAS_FONTES_PAUSADAS`. 🔴 NUNCA alcança `repasse` nem `indisponivel` (é
     * consultada depois deles), nem `sensivel` (gate LGPD art. 11: a finalidade declarada congelada na
     * assinatura é o único destrave) nem `requer_dados` (inviabilidade: o ciclo falharia sempre e a
     * assinatura se pausaria sozinha). Se alcançasse, uma variável de
     * ambiente restauraria o cenário de R$ 4.970/mês de emolumento e a garantia mais dura do produto
     * passaria a depender de config.
     *
     * Certidão renovável (`RenovacaoCertidao::fonteEmiteCertidao`) NÃO é motivo de recusa: a regra
     * da frequência é oferta, e `cnd_estadual`, `cnd_municipal`, `crf_fgts` e `cndt` são as únicas
     * entradas monitoráveis de `situacao_geral`. A tela só SUGERE a renovação (`sugerirRenovacao`).
     *
     * - `tem_vigilancia`: (só frequência) `FonteProcessual` cuja parte a Vigilância acompanha de fato
     *                    (flag ligada + `cobreFonte()`). Condicional: processual sem a interface
     *                    (MP-SP, CARF, CVM) e processual que a Vigilância não cobre seguem na frequência.
     * - `muda`        : (só frequência) fonte sem veredito e sem chip de contagem — o diff não tem
     *                    o que comparar, então o aviso de mudança não dispararia nunca.
     *
     * Precedência: indisponivel > repasse > tem_vigilancia > muda > sensivel > requer_dados. O repasse vem ANTES de
     * sensível e de requer_dados porque dizer "precisa de matrícula" quando a verdade é "isto gasta
     * dinheiro de terceiro a cada ciclo" é a pior das duas mensagens: destravar o dado não
     * resolveria nada.
     */
    public function motivoNaoMonitoravel(string $chave, ?string $tipoPessoa = null, bool $finalidadeDeclarada = false, string $modo = MonitoramentoAssinatura::MODO_FREQUENCIA): ?string
    {
        if ($chave === \App\Support\Consultas\CndEstadualAdministrativa::CHAVE || \App\Support\FonteSensivel::somenteAdmin($chave)) {
            return 'indisponivel'; // Piloto manual, sem emissão recorrente.
        }
        $modo = self::normalizarModo($modo);

        if (! in_array($chave, $this->chavesDisponiveis($tipoPessoa), true)) {
            return 'indisponivel';
        }

        // Repasse de emolumento nunca entra em ciclo automático, em nenhum modo, e vem antes de
        // `sensivel`/`requer_dados` (ver precedência no docblock).
        if ($this->registry->get($chave) instanceof FontePrecoDinamico) {
            return 'repasse';
        }

        // Exceção operacional por config: pula SÓ `tem_vigilancia` e `muda` (juízos de produto) e
        // segue para `sensivel` e `requer_dados` (gate LGPD e inviabilidade), que ela não reabre.
        // Vem DEPOIS do repasse/indisponivel de propósito: ver docblock.
        $excecao = $modo === MonitoramentoAssinatura::MODO_FREQUENCIA
            && in_array($chave, array_map('strval', (array) config('monitoramento.gate.excecoes', [])), true);

        // Só na frequência, e só onde a Vigilância realmente cobre: processual sem a interface ou sem
        // cobertura por documento não tem para onde ir e fica na repetição.
        if (! $excecao && $modo === MonitoramentoAssinatura::MODO_FREQUENCIA
            && $this->registry->get($chave) instanceof FonteProcessual
            && $this->vigilanciaCobre($chave)) {
            return 'tem_vigilancia';
        }

        // Só na frequência: o produto vende o AVISO de mudança, e a fonte sem veredito e sem chip de
        // contagem não tem sinal que o diff compare. Vencimento é guiado pela validade do documento.
        // Derivado dos mapas do presenter, nunca de lista escrita aqui.
        if (! $excecao && $modo === MonitoramentoAssinatura::MODO_FREQUENCIA
            && in_array($chave, ResultadoDetalhePresenter::chavesSemVeredito(), true)
            && ! in_array($chave, ResultadoDetalhePresenter::chavesComContagem(), true)) {
            return 'muda';
        }

        // Sensível entra na repetição QUANDO existe finalidade declarada para carregar junto: é a
        // declaração congelada na assinatura que o ciclo carimba no lote de cada execução, no
        // lugar do humano que digitaria o texto na consulta avulsa. Sem ela, a trava continua.
        if (! $finalidadeDeclarada && in_array($chave, $this->chavesSensiveis(), true)) {
            return 'sensivel';
        }

        if ($this->requisitosAlvo([$chave]) !== []) {
            return 'requer_dados';
        }

        // 🔴 Requisito de PF só barra alvo PF. Sem o tipo em mãos o corte continua conservador (é
        // o caso do `criarAssinatura`, que julga a seleção antes de conhecer o alvo), mas quando o
        // tipo é conhecido — a contratação na etapa 3 congela FONTE × ALVO — julgar um CNPJ pela
        // exigência de data de nascimento tirava a CND Federal do monitoramento de toda pessoa
        // jurídica, que é justamente a assinatura mais vendida do produto.
        if (strtoupper((string) $tipoPessoa) !== 'PJ' && $this->requisitosPf([$chave]) !== []) {
            return 'requer_dados';
        }

        return null;
    }

    /**
     * Fontes que podem virar assinatura de monitoramento contínuo. Subconjunto estrito de
     * `chavesDisponiveis()` — monitorar o que não se vende avulso não faria sentido.
     *
     * @return list<string>
     */
    public function chavesMonitoraveis(?string $tipoPessoa = null, bool $finalidadeDeclarada = false, string $modo = MonitoramentoAssinatura::MODO_FREQUENCIA): array
    {
        $modo = self::normalizarModo($modo);
        $memo = ($tipoPessoa !== null ? strtoupper($tipoPessoa) : 'TODOS')
            .($finalidadeDeclarada ? '|LGPD' : '')
            .'|'.$modo;
        if (isset($this->chavesMonitoraveisMemo[$memo])) {
            return $this->chavesMonitoraveisMemo[$memo];
        }

        return $this->chavesMonitoraveisMemo[$memo] = array_values(array_filter(
            $this->chavesDisponiveis($tipoPessoa),
            fn (string $chave) => $this->motivoNaoMonitoravel($chave, $tipoPessoa, $finalidadeDeclarada, $modo) === null,
        ));
    }

    /**
     * Fontes da seleção que não podem ser monitoradas, mapeadas pelo motivo. Não-vazio => o
     * `criarAssinatura` rejeita (422) e a mensagem nomeia a fonte e o porquê.
     *
     * @return array<string, string> chave da fonte => motivo (`indisponivel`|`repasse`|`sensivel`|`requer_dados`)
     */
    public function fontesNaoMonitoraveis(array $chaves, ?string $tipoPessoa = null, bool $finalidadeDeclarada = false, string $modo = MonitoramentoAssinatura::MODO_FREQUENCIA): array
    {
        $out = [];
        foreach (array_unique(array_map('strval', $chaves)) as $chave) {
            if ($motivo = $this->motivoNaoMonitoravel($chave, $tipoPessoa, $finalidadeDeclarada, $modo)) {
                $out[$chave] = $motivo;
            }
        }

        return $out;
    }

    /**
     * O mapa de `fontesNaoMonitoraveis` já em prosa de tela: nome comercial da fonte + o motivo
     * explicado. Existe para que a etapa 3 da consulta, a resposta do executar e o painel digam a
     * MESMA frase — cada um formatando por conta própria é como "sensível" vira três textos.
     *
     * @param  array<string, string>  $barradas  chave => motivo
     * @return list<array{chave: string, nome: string, motivo: string, motivo_label: string, destino_url: ?string, destino_label: ?string}>
     */
    public function descreverNaoMonitoraveis(array $barradas): array
    {
        $out = [];
        foreach ($barradas as $chave => $motivo) {
            $out[] = [
                'chave' => (string) $chave,
                'nome' => \App\Support\NomeFonte::de($chave),
                'motivo' => (string) $motivo,
                'motivo_label' => self::MOTIVO_NAO_MONITORAVEL_LABEL[$motivo] ?? (string) $motivo,
                'destino_url' => self::MOTIVO_NAO_MONITORAVEL_DESTINO[$motivo]['url'] ?? null,
                'destino_label' => self::MOTIVO_NAO_MONITORAVEL_DESTINO[$motivo]['label'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * Das fontes dadas, as certidões que também podem ser renovadas por vencimento. SÓ sugestão de
     * tela: nada aqui recusa fonte, e a frequência segue aceitando todas (ver o docblock de
     * `motivoNaoMonitoravel`). Ordem e chaves da entrada preservadas.
     *
     * @param  list<string>  $chaves
     * @return list<array{chave: string, nome: string}>
     */
    public function sugerirRenovacao(array $chaves): array
    {
        $out = [];
        foreach (array_unique(array_map('strval', $chaves)) as $chave) {
            if (\App\Support\Monitoramento\RenovacaoCertidao::fonteEmiteCertidao($chave)) {
                $out[] = ['chave' => $chave, 'nome' => \App\Support\NomeFonte::de($chave)];
            }
        }

        return $out;
    }

    /** Preço total (R$) de uma seleção para UM alvo, SEM desconto de kit (soma bruta). */
    public function precoSelecao(array $chaves): float
    {
        return round(array_sum(array_map(fn ($c) => $this->precoDe($c), array_unique($chaves))), 2);
    }

    /**
     * Custo do PROVEDOR (InfoSimples) por fonte, em R$ — o que pagamos por consulta. Fonte única:
     * config('consultas.fontes.{chave}'), a mesma que o gate de preço por fonte do admin usa; 0
     * quando a fonte não tem custo externo (cadastro/derivadas). Serve pra barrar venda abaixo do
     * custo (kit e fonte avulsa leem daqui — a regra do custo mora com quem conhece o preço).
     */
    public function custoDe(string $chave): float
    {
        if ($chave === \App\Support\Consultas\CndEstadualAdministrativa::CHAVE) {
            return $this->custoDe('cnd_estadual');
        }

        return (float) config("consultas.fontes.{$chave}", 0);
    }

    /** Custo total do provedor (R$) de uma seleção de fontes — piso de preço de um kit. */
    public function custoSelecao(array $chaves): float
    {
        return round(array_sum(array_map(fn ($c) => $this->custoDe($c), array_unique($chaves))), 2);
    }

    /**
     * Resumo de preço de um kit para o PAINEL ADMIN: fontes válidas, preço cheio (bruto) e preço
     * final do kit (fixo ou com desconto%). INDEPENDE de segmentação/usuário — o admin vê o preço
     * do kit em si, não o preço escopado a um comprador.
     *
     * @return array{fontes: list<string>, bruto: float, total: float}
     */
    public function resumoKit(\App\Models\ConsultaKit $kit): array
    {
        $fontes = array_values(array_intersect((array) $kit->fontes, $this->chavesDisponiveis()));
        $bruto = $this->precoSelecao($fontes);

        return ['fontes' => $fontes, 'bruto' => $bruto, 'total' => $this->totalDoKit($kit, $bruto)];
    }

    /**
     * Kits da vitrine VISÍVEIS pro usuário: todos os globais ativos de `publico='todos'` mais os
     * `selecionados` atribuídos a ele. `ativo` (+`publico`) decide a visibilidade — `sistema` não
     * gate mais nada aqui (é só proteção de exclusão no admin).
     *
     * @return list<array{id: int, nome: string, slug: string, descricao: ?string, desconto_percentual: float, preco_fixo: ?float, fontes: list<string>, preco_bruto: float, preco_total: float}>
     */
    public function kits(int $userId): array
    {
        $out = [];
        $usuario = \App\Models\User::find($userId);
        $franquia = app(\App\Services\Consultas\FranquiaCota::class);
        $restantes = $usuario ? $franquia->restantes($usuario) : null;
        foreach ($this->kitsAtivosPara($userId) as $kit) {
            // Preço do PRÓPRIO kit (resumoKit = totalDoKit), nunca via precificar/kitPara: dois kits
            // visíveis com o mesmo conjunto de fontes fariam o kitPara devolver o de menor total, e
            // o card do mais caro exibiria o preço do mais barato. O admin (resumoKit) já mostra o
            // preço de cada kit — a vitrine tem de bater com ele.
            $resumo = $this->resumoKit($kit);
            if ($resumo['fontes'] === []) {
                continue;
            }
            $out[] = [
                'id' => $kit->id,
                'nome' => $kit->nome,
                'slug' => $kit->slug,
                'descricao' => $kit->descricao,
                'desconto_percentual' => (float) $kit->desconto_percentual,
                'preco_fixo' => $kit->preco_fixo !== null ? (float) $kit->preco_fixo : null,
                'fontes' => $resumo['fontes'],
                'preco_bruto' => $resumo['bruto'],
                'preco_total' => $resumo['total'],
                'sistema' => (bool) $kit->sistema,
            ] + $this->kitParaComprador($kit, $resumo['fontes'], $userId, $usuario, $restantes);
        }

        // Vitrine é ESCADA em dois degraus, não a `ordem` do admin:
        // 1) a escada do contador (`sistema`) abre a lista — é a porta de entrada do produto e
        //    evita que "Licitação" (contador) e "Kit Licitação" (advocacia) caiam coladas;
        // 2) dentro de cada bloco, preço crescente (grátis primeiro).
        // Sort do PHP é estável desde a 8.0 → empate de preço preserva a `ordem` do admin.
        usort($out, fn (array $a, array $b) => [! $a['sistema'], $a['preco_total']]
            <=> [! $b['sistema'], $b['preco_total']]);

        return $out;
    }

    /**
     * O que o kit custa para QUEM VÊ o card (18/12/2026). `preco_total` é o preço do kit em si, o
     * mesmo do admin, e o card mostrava R$ 12,89 a quem tem Investigação 15 enquanto a revisão
     * dava R$ 0,00: as duas consultas entram na cota dele. Aqui o unitário sai com o desconto do
     * plano (`precoDe`), o kit aplica a regra dele (`precosComKit`) e a cota é alocada como na
     * revisão (`FranquiaCota::alocar`, um alvo). Repasse nunca entra na cota: emolumento é de terceiro.
     *
     * @param  list<string>  $fontes
     * @param  array<string, int>|null  $restantes
     * @return array{preco_comprador: float, preco_comprador_bruto: float, na_cota: int, preco_fora_da_cota: float}
     */
    private function kitParaComprador(\App\Models\ConsultaKit $kit, array $fontes, int $userId, ?\App\Models\User $usuario, ?array $restantes): array
    {
        $unitarios = [];
        foreach ($fontes as $chave) {
            $unitarios[$chave] = $this->precoDe($chave, [], $userId);
        }
        $bruto = round(array_sum($unitarios), 2);
        $precos = $this->precosComKit($unitarios, $bruto, $kit);
        $cabe = $usuario && $fontes !== []
            ? app(\App\Services\Consultas\FranquiaCota::class)->alocar($usuario, array_map(fn (string $c) => ['alvo' => 'kit', 'fonte' => $c], $fontes), $restantes)
            : [];
        $naCota = 0;
        $fora = 0.0;
        foreach ($precos as $chave => $preco) {
            if (($cabe['kit|'.$chave] ?? false) && $preco > 0 && ! \App\Support\Consultas\AcordoComercial::ehRepasse($chave)) {
                $naCota++;
            } else {
                $fora += $preco;
            }
        }

        return [
            'preco_comprador' => round(array_sum($precos), 2),
            'preco_comprador_bruto' => $bruto,
            'na_cota' => $naCota,
            'preco_fora_da_cota' => round($fora, 2),
        ];
    }

    /**
     * Presets PESSOAIS de um usuário (consulta_kits com user_id) para a tela: fontes restritas
     * às disponíveis, preço = SOMA (sem desconto — desconto é exclusivo de kit global do admin).
     *
     * @return list<array{id: int, nome: string, slug: string, descricao: ?string, fontes: list<string>, preco_total: float}>
     */
    public function presets(int $userId): array
    {
        $disponiveis = $this->chavesDisponiveis();
        // Busca nacional pode compor plano salvo (19/11/2026); some se o ator perdeu o gate.
        $user = \App\Models\User::find($userId);
        if ($user?->podeBuscaNacional()) {
            $disponiveis[] = \App\Support\Api\PrecoBuscaNacional::CHAVE_COTA;
        }

        $out = [];
        foreach (\App\Models\ConsultaKit::doUsuario($userId)->ativos()->get() as $preset) {
            $fontes = array_values(array_diff(array_intersect((array) $preset->fontes, $disponiveis), array_filter($disponiveis, \App\Support\FonteSensivel::somenteAdmin(...))));
            if ($fontes === []) {
                continue;
            }
            $out[] = [
                'id' => $preset->id,
                'nome' => $preset->nome,
                'slug' => $preset->slug,
                'descricao' => $preset->descricao,
                'fontes' => $fontes,
                'preco_total' => $user ? $this->precoPreset($fontes, $user) : $this->precoSelecao($fontes),
            ];
        }

        return $out;
    }

    /**
     * Preço de vitrine de um plano salvo. A busca nacional não tem `precoDe` (não é fonte do
     * catálogo): entra pelo preço único por alvo de {@see \App\Support\Api\PrecoBuscaNacional}.
     *
     * @param  list<string>  $fontes
     */
    public function precoPreset(array $fontes, \App\Models\User $user): float
    {
        $chave = \App\Support\Api\PrecoBuscaNacional::CHAVE_COTA;
        $preco = $this->precoSelecao(array_values(array_diff($fontes, [$chave])));
        if (in_array($chave, $fontes, true)) {
            $preco += (float) app(\App\Services\Investigacao\FontesInvestigacaoCompleta::class)
                ->itemBuscaNacional($user->accountOwner())['preco'];
        }

        return round($preco, 2);
    }

    /**
     * Kit VISÍVEL pro usuário cuja lista de fontes DISPONÍVEIS bate exatamente com a seleção
     * (menor preço efetivo pro comprador vence em empate de conjunto — cobre kit fixo e kit %).
     * Ajustou a seleção → sem kit: kit é preset, não bundle.
     */
    public function kitPara(array $chaves, int $userId): ?\App\Models\ConsultaKit
    {
        $selecao = array_values(array_unique($chaves));
        sort($selecao);

        $match = null;
        $melhorTotal = null;
        foreach ($this->kitsAtivosPara($userId) as $kit) {
            // Descartar o que já é impossível antes de resolver todo o catálogo. A interseção
            // ainda é necessária porque um kit pode incluir fontes hoje indisponíveis.
            if (array_diff($selecao, (array) $kit->fontes) !== []) {
                continue;
            }
            $disponiveis ??= $this->chavesDisponiveis();
            $fontesKit = array_values(array_unique(array_intersect((array) $kit->fontes, $disponiveis)));
            sort($fontesKit);
            if ($fontesKit !== $selecao) {
                continue;
            }
            $bruto ??= $this->precoSelecao($selecao);
            $total = $this->totalDoKit($kit, $bruto);
            if ($melhorTotal === null || $total < $melhorTotal) {
                $match = $kit;
                $melhorTotal = $total;
            }
        }

        return $match;
    }

    /** Preço final (R$) que o kit cobra por alvo: fixo quando definido, senão soma bruta com desconto%. */
    private function totalDoKit(\App\Models\ConsultaKit $kit, float $bruto): float
    {
        if ($kit->preco_fixo !== null) {
            return round((float) $kit->preco_fixo, 2);
        }

        return round($bruto * max(0, 100 - (float) $kit->desconto_percentual) / 100, 2);
    }

    /**
     * Aplica o desconto/rateio do kit aos unitários, mas PULA fonte elegível ao preço fixo por
     * plano (decisão 2026-08-22, Felipe): "kit reflete o que o comprador já paga somando as fontes
     * avulsas, não dá desconto por cima" — o unitário dela já É o preço do plano do comprador
     * (`precoDe()`), e kit não desconta de novo em cima disso, nem no % nem no preço fixo. Kit só
     * segue descontando as fontes de EXCEÇÃO da seleção (`vinculos_societarios`, repasse ONR) —
     * hoje isso é raro (a maioria dos kits é 100% InfoSimples, e vira passe-livre pelo unitário).
     *
     * @param  array<string, float>  $unitarios
     * @return array<string, float>
     */
    private function precosComKit(array $unitarios, float $bruto, ?\App\Models\ConsultaKit $kit): array
    {
        if ($kit === null) {
            return $unitarios;
        }

        // Conjunto com preço decidido (`kits_desconto_em_tudo`): o percentual vale em todas as fontes,
        // para o débito ser o total que o card anuncia.
        $elegiveis = in_array($kit->slug, (array) config('advocacia.kits_desconto_em_tudo', []), true) ? [] : array_filter(
            $unitarios,
            fn ($_, $chave) => $this->precoJaEDoPlano($chave) || $this->precoSemDesconto($chave),
            ARRAY_FILTER_USE_BOTH,
        );
        $resto = array_diff_key($unitarios, $elegiveis);

        if ($resto === []) {
            return $unitarios;
        }

        $brutoResto = round(array_sum($resto), 2);
        if ($kit->preco_fixo !== null) {
            $alvoResto = round(max(0, (float) $kit->preco_fixo - array_sum($elegiveis)), 2);
            $precosResto = $this->ratearFixo($resto, $brutoResto, $alvoResto);
        } else {
            $fator = max(0, 100 - (float) $kit->desconto_percentual) / 100;
            $precosResto = [];
            foreach ($resto as $chave => $unitario) {
                $precosResto[$chave] = round($unitario * $fator, 2);
            }
        }

        return array_merge($elegiveis, $precosResto);
    }

    /**
     * Precificação autoritativa de uma seleção para UM alvo. O preço de kit é aplicado POR FONTE
     * (o estorno de falha devolve o preço unitário efetivamente cobrado — precosVenda): kit por %
     * escala cada fonte pelo fator; kit por preço FIXO rateia o valor entre as fontes proporcional
     * ao unitário (resto de arredondamento cai na fonte mais cara). 🔴 Fonte elegível ao preço FIXO
     * por plano (2026-08-22) fica de FORA do desconto/rateio do kit — o unitário dela já É o preço
     * do plano do comprador, e o kit não desconta em cima disso (`precosComKit()`).
     *
     * @return array{precos: array<string, float>, bruto: float, total: float, desconto_reais: float, kit: ?array{id: int, nome: string, desconto_percentual: float, preco_fixo: ?float}}
     */
    /**
     * @param  array  $alvo  quando informado, fontes de preço dinâmico são cotadas PARA ESTE alvo.
     *                       Sem ele, valem os preços de referência (piso) — bom para vitrine,
     *                       jamais para cobrar uma fonte de repasse.
     */
    public function precificar(array $chaves, int $userId, array $alvo = []): array
    {
        FontesRetiradas::validar($chaves);
        // Separar a CND em lotes territoriais não desfaz o kit da seleção original. Este flag
        // nasce exclusivamente no agrupador, depois da validação; não integra payload público.
        if (($alvo['_cnd_complemento_kit'] ?? false) && array_intersect(['cnd_estadual', 'cnd_estadual_propria'], $chaves) === []) {
            unset($alvo['_cnd_complemento_kit']);
            $preco = $this->precificar([...$chaves, 'cnd_estadual'], $userId, $alvo);
            $preco['bruto'] = round(max(0, $preco['bruto'] - $this->precoDe('cnd_estadual', $alvo, $userId)), 2);
            unset($preco['precos']['cnd_estadual']);
            $preco['total'] = round(array_sum($preco['precos']), 2);
            $preco['desconto_reais'] = round(max(0, $preco['bruto'] - $preco['total']), 2);

            return $preco;
        }
        if (\App\Support\Consultas\ExigeDeposito::algumaBloqueada($chaves, $userId)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'fontes' => \App\Support\Consultas\ExigeDeposito::MOTIVO,
            ]);
        }

        // Cortesia total zera a TABELA, nunca o repasse: emolumento de cartório é dinheiro de
        // terceiro, não margem nossa (ver `AcordoComercial::regra`). A fonte de preço dinâmico sai
        // pelo `precoDe()`, que já a devolve ao custo com margem 0. Sem esta exceção, o acordo de
        // cortesia entregaria matrícula e pesquisa prévia de graça — com a fatura do cartório na
        // nossa conta PJ, sem teto, enquanto durasse a concessão.
        // Canal API: preço de tabela do canal, sem kit e sem desconto de assinatura (o bloco no
        // fim deste método também os pula). Os dois benefícios são de quem compra na tela; aplicá-los
        // aqui derrubaria o preço único abaixo do custo de operar a chamada.
        $canalApi = ($alvo['canal'] ?? null) === \App\Support\Consultas\MargemOnrResolver::CANAL_API;

        if ($this->consumoGratuitoPara($userId)) {
            $precos = [];
            $condicoes = [];
            foreach (array_unique($chaves) as $chave) {
                $condicoes[$chave] = ['motivo' => 'cortesia', 'piso_minimo_aplicado' => false];
                $precos[$chave] = in_array($chave, ['serasa', 'quod_restritivo_acoes'], true) || $this->registry->get($chave) instanceof FontePrecoDinamico
                    ? $this->precoDe($chave, $alvo, $userId, $condicoes[$chave])
                    : 0.0;
            }
            $precos = $this->comPisoDaApi($precos, $canalApi, $condicoes, ! empty($alvo['documento_oficial']), $userId, $alvo);
            $total = round(array_sum($precos), 2);

            return [
                'precos' => $precos,
                'bruto' => $total, 'total' => $total, 'desconto_plano_percentual' => 0.0,
                'desconto_reais' => 0.0, 'kit' => null,
                ...($canalApi ? ['condicoes' => $condicoes] : []),
            ];
        }

        $chaves = array_values(array_unique($chaves));

        $kit = $canalApi ? null : $this->kitPara($chaves, $userId);

        $unitarios = [];
        $condicoes = [];
        $bruto = 0.0;
        foreach ($chaves as $chave) {
            $unitarios[$chave] = $this->precoDe($chave, $alvo, $userId, $condicoes[$chave]);
            $bruto += $unitarios[$chave];
        }
        $bruto = round($bruto, 2);

        // Kit desconta/rateia só a parte da seleção que NÃO é elegível ao preço fixo por plano —
        // fonte elegível passa direto pelo unitário (ver `precosComKit()`).
        $precos = $this->precosComKit($unitarios, $bruto, $kit);

        // Desconto do plano de assinatura, POR CIMA do kit (2026-08-17). Só incide em fonte de
        // preço de tabela: `FontePrecoDinamico` (matrícula, certidão de inteiro teor) é repasse de
        // emolumento cotado no cartório — descontar ali sairia do nosso caixa, não da margem.
        // 🔴 Fonte elegível ao preço FIXO por plano (2026-08-22) também pula este bloco, pelo mesmo
        // motivo do kit acima: o unitário dela já É o preço do plano — descontar de novo duplicaria.
        $descontoPlano = $canalApi ? 0.0 : $this->descontoPlanoPara($userId);
        if ($descontoPlano > 0.0) {
            $fatorPlano = (100.0 - $descontoPlano) / 100;
            foreach ($precos as $chave => $preco) {
                if ($this->registry->get($chave) instanceof FontePrecoDinamico) {
                    continue;
                }
                if ($this->precoJaEDoPlano($chave)) {
                    continue;
                }
                if ($this->precoSemDesconto($chave)) {
                    continue;
                }
                $precos[$chave] = round($preco * $fatorPlano, 2);
            }
        }

        // O acordo e o piso são finais: kit ou desconto não reduzem o valor negociado.
        // 🔴 Pela API o piso de R$ 1,00 de quem não assina NÃO vale (Felipe, 2026-10-16: "o gratuito
        // pode pagar 30 centavos"): sobra o piso no custo e, logo abaixo, o do canal. Fonte sensível
        // mantém o dela em qualquer canal.
        foreach ($precos as $chave => $preco) {
            $precos[$chave] = match (true) {
                $this->regraComercial($chave, $userId)['modo'] !== 'normal' => $unitarios[$chave],
                $canalApi && ! self::pisoSensivelVale($chave) => round(max((float) $preco, \App\Support\Consultas\CustoFonte::de($chave) ?? 0.0), 2),
                default => \App\Support\Consultas\AcordoComercial::piso($chave, $preco, $userId),
            };
        }
        $antesDoPisoDaBusca = round(array_sum($precos), 2);
        if (! $canalApi) {
            $precos = $this->comPisoDaBusca($precos, $userId);
        }
        // A tela escreve "mínimo por busca" quando isto é verdade: a linha do tribunal mostra
        // R$ 0,25 e o total pode sair R$ 1,00, e o cliente precisa ver por quê.
        $pisoDaBuscaAplicado = round(array_sum($precos), 2) > $antesDoPisoDaBusca;
        $precos = $this->comPisoDaApi($precos, $canalApi, $condicoes, ! empty($alvo['documento_oficial']), $userId, $alvo);
        $total = round(array_sum($precos), 2);

        return [
            'precos' => $precos,
            'bruto' => $bruto,
            'total' => $total,
            'piso_busca_aplicado' => $pisoDaBuscaAplicado,
            'desconto_plano_percentual' => $descontoPlano,
            ...($canalApi ? ['condicoes' => $condicoes] : []),
            // Economia do kit (positiva). Kit por preço fixo ACIMA da soma é um acréscimo válido
            // (admin precifica como quer), então isto pode ser negativo — a UI só mostra a linha
            // quando > 0 (JS: `desconto_por_alvo_reais > 0`; vitrine: `preco_total < preco_bruto`).
            'desconto_reais' => round($bruto - $total, 2),
            'kit' => $kit !== null
                ? [
                    'id' => $kit->id,
                    'nome' => $kit->nome,
                    'desconto_percentual' => (float) $kit->desconto_percentual,
                    'preco_fixo' => $kit->preco_fixo !== null ? (float) $kit->preco_fixo : null,
                ]
                : null,
        ];
    }

    /**
     * Piso por BUSCA dos tribunais de preço único (10/11/2026), rateado de volta por tribunal.
     *
     * Os tribunais da seleção formam uma busca: o total dela é a soma dos unitários, nunca abaixo do
     * custo real com uma margem (`BuscaProcessual::piso`) nem, para quem não assina, de R$ 1,00. No
     * topo a margem também é uma por busca. Na cota diária a conta é por bloco de
     * tribunais. O rateio por `ratearFixo()` mantém o contrato do estorno
     * por fonte: cada tribunal devolve o que pagou. Acordo com cortesia, preço fixo ou custo por fonte
     * fica de fora — vale o acordo.
     *
     * @param  array<string, float>  $precos
     * @return array<string, float>
     */
    private function comPisoDaBusca(array $precos, int $userId): array
    {
        if (! \App\Support\Consultas\BuscaProcessual::ativa()) {
            return $precos;
        }
        $grupo = [];
        $daCotaDiaria = [];
        $topo = true;
        foreach ($precos as $chave => $preco) {
            $modo = $this->regraComercial((string) $chave, $userId)['modo'];
            if (! \App\Support\Consultas\BuscaProcessual::abrange((string) $chave) || ! in_array($modo, ['normal', 'custo_mais', 'ordinarias', 'cota_diaria'], true)) {
                continue;
            }
            if ($modo === 'cota_diaria') {
                $daCotaDiaria[$chave] = (float) $preco;

                continue;
            }
            $grupo[$chave] = (float) $preco;
            $topo = $topo && $modo === 'ordinarias';
        }

        // Cota diária: 1 excedente por bloco de tribunais, o mesmo bloco que gasta 1 da cota
        // (`FranquiaCota::tribunaisPorConsulta`). O rateio fecha DENTRO do bloco: quando a cota cobre
        // os primeiros, o que sobra soma exatamente os blocos que faltaram.
        foreach (array_chunk($daCotaDiaria, \App\Services\Consultas\FranquiaCota::tribunaisPorConsulta(), true) as $bloco) {
            $precos = array_replace($precos, $this->ratearFixo($bloco, round(array_sum($bloco), 2), $this->precoDoBloco(array_keys($bloco), $userId)));
        }
        if ($grupo === []) {
            return $precos;
        }

        $soma = round(array_sum($grupo), 2);
        $piso = \App\Support\Consultas\BuscaProcessual::piso(array_keys($grupo));
        $total = $topo ? $piso : max($soma, $piso, \App\Support\Consultas\AcordoComercial::semAssinaturaPaga($userId)
            ? (float) config('advocacia.busca_processual.piso_nao_assinante', 1.00)
            : 0.0);
        if (round($total, 2) === $soma) {
            return $precos;
        }

        return array_replace($precos, $this->ratearFixo($grupo, $soma, round($total, 2)));
    }

    /**
     * R$ de um bloco de tribunais além da cota do dia: o excedente, nunca abaixo do custo com uma margem.
     *
     * @param  list<string>  $chaves
     */
    private function precoDoBloco(array $chaves, int $userId): float
    {
        return round(max((float) $this->excedentePara($userId), \App\Support\Consultas\BuscaProcessual::piso($chaves)), 2);
    }

    /**
     * Rateia um preço fixo de kit entre as fontes proporcional ao unitário, garantindo que a soma
     * dos preços por fonte fecha EXATO no alvo (o resto de arredondamento vai pra fonte mais cara).
     * Base bruta zero (só fontes grátis) → divide igual. Preserva o contrato de precosVenda usado
     * no estorno por fonte.
     *
     * @param  array<string, float>  $unitarios
     * @return array<string, float>
     */
    private function ratearFixo(array $unitarios, float $bruto, float $alvo): array
    {
        $precos = [];
        $n = count($unitarios);
        if ($n === 0) {
            return $precos;
        }

        if ($bruto <= 0.0) {
            $fatia = round($alvo / $n, 2);
            foreach ($unitarios as $chave => $_) {
                $precos[$chave] = $fatia;
            }
        } else {
            foreach ($unitarios as $chave => $unitario) {
                $precos[$chave] = round($unitario / $bruto * $alvo, 2);
            }
        }

        // Ajuste do resto de arredondamento na fonte mais cara (maior unitário) — comparação ESTRITA
        // (o 4º arg) pra casar o float exato e não pegar uma chave por coerção frouxa.
        $resto = round($alvo - array_sum($precos), 2);
        if ($resto !== 0.0) {
            $maisCara = array_keys($unitarios, max($unitarios), true)[0];
            $precos[$maisCara] = round($precos[$maisCara] + $resto, 2);
        }

        return $precos;
    }

    /**
     * O cadastral grátis é dispensável NESTA seleção?
     *
     * 🔴 **A pergunta é da seleção inteira, nunca da presença de uma chave (2026-11-04).** A regra
     * anterior lia "tem CND estadual na lista?", e com isso UMA fonte dispensável derrubava o
     * cadastral das OUTRAS do mesmo pedido: `cnd_estadual` + `ceat_trt` rodava sem o município da
     * sede, e a CEAT saía `nao_aplicavel` depois de o cliente esperar o lote — o desfecho dos lotes
     * #653/#658 voltando pela porta de trás. Na tela isso quase não aparecia, porque
     * {@see \App\Services\Consultas\CndEstadualMultiUf::grupos()} fatia o lote por UF antes e manda
     * as "outras" num grupo próprio; `LoteRelatorio` e a reconsulta chamam com a seleção inteira.
     *
     * Dispensável é:
     * - a CND Estadual (revenda e caminho próprio): a UF vem do seletor multi-UF, obrigatório na
     *   tela, então não há o que a Receita completar;
     * - na API, o que `api.dispensa_cadastro` declara — consulta endereçada pelo IMÓVEL (lote 976,
     *   2026-10-16), onde o cadastro não alimenta nada e só somava ~0,9 s e uma fonte que o
     *   integrador não pediu. Na tela ele é o card de situação e continua.
     *
     * 🔴 E quem LÊ o cadastro nunca dispensa, mesmo constando acima: a lista é a MEDIDA de
     * `config/dados_receita.php` (`DadosDaReceitaCoberturaTest`), e não uma segunda lista à mão.
     * Fonte que volte a depender para a dispensa de funcionar sozinha, sem ninguém lembrar daqui.
     *
     * @param  list<string>  $chaves
     */
    private function dispensaCadastral(array $chaves, bool $modoApi = false): bool
    {
        if ($chaves === []) {
            return false;
        }

        // Quem MARCOU a consulta cadastral comprou o card: ela é o produto, não insumo.
        if (in_array('cadastro', $chaves, true)) {
            return false;
        }

        $dispensaveis = array_diff(
            array_merge(
                \App\Services\Consultas\CndEstadualMultiUf::CHAVES,
                $modoApi ? (array) config('api.dispensa_cadastro', []) : [],
            ),
            array_keys((array) config('dados_receita.fontes', [])),
        );

        if (array_diff($chaves, $dispensaveis) === []) {
            return true;
        }

        // 🔴 Dispensa por MEDIÇÃO (2026-11-06): a pergunta deixou de ser "está na lista de
        // dispensáveis?" e passou a ser "alguém nesta seleção LÊ o cadastro?". Das 306 fontes PJ,
        // 130 não leem nada dele, e em 90 dias 185 dos 266 lotes que o rodaram não precisavam de
        // campo nenhum — chamada a uma origem de terceiro, ~0,9 s no lote, e um payload que já
        // descreveu a empresa errada (lote #1081).
        //
        // Quem lê é `dados_receita.fontes` (município/endereço/abertura, as do selo) MAIS
        // `dados_receita.tambem_leem` (razão social e UF, que não ganham selo mas são insumo). As
        // duas listas são medidas por teste; não há terceira lista à mão.
        $tambemLeem = (array) config('dados_receita.tambem_leem', []);
        if ($modoApi) {
            // Na API o parâmetro é obrigatório na requisição: a UF declarada na spec nunca falta,
            // então depender só dela não justifica a chamada. Na tela ela é opcional e o cadastral
            // a completa — ali continua.
            $tambemLeem = array_filter($tambemLeem, fn ($grupos) => (array) $grupos !== ['uf']);
        }
        $leem = array_merge(
            array_keys((array) config('dados_receita.fontes', [])),
            array_keys($tambemLeem),
        );

        if (array_intersect($chaves, $leem) !== []) {
            return false;
        }

        // Ninguém lê. Na API não existe card de situação para justificar a chamada, então dispensa
        // sempre. Na tela o card é produto e fica — menos onde o alvo não é o assunto da consulta,
        // caso em que ele descreve outra pessoa.
        return $modoApi
            || array_diff($chaves, (array) config('dados_receita.alvo_nao_e_assunto', [])) === [];
    }

    /**
     * Atributos de consultas_incluidas equivalentes à seleção — é o que o ProcessarConsultaJob
     * consome (deriva as fontes de volta via FonteRegistry::fontesDe). O cadastro (grátis)
     * entra por padrão em PJ, exceto quando a seleção INTEIRA o dispensa
     * ({@see self::dispensaCadastral()}): aí só roda se o usuário o tiver marcado.
     */
    public function atributosDe(array $chaves, string $tipoPessoa = 'PJ'): array
    {
        // Cadastral grátis auto-injetado SÓ em alvo PJ (minhareceita é CNPJ-only + grátis). Em alvo
        // PF não há cadastral grátis: o `cadastro_pf` (receita-federal/cpf) é pago e só roda se o
        // usuário o selecionar — não forçamos uma chamada paga como fazemos com o cadastro PJ.
        //
        // ⚠️ Sem `modoApi` de propósito: aqui se monta a UNIÃO de atributos do lote, e quem recorta
        // o que a API executa é `fontesExecutaveisPara()` via `somenteFontes`.
        $atributos = strtoupper($tipoPessoa) === 'PJ' && ! $this->dispensaCadastral($chaves)
            ? ($this->registry->get('cadastro')?->fornece() ?? [])
            : [];
        foreach (array_unique($chaves) as $chave) {
            $fonte = $this->registry->get($chave);
            if ($fonte) {
                $atributos = array_merge($atributos, $fonte->fornece());
            }
        }

        return array_values(array_unique($atributos));
    }

    /**
     * Chaves que o job pode EXECUTAR para este alvo: a seleção mais o cadastral grátis que
     * `atributosDe()` auto-injeta em PJ.
     *
     * 🔴 Existe por causa do `somenteFontes`, que recorta por CHAVE de fonte. A chave `cadastro`
     * nunca aparece na seleção do usuário — ela é injetada — então um recorte montado só a partir
     * da seleção derrubava justamente a consulta cadastral grátis, que é quem traz razão social,
     * UF e data de início para as fontes seguintes do MESMO alvo.
     *
     * @param  list<string>  $chaves
     * @return list<string>
     */
    public function fontesExecutaveisPara(array $chaves, string $tipoPessoa, bool $modoApi = false): array
    {
        if ($chaves !== []) {
            $chaves = FontesRetiradas::filtrar($chaves);
            if ($chaves === []) {
                return [];
            }
        }
        $chaves = array_values(array_unique($chaves));

        if (! $this->dispensaCadastral($chaves, $modoApi)
            && strtoupper($tipoPessoa) === 'PJ'
            && $this->registry->get('cadastro') !== null) {
            array_unshift($chaves, 'cadastro');
        }

        return array_values(array_unique($chaves));
    }

    /**
     * Etapas do progresso (contrato SSE) derivadas DINAMICAMENTE dos grupos de etapa das
     * fontes selecionadas — substitui o seeder fixo por plano só neste fluxo. Sempre inclui
     * `inicializacao`; `cadastrais` é fixa em PJ e só entra em PF quando uma fonte desse grupo
     * foi selecionada.
     */
    public function etapasDe(array $chaves, string $tipoPessoa = 'PJ'): array
    {
        // Ordem canônica dos grupos (espelha a progressão dos planos do seeder; os grupos
        // do vertical advocacia — judiciais/integridade/passivo — só existem em lote avulso).
        $ordem = ['cadastrais' => 'Dados cadastrais', 'certidoes_federais' => 'Certidões Federais',
            'certidoes_estaduais' => 'Certidões Estaduais/Municipais', 'sancoes' => 'Sanções',
            'certidoes_judiciais' => 'Certidões Judiciais', 'integridade' => 'Integridade e Sanções',
            'ambiental' => 'Regularidade Ambiental', 'passivo' => 'Passivo e Insolvência',
            'credito' => 'Crédito e Restrições',
            'patrimonio' => 'Patrimônio e Ativos',
            // Etapa, não categoria da vitrine: a chave vem de `consultas.fonte_etapa`, que é
            // outro espaço de nomes. O rótulo perdeu o "e Propriedade Rural" em 2026-08-26
            // porque o grupo abriga também o valor de referência do ITBI paulistano, que de
            // rural não tem nada — a barra de progresso anunciava fazenda para quem consultou
            // apartamento.
            'imoveis' => 'Imóveis',
            'processual' => 'Consultas Processuais'];

        // PJ: cadastral sempre roda => etapa 'cadastrais' fixa. PF: só aparece se uma fonte
        // selecionada mapear pra 'cadastrais' (ex.: cadastro_pf), já que nada é auto-injetado.
        // Mesma pergunta das outras duas respostas, no mesmo lugar: etapa, atributo e fonte
        // executada têm de concordar, senão o strip do SSE promete um passo que ninguém roda.
        $presentes = strtoupper($tipoPessoa) === 'PJ' && ! $this->dispensaCadastral($chaves) ? ['cadastrais' => true] : [];
        foreach (array_unique($chaves) as $chave) {
            $grupo = MetadadosFonte::grupo($chave);
            $presentes[$grupo] = true;
        }

        $etapas = [['numero' => 1, 'chave' => 'inicializacao', 'label' => 'Preparando consulta']];
        $n = 1;
        foreach ($ordem as $grupo => $label) {
            if (isset($presentes[$grupo])) {
                $etapas[] = ['numero' => ++$n, 'chave' => $grupo, 'label' => $label];
            }
        }

        return $etapas;
    }
}
