{{-- Convite do bônus de qualificação (docs/produtos/bonus-qualificacao.md). Some depois do envio:
     o gate é BonusQualificacaoService::elegivel, calculado no DashboardController. --}}
<div data-bonus-convite class="bg-white border border-gray-300 border-l-4 rounded p-4 mb-4 flex flex-wrap items-center justify-between gap-3" style="border-left-color:#1d4ed8">
    <div>
        <p class="font-semibold text-gray-900">Solicite seu trial</p>
        <p class="text-sm text-gray-600">{{ config('trial.validade_dias') }} dias com os benefícios do plano {{ \App\Support\TrialOferta::plano() }}, após aprovação manual do administrador. Sem bônus de saldo.</p>
    </div>
    <a href="/app/ganhe-saldo" data-link class="btn-cta btn-cta--app" style="color: var(--bonus-cta-texto, #0b1f3a)">Solicitar trial</a>
</div>
