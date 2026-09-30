{{-- Convite do bônus de qualificação (docs/produtos/bonus-qualificacao.md). Some depois do envio:
     o gate é BonusQualificacaoService::elegivel, calculado no DashboardController. --}}
<div data-bonus-convite class="bg-white border border-gray-300 border-l-4 rounded p-4 mb-4 flex flex-wrap items-center justify-between gap-3" style="border-left-color:#1d4ed8">
    <div>
        <p class="font-semibold text-gray-900">Responda algumas perguntas e ganhe até @brl(\App\Support\TrialOferta::maximo()) de saldo</p>
        <p class="text-sm text-gray-600">@brl((float) config('bonus_qualificacao.valor_formulario')) na hora. O restante depois de uma conversa rápida com a gente.</p>
    </div>
    <a href="/app/ganhe-saldo" data-link class="btn-cta">Ganhar meu saldo</a>
</div>
