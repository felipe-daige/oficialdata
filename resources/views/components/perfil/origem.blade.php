@props(['origem'])
@if($origem)
    <details class="pe-carte pe-actions" data-perfil-origem>
        <summary>Origem do cadastro</summary>
        <div>
            @if(!empty($origem['label']))<p>{{ $origem['label'] }}</p>@endif
            @if(!empty($origem['arquivo']))<p>{{ $origem['arquivo'] }}</p>@endif
            @if(!empty($origem['url']))<a class="pe-lien" href="{{ $origem['url'] }}" data-link>{{ $origem['link_label'] ?? 'Ver resultado da importação' }} <x-perfil.icone nome="seta" /></a>@endif
        </div>
    </details>
@endif
