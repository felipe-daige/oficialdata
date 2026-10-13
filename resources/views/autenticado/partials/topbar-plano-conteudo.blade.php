@php
    $donoPlano = auth()->user()->accountOwner();
    $nomePlano = $planoNome ?? ($donoPlano->hasActiveTrial() ? 'Trial' : (app(\App\Services\Entitlements\EntitlementService::class)->planFor($donoPlano)?->nome ?? 'Gratuito'));
@endphp
<div class="topbar__plano-resumo" data-topbar-plano-resumo data-cadastro-pendencias="{{ json_encode(\App\Support\PendenciasCadastro::doAtor()) }}" data-url="{{ route('app.conta.resumo-plano') }}" aria-label="Seu plano">
    <span class="topbar__plano-nome">Plano {{ $nomePlano }}</span>
    <x-franquia-consumo variante="header" />
</div>
