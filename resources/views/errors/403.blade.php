@php
    /**
     * Tela 403 do OficialData. Substitui o 403 padrão do Laravel (fundo branco, texto solto,
     * sem saída). Regra: erro de permissão NUNCA é beco — a página lista o que este acesso
     * realmente abre, para o membro seguir trabalhando em vez de voltar no botão do navegador.
     *
     * Visual: DANFE Modernizado (docs/plataforma/design-system/README.md), com a anatomia de
     * `autenticado/sem-acesso.blade.php` — cartão branco sobre gray-100, hero #0b1f3a, faixa
     * âmbar de instrução, botão primário navy #1e4679. O CSS é inline em vez de bundle do Vite: tela de
     * erro precisa renderizar mesmo quando o manifest do Vite é a causa da falha.
     */
    $__contexto = app()->bound(\App\Support\AccountContext::class)
        ? app(\App\Support\AccountContext::class)
        : null;

    $__destinos = $__contexto?->destinosPermitidos() ?? [];
    $__dono = $__contexto?->owner();
    $__ehDono = (bool) $__contexto?->isOwner();

    // Esta view substitui o 403 do Laravel no app INTEIRO, não só no gate de módulo: cai aqui
    // o RequiresEntitlement ("Seu plano não inclui este recurso."), o EnsureAdmin e o
    // ImpersonacaoReadOnly. Fixar a frase de módulo como título mentia nesses casos — o dono
    // sem entitlement de export lia "não tem permissão para este módulo" e nunca descobria que
    // o conserto é o plano. O título vem da mensagem do gate; a frase de módulo é o padrão.
    $__mensagem = trim((string) (isset($exception) ? $exception->getMessage() : ''));
    if ($__mensagem === '' || str_starts_with($__mensagem, 'HTTP ')) {
        $__mensagem = null;
    }

    $__titulo = $__mensagem ?? 'Você não tem permissão para acessar este módulo.';
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acesso negado — OficialData</title>
    <meta name="robots" content="noindex,nofollow">
    {{-- Sem esta linha a aba cai no /favicon.ico da RAIZ. Tela de erro não estende layout
         nenhum — é onde o fallback de ícone aparece. --}}
    <link rel="icon" type="image/png" href="{{ asset('binary_files/logo/oficialdata-icon-256.png') }}">
    <meta name="color-scheme" content="light dark">
    <script>try{var t=localStorage.getItem('oficialdata-theme');if(t==='light'||t==='dark')document.documentElement.dataset.theme=t}catch(e){}</script>
    <style>
        /* Espelho do DANFE Modernizado (docs/plataforma/design-system/README.md) em CSS
           autocontido. A anatomia é a de `autenticado/sem-acesso.blade.php`: fundo gray-100,
           cartão branco com hero #0b1f3a, faixa âmbar de instrução, blocos de borda cinza e
           botão primário navy #1e4679. Não vem do bundle do Vite, de propósito — ver o docblock de cada view. */
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background-color: #f3f4f6;
            color: #111827;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        .pagina { min-height: 100vh; padding: 40px 16px 96px; }
        @media (min-width: 640px) { .pagina { padding: 40px 24px 96px; } }
        .wrap { width: 100%; max-width: 768px; margin: 0 auto; }

        .marca { display: inline-flex; align-items: center; gap: 0.75rem; margin-bottom: 20px; text-decoration: none; line-height: 1; }
        .marca__simbolo {
            display: inline-flex; flex: 0 0 auto; width: 2.25rem; height: 2.25rem;
            align-items: center; justify-content: center; overflow: hidden;
            border-radius: 0.55rem; background-color: #14294a;
            box-shadow: 0 0 0 1px rgba(30, 70, 121, 0.18);
        }
        .marca__simbolo img { display: block; width: 1.9rem; height: 1.9rem; object-fit: contain; }
        .marca__nome {
            font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
            font-size: 0.9rem; font-weight: 750; letter-spacing: -0.035em; color: #1e4679;
        }

        .cartao {
            background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 8px;
            overflow: hidden; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
        }
        .cartao__hero { padding: 24px; background-color: #0b1f3a; color: #ffffff; }
        .hero__olho {
            margin: 0; font-size: 14px; font-weight: 700; text-transform: uppercase;
            letter-spacing: 0.05em; color: rgba(255, 255, 255, 0.65);
        }
        .hero__titulo { margin: 4px 0 0; font-size: 24px; line-height: 1.25; font-weight: 700; }
        .hero__lead { margin: 8px 0 0; font-size: 14px; line-height: 1.6; color: rgba(255, 255, 255, 0.8); }
        .cartao__corpo { padding: 24px; }

        .aviso { border-left: 4px solid #b45309; background-color: #fffbeb; padding: 16px; }
        .aviso__titulo { margin: 0; font-size: 14px; font-weight: 600; color: #78350f; }
        .aviso__texto { margin: 4px 0 0; font-size: 14px; line-height: 1.6; color: #92400e; }

        .bloco { border: 1px solid #e5e7eb; border-radius: 4px; padding: 16px; }
        .bloco__label {
            margin: 0 0 8px; font-size: 14px; font-weight: 700; text-transform: uppercase;
            letter-spacing: 0.05em; color: #9ca3af;
        }
        .bloco__texto { margin: 0; font-size: 14px; line-height: 1.6; color: #374151; }
        .bloco__mono {
            margin: 0; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 14px; line-height: 1.5; color: #111827; word-break: break-word;
        }

        .atalhos { display: flex; flex-wrap: wrap; gap: 8px; }
        .atalho {
            display: inline-flex; align-items: center; font-size: 14px; font-weight: 600;
            text-decoration: none; color: #1e4679; background-color: #eaf1fa;
            border: 1px solid #cfe0f2; border-radius: 6px; padding: 8px 12px;
        }
        .atalho:hover { background-color: #dbeafe; }

        .acoes { display: flex; flex-wrap: wrap; gap: 12px; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center;
            border-radius: 4px; padding: 10px 16px; font-size: 14px; font-weight: 700;
            text-decoration: none; cursor: pointer; border: 1px solid transparent; font-family: inherit;
        }
        .btn-primario { background-color: #1e4679; color: #ffffff; }
        .btn-primario:hover { opacity: 0.9; }
        .btn-secundario { background-color: #ffffff; border-color: #d1d5db; color: #374151; }
        .btn-secundario:hover { background-color: #f9fafb; }

        .nota { margin: 0; font-size: 14px; line-height: 1.6; color: #6b7280; }
        .nota a, .bloco__texto a, .aviso__texto a { color: #1d4ed8; }
        .rodape { margin: 20px 0 0; font-size: 14px; color: #6b7280; text-align: center; }
        /* Espaçamento vertical do corpo (space-y-5). Declarado DEPOIS de `.nota`,
           `.bloco` e `.aviso` de propósito: as três zeram a própria margem e, mais
           abaixo na cascata, venceriam este seletor — foi o que comeu o respiro entre
           os botões e a nota de rodapé. */
        .cartao__corpo > * + * { margin-top: 20px; }

        :root { --erro-fundo:#f3f4f6;--erro-superficie:#fff;--erro-borda:#e5e7eb;--erro-texto:#111827;--erro-suave:#374151;--erro-fraco:#9ca3af;--erro-aviso:#fffbeb;--erro-aviso-texto:#92400e;--erro-link:#1d4ed8;--erro-atalho:#eaf1fa; }
        @media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) { --erro-fundo:#0b111b;--erro-superficie:#111a27;--erro-borda:#34445a;--erro-texto:#edf2f8;--erro-suave:#cbd5e1;--erro-fraco:#8d9bb0;--erro-aviso:#2d2414;--erro-aviso-texto:#f6c768;--erro-link:#93c5fd;--erro-atalho:#172a43; } }
        :root[data-theme="dark"] { --erro-fundo:#0b111b;--erro-superficie:#111a27;--erro-borda:#34445a;--erro-texto:#edf2f8;--erro-suave:#cbd5e1;--erro-fraco:#8d9bb0;--erro-aviso:#2d2414;--erro-aviso-texto:#f6c768;--erro-link:#93c5fd;--erro-atalho:#172a43; }
        body{background-color:var(--erro-fundo);color:var(--erro-texto)}.cartao,.btn-secundario{background-color:var(--erro-superficie);border-color:var(--erro-borda)}.bloco{border-color:var(--erro-borda)}.marca__nome,.nota a,.bloco__texto a,.aviso__texto a{color:var(--erro-link)}.bloco__texto,.bloco__mono,.btn-secundario{color:var(--erro-suave)}.bloco__label,.nota,.rodape{color:var(--erro-fraco)}.aviso{background-color:var(--erro-aviso)}.aviso__titulo,.aviso__texto{color:var(--erro-aviso-texto)}.atalho{background-color:var(--erro-atalho);color:var(--erro-link)}.btn-secundario:hover{background-color:var(--erro-fundo)}

        @media (max-width: 480px) {
            .hero__titulo { font-size: 21px; }
            .acoes .btn { width: 100%; }
        }
    </style>
</head>
<body>
    <div class="pagina">
        <div class="wrap">
            <span class="marca">
                <span class="marca__simbolo" aria-hidden="true">
                    <img src="{{ asset('binary_files/logo/oficialdata-symbol-white.png') }}" alt="" width="30" height="30">
                </span>
                <span class="marca__nome">OficialData</span>
            </span>

            <main class="cartao">
                <div class="cartao__hero">
                    <p class="hero__olho">Erro 403 · Acesso negado</p>
                    <h1 class="hero__titulo">{{ $__titulo }}</h1>
                    <p class="hero__lead">
                        @if($__contexto && ! $__ehDono)
                            As permissões da sua conta são definidas por quem administra {{ $__contexto->account()->nome }}.
                            Nada foi perdido — o acesso volta assim que o módulo for liberado.
                        @elseif($__contexto)
                            Se isto for limite do seu plano, o ajuste está em Planos. Caso tenha
                            chegado por um link antigo, use um dos caminhos abaixo.
                        @else
                            Se você chegou aqui por um link antigo, use um dos caminhos abaixo.
                        @endif
                    </p>
                </div>

                <div class="cartao__corpo">
                    @if($__contexto && $__ehDono)
                        <div class="aviso">
                            <p class="aviso__titulo">Pode ser limite de plano</p>
                            <p class="aviso__texto">
                                Recursos como export fino e BI completo dependem do plano, não de
                                permissão. O ajuste fica em <a href="/app/planos">Planos</a>.
                            </p>
                        </div>
                    @endif

                    @if($__destinos !== [])
                        <div class="bloco">
                            <p class="bloco__label">O que você pode acessar</p>
                            <div class="atalhos">
                                @foreach($__destinos as $__destino)
                                    <a class="atalho" href="{{ $__destino['href'] }}">{{ $__destino['label'] }}</a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="acoes">
                        @if($__contexto)
                            <a class="btn btn-primario" href="{{ $__contexto->rotaInicial() }}">Ir para a minha tela inicial</a>
                            <a class="btn btn-secundario" href="/app/perfil">Minha conta</a>
                            <a class="btn btn-secundario" href="/app/suporte">Suporte</a>
                        @elseif(auth()->check())
                            {{-- Logado mas SEM contexto de conta: é o abort do ResolveAccountContext
                                 ("Não foi possível resolver a conta deste acesso"). Mandar para
                                 /app/dashboard aqui devolveria o MESMO 403 — todo /app passa por ele.
                                 A saída real é sair e entrar de novo, ou falar com o suporte. --}}
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn btn-primario">Sair e entrar de novo</button>
                            </form>
                            <a class="btn btn-secundario" href="/inicio">Página inicial</a>
                        @else
                            <a class="btn btn-primario" href="/login">Entrar</a>
                            <a class="btn btn-secundario" href="/inicio">Página inicial</a>
                        @endif
                    </div>

                    @if($__dono && $__contexto && ! $__ehDono)
                        <div class="bloco">
                            <p class="bloco__label">Responsável pela conta</p>
                            <p class="bloco__texto">
                                {{ trim($__dono->name.' '.($__dono->sobrenome ?? '')) }} —
                                <a href="mailto:{{ $__dono->email }}">{{ $__dono->email }}</a>
                            </p>
                        </div>
                    @endif
                </div>
            </main>

            <p class="rodape">OficialData · plataforma de dados oficiais</p>
        </div>
    </div>
</body>
</html>
