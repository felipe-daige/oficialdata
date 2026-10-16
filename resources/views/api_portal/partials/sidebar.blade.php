<div id="sidebar-overlay" class="sidebar__overlay hidden" aria-hidden="true"></div>
<x-sidebar.layout class="portal-sidebar" aria-label="Menu da API" :brand-href="\App\Support\Api\PortalApi::url()" tagline="API">
    @include('api_portal.menu', ['lateral' => true])
    <x-slot:footer>
        <div class="portal-sidebar-foot"><p>O mesmo saldo e a mesma cota.</p></div>
    </x-slot:footer>
</x-sidebar.layout>
