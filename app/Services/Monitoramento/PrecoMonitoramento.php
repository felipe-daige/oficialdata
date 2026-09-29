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
    public function porVarreduraDe(User $user, ?string $chaveFonte = null): float
    {
        return $this->porVarreduraDaFonte($user, $chaveFonte);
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
    public function porVarreduraDaFonte(User $user, ?string $chaveFonte): float
    {
        if ($this->entitlements->consumoGratuito($user)) {
            return 0.0;
        }

        $codigo = $this->entitlements->planoContratado($user)->codigo;

        if ($chaveFonte !== null && $chaveFonte !== '') {
            $escada = (array) config("advocacia.precos_por_plano.{$chaveFonte}", []);

            if (array_key_exists($codigo, $escada)) {
                return max(0.0, (float) $escada[$codigo]);
            }

            // Franquia de monitoramento (D16, 2026-09-14): dentro dela a varredura sai R$ 0,00.
            //
            // 🔴 Vem ANTES de `planoAoCusto` porque aquele ramo devolve o repasse da fonte e o
            // topo cairia nele, continuando a pagar. E DEPOIS da escada por fonte de propósito:
            // `precos_por_plano` é número escrito à mão por fonte e por tier, e a franquia não
            // pode apagar uma decisão que alguém digitou.
            //
            // ⚠️ NÃO reusa `consumoGratuito`: aquele é o liga-desliga da cortesia total de acordo
            // personalizado, e zeraria monitoramento, vigilância, dossiê e clearance junto.
            //
            // A franquia é em PROCESSOS e não em varreduras — a varredura agrupa processos numa
            // chamada só, e processo é a unidade em que o monitoramento já é vendido.
            if (\App\Support\Consultas\FranquiaConsumo::paraUsuario($user->id)['processos']['dentro']) {
                return 0.0;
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
        $memo = [];

        $total = Processo::query()
            ->where('user_id', $user->id)
            ->where('monitorado', true)
            ->get(['numero_cnj', 'grau', 'frequencia_dias'])
            ->sum(function (Processo $processo) use ($user, &$memo) {
                $chave = (string) $this->chaveFonteDe(
                    $processo->numero_cnj,
                    $processo->grau !== null ? (int) $processo->grau : null,
                );

                $memo[$chave] ??= $this->porVarreduraDaFonte($user, $chave === '' ? null : $chave);

                return $this->varredurasPorMes(
                    $processo->frequencia_dias !== null ? (int) $processo->frequencia_dias : null,
                ) * $memo[$chave];
            });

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
