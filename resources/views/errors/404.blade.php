@php
    /**
     * Tela 404 do OficialData. Substitui o 404 padrão do Laravel (fundo branco, "Not Found"
     * solto, sem saída).
     *
     * O 404 roda com o app SAUDÁVEL, então pode tocar sessão e AccountContext — mas tudo dentro
     * de `rescue()`, porque um 404 disparado antes do middleware de conta resolver (rota
     * inexistente fora de /app) não tem contexto nenhum.
     *
     * Visual: DANFE Modernizado (docs/plataforma/design-system/README.md), com cartão sóbrio, hierarquia de leitura,
     * orientação contextual e até duas ações principais, em ambos os temas. O CSS é inline em vez de bundle do Vite: tela de
     * erro precisa renderizar mesmo quando o manifest do Vite é a causa da falha.
     */
    $__caminho = rescue(fn () => '/'.ltrim(request()->path(), '/'), null, false);
    if ($__caminho === '/') {
        $__caminho = null;
    }

    $__logado = (bool) rescue(fn () => auth()->check(), false, false);

    $__contexto = rescue(fn () => app()->bound(\App\Support\AccountContext::class)
        ? app(\App\Support\AccountContext::class)
        : null, null, false);

    $__rotaInicial = rescue(fn () => $__contexto?->rotaInicial(), null, false) ?? '/app/dashboard';
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Página não encontrada | OficialData</title>
    <meta name="robots" content="noindex,nofollow">
    {{-- Sem esta linha a aba cai no /favicon.ico da RAIZ. Tela de erro não estende layout
         nenhum — é onde o fallback de ícone aparece. --}}
    <link rel="icon" type="image/png" href="{{ asset('binary_files/logo/oficialdata-icon-256.png') }}">
    <meta name="color-scheme" content="light dark">
    <script>try{var t=localStorage.getItem('oficialdata-theme');if(t==='light'||t==='dark')document.documentElement.dataset.theme=t}catch(e){}</script>
    <link rel="stylesheet" href="{{ asset('css/tipografia.css') }}?v={{ filemtime(public_path('css/tipografia.css')) }}">
    <style>
        /* Autocontido: renderiza mesmo sem banco, sessão ou manifest do Vite.
           Contrato visual: docs/plataforma/design-system/README.md. */
        :root {
            color-scheme: light;
            --erro-fundo: #f3f5f8; --erro-superficie: #ffffff; --erro-borda: #dce3ec;
            --erro-texto: #17283e; --erro-suave: #475569; --erro-fraco: #5b6b7e;
            --erro-destaque: #1e4679; --erro-link: #1e4679; --erro-apoio: #f5f8fc;
            --erro-aviso: #fff8eb; --erro-aviso-texto: #854414; --erro-aviso-borda: #ebcd9e;
            --erro-primario: #1e4679; --erro-hover: #16365f; --erro-foco: #2563eb;
        }
        @media (prefers-color-scheme: dark) {
            :root:not([data-theme="light"]) {
                color-scheme: dark;
                --erro-fundo: #10161b; --erro-superficie: #171f26; --erro-borda: #3c4b5b;
                --erro-texto: #e6ecef; --erro-suave: #c2cdd6; --erro-fraco: #a3b3c1;
                --erro-destaque: #93c5fd; --erro-link: #93c5fd; --erro-apoio: #1d2a36;
                --erro-aviso: #2c251b; --erro-aviso-texto: #f4cb8b; --erro-aviso-borda: #735b36;
                --erro-primario: #275991; --erro-hover: #326aa7; --erro-foco: #93c5fd;
            }
        }
        :root[data-theme="dark"] {
            color-scheme: dark;
            --erro-fundo: #10161b; --erro-superficie: #171f26; --erro-borda: #3c4b5b;
            --erro-texto: #e6ecef; --erro-suave: #c2cdd6; --erro-fraco: #a3b3c1;
            --erro-destaque: #93c5fd; --erro-link: #93c5fd; --erro-apoio: #1d2a36;
            --erro-aviso: #2c251b; --erro-aviso-texto: #f4cb8b; --erro-aviso-borda: #735b36;
            --erro-primario: #275991; --erro-hover: #326aa7; --erro-foco: #93c5fd;
        }
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0; background: var(--erro-fundo); color: var(--erro-texto);
            font-family: 'Archivo', ui-sans-serif, system-ui, sans-serif;
            font-size: 16px; line-height: 1.6; -webkit-font-smoothing: antialiased;
        }
        .pagina { min-height: 100vh; min-height: 100svh; display: grid; align-items: center; padding: 48px 24px; }
        .wrap { width: 100%; max-width: 680px; margin: 0 auto; }
        .cabecalho { display: flex; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 24px; }
        .marca { display: inline-flex; align-items: center; gap: 10px; line-height: 1; }
        .marca__simbolo { display: flex; width: 36px; height: 36px; align-items: center; justify-content: center; color: var(--erro-texto); }
        .marca__simbolo svg { display: block; width: 32px; height: 32px; }
        .tema { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 8px 12px; border: 1px solid var(--erro-borda); border-radius: 8px; background: var(--erro-superficie); color: var(--erro-suave); font: inherit; font-size: 14px; cursor: pointer; }
        .tema svg { width: 18px; height: 18px; }
        .tema:hover { background: var(--erro-apoio); }
        .cartao { background: var(--erro-superficie); border: 1px solid var(--erro-borda); border-top: 3px solid var(--erro-destaque); border-radius: 16px; overflow: hidden; box-shadow: 0 12px 36px rgba(11, 31, 58, 0.06); }
        .cartao__hero { padding: 36px 36px 0; }
        .hero__icone { display: flex; width: 52px; height: 52px; align-items: center; justify-content: center; margin-bottom: 20px; border: 1px solid var(--erro-borda); border-radius: 14px; background: var(--erro-apoio); color: var(--erro-destaque); }
        .hero__icone svg { width: 28px; height: 28px; }
        .hero__olho { margin: 0; font-size: 14px; font-weight: 600; color: var(--erro-fraco); }
        .hero__titulo { margin: 10px 0 0; font-size: 30px; line-height: 1.25; font-weight: 700; letter-spacing: -0.7px; overflow-wrap: anywhere; }
        .hero__lead { margin: 14px 0 0; font-size: 16px; line-height: 1.7; color: var(--erro-suave); }
        .cartao__corpo { padding: 24px 36px 32px; }
        .aviso { border: 1px solid var(--erro-aviso-borda); background: var(--erro-aviso); padding: 16px 18px; border-radius: 10px; }
        .aviso__titulo { margin: 0; font-size: 16px; font-weight: 600; color: var(--erro-aviso-texto); }
        .aviso__texto { margin: 5px 0 0; font-size: 14px; line-height: 1.7; color: var(--erro-aviso-texto); }
        .bloco { border: 1px solid var(--erro-borda); border-radius: 10px; padding: 16px 18px; }
        .bloco__label { margin: 0 0 8px; font-size: 14px; font-weight: 600; color: var(--erro-suave); }
        .bloco__texto { margin: 0; font-size: 14px; line-height: 1.7; color: var(--erro-suave); overflow-wrap: anywhere; }
        .bloco__mono { margin: 0; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 14px; line-height: 1.6; color: var(--erro-texto); overflow-wrap: anywhere; }
        .atalhos { display: flex; flex-wrap: wrap; gap: 8px; }
        .atalho { display: inline-flex; align-items: center; min-height: 44px; font-size: 14px; font-weight: 600; text-decoration: none; color: var(--erro-link); background: var(--erro-apoio); border: 1px solid var(--erro-borda); border-radius: 8px; padding: 8px 12px; }
        .atalho:hover { text-decoration: underline; }
        .acoes { display: flex; flex-wrap: wrap; gap: 12px; padding-top: 4px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 48px; border-radius: 8px; padding: 12px 18px; font: inherit; font-size: 14px; line-height: 1.4; font-weight: 600; text-decoration: none; cursor: pointer; border: 1px solid transparent; }
        .btn svg { width: 18px; height: 18px; flex-shrink: 0; }
        .btn-primario { background: var(--erro-primario); color: #ffffff; }
        .btn-primario:hover { background: var(--erro-hover); }
        .btn-secundario { background: var(--erro-superficie); border-color: var(--erro-borda); color: var(--erro-suave); }
        .btn-secundario:hover { background: var(--erro-apoio); }
        .btn:disabled { opacity: 0.65; cursor: wait; }
        a:focus-visible, button:focus-visible { outline: 3px solid var(--erro-foco); outline-offset: 4px; }
        .nota { margin: 0; font-size: 14px; line-height: 1.7; color: var(--erro-fraco); }
        .nota a, .bloco__texto a, .aviso__texto a { color: var(--erro-link); text-underline-offset: 3px; }
        .nota a:hover, .bloco__texto a:hover, .aviso__texto a:hover { text-decoration-thickness: 2px; }
        .rodape { margin: 24px 0 0; font-size: 14px; color: var(--erro-fraco); text-align: center; }
        .cartao__corpo > * + * { margin-top: 20px; }
        @media (max-width: 480px) {
            .pagina { padding: 24px 16px; }
            .cabecalho { margin-bottom: 18px; }
            .cartao__hero { padding: 24px 22px 0; }
            .hero__titulo { font-size: 26px; }
            .cartao__corpo { padding: 22px; }
            .acoes { flex-direction: column; }
            .acoes .btn, .acoes form { width: 100%; }
            .rodape { margin-top: 20px; }
        }
    </style>
</head>
<body>
    <div class="pagina">
        <div class="wrap">
            <div class="cabecalho">
                <span class="marca" role="img" aria-label="OficialData">
                    <span class="marca__simbolo" aria-hidden="true">
                        <svg viewBox="4 4 40 40" width="32" height="32" focusable="false"><path fill="currentColor" fill-rule="evenodd" d="M14 4H34A10 10 0 0 1 44 14V34A10 10 0 0 1 34 44H14A10 10 0 0 1 4 34V14A10 10 0 0 1 14 4ZM19.5 21H28.5V38H19.5Z"/><circle cx="24" cy="13.5" r="5" fill="#BD7B00"/></svg>
                    </span>
                </span>
                <button type="button" class="tema" aria-label="Alternar tema claro e escuro" aria-pressed="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.9 13A9 9 0 0 1 11 3.1 9 9 0 1 0 20.9 13Z"/></svg>
                    <span>Tema</span>
                </button>
            </div>

            <main class="cartao" aria-labelledby="erro-titulo">
                <div class="cartao__hero">
                    <div class="hero__icone" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5M8.5 10.5h4"/></svg></div>
                    <p class="hero__olho">Erro 404 · Endereço não encontrado</p>
                    <h1 class="hero__titulo" id="erro-titulo">Página não encontrada.</h1>
                    <p class="hero__lead">
                        Confira o endereço ou volte ao início para encontrar o que procura.
                        O link pode ter mudado ou deixado de existir.
                    </p>
                </div>

                <div class="cartao__corpo">
                    @if($__caminho)
                        <div class="bloco">
                            <p class="bloco__label">Endereço solicitado</p>
                            <p class="bloco__mono">{{ $__caminho }}</p>
                        </div>
                    @endif

                    @if($__logado)
                        <div class="bloco">
                            <p class="bloco__label">Caminhos mais usados</p>
                            <div class="atalhos">
                                <a class="atalho" href="/app/consultas">Consultas</a>
                                <a class="atalho" href="/app/processos">Processos</a>
                                <a class="atalho" href="/app/notas">Notas fiscais</a>
                                <a class="atalho" href="/app/clientes">Clientes</a>
                            </div>
                        </div>
                    @endif

                    <div class="acoes">
                        @if($__logado)
                            <a class="btn btn-primario" href="{{ $__rotaInicial }}">Voltar ao início</a>
                        @else
                            <a class="btn btn-primario" href="/inicio">Voltar ao início</a>
                            <a class="btn btn-secundario" href="/login">Entrar</a>
                        @endif
                    </div>

                    @unless(\App\Support\Landing\NavegacaoPublica::emConsultaCnpj())
                        <p class="nota">
                            Acha que o endereço deveria funcionar?
                            <a href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener">{{ config('support.comercial_label') }}</a>.
                        </p>
                    @endunless
                </div>
            </main>

            <p class="rodape">Plataforma de dados oficiais</p>
        </div>
    </div>
    <script>
        (function () {
            var root = document.documentElement;
            var button = document.querySelector('.tema');
            var media = window.matchMedia('(prefers-color-scheme: dark)');
            function sync() {
                var dark = root.dataset.theme === 'dark' || (!root.dataset.theme && media.matches);
                button.setAttribute('aria-pressed', String(dark));
                button.setAttribute('aria-label', dark ? 'Ativar tema claro' : 'Ativar tema escuro');
            }
            button.addEventListener('click', function () {
                var theme = button.getAttribute('aria-pressed') === 'true' ? 'light' : 'dark';
                root.dataset.theme = theme;
                try { localStorage.setItem('oficialdata-theme', theme); } catch (e) {}
                sync();
            });
            if (media.addEventListener) media.addEventListener('change', sync);
            window.addEventListener('storage', function (event) {
                if (event.key !== 'oficialdata-theme') return;
                if (event.newValue === 'light' || event.newValue === 'dark') root.dataset.theme = event.newValue;
                else delete root.dataset.theme;
                sync();
            });
            sync();
        })();
    </script>
</body>
</html>
