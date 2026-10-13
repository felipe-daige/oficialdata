@php
    $oferta = config('ofertas.empresarial');
    $colunaEmpresarial = [
        'codigo' => 'empresarial', 'nome' => $oferta['rotulo'],
        'preco_mes' => $oferta['mensalidade'], 'is_recomendado' => false,
    ];
    $capsEmpresarial = \App\Support\Planos\EscadaPlanos::capabilities($oferta) + ['oabs_monitoradas' => $oferta['oabs'], 'extraordinarias_margem_centavos' => $oferta['extraordinarias_margem_centavos']];
    $colunaEmpresarial['plano'] = new \App\Models\SubscriptionPlan(['capabilities' => $capsEmpresarial]);
    $colunaBase = collect(\App\Support\Planos\MatrizPlanos::colunas(\App\Models\SubscriptionPlan::allActive()))->firstWhere('codigo', 'corporativo');
    $colunaEmpresarial['valores'] = $colunaBase['valores'];
    $itensEmpresarial = \App\Support\Planos\MatrizPlanos::itensCard($colunaEmpresarial);

@endphp
<div class="od-plan-offer">
    <x-planos.card :coluna="$colunaEmpresarial" :itens="$itensEmpresarial" :vitrine="$vitrinePlanos ?? false">
        <a href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener" class="od-plan-card__cta">Conversar sobre o plano ↗</a>
    </x-planos.card>
</div>
