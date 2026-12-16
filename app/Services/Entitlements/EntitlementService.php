<?php

namespace App\Services\Entitlements;

use App\Models\AccountSubscription;
use App\Models\Cliente;
use App\Models\SubscriptionPlan;
use App\Models\User;

class EntitlementService
{
    /** Capabilities tratadas como booleanas por can(). */
    private const BOOLEAN_CAPS = ['pdf_executivo', 'api_tokens', 'clearance_lote', 'clearance_full', 'score_historico', 'agenda_ics'];

    /** Rank de profundidade do auto-monitor (cadastral=gratuito é o mais raso). */
    private const RANK_PROFUNDIDADE = [
        'gratuito' => 0, 'cadastral' => 0, 'validacao' => 1,
        'licitacao' => 2, 'compliance' => 3, 'due_diligence' => 4, 'enterprise' => 4,
    ];

    /** Catálogo compartilhado só durante a leitura do console; nunca memoiza direitos em POST. */
    private function planoDoCatalogo(string $codigo): ?SubscriptionPlan
    {
        $resolver = fn () => $codigo === SubscriptionPlan::CODIGO_FREE
            ? SubscriptionPlan::free() : SubscriptionPlan::where('codigo', $codigo)->first();
        if (! request()->isMethod('GET') || ! request()->is('app/admin', 'app/admin/*')) {
            return $resolver();
        }
        $chave = self::class.':catalogo:'.$codigo;
        if (! request()->attributes->has($chave)) {
            request()->attributes->set($chave, $resolver());
        }

        return request()->attributes->get($chave);
    }

    public function planFor(User $user): SubscriptionPlan
    {
        return \App\Support\Monitoramento\LeituraProcessos::lembrar('plano:'.$user->id, fn () => $this->resolverPlano($user));
    }

    private function resolverPlano(User $user): SubscriptionPlan
    {
        $user = $user->accountOwner();

        $subscription = $user->relationLoaded('subscription')
            ? $user->subscription
            : $user->subscription()
                ->where('status', AccountSubscription::STATUS_ATIVA)
                ->with('plan')
                ->first();

        // Trial manual concede o plano de `trial.plano_manual_codigo` sem criar assinatura nem saldo.
        // Acordos personalizados vigentes conservam seus benefícios próprios.
        if ($user->hasActiveTrial()
            && ! ($subscription?->vigente() && $subscription->plan?->codigo === SubscriptionPlan::CODIGO_PERSONALIZADO)) {
            if (\App\Support\TrialOferta::ehManual($user->trial_source)) {
                return $this->planoTrialManual($user->trial_source);
            }

            return $this->planoDoCatalogo(config('trial.plano_codigo', 'enterprise'))
                ?? new SubscriptionPlan(collect(\Database\Seeders\SubscriptionPlanSeeder::definitions())
                    ->firstWhere('codigo', config('trial.plano_codigo', 'enterprise')));
        }

        return $this->planoDaAssinatura($subscription);
    }

    /**
     * O plano que a conta PAGA, sem o plano emprestado pelo trial.
     *
     * Para toda condição que só se sustenta com a mensalidade entrando: preço de custo, margem ONR
     * zero, fonte inclusa e franquia (`capabilityDePreco`). Trials legados não são assinatura: recebem os
     * recursos do Corporativo, sem o preço de custo dele (lotes 630, 654, 789 — 2026-09-28).
     */
    public function planoContratado(User $user): SubscriptionPlan
    {
        return \App\Support\Monitoramento\LeituraProcessos::lembrar('plano-contratado:'.$user->id, fn () => $this->resolverPlanoContratado($user));
    }

    private function resolverPlanoContratado(User $user): SubscriptionPlan
    {
        $user = $user->accountOwner();

        // Relação já carregada é a MESMA linha (`account_subscriptions.user_id` é único): só falta
        // o filtro de status. Sem isto, precificar N destinos repetia a busca N vezes (prévia do
        // card de monitoramento, 2026-09-29).
        if ($user->relationLoaded('subscription')) {
            $assinatura = $user->subscription;

            return $this->planoDaAssinatura($assinatura?->status === AccountSubscription::STATUS_ATIVA ? $assinatura : null);
        }

        return $this->planoDaAssinatura($user->subscription()
            ->where('status', AccountSubscription::STATUS_ATIVA)
            ->with('plan')
            ->first());
    }

    /**
     * O trial manual é o plano de `trial.plano_manual_codigo` por `trial.validade_dias` (3), sem nada a mais nem a
     * menos: o Escritório desde 09/12/2026 (Felipe), o Comercial de 13/10 a 09/12/2026. Antes disso
     * sobrepunha a oferta Empresarial e se apresentava como `enterprise`. Mantém o código do
     * plano-base para que cota, desconto acima da cota e preço por plano sejam exatamente os dele;
     * só o nome avisa que é trial. `trial_source` segue `trial_empresarial_admin`, identificador
     * interno legado, gravado no banco.
     */
    private function planoTrialManual(?string $trialSource = null): SubscriptionPlan
    {
        // O plano emprestado depende do TIPO de trial (11/11/2026): Comercial ou Integrador.
        $codigo = \App\Support\TrialOferta::planoCodigoDe($trialSource)
            ?? (string) config('trial.plano_manual_codigo', 'escritorio');
        // Sem a linha no banco (ambiente sem planos semeados), a definição do seeder — o mesmo
        // recurso do ramo dos trials legados acima. Cair no Gratuito daria um trial sem cota.
        $base = $this->planoDoCatalogo($codigo)
            ?? new SubscriptionPlan(collect(\Database\Seeders\SubscriptionPlanSeeder::definitions())->firstWhere('codigo', $codigo)
                ?? SubscriptionPlan::free()->getAttributes());
        $plano = clone $base;
        $plano->nome = $base->nome.' (trial)';

        return $plano;
    }

    /**
     * Capability de preço e cota: plano contratado ou o plano do trial manual aprovado pelo admin.
     * Preço de tabela com margem (`desconto_pct`, `preco_avulsa_infosimples`) segue em
     * `capability()`, e o trial usa o do plano que empresta.
     */
    private function capabilityDePreco(User $user, string $key, mixed $default = null): mixed
    {
        return $this->planoDePreco($user)->capability($key, $default);
    }

    private function planoDePreco(User $user): SubscriptionPlan
    {
        $owner = $user->accountOwner();
        if ($owner->hasActiveTrial() && \App\Support\TrialOferta::ehManual($owner->trial_source)
            && ! ($owner->subscription?->vigente() && $owner->subscription?->plan?->codigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO)) {
            return $this->planoTrialManual($owner->trial_source);
        }

        return $this->planoContratado($user);
    }

    private function planoDaAssinatura(?AccountSubscription $subscription): SubscriptionPlan
    {
        if ($subscription === null || ! $subscription->vigente()) {
            return $this->planoDoCatalogo(SubscriptionPlan::CODIGO_FREE);
        }

        $plano = $subscription->plan ?? $this->planoDoCatalogo(SubscriptionPlan::CODIGO_FREE);
        if ($plano->codigo === SubscriptionPlan::CODIGO_PERSONALIZADO) {
            $plano = clone $plano;
            // O acordo parte do melhor plano vendável. As condições já negociadas continuam
            // soberanas (ex.: armazenamento maior, cortesia, preço por fonte e nome próprio).
            $comercial = $this->planoDoCatalogo('corporativo');
            $capabilities = array_replace(
                $comercial?->capabilities ?? [],
                $plano->capabilities ?? [],
                $subscription->acordo_personalizado['beneficios'] ?? [],
            );
            // 🔴 Cota DIÁRIA (08/12/2026) não é herdada do Comercial: o acordo vendeu cota MENSAL, e
            // trocá-la por decisão unilateral mudaria o contrato. Só vale se o acordo a gravar. A linha
            // `personalizado` não conta: o `PlanoPersonalizadoSeeder` a copia do Comercial.
            foreach (['consultas_inclusas_dia', 'cartorio_inclusos_dia', 'excedente_cota'] as $diaria) {
                if (! array_key_exists($diaria, (array) ($subscription->acordo_personalizado['beneficios'] ?? []))) {
                    unset($capabilities[$diaria]);
                }
            }
            // Acordos legados só entram no novo pacote por concessão explícita.
            $capabilities['escada_ordinarias'] = (bool) ($subscription->acordo_personalizado['beneficios']['escada_ordinarias'] ?? false);
            // Cotas herdadas do enterprise antigo não são cláusulas negociadas: acompanham
            // sempre a oferta Comercial vigente, inclusive quando o seed antigo dizia 3.000.
            foreach (['consultas_inclusas_mes', 'certidoes_inclusas_mes', 'protesto_divida_inclusas_mes', 'processos_monitorados_inclusos', 'oabs_monitoradas'] as $cota) {
                if ($comercial?->capability($cota) !== null) {
                    $capabilities[$cota] = $comercial->capability($cota);
                }
            }
            // Somente cotas explicitamente negociadas prevalecem sobre a herança Comercial.
            if (! $capabilities['escada_ordinarias']) {
                $capabilities = array_replace($capabilities, (array) config('planos.legado_acordos', []));
            }
            foreach (\App\Support\Consultas\AcordoComercial::COTAS as $cota) {
                if (isset($subscription->acordo_personalizado['cotas'][$cota])) {
                    $capabilities[$cota] = (int) $subscription->acordo_personalizado['cotas'][$cota];
                }
            }
            $plano->capabilities = $capabilities;
            $plano->assentos_inclusos = max((int) $plano->assentos_inclusos, (int) ($comercial?->assentos_inclusos ?? 0));
            if (isset($subscription->acordo_personalizado['beneficios']['assentos'])) {
                $plano->assentos_inclusos = (int) $subscription->acordo_personalizado['beneficios']['assentos'];
            }
            // O nome negociado do acordo no lugar de "Personalizado", em TODA tela que exibe plano
            // — quem decide permissão lê `codigo`, que não muda. O clone é o que mantém a linha do
            // banco intacta: dois acordos com rótulos diferentes compartilham a mesma linha.
            $plano->nome = \App\Support\Consultas\AcordoComercial::rotulo($subscription->acordo_personalizado)
                ?? $plano->nome;
        }

        return $plano;
    }

    /** Benefício administrativo explícito, inclusive repasse de cartório e canal API. */
    public function consumoGratuito(User $user): bool
    {
        $acordo = \App\Support\Consultas\AcordoComercial::para($user);
        if ($acordo !== null && array_key_exists('modo_consultas', $acordo)) {
            // Cortesia total só quando nenhuma fonte tem cobrança específica.
            return $acordo['modo_consultas'] === 'cortesia'
                && collect($acordo['fontes'] ?? [])->every(fn ($regra) => $regra['modo'] === 'cortesia');
        }

        return $this->planFor($user)->capability('consumo_gratuito', false) === true;
    }

    public function can(User $user, string $cap): bool
    {
        return $this->planFor($user)->capability($cap, false) === true;
    }

    /**
     * Gate efetivo de acesso a um recurso pago.
     *
     * Trial manual aprovado resolve o plano do trial em planFor(); ao vencer, volta à
     * assinatura vigente ou ao Gratuito. Não concede saldo promocional.
     * `export` não é booleana (é lista de formatos) → permitida se houver ≥1 formato.
     */
    public function permits(User $user, string $cap): bool
    {
        if ($cap === 'export') {
            return $this->exportFormats($user) !== [];
        }

        if ($cap === 'bi_completo') {
            return $this->capability($user, 'bi', 'basico') === 'completo';
        }

        return $this->can($user, $cap);
    }

    /**
     * Gate fino de export por formato (`csv`, `excel`, `api`) — a lista da capability
     * `export` do plano efetivo manda, incluindo o plano do trial durante o trial.
     */
    public function permitsExportFormat(User $user, string $formato): bool
    {
        return in_array($formato, $this->exportFormats($user), true);
    }

    /**
     * Retenção de histórico do tier em meses. null = ilimitada (planos pagos e trial ativo).
     * Aplica ao HISTÓRICO de consultas (listagem) — o dado nunca é apagado, só sai da
     * listagem até upgrade (guardrail 3 da spec CFO).
     */
    public function retencaoMeses(User $user): ?int
    {
        $meses = $this->capability($user, 'retencao_meses', null);

        return $meses === null ? null : (int) $meses;
    }

    public function capability(User $user, string $key, mixed $default = null): mixed
    {
        return $this->planFor($user)->capability($key, $default);
    }

    /** @return array<int, string> */
    public function exportFormats(User $user): array
    {
        $formats = $this->capability($user, 'export', []);

        return is_array($formats) ? $formats : [];
    }

    /**
     * Desconto comercial do tier, em pontos percentuais (0–100).
     *
     * Incide sobre o que o cliente paga POR USO — hoje, na prática, só consultas avulsas por fonte
     * fora do preço fixo (`CatalogoFontesAvulsas::precificar`). É o incentivo de subida dos tiers
     * caros, no lugar de bloquear recurso operacional por plano.
     *
     * 🔴 **Nunca aplicar em fonte de repasse** (`FontePrecoDinamico`: matrícula e certidão de
     * inteiro teor). Ali o preço é emolumento de cartório repassado — descontar é pagar a
     * diferença do próprio caixa.
     *
     * 🔴 **Nem na vigilância da parte** (`CobrancaMonitoramento::cobrarVigilancia`, desde
     * 2026-08-18). A tabela de lá — R$ 7 / 3 / 2 / 1 por cadência — foi montada com margem de
     * ~R$ 1,00 sobre o custo real do provedor: 25% de desconto na diária dá R$ 5,25 contra custo de
     * R$ 6,00.
     *
     * 🔴 **Nem no monitoramento de PROCESSO** (desde 2026-08-22). Migrou para preço FIXO por plano
     * (`precoVarreduraProcesso()`, capability `preco_varredura_processo`) — mesmo padrão da
     * vigilância e do InfoSimples avulsa. `PrecoMonitoramento::porVarreduraDe` não lê mais este
     * método.
     *
     * Trial usa os preços e benefícios do plano que empresta. Free = 0.
     */
    public function descontoPercentual(User $user): float
    {
        $pct = (float) $this->capability($user, 'desconto_pct', 0);

        return max(0.0, min(100.0, $pct));
    }

    /** Fator multiplicador do desconto do tier (1.0 = sem desconto, 0.88 = 12% off). */
    public function descontoFator(User $user): float
    {
        return round((100.0 - $this->descontoPercentual($user)) / 100, 4);
    }

    /**
     * Margem % sobre repasse ONR (emolumento de cartório + custo de API) — eixo PRÓPRIO, separado
     * de `descontoPercentual()`. Escada 2026-08-21: Corporativo (R$3.000) 5% · Escritório (R$1.200)
     * 10% · Equipe (R$799) 15% · demais 25%. Capability ausente cai no piso conservador
     * (`MargemOnrResolver::PADRAO_PCT`) — nunca em 0, que devolveria o emolumento sem margem.
     *
     * Não reusar `descontoPercentual()` aqui: aquele é proibido em `FontePrecoDinamico` por
     * desenho (repasse não desconta). Este é o número que efetivamente precifica o repasse.
     */
    public function margemOnrPercentual(User $user): float
    {
        // 🔴 Plano CONTRATADO, não o efetivo: o trial resolve `enterprise` (margem 0) e vendia
        // matrícula pelo emolumento puro a quem não paga mensalidade (lote 789, 2026-09-28).
        $pct = (float) $this->capabilityDePreco($user, 'margem_onr_pct', \App\Support\Consultas\MargemOnrResolver::PADRAO_PCT);

        return max(0.0, min(100.0, $pct));
    }

    /**
     * Preço FIXO por plano das fontes avulsas InfoSimples (`CatalogoFontesAvulsas`) — eixo PRÓPRIO,
     * separado de `descontoPercentual()`. Decisão 2026-08-22: Corporativo R$0,40 · Escritório R$0,60
     * · Equipe R$0,80 · demais R$1,00 (piso cheio). Capability ausente cai no piso conservador
     * (`PrecoAvulsaInfosimplesResolver::PADRAO`) — nunca 0, que devolveria a fonte de graça.
     *
     * Não reusar `descontoPercentual()` aqui: para esta categoria de fonte o preço fixo SUBSTITUI o
     * desconto percentual, não soma com ele (ver `CatalogoFontesAvulsas::precoDe/precificar`).
     */
    /**
     * O plano deste usuário paga a consulta AO CUSTO, em vez do preço de tabela?
     *
     * Decisão de 2026-09-02: só o topo (`enterprise` = Corporativo, R$ 3.000). Vive em config
     * porque é decisão comercial, e mora AQUI porque três cobranças diferentes precisam concordar
     * sobre quem paga custo — varredura de processo, vigilância da parte e catálogo avulso. Cada
     * uma com a sua cópia da regra seria a mesma divergência que fez a vigilância cobrar zero onde
     * a varredura cobrava R$ 0,40.
     */
    public function planoAoCusto(User $user): bool
    {
        return in_array(
            $this->planoContratado($user)->codigo,
            (array) config('advocacia.planos_ao_custo', []),
            true,
        );
    }

    public function precoAvulsaInfosimples(User $user): float
    {
        return (float) $this->capability($user, 'preco_avulsa_infosimples', \App\Support\Consultas\PrecoAvulsaInfosimplesResolver::PADRAO);
    }

    /**
     * Fontes que o plano INCLUI a preço zero (`CatalogoFontesAvulsas`), por CHAVE.
     *
     * Eixo separado do preço fixo por plano de propósito: `preco_avulsa_infosimples` é UM número
     * para a categoria toda, então zerá-lo para dar uma fonte de brinde daria todas. Capability
     * ausente = nada incluso; ausência nunca vira brinde por acidente.
     *
     * 🔴 Fonte de repasse (`FontePrecoDinamico`) fica de fora mesmo se alguém a listar aqui — o
     * guard é do `CatalogoFontesAvulsas::inclusaNoPlano()`, que conhece o registry. Emolumento de
     * cartório incluso no plano sairia do nosso caixa a cada pedido.
     *
     * @return array<int, string>
     */
    public function fontesInclusas(User $user): array
    {
        $chaves = $this->capabilityDePreco($user, 'fontes_inclusas', []);

        if (! is_array($chaves)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($chave) => is_string($chave) ? trim($chave) : '',
            $chaves,
        ), fn ($chave) => \App\Support\Consultas\AcordoComercial::permiteGratuidade($chave)));
    }

    /**
     * Preço FIXO por plano da VARREDURA de monitoramento processual (`PrecoMonitoramento`) — eixo
     * PRÓPRIO, separado de `descontoPercentual()`. Decisão 2026-08-22 (3ª aplicação do mesmo
     * padrão de `margemOnrPercentual`/`precoAvulsaInfosimples`): Corporativo R$0,40 · Escritório
     * R$0,60 · Equipe R$0,80 · demais R$1,00 (piso cheio). Capability ausente cai no piso
     * conservador `1.00` — nunca 0, que devolveria a varredura de graça.
     *
     * Não reusar `descontoPercentual()` aqui: o preço fixo SUBSTITUI o desconto do tier para esta
     * cobrança, não soma com ele (ver `PrecoMonitoramento::porVarreduraDe`).
     */
    public function precoVarreduraProcesso(User $user): float
    {
        return (float) $this->capabilityDePreco($user, 'preco_varredura_processo', 1.00);
    }

    /**
     * Mensalidade por processo monitorado, ou `null` quando o plano cobra por verificação
     * (Gratuito: R$ 4,90 a cada 30 dias, 2026-10-08). Plano CONTRATADO: trial não é assinatura.
     */
    public function mensalidadeProcesso(User $user): ?float
    {
        $valor = $this->capabilityDePreco($user, 'preco_mensal_processo');

        return is_numeric($valor) && (float) $valor > 0 ? (float) $valor : null;
    }

    /**
     * Quantas consultas o plano inclui por ciclo, ou `null` quando não há franquia (D13, 2026-09-14).
     *
     * 🔴 Ausência é "sem franquia", jamais "ilimitado" — mesma defesa de `fontesInclusas()` e
     * `precoAvulsaInfosimples()`. Um plano que esqueceu a capability não pode virar consumo
     * infinito por omissão.
     *
     * A unidade é a consulta COM PESO (`App\Support\Consultas\PesoConsulta`): certidão de
     * distribuição judicial consome 2 ou 3.
     */
    public function consultasInclusasMes(User $user): ?int
    {
        $valor = $this->capabilityDePreco($user, 'consultas_inclusas_mes');

        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }

    /**
     * Consultas por DIA (meia-noite de São Paulo) do plano, ou `null` quando o plano não vende cota
     * diária (08/12/2026). Mesmo plano da cota
     * mensal (`capabilityDePreco`): contratado ou trial manual. Acordo personalizado não grava a
     * capability e segue mensal.
     */
    public function consultasInclusasDia(User $user): ?int
    {
        return $this->cotaDiariaDe($user, 'consultas_inclusas_dia');
    }

    /**
     * Cota ESPECIAL por mês (16/12/2026), ou `null` sem ela. Só existe com a cota diária. O trial
     * manual tem a MESMA do plano do teste (Felipe, 16/12/2026: "as mesmíssimas condições do plano"),
     * contada desde o início dele (`FranquiaCota::inicioDoCiclo`). Acordo grava `especiais_inclusas_mes`.
     */
    public function especiaisInclusasMes(User $user): ?int
    {
        if ($this->consultasInclusasDia($user) === null) {
            return null;
        }
        $valor = $this->capabilityDePreco($user, 'especiais_inclusas_mes');
        if (! is_numeric($valor)) {
            $owner = $user->accountOwner();
            $valor = $owner->hasActiveTrial() && \App\Support\TrialOferta::ehManual($owner->trial_source)
                && ! ($owner->subscription?->vigente() && $owner->subscription?->plan?->codigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO)
                ? config('planos.cota_diaria.especiais_mes.'.$this->planoTrialManual($owner->trial_source)->codigo)
                : config('planos.cota_diaria.especiais_mes.'.$this->planoContratado($user)->codigo);
        }

        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }

    /** Atos de cartório por dia sem taxa (só emolumento), ou `null` sem cota diária de cartório. */
    public function cartorioInclusoDia(User $user): ?int
    {
        return $this->cotaDiariaDe($user, 'cartorio_inclusos_dia');
    }

    /** Excedente fixo da cota diária, em R$, ou `null` sem cota diária. */
    public function excedenteCota(User $user): ?float
    {
        if ($this->consultasInclusasDia($user) === null) {
            return null;
        }
        $valor = $this->capabilityDePreco($user, 'excedente_cota');

        return is_numeric($valor) && (float) $valor >= 0 ? (float) $valor : null;
    }

    private function cotaDiariaDe(User $user, string $chave): ?int
    {
        $valor = $this->capabilityDePreco($user, $chave);

        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }

    /**
     * Preço que o plano cobra ACIMA da cota (escada 2026-10), ou `null` sem regra.
     *
     * Tipos: `pct` (custo + %), `fixo` (custo + R$) e `desconto` (% de desconto sobre o preço do
     * Gratuito, com piso no custo). 🔴 Regra do Felipe (2026-10-05): a escada é PERCENTUAL sobre o
     * Gratuito, nunca valor fixo em reais — custo varia por fonte e R$ fixo não acompanha.
     *
     * Lê pelo `capabilityDePreco`: o plano contratado ou, em trial manual, o plano do trial.
     * Forma inválida (tipo desconhecido, valor não numérico, negativo ou desconto acima de 100)
     * vira `null` — o preço segue a regra antiga, nunca um chute.
     *
     * @return array{tipo: string, valor: float}|null
     */
    public function margemAvulsa(User $user): ?array
    {
        return $this->validarMargem($this->capabilityDePreco($user, 'margem_avulsa'));
    }

    /** @return array{tipo: string, valor: float}|null */
    public function margemRelatorios(User $user): ?array
    {
        return $this->validarMargem($this->planoDePreco($user)->margemRelatorios());
    }

    /** @return array{tipo: string, valor: float}|null */
    private function validarMargem(mixed $margem): ?array
    {
        if (! is_array($margem)
            || ! in_array($margem['tipo'] ?? null, ['fixo', 'pct', 'desconto'], true)
            || ! is_numeric($margem['valor'] ?? null)
            || (float) $margem['valor'] < 0
            || ($margem['tipo'] === 'desconto' && (float) $margem['valor'] > 100)) {
            return null;
        }

        return ['tipo' => $margem['tipo'], 'valor' => (float) $margem['valor']];
    }

    /**
     * Quantas certidões de tribunal o plano inclui por ciclo, ou `null` sem franquia (escada
     * 2026-10). Cota PRÓPRIA, separada das consultas: certidão é o que o cliente procura, e 1
     * certidão = 1 da cota, sem peso.
     */
    public function certidoesInclusasMes(User $user): ?int
    {
        $valor = $this->capabilityDePreco($user, 'certidoes_inclusas_mes');

        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }

    /**
     * Quantas pesquisas da cesta "Protesto e dívida ativa" o plano inclui por ciclo, ou `null` sem
     * cesta (repasse de 2026-10-08). Cota própria: protesto resumo e CADIN contam 1 cada e não
     * gastam as consultas. Lê o plano CONTRATADO, como as outras cotas.
     */
    public function protestoDividaInclusoMes(User $user): ?int
    {
        $valor = $this->capabilityDePreco($user, 'protesto_divida_inclusas_mes');

        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }

    /**
     * Localizações (5 fontes Skynet) incluídas por ciclo nos planos investigativos, ou `null` sem
     * franquia mensal. 🔴 O Ilimitado também devolve `null` aqui — quem decide é
     * `localizacaoIlimitada()` + `localizacaoTetoDia()`, nunca a ausência.
     */
    public function localizacaoInclusasMes(User $user): ?int
    {
        $valor = $this->capabilityDePreco($user, 'localizacao_inclusas_mes');

        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }

    /** Localizações por DIA de São Paulo (Investigação 5 e 15, 08/12/2026), ou `null` sem cota diária. */
    public function localizacaoInclusasDia(User $user): ?int
    {
        $valor = $this->capabilityDePreco($user, 'localizacao_inclusas_dia');

        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }

    public function localizacaoIlimitada(User $user): bool
    {
        return $this->capabilityDePreco($user, 'localizacao_ilimitada') === true;
    }

    /** Teto diário (uso justo) da localização ilimitada, ou `null` sem teto declarado. */
    public function localizacaoTetoDia(User $user): ?int
    {
        $valor = $this->capabilityDePreco($user, 'localizacao_teto_dia');

        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }

    /** Consultas de crédito (etapa `credito`) incluídas por ciclo, ou `null` sem franquia. */
    public function creditoInclusasMes(User $user): ?int
    {
        $valor = $this->capabilityDePreco($user, 'credito_inclusas_mes');

        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }

    /**
     * Quantos processos o plano monitora de graça, ou `null` quando não há franquia (D16, 2026-09-14).
     *
     * A franquia é em PROCESSOS e não em varreduras porque a varredura agrupa vários processos
     * numa chamada só (`VarrerProcessosMonitoradosCommand`) — contar chamadas seria ambíguo. E
     * processo é a unidade em que o monitoramento já é vendido.
     */
    public function processosMonitoradosInclusos(User $user): ?int
    {
        $valor = $this->capabilityDePreco($user, 'processos_monitorados_inclusos');

        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }

    /**
     * Quantas OABs a conta pode monitorar, ou `null` sem teto declarado (escada 2026-10: 1 · 3 ·
     * 10 · 30). O DJEN por OAB custa R$ 0; o que o teto limita é o captcha da busca semanal da
     * carteira nos tribunais. `null` (capability AUSENTE) mantém o comportamento de hoje (sem
     * teto), que só vale enquanto a tela está em janela fechada para admin.
     *
     * 🔴 `0` é ZERO, não "sem teto" (decisão F8, 2026-09-30): o plano que declara 0 não inclui
     * OAB. E lê o plano EFETIVO (`capability()`, que enxerga o trial), não o contratado: teto de
     * OAB não é capability de PREÇO — custa ~R$ 0 —, e o trial precisa poder experimentar.
     */
    public function oabsMonitoradasInclusas(User $user): ?int
    {
        $valor = $this->capability($user, 'oabs_monitoradas');
        if (! is_numeric($valor)) {
            return null;
        }

        // OABs extras compradas (add-on mensal, 2026-10-08) somam ao teto — só com assinatura ativa.
        $assinatura = $user->accountOwner()->subscription;
        $extras = $assinatura?->status === AccountSubscription::STATUS_ATIVA ? (int) $assinatura->oabs_extras : 0;

        return max(0, (int) $valor) + max(0, $extras);
    }

    /**
     * A OAB desta conta recebe só os ALERTAS do DJEN, sem a busca da carteira nos tribunais
     * (Gratuito, 2026-10-08). A carteira é o que gasta captcha; o DJEN é API pública. Lê o plano
     * EFETIVO, como o teto de OAB: o trial experimenta a carteira completa.
     */
    public function oabSomenteAlertas(User $user): bool
    {
        return $this->capability($user, 'oab_somente_alertas') === true;
    }

    /** Aplica o desconto do tier a um preço em R$, já arredondado para 2 casas. */
    public function comDesconto(User $user, float $preco): float
    {
        if ($this->consumoGratuito($user)) {
            return 0.0;
        }

        return round($preco * $this->descontoFator($user), 2);
    }

    public function limit(User $user, string $key): ?int
    {
        $value = $this->planFor($user)->{$key};

        return $value === null ? null : (int) $value;
    }

    public function faixaFor(User $user): string
    {
        return $this->planFor($user)->faixa_slug;
    }

    /**
     * Assinatura ativa da CONTA (a do dono): membro herda as condições do dono. Usuário sem conta
     * compartilhada é o próprio dono, e aí vale a relação já carregada (sem query extra por chamada).
     */
    private function assinaturaAtivaDaConta(User $user): ?AccountSubscription
    {
        return $this->contaDoFreio($user)[1];
    }

    /**
     * Dono + assinatura ativa, resolvidos UMA vez. `accountOwner()` não memoiza fora de GET em
     * /app/processos (console/scheduler relê sempre), então quem encadeia teto, ciclo e consumo
     * resolve aqui e repassa, em vez de cada método refazer as consultas.
     *
     * @return array{0: User, 1: ?AccountSubscription}
     */
    private function contaDoFreio(User $user): array
    {
        $dono = $user->accountOwner();

        $subscription = $dono->relationLoaded('subscription')
            ? $dono->subscription
            : $dono->subscription()->where('status', AccountSubscription::STATUS_ATIVA)->first();

        return [$dono, $subscription?->status === AccountSubscription::STATUS_ATIVA ? $subscription : null];
    }

    /**
     * Mensalidade em R$ da assinatura: o maior entre o preço do plano e o valor negociado no acordo.
     * O plano Personalizado é UMA linha de preço 0 compartilhada; o valor real mora em
     * `acordo_personalizado.mensalidade_centavos`. Chave ausente, null ou não numérica vale 0.
     */
    private function mensalidadeDaAssinatura(AccountSubscription $subscription): float
    {
        $doPlano = (int) ($subscription->plan?->preco_mensal_centavos ?? 0);
        $acordo = $subscription->acordo_personalizado;
        $negociado = is_array($acordo) && is_numeric($acordo['mensalidade_centavos'] ?? null)
            ? (int) $acordo['mensalidade_centavos']
            : 0;

        return max($doPlano, $negociado, 0) / 100;
    }

    /**
     * Teto de consumo do monitoramento no ciclo, em R$. 0 = SEM teto (só se gravado explicitamente).
     *
     * Valor explícito em `limite_consumo_automatico` vence sempre, inclusive 0. Campo null deriva
     * max(piso, multiplicador x mensalidade), mensalidade = max(plano, acordo personalizado) — ver config/monitoramento.php.
     * Conta sem assinatura ativa não tem teto derivado: o saldo é o limite.
     */
    public function consumptionCap(User $user): float
    {
        return $this->tetoDaAssinatura($this->assinaturaAtivaDaConta($user));
    }

    /**
     * A assinatura ATIVA da conta (a do dono) de onde o teto é lido, ou null. É a única linha que
     * `consumptionCap()` consulta; tela e gravação do limite usam esta mesma, para que o que o
     * usuário vê, o que salva e o que o freio aplica sejam sempre o mesmo registro.
     */
    public function assinaturaDoFreio(User $user): ?AccountSubscription
    {
        return $this->assinaturaAtivaDaConta($user);
    }

    /**
     * Teto que vale quando o campo `limite_consumo_automatico` está em branco: o mesmo caminho de
     * derivação do `consumptionCap()`, ignorando o valor gravado. É o número que a tela mostra
     * como "padrão".
     */
    public function tetoPadraoDoFreio(User $user): float
    {
        return $this->derivarTeto($this->assinaturaAtivaDaConta($user));
    }

    private function tetoDaAssinatura(?AccountSubscription $subscription): float
    {
        if ($subscription !== null && $subscription->limite_consumo_automatico !== null) {
            return round((float) $subscription->limite_consumo_automatico, 2);
        }

        return $this->derivarTeto($subscription);
    }

    private function derivarTeto(?AccountSubscription $subscription): float
    {
        // Conta SEM assinatura ativa (pré-pago puro) não recebe teto: não há mensalidade de onde
        // derivar, o painel só mostra o editor para quem tem assinatura, e o aviso do freio mandaria
        // o cliente ajustar um limite que ele não alcança. Aqui o saldo é o limite real.
        if ($subscription === null) {
            return 0.0;
        }

        // Campo null com assinatura ativa: deriva da mensalidade do plano que ela aponta.
        // Mensalidade 0 (Gratuito, ou Personalizado sem valor no acordo) vale o piso, nunca 0,
        // que é o sentinela de "sem teto".
        $piso = (float) config('monitoramento.freio.piso', 150.00);
        $multiplicador = (float) config('monitoramento.freio.multiplicador_mensalidade', 3);
        $mensalidade = $subscription !== null ? $this->mensalidadeDaAssinatura($subscription) : 0.0;

        return round(max($piso, $multiplicador * $mensalidade), 2);
    }

    // ---- Fase 5: freio de consumo do auto-monitor (§6.2) + gating de CNPJs monitorados ----

    /** Início do ciclo de consumo do monitor: âncora do grant da assinatura, senão o mês corrente. */
    public function cicloInicioMonitoramento(User $user): \Illuminate\Support\Carbon
    {
        return $this->cicloInicioDaAssinatura($this->assinaturaAtivaDaConta($user));
    }

    private function cicloInicioDaAssinatura(?AccountSubscription $subscription): \Illuminate\Support\Carbon
    {
        $anchor = $subscription?->ultimo_grant_em ?? $subscription?->iniciada_em;

        return $anchor ? \Illuminate\Support\Carbon::parse($anchor) : now()->startOfMonth();
    }

    /** Fim do ciclo de consumo do monitor: início + 1 mês (próxima renovação/grant esperado). */
    public function fimCicloMonitoramento(User $user): \Illuminate\Support\Carbon
    {
        return $this->cicloInicioMonitoramento($user)->copy()->addMonth();
    }

    /**
     * Saldo já consumido pelo auto-monitor no ciclo corrente (deduções type=monitoramento_assinatura).
     * Soma o extrato do DONO da conta: o `SaldoService` debita sempre no dono, então o gasto de todos
     * os membros cai ali e o teto (também do dono) é da conta inteira.
     */
    public function consumoMonitoramentoNoCiclo(User $user): float
    {
        [$dono, $subscription] = $this->contaDoFreio($user);

        return $this->consumoDoDono($dono, $this->cicloInicioDaAssinatura($subscription));
    }

    private function consumoDoDono(User $dono, \Illuminate\Support\Carbon $desde): float
    {
        return abs((float) \Illuminate\Support\Facades\DB::table('credit_transactions')
            ->where('user_id', $dono->id)
            ->where('type', 'monitoramento_assinatura')
            ->where('amount', '<', 0)
            ->where('created_at', '>=', $desde)
            ->sum('amount'));
    }

    /**
     * Disparar um ciclo de custo `$custo` estouraria o cap de consumo automático do usuário?
     * Cap <= 0 (ex.: Free sem inclusos) = sem freio — o saldo é o limite real (monitor grátis é custo 0).
     */
    public function monitoramentoCapEstourado(User $user, float $custo): bool
    {
        // Dono e assinatura resolvidos uma vez para teto, ciclo e consumo (sem cache entre chamadas:
        // o serviço não é singleton e o scheduler muta a assinatura entre ciclos).
        [$dono, $subscription] = $this->contaDoFreio($user);
        $cap = $this->tetoDaAssinatura($subscription);

        if ($cap <= 0) {
            return false;
        }

        $consumo = $this->consumoDoDono($dono, $this->cicloInicioDaAssinatura($subscription));

        return ($consumo + max(0, $custo)) > $cap;
    }

    /** Teto de CNPJs monitorados ativos do tier. null = ilimitado (inclui trial ativo). */
    public function limiteCnpjsMonitorados(User $user): ?int
    {
        return null;
    }

    /** Pode ativar mais um monitoramento? `$ativos` = nº de assinaturas ativas/pausadas hoje. */
    public function podeMonitorarMaisCnpj(User $user, int $ativos): bool
    {
        $limite = $this->limiteCnpjsMonitorados($user);

        return $limite === null || $ativos < $limite;
    }

    /**
     * Nº de CNPJs que ocupam slot do cap: assinaturas ativas ou pausadas, EXCETO as pausadas
     * automaticamente por downgrade (essas ficam preservadas mas fora do cap). Fonte única da
     * contagem de monitorados — usada no gating e na detecção de excedente pós-downgrade.
     */
    public function cnpjsMonitoradosOcupados(User $user): int
    {
        return \App\Models\MonitoramentoAssinatura::where('user_id', $user->id)
            ->whereIn('status', ['ativo', 'pausado'])
            ->where(function ($q) {
                $q->whereNull('pausada_motivo')
                    ->orWhere('pausada_motivo', '!=', \App\Models\MonitoramentoAssinatura::MOTIVO_DOWNGRADE);
            })
            ->count();
    }

    /**
     * O usuário está acima do teto de CNPJs monitorados do tier corrente? Dispara logo após um
     * downgrade (ou quando o admin baixa o limite do plano) e persiste até ele reconciliar.
     * Retorna null quando dentro do limite (ou ilimitado / trial). Senão: { cap, ocupados, excedente }.
     *
     * @return array{cap:int, ocupados:int, excedente:int}|null
     */
    public function excedeLimiteMonitoramento(User $user): ?array
    {
        $limite = $this->limiteCnpjsMonitorados($user);
        if ($limite === null) {
            return null;
        }

        $ocupados = $this->cnpjsMonitoradosOcupados($user);
        if ($ocupados <= $limite) {
            return null;
        }

        return ['cap' => $limite, 'ocupados' => $ocupados, 'excedente' => $ocupados - $limite];
    }

    /**
     * Teto de clientes cadastrados do tier (NÃO conta a empresa própria). null = ilimitado
     * (inclui trial ativo). Espelha limiteCnpjsMonitorados — política "trial libera tudo".
     */
    public function limiteClientes(User $user): ?int
    {
        return null;
    }

    /** Clientes que contam pro cap (exclui a empresa própria, que é auto-criada). */
    public function clientesAtuais(User $user): int
    {
        return Cliente::where('user_id', $user->id)
            ->where('is_empresa_propria', false)
            ->count();
    }

    /** Pode adicionar mais `$novos` cliente(s) não-própria sem estourar o teto do tier? */
    public function podeAdicionarCliente(User $user, int $novos = 1): bool
    {
        $limite = $this->limiteClientes($user);

        return $limite === null || $this->clientesAtuais($user) + $novos <= $limite;
    }

    /**
     * firstOrCreate de cliente respeitando o cap do tier. Chokepoint dos fluxos que
     * nascem cliente automaticamente (import XML, "decidir depois", salvar CNPJs):
     * vincula a um existente (não conta), cria um novo se couber, ou devolve null quando
     * o teto já foi atingido — deixando a nota sem dono (estado "decidir depois" válido).
     */
    public function firstOrCreateClienteComCap(int $userId, string $documento, array $atributos = []): ?Cliente
    {
        $existente = Cliente::where('user_id', $userId)->where('documento', $documento)->first();
        if ($existente !== null) {
            return $existente;
        }

        $user = User::find($userId);
        if ($user === null || ! $this->podeAdicionarCliente($user)) {
            return null;
        }

        return Cliente::create(array_merge($atributos, [
            'user_id' => $userId,
            'documento' => $documento,
            'is_empresa_propria' => false,
        ]));
    }

    // ---- Fase 5.1: gating de frequência e profundidade do auto-monitor por tier ----

    /**
     * Intervalo mínimo permitido entre execuções (dias) — quanto menor, mais frequente.
     * Trial = 1 (sem teto). Usa a capability `frequencia_minima_dias` se houver; senão cai no
     * `frequencia_padrao_dias` do plano (fallback gracioso enquanto o seeder não foi reaplicado).
     *
     * 🔴 **Estava hardcoded em `return 1` até 2026-08-20** — o gate da Fase 5.1 (`dc81e55b`)
     * tinha sido stubado e a cadência virou promessa de vitrine sem cumprimento: a matriz de
     * `/precos` anunciava "Gratuito mensal × pagos diária" lendo a capability, e o produto
     * liberava diário para todo mundo. Lê o plano desde então.
     *
     * 🔴 **O mínimo SEMANAL do Essencial saiu em 2026-10-30, e o degrau que o separa do Pro não
     * é mais a cadência.** Aquela decisão de 2026-08-20 nunca foi semeada (o seeder dá
     * `frequencia_minima_dias = 1` a todo plano pago), e medir mostrou que semear era o erro: a
     * varredura custa R$ 0,0185 em média e é COBRADA POR UNIDADE
     * (`capabilities.preco_varredura_processo`, R$ 1,00 no Essencial), então travar em semanal
     * corta receita nossa em vez de proteger margem. Exposição no dia da retirada: zero conta
     * ativa no Essencial e zero assinatura com `frequencia_dias < 7`. Se um dia a carga apertar
     * (VPS com teto de 40% de CPU), o freio é limite global de fila, não regra por plano.
     * **O teto do Gratuito (30) fica** — é o único degrau sem receita por varredura. O mecanismo
     * aqui continua inteiro: plano com a capability escrita obedece a ela.
     */
    public function frequenciaMinimaMonitoramento(User $user): int
    {
        if ($user->hasActiveTrial()) {
            return 1;
        }

        $plan = $this->planFor($user);

        // ⚠️ O teto vale para quem ASSINA, não para quem só tem conta. O `frequencia_minima_dias`
        // do Gratuito (30) descreve o monitor cadastral DE GRAÇA — e essa regra já é aplicada
        // onde ela nasce (`$produtoGratuito && $frequenciaDias < 30`). Aplicá-la aqui também
        // travaria em mensal o à la carte PAGO de quem não assina, que é justamente o caminho
        // de entrada do produto: a pessoa paga por verificação e mesmo assim não escolheria a
        // cadência. Sem plano pago, sem teto de plano.
        if ($plan->codigo === SubscriptionPlan::CODIGO_FREE) {
            return 1;
        }

        $capability = $this->capability($user, 'frequencia_minima_dias');

        return max(1, (int) ($capability ?? $plan->frequencia_padrao_dias ?? 1));
    }

    public function permiteFrequenciaMonitoramento(User $user, int $dias): bool
    {
        return $dias >= $this->frequenciaMinimaMonitoramento($user);
    }

    /** Profundidade máxima do auto-monitor do tier (trial = due_diligence, libera tudo). */
    public function profundidadeMaximaMonitoramento(User $user): string
    {
        return 'due_diligence';
    }

    /** O plano de monitoramento escolhido (`$codigoPlano`) cabe na profundidade do tier? */
    public function permiteProfundidadeMonitoramento(User $user, string $codigoPlano): bool
    {
        return true;
    }
}
