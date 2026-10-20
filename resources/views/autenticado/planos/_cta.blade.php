{{-- CTA dos cards de /app/planos, incluído pela <x-planos.vitrine> (recebe $codigo, $coluna e os dados da tela). --}}
@php $col = $coluna; @endphp
@if($col['is_atual'])
    <button type="button" disabled class="od-plan-card__cta">Seu plano</button>
@elseif($col['is_free'])
    {{-- O Gratuito (codigo `free`) só vira CTA quando existe plano pago vigente: descer até ele = cancelar. --}}
    @if($temAssinaturaAtiva)
        <button type="button" data-cancelar class="od-plan-card__cta">Voltar ao Gratuito</button>
    @else
        <button type="button" disabled class="od-plan-card__cta">Sem assinatura</button>
    @endif
@elseif($col['plano']->precoCentavos('mensal') <= 0 && $col['plano']->precoCentavos('anual') <= 0)
    {{-- Plano pago sem preço em nenhum ciclo: o Asaas não abre fatura de R$ 0 ({@see CriarAssinaturaAsaas}).
         Até 2026-10-20 o gate era o id do `preapproval_plan` do Mercado Pago. --}}
    <button type="button" disabled class="od-plan-card__cta">Assinatura em breve</button>
    <a href="{{ $whatsappUrl }}?text={{ rawurlencode('Olá! Tenho interesse no plano '.$col['nome'].' e não encontrei o botão de assinar. Pode me ajudar?') }}"
       target="_blank" rel="noopener"
       class="od-plan-card__cta">Fale conosco</a>
@else
    @php
        $modo = $temAssinaturaAtiva ? 'trocar' : 'assinar';
        // Entre categorias (jurídico ↔ investigativo) não há "maior" ou "menor": é troca (2026-10-14).
        $labelBase = ! $temAssinaturaAtiva
            ? 'Assinar'
            : (($col['categoria'] ?? 'juridico') !== $planoAtualCategoria
                ? 'Trocar de plano'
                : ($col['plano']->ordem > $planoAtualOrdem ? 'Fazer upgrade' : 'Fazer downgrade'));
    @endphp
    <button type="button"
        data-assinar
        data-modo="{{ $modo }}"
        data-label-base="{{ $labelBase }}"
        data-plano="{{ $codigo }}"
        data-nome="{{ $col['nome'] }}"
        data-ciclo-mensal-centavos="{{ $col['plano']->preco_mensal_centavos }}"
        data-ciclo-anual-centavos="{{ $col['plano']->preco_anual_centavos }}"
        class="od-plan-card__cta"
        >{{ $labelBase }}</button>
@endif

