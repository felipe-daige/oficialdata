@php
    /**
     * Casca das páginas públicas da Ficha do Imóvel. Própria de propósito: nada do layout da
     * OficialData (sidebar, tracking, catálogo) entra aqui. CSS puro em public/css/ficha.css
     * (bind-mount, sem build do Vite).
     *
     * 🔴 Nada de `asset()` aqui: o `.env` de produção tem ASSET_URL=https://oficialdata.com.br, e
     * todo `asset()` apontaria para o domínio da OficialData. A fonte, pedida de outro domínio, cai
     * no bloqueio de CORS do navegador. Os assets, inclusive o script compartilhado de tema,
     * saem do domínio da Ficha via MarcaFicha::url().
     */
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Marca;
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.theme-head', ['themeScriptUrl' => MarcaFicha::url('js/theme.js')])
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
    <meta property="og:image:alt" content="{{ MarcaFicha::NOME }}: {{ MarcaFicha::CHAMADA }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="preload" href="{{ MarcaFicha::url('css/fonts/Manrope-latin.woff2') }}?v=1" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ MarcaFicha::url('css/ficha.css') }}?v={{ filemtime(public_path('css/ficha.css')) }}">
    {{-- Campo "Motivo do pedido": a mesma peça da área logada (contador do mínimo e atalhos), com atalhos de imóvel. --}}
    <meta name="finalidade-min" content="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}">
    @include('partials.motivo-atalhos', ['publico' => \App\Support\MotivoAtalhos::PUBLICO_FICHA])
    <link rel="stylesheet" href="{{ MarcaFicha::url('css/finalidade-contador.css') }}?v={{ filemtime(public_path('css/finalidade-contador.css')) }}">
    <script src="{{ MarcaFicha::url('js/finalidade-contador.js') }}?v={{ filemtime(public_path('js/finalidade-contador.js')) }}" defer></script>
    @if (($area ?? null) || ($adminAba ?? null) || ($estiloArea ?? false))
        <link rel="stylesheet" href="{{ MarcaFicha::url('css/arquivo-andamento.css') }}?v={{ filemtime(public_path('css/arquivo-andamento.css')) }}">
        <link rel="stylesheet" href="{{ MarcaFicha::url('css/ficha-area.css') }}?v={{ filemtime(public_path('css/ficha-area.css')) }}">
    @endif
    @unless (request()->is('app', 'app/*', 'pedidos/*', 'senha/*', 'entrar/*', 'convite/*'))
        <script src="{{ MarcaFicha::url('js/ficha-origem.js') }}?v={{ filemtime(public_path('js/ficha-origem.js')) }}"
                data-chaves="{{ json_encode(\App\Support\Cadastro\OrigemUtm::CHAVES) }}" defer></script>
    @endunless
    @isset($adminAba)
        <link rel="stylesheet" href="{{ MarcaFicha::url('css/ficha-admin.css') }}?v={{ filemtime(public_path('css/ficha-admin.css')) }}">
        <script src="{{ MarcaFicha::url('js/ficha-admin.js') }}?v={{ filemtime(public_path('js/ficha-admin.js')) }}" defer></script>
    @endisset
    @unless ($painel ?? false)
        @include('ficha.partials.pre-busca')
    @endunless
</head>
<body class="fi">
    <a class="fi-pular" href="#conteudo">Pular para o conteúdo</a>
    @if ($painel ?? false)
        <main id="conteudo">@yield('conteudo')</main>
    @elseif ($adminAba ?? null)
    <div class="a a-app a-admin">
        @include('ficha.admin.menu')
        <main class="a-main" id="conteudo">
            <div class="a-tela">@yield('conteudo')</div>
        </main>
    </div>
    @elseif ($area ?? null)
    {{-- Área logada: menu lateral escuro no computador, barra embaixo no celular. `$area` é a aba atual. --}}
    <div class="a a-app">
        @include('ficha.partials.area-menu', ['aba' => $area])
        <main class="a-main" id="conteudo">
            <div class="a-tela">@yield('conteudo')</div>
        </main>
        @include('ficha.partials.esqueletos')
    </div>
    @else
    {{-- Telas de conta (entrar, criar conta, senha) ocupam a janela toda, sem topo nem rodapé. --}}
    @unless ($telaCheia ?? false)
    <header class="fi-topo">
        <div class="fi-largura fi-topo__linha">
            <a class="fi-marca" href="{{ MarcaFicha::url('/') }}" aria-label="{{ MarcaFicha::NOME }}, início">
                @include('ficha.partials.logo')
                @unless (request()->is('/'))
                    <small class="fi-marca__assina">{{ MarcaFicha::ASSINATURA }}</small>
                @endunless
            </a>
            <nav class="fi-nav" aria-label="Principal">@include('ficha.partials.menu')</nav>
            @php $fiLogado = config('app.ficha_compra') && app(\App\Services\Ficha\LoginFicha::class)->podeEntrar(auth()->user()); @endphp
            {{-- Tema sempre ao lado do Entrar, no celular também (Felipe, 10/12/2026). "Criar conta" fica no topo
                 no computador e, no celular, abre o menu (no topo não cabe junto com o tema e o Entrar). --}}
            <div class="fi-topo__acoes">
                @include('ficha.partials.tema')
                @if (config('app.ficha_compra'))
                    @if ($fiLogado)
                        <a class="fi-botao fi-botao--contorno" href="{{ MarcaFicha::url('/app') }}">Minha conta</a>
                    @else
                        <a class="fi-botao fi-botao--contorno" href="{{ MarcaFicha::url('/entrar') }}">Entrar</a>
                        <a class="fi-botao fi-botao--topo fi-topo__criar" href="{{ MarcaFicha::url('/criar-conta') }}">Criar conta</a>
                    @endif
                @endif
                {{-- Menu do celular sem JavaScript. --}}
                <details class="fi-menu">
                    <summary aria-label="Menu">@include('ficha.partials.icone', ['nome' => 'menu'])</summary>
                    <nav aria-label="Menu">
                        @if (config('app.ficha_compra') && ! $fiLogado)
                            <a class="fi-menu__criar" href="{{ MarcaFicha::url('/criar-conta') }}">Criar conta grátis</a>
                        @endif
                        @include('ficha.partials.menu')
                    </nav>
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
    @if (in_array($area ?? null, ['relatorios', 'documentos', 'pessoas'], true))
        <script src="{{ MarcaFicha::url('js/ficha-fundo-painel.js') }}?v={{ filemtime(public_path('js/ficha-fundo-painel.js')) }}" defer></script>
    @endif
    @if (($area ?? null) && ! ($painel ?? false))
        <script src="{{ MarcaFicha::url('js/ficha-esqueleto.js') }}?v={{ filemtime(public_path('js/ficha-esqueleto.js')) }}" defer></script>
    @endif
    <script src="{{ MarcaFicha::url('js/mascaras-formulario.js') }}?v={{ filemtime(public_path('js/mascaras-formulario.js')) }}" defer></script>
    <script src="{{ MarcaFicha::url('js/ficha-mascaras.js') }}?v={{ filemtime(public_path('js/ficha-mascaras.js')) }}" defer></script>
    @stack('scripts')
</body>
</html>
