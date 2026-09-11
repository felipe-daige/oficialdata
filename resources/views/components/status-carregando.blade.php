{{-- Pill de status de carregamento — padrão DS para telas que recarregam via AJAX.

     Uso:
       1. no header da tela:  <x-status-carregando />
       2. nas regiões que a requisição realmente re-renderiza: data-carregando
       3. no JS da tela:      const ui = window.StatusCarregando.criar(root);
                              ui.iniciar(); ... ui.sucesso(); / ui.erro();

     Só marcar com data-carregando o que de fato recarrega — escurecer bloco estático
     é feedback mentiroso. Detalhes: docs/plataforma/design-system/README.md --}}
<span {{ $attributes->merge(['class' => 'hidden items-center gap-2 px-3 py-2 bg-white border border-gray-300 rounded text-sm text-gray-600']) }}
      data-status-carregando role="status" aria-live="polite">
    <svg data-status-spinner class="hidden animate-spin w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" aria-hidden="true">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
    </svg>
    <span data-status-texto></span>
</span>
