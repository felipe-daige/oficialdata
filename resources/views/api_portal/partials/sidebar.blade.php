<div id="sidebar-overlay" class="sidebar__overlay hidden" aria-hidden="true"></div>
<x-sidebar.layout class="portal-sidebar" aria-label="Menu da API" :brand-href="\App\Support\Api\PortalApi::url()" tagline="API">
    @include('api_portal.menu', ['lateral' => true])
    <x-slot:footer>
        <div class="sidebar__user">
            <details class="group/user-details sidebar__user-panel">
                <summary class="sidebar__user-trigger select-none" aria-label="Abrir opções da conta">
                    <x-avatar-usuario :user="$portalContexto->actor()" tamanho="sm" class="sidebar__user-avatar" />
                    <span class="sidebar__user-copy min-w-0 flex-1">
                        <span class="sidebar__user-name">{{ $portalContexto->actor()->name }}</span>
                        <span class="sidebar__user-role">Espaço API</span>
                    </span>
                    <svg width="14" height="14" class="sidebar__group-arrow" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <circle cx="5" cy="12" r="1" fill="currentColor"/><circle cx="12" cy="12" r="1" fill="currentColor"/><circle cx="19" cy="12" r="1" fill="currentColor"/>
                    </svg>
                </summary>
                <div class="sidebar__user-menu group-open/user-details:block hidden">
                    <div class="portal-account-heading">
                        <span class="portal-account-title">Sua conta</span>
                        <span class="portal-account-email" title="{{ $portalContexto->actor()->email }}">{{ $portalContexto->actor()->email }}</span>
                    </div>
                    <a href="{{ \App\Support\Marca::url('/app/perfil') }}" class="sidebar__user-menu-item" data-sidebar-user-link>
                        <svg class="sidebar__user-menu-item-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                        <span class="sidebar__item-label">Minha conta</span>
                    </a>
                    @if($portalContexto->isOwner())
                        <a href="{{ \App\Support\Api\PortalApi::url('/saldo') }}" class="sidebar__user-menu-item" data-sidebar-user-link>
                            <svg class="sidebar__user-menu-item-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18v14H3zM3 6l14-3v3M16 11h5v5h-5z"/></svg>
                            <span class="sidebar__item-label">Saldo e extrato</span>
                        </a>
                    @endif
                    <a href="{{ \App\Support\Marca::url('/app/status') }}" class="sidebar__user-menu-item" data-sidebar-user-link>
                        <svg class="sidebar__user-menu-item-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12h4l3-8 4 16 3-8h4"/></svg>
                        <span class="sidebar__item-label">Status dos serviços</span>
                    </a>
                    <a href="{{ \App\Support\Api\PortalApi::url('/suporte') }}" class="sidebar__user-menu-item" data-sidebar-user-link>
                        <svg class="sidebar__user-menu-item-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 13v-1a8 8 0 0116 0v5h-4v-6h4M4 11h4v6H4zM20 17v2h-6"/></svg>
                        <span class="sidebar__item-label">Suporte</span>
                    </a>
                    <div class="sidebar__user-menu-divider"></div>
                    <form method="POST" action="{{ $portalEscolha }}">
                        @csrf<input type="hidden" name="espaco" value="plataforma">
                        <button type="submit" class="sidebar__user-menu-item" title="Trocar para Plataforma">
                            <svg class="sidebar__user-menu-item-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h16v16H4zM4 9h16M9 9v11"/></svg>
                            <span class="sidebar__item-label">Espaço Plataforma</span>
                        </button>
                    </form>
                    @if($portalContexto->actor()->is_admin)
                        <a href="{{ \App\Support\Marca::url('/app/admin') }}" class="sidebar__user-menu-item" data-sidebar-user-link>
                            <svg class="sidebar__user-menu-item-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                            </svg>
                            <span class="sidebar__item-label">Admin</span>
                        </a>
                    @endif
                    <div class="sidebar__user-menu-divider"></div>
                    <div class="sidebar__logout">
                        <form method="POST" action="{{ route('portal.api.sair') }}">
                            @csrf
                            <button type="submit" class="sidebar__logout-btn" title="Sair da conta">
                                <svg class="sidebar__user-menu-item-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 4H4v16h5m5-13 5 5-5 5m5-5H9"/></svg>
                                <span class="sidebar__logout-label">Sair</span>
                            </button>
                        </form>
                    </div>
                </div>
            </details>
        </div>
    </x-slot:footer>
</x-sidebar.layout>
