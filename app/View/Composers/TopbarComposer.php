<?php

namespace App\View\Composers;

use App\Models\Alerta;
use App\Models\Novidade;
use App\Services\Entitlements\EntitlementService;
use App\Support\AccountContext;
use App\Support\Breadcrumb;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Dados da topbar autenticada (trilha + saldo + os três sinos).
 *
 * Contagem de alerta mora AQUI desde 2026-08-17, quando o sino saiu da faixa da marca da sidebar
 * e virou ação da topbar: dois sinos para o mesmo contador é a mesma armadilha que tirou a troca
 * de visão do menu do usuário.
 *
 * Dinheiro vem do usuário da REQUISIÇÃO (dentro de /app o ResolveAccountContext apresenta o
 * owner: saldo é da conta, compartilhado). Leitura de novidade vem do ATOR — é pessoal.
 */
class TopbarComposer
{
    public function compose(View $view): void
    {
        $usuario = Auth::user();
        $contexto = app()->bound(AccountContext::class) ? app(AccountContext::class) : null;
        $ator = $contexto?->actor() ?? $usuario;

        $alertas = 0;
        if ($usuario) {
            $alertas = Cache::remember(
                "topbar:alertas_ativos:{$usuario->id}",
                60,
                fn () => Alerta::where('user_id', $usuario->id)->where('status', 'ativo')->count()
            );
        }

        // A Central de Alertas também entrega alerta de movimentação e prazo processual, então
        // `processos` abre o sino junto com `painel` (ModuloRotas::MODULOS_ALTERNATIVOS).
        $verAlertas = $contexto === null || $contexto->permits('painel') || $contexto->permits('processos');

        // Cobrança é do dono (isBillingRoute no EnforceAccountAccess): para o colaborador o
        // "Recarregar" some, mas o saldo continua visível — leitura não é cobrança.
        $ehDono = $contexto === null || $contexto->isOwner();

        $dono = $contexto?->owner() ?? $usuario;
        $plano = $dono ? app(EntitlementService::class)->planFor($dono) : null;
        // Fonte única do trial: User::hasActiveTrial() — mesma regra dos gates e da sidebar.
        $trialAtivo = $dono !== null && \App\Support\Planos\NomePlano::emTrial($dono);

        // Convite do bônus: dono elegível sem saldo. `trial_used` curto-circuita a maior parte das
        // contas antigas antes de qualquer query extra.
        $topbarBonus = $ehDono && $usuario !== null && ! $usuario->trial_used
            && round((float) $usuario->credits, 2) <= 0
            && app(\App\Services\Comercial\BonusQualificacaoService::class)->elegivel($usuario);

        $view->with([
            'topbarTrilha' => Breadcrumb::trilha(request()->getRequestUri()),
            'topbarRegistro' => Breadcrumb::registro(),
            'topbarHome' => $contexto?->rotaInicial() ?? '/app/dashboard',
            'topbarAlertas' => $alertas,
            'topbarVerAlertas' => $verAlertas,
            'topbarNovidades' => Novidade::badgePara($ator),
            'topbarColaboracao' => $contexto && $contexto->permits('tarefas') && \Illuminate\Support\Facades\Schema::hasTable('colaboracao_avisos')
                ? app(\App\Services\Colaboracao\ColaboracaoService::class)->avisos($contexto)->whereNull('lido_em')->count() : 0,
            'topbarVerColaboracao' => $contexto?->permits('tarefas') ?? false,
            'topbarSaldo' => round((float) ($usuario?->credits ?? 0), 2),
            'topbarPlano' => $trialAtivo ? 'Trial' : ($plano?->nome ?? 'Gratuito'),
            'topbarEhDono' => $ehDono,
            'topbarBonus' => $topbarBonus,
            'topbarNome' => $ator?->name ?? 'Usuário',
            // Avatar da topbar são as iniciais do ATOR (`x-avatar-usuario`), nunca do dono da conta.
            'topbarAtor' => $ator,
        ]);
    }
}
