{{--
    Cabeçalho + faixa de abas das telas de conta e de assinatura.

    O `<h1>` é a FAMÍLIA ("Minha conta"), não a tela — quem nomeia a tela é a aba ativa. Sem isso
    o usuário lia "Perfil" numa página cujo menu diz "Minha conta" e não achava onde tinha caído.

    A navegação usa data-link por padrão. Destinos com página própria, como o Estúdio,
    usam spa=false para abrir o documento completo com o fragmento da URL.

    `data-no-active` é obrigatório: o `setActiveLink` do `layout.js` carimba `text-gray-600` em
    qualquer `[data-link]` genérico, e a aba ativa nasceria cinza. O estado ativo aqui é nosso.

    Cor inline (nunca `bg-*` do Tailwind v4, que compila `oklch()`) — regra do design system.
--}}
@props([
    'familia' => \App\Support\AbasConta::CONTA,
    'atual' => null,
    'descricao' => null,
    'titulo' => null,
    'cabecalho' => true,
])

@php
    $__abas = \App\Support\AbasConta::para($familia);
    $__titulo = $titulo ?? \App\Support\AbasConta::titulo($familia);
@endphp

<div {{ $attributes->merge(['class' => 'space-y-4']) }}>
    @if($cabecalho)
    <div class="flex items-start justify-between gap-4">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">{{ $__titulo }}</h1>
            @if($descricao)
                <p class="text-sm text-gray-500 mt-1">{{ $descricao }}</p>
            @endif
        </div>
        @isset($acoes)
            <div class="shrink-0">{{ $acoes }}</div>
        @endisset
    </div>

    @endif

    {{-- Uma linha só, também no celular (pedido do Felipe, 2026-10-15): o que não cabe rola de
         lado em vez de descer uma aba para a linha de baixo. A linha de base é `box-shadow`
         inset, não `border-b` + `-mb-px` na aba: com `overflow-x-auto` a aba que avançava 1 px
         sobre a borda seria cortada, e a ativa não "abriria" para o conteúdo. --}}
    <nav class="flex items-end gap-1 overflow-x-auto" data-abas-faixa="{{ $familia }}"
         style="box-shadow:inset 0 -1px 0 var(--ui-border);scrollbar-width:none" aria-label="{{ $__titulo }}">
        @foreach($__abas as $__aba)
            @php $__ativa = $__aba['id'] === $atual; @endphp
            <a href="{{ $__aba['href'] }}" {{ ($__aba['spa'] ?? true) ? 'data-link' : '' }} data-no-active
                @if($__ativa) aria-current="page" @endif
                {{-- `border-bottom-width` inline, não `border-b-0`: essa classe NUNCA foi usada
                     no projeto e não existe no CSS já compilado — a aba nasceria com a borda
                     de baixo cortando a faixa até alguém rodar `npm run build`. --}}
                class="shrink-0 whitespace-nowrap rounded-t border px-2.5 py-2 text-sm font-semibold transition-colors sm:px-3"
                style="border-bottom-width:0;{{ $__ativa
                    ? 'background-color:var(--ui-surface);color:var(--ui-tint-action-text);border-color:var(--ui-border)'
                    : 'background-color:transparent;color:var(--ui-text-muted);border-color:transparent' }}">
                {{ $__aba['label'] }}
            </a>
        @endforeach
    </nav>
    {{-- Faixa que rola: a aba ativa nasce à vista (Prazos e Monitoramento ficavam fora da tela no
         celular). Só `scrollLeft` da faixa — `scrollIntoView` rolaria a página junto. O SPA roda
         este script a cada navegação; sem listener, nada vaza. --}}
    <script>
        document.querySelectorAll('[data-abas-faixa]').forEach(function (n) {
            var a = n.querySelector('[aria-current="page"]');
            if (a && n.scrollWidth > n.clientWidth) n.scrollLeft = a.offsetLeft - n.offsetLeft - (n.clientWidth - a.offsetWidth) / 2;
        });
    </script>
</div>
