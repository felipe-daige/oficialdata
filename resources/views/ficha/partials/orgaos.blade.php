{{-- Logos dos órgãos (OrgaosFicha). `tam`: p, m, g, xg; `juntos`: sobrepostos; `descrever`: alt com o nome (sem texto ao lado); `max`: quantos no máximo. --}}
@php $logos = array_slice($logos ?? [], 0, $max ?? 99); @endphp
@if ($logos !== [])
    <span class="fi-orgaos fi-orgaos--{{ $tam ?? 'g' }}@if ($juntos ?? true) fi-orgaos--juntos @endif">
        @foreach ($logos as $logo)
            @if (! empty($logo['src']))
                <span class="fi-orgao" title="{{ $logo['nome'] }}"><img src="{{ $logo['src'] }}" alt="{{ ($descrever ?? false) ? $logo['nome'] : '' }}" loading="lazy" decoding="async"></span>
            @else
                <span class="fi-orgao fi-orgao--iniciais" title="{{ $logo['nome'] }}" aria-hidden="true">{{ $logo['iniciais'] }}</span>
            @endif
        @endforeach
    </span>
@endif
