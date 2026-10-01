{{--
    Cabeçalho + faixa de abas das telas de conta e de assinatura.

    O `<h1>` é a FAMÍLIA ("Minha conta"), não a tela — quem nomeia a tela é a aba ativa. Sem isso
    o usuário lia "Perfil" numa página cujo menu diz "Minha conta" e não achava onde tinha caído.

    Cada aba é um `<a data-link>` para uma rota de verdade (render server-side, troca via SPA):
    deep link, botão voltar e breadcrumb continuam funcionando — não é toggle de `display`.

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

    <nav class="flex flex-wrap items-end gap-1 border-b" style="border-color:var(--ui-border)" aria-label="{{ $__titulo }}">
        @foreach($__abas as $__aba)
            @php $__ativa = $__aba['id'] === $atual; @endphp
            <a href="{{ $__aba['href'] }}" data-link data-no-active
                @if($__ativa) aria-current="page" @endif
                {{-- `border-bottom-width` inline, não `border-b-0`: essa classe NUNCA foi usada
                     no projeto e não existe no CSS já compilado — a aba nasceria com a borda
                     de baixo cortando a faixa até alguém rodar `npm run build`. --}}
                class="-mb-px rounded-t border px-3 py-2 text-sm font-semibold transition-colors"
                style="border-bottom-width:0;{{ $__ativa
                    ? 'background-color:var(--ui-surface);color:var(--ui-tint-action-text);border-color:var(--ui-border)'
                    : 'background-color:transparent;color:var(--ui-text-muted);border-color:transparent' }}">
                {{ $__aba['label'] }}
            </a>
        @endforeach
    </nav>
</div>
