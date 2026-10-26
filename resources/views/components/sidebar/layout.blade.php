@once
<link rel="stylesheet" href="{{ asset('css/sidebar.css') }}?v={{ filemtime(public_path('css/sidebar.css')) }}">
@endonce
@props(['visao' => null, 'brandHref' => null, 'tagline' => null])

@php
    // A logo aponta para o painel, que é módulo `painel`. Num acesso sem esse módulo ela virava
    // 403 — o primeiro clique de quem acabou de aceitar um convite.
    $__ctx = app()->bound(\App\Support\AccountContext::class)
        ? app(\App\Support\AccountContext::class)
        : null;
    $__brandHref = $brandHref ?: ($__ctx ? $__ctx->rotaInicial() : '/app/dashboard');
@endphp

{{-- Sidebar retrátil (2026-08-15): no desktop a `<aside>` é só a PEGADA no fluxo (64px de rail).
     Quem desenha o menu é o `.sidebar__panel`, absoluto dentro dela — por isso a expansão por
     hover cobre o conteúdo em vez de empurrá-lo: reflow da tela inteira a cada passada de mouse
     seria pior do que a sidebar fixa que ela substitui. docs/plataforma/sidebar.md --}}
<aside {{ $attributes->merge(['class' => 'sidebar', 'id' => 'sidebar', 'aria-label' => 'Menu lateral']) }}>
    <div class="sidebar__panel">
        <div class="sidebar__brand">
            <x-brand-lockup
                :href="url($__brandHref)"
                size="sm"
                :tagline="$tagline"
                tone="brand"
                mark-class="sidebar__brand-logo"
                copy-class="sidebar__brand-copy"
                class="sidebar__brand-link"
                data-link
                data-no-active
            />
                {{-- Só logo + nome. O subtítulo "Gestão integrada" saiu em 2026-08-16: ele era a
                     segunda linha que obrigava a faixa da marca a ter piso de 64px para absorver
                     a quebra, e no rail não havia estado em que aparecesse.
                     O nome vem do `Marca::nome()` (= `APP_NAME`), nunca literal: era escrito à mão
                     aqui enquanto domínio e UID de calendário já tinham migrado para OficialData. --}}

            <div class="sidebar__brand-actions">
                {{-- O botão de tema saiu daqui em 2026-09-04 a pedido do Felipe. Ele já existe na
                     topbar (`topbar-acoes`), e dois interruptores para a MESMA preferência é o
                     padrão que esta sidebar vem desfazendo desde o sino de alertas: o segundo
                     controle diverge do primeiro na primeira mudança. As regras
                     `.sidebar__theme-toggle` continuam no CSS, inertes, e podem sair num passe de
                     limpeza — remover markup e CSS no mesmo commit é o que torna difícil
                     identificar qual dos dois quebrou o rail, se quebrar. --}}

                {{-- O sino de alertas saiu daqui em 2026-08-17 e foi para a topbar, ao lado do
                     atalho do perfil. Ele era a única entrada do menu que carregava estado, e
                     manter uma segunda cópia do contador na sidebar é a armadilha que já tirou a
                     troca de visão do menu do usuário: dois controles para o mesmo estado
                     divergem na primeira mudança. docs/plataforma/topbar.md --}}

                {{-- O botão de fixar/retrair saiu em 2026-08-16 a pedido do Felipe. O rail deixa de
                     ser preferência e passa a ser O modo do desktop: ele devolve 192px de tela e a
                     expansão por hover é imediata, então o estado fixo só existia para quem não
                     confiava no hover. Sem o botão não há como alternar, e por isso a leitura do
                     a chave legada saiu junto do `app.blade.php` — quem tinha 'fixa'
                     gravado ficaria preso na sidebar fixa sem interruptor nenhum. --}}
                <button id="sidebar-close-btn" type="button" class="sidebar__close-btn" aria-label="Fechar menu">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>
        </div>

        {{-- Plano e cotas no celular (2026-10-26): saíram da faixa do topo, que virou uma linha só.
             Some do 768 px para cima, onde o header do desktop já mostra o mesmo resumo. O console
             (admin, marketing, WhatsApp) não mostra plano pessoal, igual ao header dele. --}}
        @auth
            @unless(request()->is('app/admin*', 'app/marketing*', 'app/whatsapp*'))
                <div class="sidebar__plano-movel">
                    @include('autenticado.partials.topbar-plano-conteudo')
                </div>
            @endunless
        @endauth

        @if($visao)
            <x-sidebar.visao :atual="$visao" />
        @endif

        <div class="sidebar__nav-wrap">
            <div class="sidebar__nav-fade sidebar__nav-fade--top" aria-hidden="true"></div>
            <nav class="sidebar__nav">
                {{ $slot }}
            </nav>
            <div class="sidebar__nav-fade sidebar__nav-fade--bottom" aria-hidden="true"></div>
        </div>

        @if(isset($footer))
            {{ $footer }}
        @endif
    </div>
</aside>
