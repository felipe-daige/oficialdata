<?php

namespace App\Services\Admin;

use App\Models\AccountSubscription;
use App\Models\MercadoPagoPayment;
use App\Models\SubscriptionPlan;
use App\Support\Consultas\AcordoComercial;
use App\Support\Marca;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Auditoria dos dois cards de dinheiro do console admin: de onde vem cada real do MRR e da
 * receita aprovada, linha por linha.
 *
 * 🔴 **Esta classe é a ÚNICA autoridade do MRR.** O KPI do card e o modal de detalhe leem a mesma
 * estrutura justamente para não poderem divergir: o card mostra `total`, o modal mostra as linhas
 * que o somam. Quem calcular MRR em outro lugar vai errar por fora da regra de classificação.
 */
class AuditoriaReceitaService
{
    public const CLASSE_CLIENTE = 'cliente';

    public const CLASSE_INTERNA = 'interna';

    public const CLASSE_VENCIDA = 'vencida';

    public const CLASSE_SEM_PAGAMENTO = 'sem_pagamento';

    private const CICLO_ANUAL = 'anual';

    /**
     * MRR classificado. Só o grupo `cliente` entra no `total` — é o número do card.
     *
     * @return array{total:float,contagem:int,total_geral:float,contagem_geral:int,grupos:array<string,array{rotulo:string,total:float,linhas:array<int,array<string,mixed>>}>}
     */
    public function mrr(): array
    {
        $grupos = [
            self::CLASSE_CLIENTE => ['rotulo' => 'Clientes pagantes', 'total' => 0.0, 'linhas' => []],
            self::CLASSE_INTERNA => ['rotulo' => 'Contas internas', 'total' => 0.0, 'linhas' => []],
            self::CLASSE_VENCIDA => ['rotulo' => 'Vencidas', 'total' => 0.0, 'linhas' => []],
            self::CLASSE_SEM_PAGAMENTO => ['rotulo' => 'Sem pagamento confirmado', 'total' => 0.0, 'linhas' => []],
        ];

        $assinaturas = AccountSubscription::query()
            ->with(['plan', 'user', 'pagamentos' => fn ($q) => $q->where('status', 'approved')->where('tipo', 'subscription')->where('valor', '>', 0)->orderByDesc('created_at')->orderByDesc('id')])
            ->where('status', AccountSubscription::STATUS_ATIVA)
            ->get();

        foreach ($assinaturas as $assinatura) {
            $linha = $this->linha($assinatura);
            $grupos[$linha['classe']]['total'] += $linha['valor'];
            $grupos[$linha['classe']]['linhas'][] = $linha;
        }

        foreach ($grupos as $classe => $grupo) {
            $grupos[$classe]['total'] = round($grupo['total'], 2);
        }

        return [
            'total' => $grupos[self::CLASSE_CLIENTE]['total'],
            'contagem' => count($grupos[self::CLASSE_CLIENTE]['linhas']),
            // Conserva a chave pública; somente pagamentos positivos entram neste grupo.
            'contagem_pagante' => count(array_filter(
                $grupos[self::CLASSE_CLIENTE]['linhas'],
                fn (array $linha) => $linha['valor'] > 0,
            )),
            'total_geral' => round(array_sum(array_column($grupos, 'total')), 2),
            'contagem_geral' => $assinaturas->count(),
            'grupos' => $grupos,
        ];
    }

    /**
     * Receita aprovada, linha por linha, para auditar o card ao lado do MRR.
     *
     * Aqui entram pagamentos positivos aprovados registrados dos dois gateways; o MRR usa
     * somente a parcela de assinatura vinculada à vigência atual. Concessões não são receita.
     *
     * @param  string|null  $desde  Recorte do card (`periodo`); null = histórico inteiro.
     * @return array{total:float,total_geral:float,contagem:int,linhas:array<int,array<string,mixed>>}
     */
    public function receitaAprovada(?string $desde): array
    {
        $base = $this->pagamentosAprovados();

        $linhas = (clone $base)
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->when($desde, fn ($q) => $q->where('p.created_at', '>=', $desde))
            ->orderByDesc('p.created_at')
            ->get(['p.id', 'p.user_id', 'p.valor', 'p.tipo', 'p.pacote', 'p.payment_method', 'p.mp_payment_id', 'p.created_at', 'u.name', 'u.email'])
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'user_id' => $r->user_id ? (int) $r->user_id : null,
                'nome' => $r->name ?? '—',
                'email' => $r->email ?? '—',
                'valor' => round((float) $r->valor, 2),
                'tipo' => $r->tipo ?? '—',
                'pacote' => $r->pacote ?? '—',
                'metodo' => $r->payment_method ?? '—',
                'mp_payment_id' => $r->mp_payment_id,
                'data' => $r->created_at ? Carbon::parse($r->created_at) : null,
            ])
            ->all();

        return [
            'total' => round((float) array_sum(array_column($linhas, 'valor')), 2),
            'total_geral' => round((float) (clone $base)->sum('p.valor'), 2),
            'contagem' => count($linhas),
            'linhas' => $linhas,
        ];
    }

    /** Dinheiro confirmado de clientes, em ambos os gateways; nunca lançamentos do saldo. */
    public function pagamentosAprovados(): \Illuminate\Database\Query\Builder
    {
        return DB::table('mercado_pago_payments as p')->where('p.status', MercadoPagoPayment::STATUS_APPROVED)
            ->where('p.valor', '>', 0)
            ->whereExists(fn ($q) => $q->from('users as pagante')->whereColumn('pagante.id', 'p.user_id')->where('pagante.is_admin', false));
    }

    /**
     * Ids das contas internas, pela MESMA regra de `classificar()`: operador (`is_admin`) ou e-mail
     * no domínio próprio. Tela de dinheiro que precisa tirar o nosso uso lê daqui, não refaz a regra.
     */
    public function usuariosInternos(): \Illuminate\Database\Query\Builder
    {
        $dominio = mb_strtolower(Marca::dominio());

        return DB::table('users')->select('id')->where(fn ($q) => $q->where('is_admin', true)
            ->when($dominio !== '', fn ($q) => $q->orWhereRaw('lower(email) LIKE ?', ['%@'.$dominio])));
    }

    /** Cada caixa pertence ao dono; EXISTS evita multiplicação pelos assentos. */
    public function titularesClientes(): \Illuminate\Database\Query\Builder
    {
        return DB::table('users as titular')->where('titular.is_admin', false)
            ->whereExists(fn ($q) => $q->from('accounts as conta')->whereColumn('conta.owner_user_id', 'titular.id'))
            ->whereNotExists(fn ($q) => $q->from('account_members as assento')->join('accounts as responsavel', 'responsavel.id', '=', 'assento.account_id')
                ->whereColumn('assento.user_id', 'titular.id')->whereColumn('responsavel.owner_user_id', '<>', 'titular.id'));
    }

    /** @return array<string,mixed> */
    private function linha(AccountSubscription $assinatura): array
    {
        $user = $assinatura->user;
        $plano = $assinatura->plan;
        $personalizado = $plano?->codigo === SubscriptionPlan::CODIGO_PERSONALIZADO;
        $acordo = $assinatura->acordo_personalizado ?? [];
        $sinais = [];
        $pagamento = $assinatura->pagamentos->first(fn ($p) => (int) $p->user_id === (int) $assinatura->user_id
            && $p->pacote === $plano?->codigo
            && (! $assinatura->iniciada_em || $p->created_at->gte($assinatura->iniciada_em)));

        if ($personalizado) {
            $mensalidade = $acordo['mensalidade_centavos'] ?? null;

            if ($mensalidade === null) {
                // Zero e "não informado" pagam o mesmo no MRR, e é exatamente por isso que a
                // diferença tem de aparecer: o primeiro é cortesia decidida, o segundo é campo
                // esquecido no formulário do acordo.
                $sinais[] = 'Mensalidade não informada no acordo';
            } elseif ((int) $mensalidade === 0) {
                $sinais[] = 'Acordo sem mensalidade (cortesia administrativa)';
            }

            $centavos = (int) $mensalidade;
            $origem = 'acordo';
        } else {
            // `renova_em` diz QUANDO cobra, `ciclo` diz QUANTO: o anual chega numa parcela só e
            // precisa ser dividido, senão um cliente anual entra no MRR pelo preço mensal cheio.
            $centavos = $assinatura->ciclo === self::CICLO_ANUAL
                ? (int) round(((int) ($plano?->preco_anual_centavos ?? 0)) / 12)
                : (int) ($plano?->preco_mensal_centavos ?? 0);
            $origem = 'tabela';
        }

        if (! $assinatura->mp_preapproval_id && ! $assinatura->asaas_subscription_id) {
            $sinais[] = 'Sem cobrança recorrente vinculada a gateway';
        }

        foreach ($this->addons($assinatura) as $addon) {
            $sinais[] = $addon;
        }

        [$classe, $motivo] = $this->classificar($assinatura);
        if ($classe === self::CLASSE_CLIENTE && (! $pagamento || $user?->trial_expires_at?->isFuture())) {
            $classe = self::CLASSE_SEM_PAGAMENTO;
            $motivo = 'Trial, cortesia ou concessão sem pagamento de assinatura confirmado';
        }
        if ($classe === self::CLASSE_CLIENTE) {
            // O contrato/tabela pode ter mudado depois da cobrança. MRR vem do valor pago.
            $centavos = (float) $pagamento->valor * 100 / ($assinatura->ciclo === self::CICLO_ANUAL ? 12 : 1);
            $origem = 'pagamento';
            $sinais[] = 'Pagamento aprovado #'.$pagamento->id.' · '.$pagamento->gatewayNome();
        }
        if ($classe === self::CLASSE_INTERNA) {
            $centavos = 0; // Dinheiro administrativo não compõe nenhum total financeiro.
        }

        return [
            'user_id' => $assinatura->user_id,
            'nome' => $user?->name ?? '—',
            'email' => $user?->email ?? '—',
            'plano' => ($personalizado ? AcordoComercial::rotulo($acordo) : null) ?? $plano?->nome ?? '—',
            'plano_codigo' => $plano?->codigo ?? '—',
            'ciclo' => $assinatura->ciclo,
            'valor' => round($centavos / 100, 2),
            'origem' => $origem,
            'sinais' => $sinais,
            'classe' => $classe,
            'motivo' => $motivo,
        ];
    }

    /**
     * Add-on aparece como informação, NUNCA somado ao MRR.
     *
     * 🔴 Assento extra e pacote de espaço são debitados do SALDO pré-pago em R$, não do preapproval
     * do Mercado Pago (ver docblock do `AddonService`). O dinheiro deles já entrou uma vez no painel,
     * como recarga aprovada — somar aqui contaria o mesmo real duas vezes na mesma tela.
     *
     * @return array<int,string>
     */
    private function addons(AccountSubscription $assinatura): array
    {
        $sinais = [];
        $assentos = (int) $assinatura->assentos_extras;
        $pacotes = (int) $assinatura->espaco_extra_pacotes;

        if ($assentos > 0) {
            $sinais[] = $assentos.' assento(s) extra — cobrado do saldo, fora do MRR';
        }

        if ($pacotes > 0) {
            $sinais[] = $pacotes.' pacote(s) de espaço — cobrado do saldo, fora do MRR';
        }

        return $sinais;
    }

    /**
     * Classe da linha e, quando não conta, o motivo em texto.
     *
     * A ordem é significativa e a PRIMEIRA que casar ganha: uma conta nossa com prazo vencido é
     * interna, não "vencida". Sem a precedência ela apareceria nos dois grupos e o total geral
     * contaria o mesmo valor duas vezes.
     *
     * @return array{0:string,1:?string}
     */
    private function classificar(AccountSubscription $assinatura): array
    {
        $user = $assinatura->user;

        // Conta interna não é receita: é a nossa própria operação rodando no produto. Duas portas,
        // porque nenhuma das duas pega tudo — o operador é `is_admin`, mas a conta de demonstração
        // (`demo.video@…`, do `VideoDemoSeeder`) não é admin nenhum, e o que a entrega é o e-mail no
        // NOSSO domínio. Sem a segunda porta a demo inflava o MRR em R$ 799.
        if ($user?->is_admin) {
            return [self::CLASSE_INTERNA, 'Conta de operador (is_admin)'];
        }

        $dominio = Marca::dominio();

        if ($dominio !== '' && str_ends_with(mb_strtolower((string) $user?->email), '@'.mb_strtolower($dominio))) {
            return [self::CLASSE_INTERNA, 'E-mail no domínio próprio ('.$dominio.')'];
        }

        if ($vencimento = $this->vencimento($assinatura)) {
            return [self::CLASSE_VENCIDA, 'Venceu em '.$vencimento->format('d/m/Y').' ('.$vencimento->diffForHumans(['parts' => 1]).')'];
        }

        return [self::CLASSE_CLIENTE, null];
    }

    /**
     * Data de vencimento JÁ PASSADA, ou null quando a assinatura está em dia.
     *
     * 🔴 Nada rebaixa plano pago automaticamente: `assinatura:expirar-personalizados` só alcança o
     * plano `personalizado`, então uma assinatura paga com `renova_em` no passado fica `ativa` para
     * sempre e somaria no MRR indefinidamente. E os dois planos guardam o prazo em campos
     * diferentes — no personalizado `renova_em` é forçado a null e quem marca o fim é
     * `acordo_personalizado.termina_em` (ver `AdminAcaoService::assinatura`).
     */
    private function vencimento(AccountSubscription $assinatura): ?Carbon
    {
        if ($assinatura->plan?->codigo === SubscriptionPlan::CODIGO_PERSONALIZADO) {
            $fim = $assinatura->acordo_personalizado['termina_em'] ?? null;

            return $fim && Carbon::parse($fim)->isPast() ? Carbon::parse($fim) : null;
        }

        return $assinatura->renova_em?->isPast() ? $assinatura->renova_em : null;
    }
}
