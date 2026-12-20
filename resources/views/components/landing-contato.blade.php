@props(['compacto' => false])

<a {{ $attributes->class(['contato-especialista', 'btn' => ! $compacto]) }}
   href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener"
   aria-label="Falar com especialista no WhatsApp">
    <svg class="contato-especialista__icone" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
        <path fill-rule="evenodd" d="M12 1.5a10.5 10.5 0 1 1-5.07 19.7l-5.66 1.51 1.54-5.53A10.5 10.5 0 0 1 12 1.5Zm0 1.94a8.56 8.56 0 0 0-7.32 13l.22.35-.87 3.16 3.18-.85.35.2A8.56 8.56 0 1 0 12 3.44Z"/>
        <path d="M8.74 6.86h.55c.28 0 .46.1.61.47l1.04 2.43c.1.26.08.45-.1.69l-.84 1.03c-.15.17-.17.3-.06.49a7.3 7.3 0 0 0 3.89 3.31c.2.07.35.05.48-.13l1.1-1.36c.17-.22.36-.25.63-.13l2.23 1.07c.32.16.4.25.39.48-.03 1.51-.8 2.33-2.35 2.74-1.48.37-4.18-.85-5.86-2.28-1.61-1.38-3.55-3.88-3.55-5.81 0-1.17.52-2.08 1.17-2.71.19-.19.42-.29.67-.29Z"/>
    </svg>
    @unless ($compacto)
        <span>Falar com especialista</span>
        <svg class="contato-especialista__seta" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3 13 13 3M4 3h9v9"/>
        </svg>
    @endunless
</a>
