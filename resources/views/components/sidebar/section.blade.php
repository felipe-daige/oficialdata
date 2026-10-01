@props(['title', 'collapsible' => false, 'open' => true, 'autoOpen' => true, 'hint' => null])

{{-- O rail NÃO representa a seção. Passou por sigla de três letras (PNL/CNS/DIR/FIS/CAD) e depois
     por ícone sólido de 15px; as duas foram removidas em 2026-08-16 a pedido do Felipe. O motivo é
     o mesmo nos dois casos: a marca precisava aparecer e sumir no meio da mudança de largura, e
     qualquer agenda que se escolhesse para isso lia como um segundo movimento disputando atenção
     com o painel. Título de seção é ORIENTAÇÃO, não destino — quem navega pelo rail usa os ícones
     dos itens. Some por completo com o painel fechado e volta quando ele para. --}}

{{-- Seção colapsável: organiza blocos especializados sem transformá-los em gate. Um clique abre
     e o Ctrl+K ignora a visão. `autoOpen=false` mantém uma seção aberta por padrão da persona;
     `data-auto-open` entrega ao setActiveLink apenas a abertura causada pela rota, que pode ser
     desfeita quando o item ativo sair dela. Abertura manual perde o atributo e fica com o usuário.

     O `hint` só aparece FECHADA e existe por causa de descoberta: título de seção tem cara de
     rótulo morto (10px, cinza, maiúscula) e usuário leigo não adivinha que clica. Fechada, a
     linha ganha hover/borda de item de menu e lista o que tem atrás. --}}
@if($collapsible)
    <details class="sidebar__section sidebar__section--collapsible" data-sidebar-section
             @if($open) open @if($autoOpen) data-auto-open @endif @endif {{ $attributes }}>
        <summary class="sidebar__section-toggle marker:content-none [&::-webkit-details-marker]:hidden"
                 title="Abrir {{ $title }}">
            <span class="sidebar__section-toggle-copy">
                <span class="sidebar__section-title">{{ $title }}</span>
                @if($hint)
                    <span class="sidebar__section-hint">{{ $hint }}</span>
                @endif
            </span>
            <svg class="sidebar__section-arrow" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"></path>
            </svg>
        </summary>

        <div class="sidebar__section-body">
            {{ $slot }}
        </div>
    </details>
@else
    <div {{ $attributes->merge(['class' => 'sidebar__section']) }}>
        <div class="sidebar__section-head">
            <div class="sidebar__section-title">{{ $title }}</div>
        </div>
        {{ $slot }}
    </div>
@endif
