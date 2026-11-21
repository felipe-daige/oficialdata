@props(['tab', 'titulo', 'ampla' => false])
<link rel="stylesheet" href="{{ asset('css/comunicacao.css') }}?v={{ filemtime(public_path('css/comunicacao.css')) }}">
<div {{ $attributes->class(['comunicacao-page', 'comunicacao-page--ampla' => $ampla]) }} data-comunicacao-tab="{{ $tab }}" data-spa-init="initComunicacao">
    {{-- O título visível saiu (as abas já dizem onde se está), mas a página continua com um <h1>:
         é por ele que leitor de tela e navegação por títulos acham o assunto. `aria-label` num
         `<div>` sem papel era ignorado. --}}
    <section class="admin-page comunicacao-container" aria-labelledby="comunicacao-titulo">
        <h1 id="comunicacao-titulo" class="sr-only">{{ $titulo }}</h1>
        <div class="comunicacao-toolbar">
            @include('autenticado.marketing.partials.nav', ['tab' => $tab])
            @isset($acoes)<div class="comunicacao-heading-actions">{{ $acoes }}</div>@endisset
        </div>
        <div class="comunicacao-content">{{ $slot }}</div>
    </section>
</div>
<script src="{{ asset('js/comunicacao.js') }}?v={{ filemtime(public_path('js/comunicacao.js')) }}" defer data-spa-init="initComunicacao"></script>
