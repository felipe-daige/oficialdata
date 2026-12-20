@props(['grupo', 'publicos' => false, 'mobile' => false])

<div class="lp-header-opcoes" @if($publicos && ! $mobile) data-menu-para-quem @endif>
    @foreach($grupo['itens'] as $item)
        <a href="{{ $item['url'] }}" @class(['lp-header-opcao', 'lp-header-mobile-tile' => $mobile])
            @if($publicos) data-publico-link @endif @if($item['ativo']) aria-current="page" @endif>
            <svg class="lp-header-ilustracao" width="40" height="40" aria-hidden="true">
                <use href="#od-cat-{{ $item['icone'] }}"/>
            </svg>
            <span>
                <strong>{{ $item['rotulo'] }}</strong>
                @unless($mobile)<span class="lp-header-descricao">{{ $item['descricao'] }}</span>@endunless
            </span>
        </a>
    @endforeach
</div>
<div class="lp-header-atalhos">
    @foreach($grupo['atalhos'] as $item)
        <a href="{{ $item['url'] }}" @if($item['ativo']) aria-current="page" @endif>
            {{ $item['rotulo'] }}
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
        </a>
    @endforeach
</div>
