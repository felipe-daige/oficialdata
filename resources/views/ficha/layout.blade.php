@php
    /**
     * Casca das páginas públicas da Ficha do Imóvel. Própria de propósito: nada do layout da
     * OficialData (sidebar, tracking, catálogo) entra aqui. CSS puro em public/css/ficha.css
     * (bind-mount, sem build do Vite).
     *
     * 🔴 Nada de `asset()` aqui: o `.env` de produção tem ASSET_URL=https://oficialdata.com.br, e
     * todo `asset()` apontaria para o domínio da OficialData. A fonte, pedida de outro domínio, cai
     * no bloqueio de CORS do navegador. Por isso CSS e fonte saem de `MarcaFicha::url()`, e o tema
     * é um script próprio em vez do `partials.theme-head` (que carrega `asset('js/theme.js')`).
     */
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Marca;
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <script>
        (function () {
            var root = document.documentElement, tema = null;
            try { tema = window.localStorage.getItem('oficialdata-theme'); } catch (_) {}
            if (tema !== 'light' && tema !== 'dark') tema = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            root.dataset.theme = tema;
            root.style.colorScheme = tema;
        })();
    </script>
    <title>{{ $titulo }}</title>
    <meta name="description" content="{{ $descricao }}">
    {{-- Ícone embutido: /favicon.ico é arquivo estático da OficialData, servido em qualquer host. --}}
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32' fill='none' stroke='%231F7A5A' stroke-width='2.5'%3E%3Crect x='3' y='6' width='26' height='21' rx='3'/%3E%3Cpath d='M3 11.5h26M10 23v-5l6-4 6 4v5' stroke-linejoin='round'/%3E%3C/svg%3E">
    <link rel="canonical" href="{{ $canonical }}">
    <meta name="robots" content="{{ MarcaFicha::indexar() && ! ($erro ?? false) && ! ($privado ?? false) ? 'index,follow' : 'noindex,nofollow' }}">
    <meta property="og:site_name" content="{{ MarcaFicha::NOME }}">
    <meta property="og:title" content="{{ $titulo }}">
    <meta property="og:description" content="{{ $descricao }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="preload" href="{{ MarcaFicha::url('css/fonts/InterVariable.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ MarcaFicha::url('css/ficha.css') }}?v={{ filemtime(public_path('css/ficha.css')) }}">
</head>
<body class="fi">
    <a class="fi-pular" href="#conteudo">Pular para o conteúdo</a>
    <header class="fi-topo">
        <div class="fi-largura fi-topo__linha">
            <a class="fi-marca" href="{{ MarcaFicha::url('/') }}" aria-label="{{ MarcaFicha::NOME }}, início">
                <svg class="fi-marca__icone" viewBox="0 0 32 32" aria-hidden="true">
                    <rect x="3" y="7" width="26" height="20" rx="2.5" fill="none" stroke="currentColor" stroke-width="2"/>
                    <path d="M3 11.5h26" stroke="currentColor" stroke-width="2"/>
                    <path d="M9 22v-4.5l4.5-3.5 4.5 3.5V22" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                    <path d="M21 17.5h4M21 21h4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
                <span class="fi-marca__nome">{{ MarcaFicha::NOME }}</span>
            </a>
            <nav class="fi-nav{{ config('app.ficha_compra') ? ' fi-nav--compra' : '' }}" aria-label="Principal">
                <a href="{{ MarcaFicha::url('/') }}#produtos">Produtos</a>
                <a href="{{ MarcaFicha::url('/certidoes') }}">Certidões avulsas</a>
                @if (config('app.ficha_compra'))
                    <a href="{{ MarcaFicha::url('/planos') }}">Planos</a>
                    @if (app(\App\Services\Ficha\LoginFicha::class)->podeEntrar(auth()->user()))
                        <a href="{{ MarcaFicha::url('/conta/pedidos') }}">Minha conta</a>
                    @else
                        <a href="{{ MarcaFicha::url('/entrar') }}">Entrar</a>
                    @endif
                @endif
            </nav>
        </div>
    </header>

    <main id="conteudo">
        @yield('conteudo')
    </main>

    <footer class="fi-rodape">
        <div class="fi-largura fi-rodape__linha">
            <div>
                <p class="fi-rodape__marca">{{ MarcaFicha::NOME }}</p>
                <p>{{ MarcaFicha::FRASE }}</p>
            </div>
            <div class="fi-rodape__legal">
                <p>{{ MarcaFicha::ASSINATURA }}. CNPJ {{ Marca::cnpj() }}.</p>
                <p>
                    <a href="{{ Marca::url('/') }}" target="_blank" rel="noopener">Conheça a OficialData</a>
                    <a href="{{ Marca::url('/termos') }}" target="_blank" rel="noopener">Termos de uso</a>
                    <a href="{{ Marca::url('/privacidade') }}" target="_blank" rel="noopener">Privacidade</a>
                </p>
                <p>Contato: <a href="mailto:{{ MarcaFicha::emailContato() }}">{{ MarcaFicha::emailContato() }}</a></p>
            </div>
        </div>
    </footer>
    @stack('scripts')
</body>
</html>
