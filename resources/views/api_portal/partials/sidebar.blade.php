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
                    <svg class="sidebar__group-arrow" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <circle cx="5" cy="12" r="1" fill="currentColor"/><circle cx="12" cy="12" r="1" fill="currentColor"/><circle cx="19" cy="12" r="1" fill="currentColor"/>
                    </svg>
                </summary>
                <div class="sidebar__user-menu group-open/user-details:block hidden">
                    <form method="POST" action="{{ $portalEscolha }}">
                        @csrf<input type="hidden" name="espaco" value="plataforma">
                        <button type="submit" class="sidebar__user-menu-item" title="Trocar para Plataforma">
                            <svg class="sidebar__item-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h16v16H4zM4 9h16M9 9v11"/></svg>
                            <span class="sidebar__item-label">Espaço Plataforma</span>
                        </button>
                    </form>
                    <div class="sidebar__user-menu-divider"></div>
                    <div class="sidebar__logout">
                        <form method="POST" action="{{ route('portal.api.sair') }}">
                            @csrf
                            <button type="submit" class="sidebar__logout-btn" title="Sair da conta">
                                <svg class="sidebar__item-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 4H4v16h5m5-13 5 5-5 5m5-5H9"/></svg>
                                <span class="sidebar__logout-label">Sair</span>
                            </button>
                        </form>
                    </div>
                </div>
            </details>
        </div>
    </x-slot:footer>
</x-sidebar.layout>
