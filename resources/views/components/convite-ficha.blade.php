@props(['origem'])
@if ($oferta = \App\Support\ConviteFicha::para($origem))
    <aside @class(['od-indicacao', 'od-indicacao--area' => $oferta['area'], 'od-indicacao--caso' => $origem === 'caso'])
           data-convite-ficha="{{ $origem }}" aria-label="Ficha do Imóvel">
        <span class="od-indicacao__icone" aria-hidden="true">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8">
                <path d="m2 10 10-8 10 8m-18 0v10a1 1 0 0 0 1 1h5"/>
                <circle cx="17.5" cy="14" r="3.5"/><path d="m15 16.5-5.5 5.4m2-2 1.5 1.5"/>
            </svg>
        </span>
        <div class="od-indicacao__texto">
            <strong>{{ $oferta['titulo'] }}</strong>
            <p>{{ $oferta['descricao'] }}</p>
            <small>Saldos e assinaturas separados.</small>
        </div>
        <a class="od-indicacao__link" href="{{ $oferta['url'] }}" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">
            {{ $oferta['acao'] }}<span class="sr-only"> na Ficha do Imóvel em outra aba</span>
            <svg width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="M6 18 18 6M7 6h11v11"/></svg>
        </a>
        @if ($oferta['area'])
            <button type="button" class="od-indicacao__fechar" data-dispensar-ficha aria-label="Dispensar os convites da Ficha do Imóvel">
                <svg width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg>
            </button>
        @endif
    </aside>
@endif
