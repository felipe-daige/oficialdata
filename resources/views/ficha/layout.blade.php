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
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%231B7A50' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M10.5 22H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.706.706l3.588 3.588A2.4 2.4 0 0 1 20 8v6'/%3E%3Cpath d='M14 2v5a1 1 0 0 0 1 1h5'/%3E%3Cpath d='m14 20 2 2 4-4'/%3E%3C/svg%3E">
    <link rel="canonical" href="{{ $canonical }}">
    <meta name="robots" content="{{ MarcaFicha::indexar() && ! ($erro ?? false) && ! ($privado ?? false) ? 'index,follow' : 'noindex,nofollow' }}">
    <meta property="og:site_name" content="{{ MarcaFicha::NOME }}">
    <meta property="og:title" content="{{ $titulo }}">
    <meta property="og:description" content="{{ $descricao }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="preload" href="{{ MarcaFicha::url('css/fonts/Manrope-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ MarcaFicha::url('css/ficha.css') }}?v={{ filemtime(public_path('css/ficha.css')) }}">
    @if (($area ?? null) || ($estiloArea ?? false))
        <link rel="stylesheet" href="{{ MarcaFicha::url('css/ficha-area.css') }}?v={{ filemtime(public_path('css/ficha-area.css')) }}">
    @endif
</head>
<body class="fi">
    <a class="fi-pular" href="#conteudo">Pular para o conteúdo</a>
    @if ($area ?? null)
    {{-- Área logada: menu lateral escuro no computador, barra embaixo no celular. `$area` é a aba atual. --}}
    <div class="a a-app">
        @include('ficha.partials.area-menu', ['aba' => $area])
        <main class="a-main" id="conteudo"><div @class(['a-tela', 'a-tela--conta' => in_array($area, ['pedidos', 'plano', 'admin', 'perfil'], true)])>@yield('conteudo')</div></main>
    </div>
    @else
    {{-- Telas de conta (entrar, criar conta, senha) ocupam a janela toda, sem topo nem rodapé. --}}
    @unless ($telaCheia ?? false)
    <header class="fi-topo">
        <div class="fi-largura fi-topo__linha">
            <a class="fi-marca" href="{{ MarcaFicha::url('/') }}" aria-label="{{ MarcaFicha::NOME }}, início">
                @include('ficha.partials.icone', ['nome' => 'marca', 'classe' => 'fi-marca__icone', 'traco' => '1.5'])
                <span class="fi-marca__nome">{{ MarcaFicha::NOME }}<small>{{ MarcaFicha::ASSINATURA }}</small></span>
            </a>
            <nav class="fi-nav" aria-label="Principal">@include('ficha.partials.menu')</nav>
            <div class="fi-topo__acoes">
                @include('ficha.partials.tema')
                @if (config('app.ficha_compra'))
                    @if (app(\App\Services\Ficha\LoginFicha::class)->podeEntrar(auth()->user()))
                        <a class="fi-botao fi-botao--contorno" href="{{ MarcaFicha::url('/conta/pedidos') }}">Minha conta</a>
                    @else
                        <a class="fi-botao fi-botao--contorno" href="{{ MarcaFicha::url('/entrar') }}">Entrar</a>
                    @endif
                @endif
                {{-- Menu do celular sem JavaScript. --}}
                <details class="fi-menu">
                    <summary aria-label="Menu">@include('ficha.partials.icone', ['nome' => 'menu'])</summary>
                    <nav aria-label="Menu">@include('ficha.partials.menu')@include('ficha.partials.tema')</nav>
                </details>
            </div>
        </div>
    </header>
    @endunless

    <main id="conteudo">
        @yield('conteudo')
    </main>

    @unless ($telaCheia ?? false)
    <footer class="fi-rodape">
        <div class="fi-largura">
            <div class="fi-rodape__linha">
                <div>
                    <p class="fi-marca fi-rodape__marca">
                        @include('ficha.partials.icone', ['nome' => 'marca', 'classe' => 'fi-marca__icone', 'traco' => '1.5'])
                        <span class="fi-marca__nome">{{ MarcaFicha::NOME }}<small>{{ MarcaFicha::LEMA }}</small></span>
                    </p>
                    <p class="fi-rodape__frase">Informações e documentos para cada etapa do seu negócio imobiliário.</p>
                </div>
                <nav class="fi-rodape__links" aria-label="Rodapé">
                    @include('ficha.partials.menu')
                    <a href="{{ Marca::url('/') }}" target="_blank" rel="noopener">Conheça a OficialData</a>
                    <a href="{{ Marca::url('/termos') }}" target="_blank" rel="noopener">Termos de uso</a>
                    <a href="{{ Marca::url('/privacidade') }}" target="_blank" rel="noopener">Privacidade</a>
                </nav>
            </div>
            <div class="fi-rodape__base">
                <p>Contato: <a href="mailto:{{ MarcaFicha::emailContato() }}">{{ MarcaFicha::emailContato() }}</a></p>
                <p>{{ MarcaFicha::ASSINATURA }}. CNPJ {{ Marca::cnpj() }}.</p>
            </div>
        </div>
    </footer>
    <script>
        // Item que aponta para a própria página não recarrega: fecha o menu para mostrar o destino.
        document.querySelector('.fi-menu').addEventListener('click', function (e) { if (e.target.closest('a')) this.open = false; });
    </script>
    @endunless
    @endif
    <script>
        // Botão de tema. A escolha fica no mesmo localStorage que o script do topo da página lê.
        document.querySelectorAll('[data-tema]').forEach(function (b) {
            var raiz = document.documentElement;
            var rotular = function () { b.title = b.lastElementChild.textContent = raiz.dataset.theme === 'dark' ? 'Usar o tema claro' : 'Usar o tema escuro'; };
            b.hidden = false;
            rotular();
            b.addEventListener('tema', rotular);
            b.addEventListener('click', function () {
                var trocar = function () {
                    var novo = raiz.dataset.theme === 'dark' ? 'light' : 'dark';
                    raiz.dataset.theme = novo;
                    raiz.style.colorScheme = novo;
                    try { window.localStorage.setItem('oficialdata-theme', novo); } catch (_) {}
                    document.querySelectorAll('[data-tema]').forEach(function (o) { o.dispatchEvent(new Event('tema')); });
                };
                // A página inteira esmaece de um tema para o outro. Sem suporte ou com movimento reduzido, troca na hora.
                if (document.startViewTransition && ! window.matchMedia('(prefers-reduced-motion: reduce)').matches) document.startViewTransition(trocar).ready.catch(function () {}); // clique rápido cancela a anterior
                else trocar();
            });
        });
    </script>
    @stack('scripts')
</body>
</html>
