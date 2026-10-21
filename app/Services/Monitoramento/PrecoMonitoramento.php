<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;

/**
 * Preço do monitoramento processual: R$ 0,60 por VARREDURA de processo.
 *
 * Fonte ÚNICA do preço — a cobrança, os totais da tela e as simulações leem daqui. Duplicar a
 * regra em qualquer um desses pontos produziria fatura que não bate com a tela, que é o pior tipo
 * de bug de billing.
 *
 * **A unidade é a varredura, não o mês** (2026-08-18). Não existe mais faixa de volume: o preço é
 * o mesmo para carteira de 1 e de 1.000.
 *
 * **Preço FIXO por plano, não desconto percentual** (2026-08-22, 3ª aplicação do padrão de
 * `preco_avulsa_infosimples`/`margem_onr_pct`): `porVarreduraDe()` lê
 * `EntitlementService::precoVarreduraProcesso()` (capability `preco_varredura_processo`), que
 * SUBSTITUI o `desconto_pct` do tier — não soma com ele. `porVarredura()` é o valor de tabela
 * (config, sem usuário), usado só como referência/exibição.
 *
 * **Projeção mensal é ESTIMATIVA, sempre.** Quantas varreduras acontecem num mês depende da
 * frequência, e no modo automático quem decide a frequência é o motor (backoff 1 → 2 → 4 dias em
 * `MonitorarProcessoService::agendarProxima`). Por isso os métodos de projeção têm `Estimado` no
 * nome: número fechado de fatura mensal não existe mais neste produto, e prometê-lo na tela seria
 * mentira que a cadência desmente sozinha.
 *
 * Spec: docs/produtos/monitoramento-processos/README.md §Cobrança
 */
class PrecoMonitoramento
{
    /**
     * Dias usados como "um mês" na projeção.
     *
     * 30 e não o tamanho do mês corrente: a projeção compara ritmos (diário × semanal), e um
     * denominador que muda entre fevereiro e março faria o mesmo processo mudar de preço na tela
     * sem nada ter mudado no produto.
     */
    public const DIAS_DO_MES = 30;

    /**
     * Custo por varredura acima do qual, no plano de MENSALIDADE (Gratuito), a cadência para de
     * acelerar para diário e fica no teto (`Processo::FREQUENCIA_MAX_DIAS`). Robô próprio custa
     * só captcha (R$ 0,01–0,03); o PJe do TJBA custa R$ 0,40 — diário passaria da mensalidade.
     */
    public const CUSTO_MAX_VARREDURA_DIARIA_MENSALIDADE = 0.05;

    /** Mensalidade por processo do plano (Gratuito), ou `null` quando ele cobra por verificação. */
    public function mensalidadeProcessoDe(User $user): ?float
    {
        // `??` e não acesso direto: mock parcial (sem construtor) deixa a propriedade sem valor, e
        // a tela que só queria o preço estouraria por isso.
        return ($this->entitlements ?? app(EntitlementService::class))->mensalidadeProcesso($user);
    }

    /**
     * Quanto o MONITORAMENTO cobra nesta varredura (2026-10-08).
     *
     * Plano por verificação: o mesmo `porVarreduraDe()`. Plano de mensalidade (Gratuito): o mês
     * inteiro na varredura que abre o período e R$ 0 nas seguintes, até `cobrado_ate`. A consulta
     * ÚNICA de processo não passa por aqui — ela continua avulsa, por `porVarreduraDe()`.
     */
    public function precoMonitoramentoDe(User $user, ?string $chaveFonte = null, ?Processo $processo = null): float
    {
        $mensal = $this->mensalidadeProcessoDe($user);
        if ($mensal === null) {
            return $this->porVarreduraDe($user, $chaveFonte, $processo);
        }

        return $processo?->cobrado_ate?->isFuture() ? 0.0 : $mensal;
    }

    /**
     * Preço da PRIMEIRA verificação de N processos que ainda vão ser criados, posição a posição.
     *
     * Serve à tela de colar vários CNJ: o total mostrado antes de confirmar tem de ser exatamente o
     * que `CobrancaMonitoramento::cobrarProcesso` debita depois, processo a processo. Por isso passa
     * pelo MESMO `precoDaVarredura` e imita a regra de `dentroDaFranquia`: os monitorados mais
     * antigos são os inclusos, então os novos (criados em ordem) ocupam as `vagas` que sobram na
     * franquia do dono da conta, e só os seguintes pagam a escada da fonte.
     *
     * Mensalidade: processo novo não tem `cobrado_ate` futuro, então toda posição abre o mês cheio
     * (mesmo desfecho de `precoMonitoramentoDe`).
     *
     * @param  list<?string>  $chavesFonte  uma por processo novo, na ordem de criação
     * @return list<float>
     */
    public function primeirasVerificacoes(User $user, array $chavesFonte): array
    {
        $mensal = $this->mensalidadeProcessoDe($user);
        if ($mensal !== null) {
            return array_map(fn () => $mensal, array_values($chavesFonte));
        }

        $limite = $this->entitlements->processosMonitoradosInclusos($user);
        $vagas = $limite === null ? 0 : max(0, $limite - Processo::query()
            ->where('user_id', $user->accountOwner()->id)
            ->where('monitorado', true)
            ->count());

        $precos = [];
        foreach (array_values($chavesFonte) as $i => $chave) {
            $precos[] = $this->precoDaVarredura($user, $chave, fn () => $i < $vagas);
        }

        return $precos;
    }

    /** Unidade do preço do monitoramento na tela: "mês" (Gratuito) ou "verificação". */
    public function unidadeDe(User $user): string
    {
        return $this->mensalidadeProcessoDe($user) !== null ? 'mês' : 'verificação';
    }

    /**
     * Menor intervalo, em dias, entre varreduras deste processo para este plano. Na mensalidade, a
     * fonte com custo real (ou desconhecido) fica no teto de cadência: o mês é preço fechado.
     */
    public function frequenciaMinimaDias(User $user, ?string $chaveFonte): int
    {
        if ($this->mensalidadeProcessoDe($user) === null) {
            return 1;
        }

        $custo = $this->custoDaFonte($chaveFonte);

        return $custo === null || $custo > self::CUSTO_MAX_VARREDURA_DIARIA_MENSALIDADE
            ? Processo::FREQUENCIA_MAX_DIAS
            : 1;
    }

    public function __construct(
        private EntitlementService $entitlements = new EntitlementService,
    ) {}

    /** Preço de tabela por varredura de um processo (sem o desconto do plano). */
    public function porVarredura(): float
    {
        return (float) (config('monitoramento_processos.preco.por_varredura') ?? Processo::PRECO_VARREDURA);
    }

    /**
     * Preço por varredura vigente para este usuário — preço FIXO por plano
     * (`EntitlementService::precoVarreduraProcesso`, capability `preco_varredura_processo`,
     * decisão 2026-08-22). É o valor efetivamente debitado a cada verificação.
     *
     * 🔴 NÃO lê mais `porVarredura()` nem `comDesconto()`/`descontoPercentual()` — o preço fixo
     * SUBSTITUI o desconto do tier para esta cobrança, não soma com ele (mesmo padrão de
     * `preco_avulsa_infosimples`). `porVarredura()` segue existindo só como preço de
     * TABELA/referência.
     */
    public function porVarreduraDe(User $user, ?string $chaveFonte = null, ?Processo $processo = null): float
    {
        return $this->porVarreduraDaFonte($user, $chaveFonte, $processo);
    }

    /**
     * Preço da varredura quando se sabe QUAL fonte vai ser consultada.
     *
     * 🔴 **A varredura não custa o mesmo em todo tribunal, e antes de 2026-09-02 cobrava como se
     * custasse.** Uma verificação no TJSP pela InfoSimples gasta R$ 0,20 do nosso caixa; a mesma
     * verificação pelo e-SAJ ou pelo PJe que lemos com robô próprio gasta R$ 0,00 — portal público,
     * captcha desligado. Um preço único para os dois casos cobra do cliente por um custo que não
     * existe, e foi o que fez o Corporativo pagar R$ 0,40 para varrer um tribunal gratuito.
     *
     * Quem tem escada própria em `advocacia.precos_por_plano` é exatamente a fonte de robô próprio
     * (Corporativo grátis · Escritório R$ 0,20 · Equipe R$ 0,30 · Pro R$ 0,50 · Essencial R$ 0,60).
     * Fonte sem escada — as pagas da InfoSimples — segue no preço fixo por plano de sempre, porque
     * lá o custo é real.
     *
     * ⚠️ **Plano fora da escada cai no preço fixo, nunca em zero.** O Gratuito não tem degrau, e
     * ausência não pode virar varredura de graça — o mesmo princípio defensivo de
     * `fontesInclusas()` e `precoAvulsaInfosimples()`.
     *
     * 🔴 **Plano AO CUSTO (2026-09-02).** O Corporativo (`enterprise`) não paga tabela: paga o
     * repasse da fonte — R$ 0,00 no robô próprio (que a escada já entrega), R$ 0,24 no TJRJ,
     * R$ 0,20 no TRT. Os custos são medidos, não estimados: saem do `header.price` que a própria
     * InfoSimples devolve (`advocacia.custo_provedor`). Fonte sem custo medido cai no preço fixo.
     *
     * ⚠️ Sem `$chaveFonte` o comportamento é o de antes. É o caso das telas que mostram um número
     * de referência da carteira inteira, onde não há UMA fonte a citar.
     */
    public function porVarreduraDaFonte(User $user, ?string $chaveFonte, ?Processo $processo = null): float
    {
        return $this->precoDaVarredura($user, $chaveFonte, fn () => $this->dentroDaFranquia($user, $processo));
    }

    /**
     * O processo cabe na franquia de processos do plano?
     *
     * 🔴 Decisão POR PROCESSO desde 2026-10-01. Antes era da conta inteira (`usado < limite`): o Pro
     * inclui 18 e, com 19 monitorados, as 19 varreduras pagavam — com exatamente 18 também. Agora
     * os N monitorados mais ANTIGOS (`monitorado_desde`, depois `id`) são os inclusos e só o
     * excedente paga; quem desligar um antigo abre a vaga para o seguinte, sem ação de ninguém.
     *
     * Sem processo (cotar um NOVO, ou processo não monitorado) a pergunta é "o próximo cabe?".
     */
    public function dentroDaFranquia(User $user, ?Processo $processo = null): bool
    {
        if ($processo === null || ! $processo->monitorado) {
            return \App\Support\Consultas\FranquiaConsumo::paraUsuario($user->id)['processos']['dentro'];
        }

        $limite = $this->entitlements->processosMonitoradosInclusos($user);

        if ($limite === null) {
            return false;
        }

        $desde = $processo->monitorado_desde ?? $processo->created_at ?? now();

        $antes = Processo::query()
            ->where('user_id', $user->accountOwner()->id)
            ->where('monitorado', true)
            ->where('id', '!=', $processo->id)
            ->where(fn ($q) => $q->whereRaw('COALESCE(monitorado_desde, created_at) < ?', [$desde])
                ->orWhere(fn ($q) => $q->whereRaw('COALESCE(monitorado_desde, created_at) = ?', [$desde])
                    ->where('id', '<', $processo->id)))
            ->count();

        return $antes < $limite;
    }

    /** @param  callable(): bool  $dentroDaFranquia  só avaliada quando a regra chega na franquia */
    private function precoDaVarredura(User $user, ?string $chaveFonte, callable $dentroDaFranquia): float
    {
        if ($this->entitlements->consumoGratuito($user)) {
            return 0.0;
        }

        $codigo = $this->entitlements->planoContratado($user)->codigo;

        if ($chaveFonte !== null && $chaveFonte !== '') {
            // Franquia de monitoramento (D16, 2026-09-14): dentro dela a varredura sai R$ 0,00.
            //
            // 🔴 ANTES da escada por fonte desde 2026-10-01. Toda fonte de robô próprio tem degrau
            // em `precos_por_plano` (Pro R$ 0,50), e com a escada na frente a cota de processos da
            // escada 2026-10 (12/18/60/225) não valia em tribunal nenhum: toda verificação pagava. A
            // escada passa a ser o preço do EXCEDENTE. E antes de `planoAoCusto`, que devolveria o
            // repasse da fonte.
            //
            // ⚠️ NÃO reusa `consumoGratuito`: aquele é o liga-desliga da cortesia total de acordo
            // personalizado, e zeraria monitoramento, vigilância, dossiê e clearance junto.
            //
            // A franquia é em PROCESSOS e não em varreduras — a varredura agrupa processos numa
            // chamada só, e processo é a unidade em que o monitoramento já é vendido. Quais processos
            // cabem: `dentroDaFranquia()`.
            if ($dentroDaFranquia()) {
                return 0.0;
            }

            $escada = (array) config("advocacia.precos_por_plano.{$chaveFonte}", []);

            if (array_key_exists($codigo, $escada)) {
                return max(0.0, (float) $escada[$codigo]);
            }

            // Plano AO CUSTO: paga o repasse da fonte, não a tabela. Vem depois da escada porque
            // lá o robô próprio já está em R$ 0,00 — que é o custo dele. Custo desconhecido cai no
            // preço fixo, nunca em zero.
            if ($this->planoAoCusto($user)) {
                $custo = $this->custoDaFonte($chaveFonte);

                if ($custo !== null) {
                    return $custo;
                }
            }
        }

        return $this->entitlements->precoVarreduraProcesso($user);
    }

    /**
     * O plano deste usuário paga a consulta AO CUSTO?
     *
     * Só o topo da escada (`enterprise` = Corporativo, R$ 3.000), por decisão de 2026-09-02. A
     * lista é config porque é decisão comercial, não regra de negócio.
     */
    public function planoAoCusto(User $user): bool
    {
        return $this->entitlements->planoAoCusto($user);
    }

    /**
     * Quanto ESTA fonte custa do nosso caixa por chamada, ou `null` quando não se sabe.
     *
     * `null` é a resposta honesta para fonte não mapeada, e quem chama tem de tratá-la caindo no
     * preço de tabela — devolver 0.0 aqui venderia de graça toda fonte nova. Quem conhece as
     * tabelas é {@see \App\Support\Consultas\CustoFonte}; aqui fica só o contrato do serviço.
     */
    public function custoDaFonte(?string $chaveFonte): ?float
    {
        if ($chaveFonte === null || $chaveFonte === '') {
            return null;
        }

        return \App\Support\Consultas\CustoFonte::de($chaveFonte);
    }

    /**
     * A fonte que o roteador escolheria para este processo — só a chave, para precificar.
     *
     * Devolve `null` quando o tribunal não é coberto: aí não há varredura para cobrar, e quem
     * barra é `CobrancaMonitoramento` antes de chegar no preço.
     */
    public function chaveFonteDe(?string $numeroCnj, ?int $grau = null): ?string
    {
        return app(TribunalRouter::class)->resolver($numeroCnj, $grau)?->chave();
    }

    /**
     * Preço por varredura em CADA grau de um tribunal — o que a lista de cobertura exibe.
     *
     * Vai grau a grau porque a fonte muda com ele: um grau lido por robô próprio tem escada por
     * plano (Corporativo grátis … Essencial R$ 0,60) e o outro pode cair na gêmea paga da
     * InfoSimples, que custa do nosso caixa e por isso não tem degrau. Repetir o preço do 1º grau
     * nos dois anunciaria na tela um número que a fatura desmente.
     *
     * @param  list<int>  $graus
     * @return array<int, float>
     */
    public function porGrausDe(User $user, string $segmento, array $graus): array
    {
        $router = app(TribunalRouter::class);
        $precos = [];

        foreach ($graus as $grau) {
            $grau = (int) $grau;
            $precos[$grau] = $this->porVarreduraDaFonte(
                $user,
                $router->fonteDoDestino($segmento, $grau)?->chave(),
            );
        }

        return $precos;
    }

    /**
     * A cobertura do `TribunalRouter` com o preço do usuário anotado em cada linha.
     *
     * A tela de cobertura responde "vocês atendem o meu tribunal?" e "quanto custa lá" na mesma
     * leitura: com preço por fonte, um único número no topo da tela deixou de ser verdade para
     * todos os tribunais da lista.
     *
     * @param  list<array{segmento: string, sigla: string, descricao: string, graus: list<int>}>  $cobertura
     * @return list<array{segmento: string, sigla: string, descricao: string, graus: list<int>, precos: array<int, float>}>
     */
    /**
     * A cobertura com o preço do MONITORAMENTO: no Gratuito, a mensalidade em todo tribunal
     * (2026-10-08); nos demais, o preço por verificação de cada grau, como `anotarCobertura`.
     *
     * @param  list<array{segmento: string, sigla: string, descricao: string, graus: list<int>}>  $cobertura
     * @return list<array<string, mixed>>
     */
    public function anotarCoberturaMonitoramento(User $user, array $cobertura): array
    {
        if (($mensal = $this->mensalidadeProcessoDe($user)) === null) {
            return $this->anotarCobertura($user, $cobertura);
        }

        return array_map(function (array $item) use ($mensal) {
            $item['precos'] = array_fill_keys(array_map('intval', $item['graus'] ?? []), $mensal);

            return $item;
        }, $cobertura);
    }

    public function anotarCobertura(User $user, array $cobertura): array
    {
        return array_map(function (array $item) use ($user) {
            $item['precos'] = $this->porGrausDe($user, (string) $item['segmento'], $item['graus'] ?? []);

            return $item;
        }, $cobertura);
    }

    /**
     * Quantas varreduras cabem em 30 dias nesta frequência.
     *
     * Arredonda para BAIXO: a projeção não pode prometer menos do que vai ser cobrado, mas pode
     * prometer um pouco mais do que vai chegar — errar a favor do cliente é o lado seguro numa
     * estimativa que ele lê antes de decidir.
     */
    public function varredurasPorMes(?int $frequenciaDias): int
    {
        return max(1, intdiv(self::DIAS_DO_MES, max(1, (int) $frequenciaDias)));
    }

    /** Gasto mensal ESTIMADO de UM processo nesta frequência, com o desconto do plano. */
    public function mensalEstimadoPorProcesso(User $user, ?int $frequenciaDias): float
    {
        if (($mensal = $this->mensalidadeProcessoDe($user)) !== null) {
            return $mensal;
        }

        return round($this->varredurasPorMes($frequenciaDias) * $this->porVarreduraDe($user), 2);
    }

    /**
     * Gasto mensal ESTIMADO da carteira inteira, somando a frequência REAL de cada processo.
     *
     * Não é `quantidade × preço × 30`: metade da carteira costuma estar em cadência afrouxada, e
     * multiplicar tudo pelo ritmo diário mostraria uma conta que o cliente nunca vai pagar.
     */
    public function mensalEstimadoDe(User $user): float
    {
        // 🔴 Preço POR PROCESSO, não `ciclos × unitário` (2026-09-02). Com a escada por fonte o
        // unitário deixou de existir: no Corporativo, 10 dos 12 tribunais cobertos saem de graça e
        // só TRT2/TJRJ (InfoSimples) custam. Multiplicar a carteira inteira pelo preço genérico
        // mostrava mensalidade para quem não paga nada — a tela desmentida pela própria fatura.
        //
        // E a franquia por processo (2026-10-01): os N mais antigos são os inclusos, a mesma ordem de
        // `dentroDaFranquia()` — calculada aqui de uma vez em vez de uma contagem por processo.
        if (($mensal = $this->mensalidadeProcessoDe($user)) !== null) {
            return round(Processo::query()->where('user_id', $user->id)->where('monitorado', true)->count() * $mensal, 2);
        }

        $memo = [];
        $limite = $this->entitlements->processosMonitoradosInclusos($user);

        $processos = Processo::query()
            ->where('user_id', $user->id)
            ->where('monitorado', true)
            ->orderByRaw('COALESCE(monitorado_desde, created_at), id')
            ->get(['id', 'numero_cnj', 'grau', 'frequencia_dias']);

        $total = $processos->values()
            ->map(function (Processo $processo, int $posicao) use ($user, $limite, &$memo) {
                $chave = (string) $this->chaveFonteDe(
                    $processo->numero_cnj,
                    $processo->grau !== null ? (int) $processo->grau : null,
                );
                $dentro = $limite !== null && $posicao < $limite;

                $memo[$chave.'|'.(int) $dentro] ??= $this->precoDaVarredura($user, $chave === '' ? null : $chave, fn () => $dentro);

                return $this->varredurasPorMes(
                    $processo->frequencia_dias !== null ? (int) $processo->frequencia_dias : null,
                ) * $memo[$chave.'|'.(int) $dentro];
            })
            ->sum();

        return round($total, 2);
    }

    /**
     * O que este usuário REALMENTE pagou de monitoramento nos últimos 30 dias.
     *
     * A projeção responde "quanto vai custar no ritmo de hoje"; esta responde "quanto já saiu do
     * caixa", que é a pergunta que o cliente faz olhando a fatura. As duas convivem porque
     * divergem de propósito: carteira nova ainda não gastou nada, e carteira que pausou por saldo
     * gastou menos do que a projeção prometia.
     *
     * Lê a trilha de crédito (`credit_transactions`), a MESMA fonte da fatura — recalcular a soma
     * a partir da carteira produziria um número que a fatura desmente.
     */
    public function gastoUltimos30DiasDe(User $user, string $tipo = 'monitoramento_processo'): float
    {
        $soma = (float) SaldoTransacao::query()
            ->where('user_id', $user->accountOwner()->id)
            ->where('type', $tipo)
            ->where('created_at', '>=', now()->subDays(self::DIAS_DO_MES))
            ->sum('amount');

        // Débito é gravado NEGATIVO (`SaldoService::logTransaction(-$amount)`); a tela fala em
        // gasto, então o sinal vira aqui e não em cada view.
        return round(abs($soma), 2);
    }

    /** Quantos processos o usuário monitora hoje. */
    public function quantidadeMonitorada(User $user): int
    {
        return Processo::where('user_id', $user->id)->where('monitorado', true)->count();
    }
}
