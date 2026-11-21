@php($espacoApi = $espacoApi ?? false)
@if(\App\Support\Marca::temHostApi() && ! ($portalEntrada ?? false))
<form method="POST" action="{{ $espacoApi ? $portalEscolha : \App\Support\Marca::url('/app/espacos') }}" class="topbar__troca-espaco {{ ($trocaEspacoCompacta ?? false) ? 'topbar__troca-espaco--compacta' : '' }}">
    @csrf
    <input type="hidden" name="espaco" value="{{ $espacoApi ? 'plataforma' : 'api' }}">
    <button type="submit" class="topbar__espaco {{ $espacoApi ? 'topbar__espaco-plataforma' : 'topbar__espaco-api' }}" title="{{ $espacoApi ? 'Trocar para Plataforma' : 'Trocar para o espaço API' }}" aria-label="{{ $espacoApi ? 'Trocar para Plataforma' : 'Trocar para o espaço API' }}">
        @if($espacoApi)
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M3 9h18M9 9v11"/></svg>
        @else
            <x-icone-api />
        @endif
        <span class="topbar__espaco-rotulo">Espaço {{ $espacoApi ? 'Plataforma' : 'API' }}</span>
        <svg class="topbar__espaco-seta" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 17 17 7M7 7h10v10"/></svg>
    </button>
</form>
@endif
