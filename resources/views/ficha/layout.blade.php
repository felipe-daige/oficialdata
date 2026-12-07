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
    {{-- Ícone embutido: /favicon.ico é arquivo estático da OficialData, servido em qualquer host. É o símbolo do logo
         ("fi" com o telhado no quadrado limão), igual a public/binary_files/logo/ficha-simbolo.svg. --}}
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 48 48'%3E%3Crect width='48' height='48' rx='11' fill='%23E2EC6E'/%3E%3Cg fill='%23092518' transform='translate(10.9 39.2)'%3E%3Cpath d='M3.8 0L3.8 -12.7L0.7 -12.7L0.7 -17.3L6.5 -17L6.5 -17.6Q4.8 -17.9 3.7 -18.6Q2.7 -19.4 2.3 -20.4Q1.9 -21.4 1.9 -22.5Q1.9 -24.2 2.8 -25.4Q3.7 -26.7 5.4 -27.4Q7 -28 9.2 -28Q11.1 -28 12.6 -27.6Q14.1 -27.1 15.1 -26.4L14.7 -20.7Q13.7 -21.4 12.5 -21.8Q11.4 -22.2 10.3 -22.2Q9.2 -22.2 8.5 -21.7Q7.7 -21.1 7.7 -19.9Q7.7 -19 8.1 -18.5Q8.5 -18 9.2 -17.8Q9.9 -17.6 10.7 -17.6L15.1 -17.6L15.1 -12.7L10 -12.7L10 0ZM16.6 0L16.6 -20.6L22.9 -20.6L22.9 0Z'/%3E%3Cpath stroke='%23E2EC6E' stroke-width='2.3' stroke-linejoin='round' paint-order='stroke' d='M14.3 -22.6L19.7 -30.4L25.2 -22.6Z'/%3E%3C/g%3E%3C/svg%3E">
    <link rel="canonical" href="{{ $canonical }}">
    <meta name="robots" content="{{ MarcaFicha::indexar() && ! ($erro ?? false) && ! ($privado ?? false) ? 'index,follow' : 'noindex,nofollow' }}">
    <meta property="og:site_name" content="{{ MarcaFicha::NOME }}">
    <meta property="og:title" content="{{ $titulo }}">
    <meta property="og:description" content="{{ $descricao }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:type" content="website">
    {{-- Prévia do link no WhatsApp, X e afins: 1200 x 630, abaixo de 300 KB (acima disso o WhatsApp pode não mostrar). --}}
    <meta property="og:image" content="{{ MarcaFicha::url('images/ficha/compartilhar.png') }}?v={{ filemtime(public_path('images/ficha/compartilhar.png')) }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ MarcaFicha::NOME }}: {{ MarcaFicha::LEMA }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="preload" href="{{ MarcaFicha::url('css/fonts/Manrope-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ MarcaFicha::url('css/ficha.css') }}?v={{ filemtime(public_path('css/ficha.css')) }}">
    @if (($area ?? null) || ($estiloArea ?? false))
        <link rel="stylesheet" href="{{ MarcaFicha::url('css/ficha-area.css') }}?v={{ filemtime(public_path('css/ficha-area.css')) }}">
    @endif
</head>
<body class="fi">
    <a class="fi-pular" href="#conteudo">Pular para o conteúdo</a>
    @if ($painel ?? false)
        <main id="conteudo">@yield('conteudo')</main>
    @elseif ($area ?? null)
    {{-- Área logada: menu lateral escuro no computador, barra embaixo no celular. `$area` é a aba atual. --}}
    <div class="a a-app">
        @include('ficha.partials.area-menu', ['aba' => $area])
        <main class="a-main" id="conteudo">
            <div class="a-tela">@yield('conteudo')</div>
        </main>
    </div>
    @else
    {{-- Telas de conta (entrar, criar conta, senha) ocupam a janela toda, sem topo nem rodapé. --}}
    @unless ($telaCheia ?? false)
    <header class="fi-topo">
        <div class="fi-largura fi-topo__linha">
            <a class="fi-marca" href="{{ MarcaFicha::url('/') }}" aria-label="{{ MarcaFicha::NOME }}, início">
                @include('ficha.partials.logo')
                <small class="fi-marca__assina">{{ MarcaFicha::ASSINATURA }}</small>
            </a>
            <nav class="fi-nav" aria-label="Principal">@include('ficha.partials.menu')</nav>
            <div class="fi-topo__acoes">
                @include('ficha.partials.tema')
                @if (config('app.ficha_compra'))
                    @if (app(\App\Services\Ficha\LoginFicha::class)->podeEntrar(auth()->user()))
                        <a class="fi-botao fi-botao--contorno" href="{{ MarcaFicha::url('/app/relatorios') }}">Minha conta</a>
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
                        @include('ficha.partials.logo')
                        <small class="fi-marca__assina">{{ MarcaFicha::LEMA }}</small>
                    </p>
                    <p class="fi-rodape__frase">Informações e documentos para cada etapa do seu negócio imobiliário.</p>
                </div>
                <nav class="fi-rodape__links" aria-label="Rodapé">
                    @include('ficha.partials.menu')
                    <a href="{{ MarcaFicha::urlOficialData('/') }}" target="_blank" rel="noopener">Conheça a OficialData</a>
                    <a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">Termos de uso</a>
                    <a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">Privacidade</a>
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
    @if (in_array($area ?? null, ['pedidos', 'documentos'], true))
        <script src="{{ MarcaFicha::url('js/ficha-fundo-painel.js') }}?v={{ filemtime(public_path('js/ficha-fundo-painel.js')) }}" defer></script>
    @endif
    @stack('scripts')
</body>
</html>
