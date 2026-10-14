@php
    $colunaEmpresarial = \App\Support\Planos\MatrizPlanos::colunaEmpresarial();
    $itensEmpresarial = \App\Support\Planos\MatrizPlanos::itensCard($colunaEmpresarial);
@endphp
<div class="od-plan-offer">
    <x-planos.card :coluna="$colunaEmpresarial" :itens="$itensEmpresarial" :vitrine="$vitrinePlanos ?? false">
        <a href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener" class="od-plan-card__cta">Conversar sobre o plano ↗</a>
    </x-planos.card>
</div>
