@props(['abas', 'ativa', 'rotulo', 'contagens' => [], 'tons' => [], 'comunicacao' => false])

<nav {{ $attributes->class(['admin-tabs']) }} data-admin-tabs aria-label="{{ $rotulo }}">
    @foreach($abas as $chave => [$nome, $href])
        <a href="{{ $href }}" data-link data-no-active data-admin-tab
           @if($comunicacao) data-comunicacao-destino="{{ $chave }}" @endif
           class="admin-subnav-link"
           @if($ativa === $chave) aria-current="page" @endif>
            <x-admin.icone :chave="$chave" />
            <span>{{ $nome }}</span>
            @if(($contagens[$chave] ?? 0) > 0)
                <span class="admin-tabs__count" style="background-color: {{ $tons[$chave] ?? '#dc2626' }};">{{ $contagens[$chave] }}</span>
            @endif
        </a>
    @endforeach
</nav>
