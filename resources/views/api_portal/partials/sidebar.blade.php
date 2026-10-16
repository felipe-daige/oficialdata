<div id="sidebar-overlay" class="sidebar__overlay hidden" aria-hidden="true"></div>
<x-sidebar.layout class="portal-sidebar" aria-label="Menu da API" :brand-href="\App\Support\Api\PortalApi::url()" tagline="API">
    @include('api_portal.menu', ['lateral' => true])
    <x-slot:footer>
        <div class="portal-sidebar-foot">
            <form method="POST" action="{{ $portalEscolha }}">
                @csrf<input type="hidden" name="espaco" value="plataforma">
                <button type="submit" class="sidebar__item" title="Trocar para Plataforma">
                    <svg class="sidebar__item-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h16v16H4zM4 9h16M9 9v11"/></svg>
                    <span class="sidebar__item-label">Espaço Plataforma</span>
                </button>
            </form>
            <form method="POST" action="{{ route('portal.api.sair') }}">
                @csrf
                <button type="submit" class="sidebar__item" title="Sair da conta">
                    <svg class="sidebar__item-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 4H4v16h5m5-13 5 5-5 5m5-5H9"/></svg>
                    <span class="sidebar__item-label">Sair</span>
                </button>
            </form>
        </div>
    </x-slot:footer>
</x-sidebar.layout>
