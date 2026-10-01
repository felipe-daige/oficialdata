@props(['atual' => 'contador'])
@php
    $icones = [
        'advogado' => 'M3 6l3 1m0 0l-3 9a5 5 0 006 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5 5 0 006 0M18 7l3 9m-3-9l-6-2m0-2v18m-3 0h6',
        'imobiliaria' => 'M5 21V5a2 2 0 012-2h10a2 2 0 012 2v16M3 21h18M9 7h1m4 0h1M9 11h1m4 0h1m-5 10v-5h4v5',
        'contador' => 'M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z',
    ];
@endphp
<div class="sidebar__vision-control">
    <span class="sidebar__vision-current" style="background-color:#f6f9ff;color:#13294c" data-vision-current title="Visão {{ \App\Models\User::VISOES_LABEL[$atual] }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="{{ $icones[$atual] }}" /></svg>
        <span data-vision-label>{{ \App\Models\User::VISOES_LABEL[$atual] }}</span>
    </span>
    <button type="button" class="sidebar__vision-toggle" data-vision-toggle aria-expanded="false" aria-controls="sidebar-vision-popover" aria-label="Trocar visão" title="Trocar visão">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linejoin="round" d="m10 3-.6 2.2-1.8 1L5.4 6 3.5 9.3l1.6 1.6v2.2l-1.6 1.6L5.4 18l2.2-.2 1.8 1L10 21h4l.6-2.2 1.8-1 2.2.2 1.9-3.3-1.6-1.6v-2.2l1.6-1.6L18.6 6l-2.2.2-1.8-1L14 3z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
    <form method="POST" action="{{ route('app.visao.salvar') }}" id="sidebar-vision-popover" class="sidebar__vision-popover" style="background-color:#0e2140" data-sidebar-visao hidden aria-label="Visão da navegação">
        @csrf
        @foreach($icones as $visao => $icone)
            <button type="submit" name="visao" value="{{ $visao }}" data-visao="{{ $visao }}" data-vision-label="{{ \App\Models\User::VISOES_LABEL[$visao] }}" aria-pressed="{{ $atual === $visao ? 'true' : 'false' }}" data-secoes="{{ json_encode(\App\Models\User::secoesAbertasPara($visao)) }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="{{ $icone }}" /></svg>
                {{ \App\Models\User::VISOES_LABEL[$visao] }}
            </button>
        @endforeach
        <span data-vision-error role="status"></span>
    </form>
</div>
