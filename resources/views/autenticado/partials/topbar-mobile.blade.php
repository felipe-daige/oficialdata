@php($espacoApi = $espacoApi ?? false)
<div class="mobile-auth-topbar">
    <div class="mobile-auth-topbar__inner">
        @unless($portalEntrada ?? false)
        <button id="sidebar-open-btn" type="button" class="mobile-auth-topbar__button" aria-label="Abrir menu">
            <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
            </svg>
        </button>
        @endunless

        {{-- Gêmea da logo do sidebar (x-sidebar.layout): aponta para a primeira tela
             que ESTE acesso abre. Fixa em /app/dashboard virava 403 no mobile para
             quem não tem o módulo `painel`. --}}
        <x-brand-lockup
            :href="$espacoApi ? \App\Support\Api\PortalApi::url() : (isset($accountContext) ? $accountContext->rotaInicial() : '/app/dashboard')"
            size="xs"
            mark-class="mobile-auth-topbar__brand-logo"
            name-class="mobile-auth-topbar__brand-text"
            class="mobile-auth-topbar__brand"
            data-link
            data-no-active
        />

        {{-- Mesmo bloco de ações da topbar do desktop, em versão compacta. A trilha
             não vem junto (não cabe), mas saldo, novidades e alertas sim: esconder o
             sino no celular é esconder o alerta de quem só usa celular. --}}
        @include('autenticado.partials.topbar-plano-conteudo', ['planoNome' => $topbarPlano ?? null])
        @include('autenticado.partials.topbar-acoes', ['compacto' => true])
    </div>
    @include('autenticado.partials.aviso-cadastro')
</div>
