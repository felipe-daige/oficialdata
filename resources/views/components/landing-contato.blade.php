@props(['compacto' => false])

<a {{ $attributes->class(['contato-especialista', 'btn' => ! $compacto]) }}
   href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener"
   aria-label="Falar com especialista no WhatsApp">
    <x-landing.icone-whatsapp class="contato-especialista__icone" />
    @unless ($compacto)
        <span>Falar com especialista</span>
        <svg class="contato-especialista__seta" width="15" height="15" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3 13 13 3M4 3h9v9"/>
        </svg>
    @endunless
</a>
