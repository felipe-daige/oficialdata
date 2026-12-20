@php($headerApi = $headerApi ?? false)
<header class="lp-header" @if($headerApi) data-public-header="api" @endif>
    <nav class="lp-header-barra" aria-label="Navegação principal">
        <x-brand-lockup :href="$navegacao['inicio']" size="md" tone="inverse" :tagline="$headerApi ? 'API' : null" />

        <div class="lp-header-desktop">
            @foreach($navegacao['grupos'] as $id => $grupo)
                <details class="lp-header-menu" id="{{ $id }}" name="navegacao-publica">
                    <summary @class(['lp-header-link', 'lp-header-link--active' => $grupo['ativo']])>
                        {{ $grupo['titulo'] }}
                        <svg class="lp-header-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                    </summary>
                    <div class="lp-header-dropdown">
                        <x-landing.grupo-navegacao :grupo="$grupo" :publicos="$id === 'solutions-menu'" />
                    </div>
                </details>
            @endforeach
            @foreach($navegacao['links'] as $item)
                <a href="{{ $item['url'] }}" @class(['lp-header-link', 'lp-header-link--active' => $item['ativo']])
                    @if($item['ativo']) aria-current="page" @endif>{{ $item['rotulo'] }}</a>
            @endforeach
        </div>

        <div class="lp-header-acoes">
            <x-theme-toggle class="theme-toggle--inverse" />
            <a href="{{ $navegacao['entrar'] }}" class="lp-header-link">Entrar</a>
            <x-landing.cadastro-menu :href="$navegacao['cadastro']" />
        </div>

        <div class="lp-header-mobile-controls">
            <a href="{{ $navegacao['entrar'] }}" class="lp-header-btn">Entrar</a>
            <button type="button" id="mobile-menu-btn" class="lp-header-burger" aria-label="Abrir menu" aria-controls="mobile-menu" aria-expanded="false">
                <svg class="lp-header-hamburger" width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
                <svg class="lp-header-close" width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-width="2" d="m6 6 12 12M6 18 18 6"/>
                </svg>
            </button>
        </div>
    </nav>

    <nav id="mobile-menu" class="hidden lg:hidden flex-col" aria-label="Menu do celular">
        <div class="lp-header-mobile-scroll">
            @foreach($navegacao['grupos'] as $id => $grupo)
                <div class="lp-header-grupo">
                    <p class="lp-header-titulo">{{ $grupo['titulo'] }}</p>
                    <x-landing.grupo-navegacao :grupo="$grupo" :publicos="$id === 'solutions-menu'" :mobile="true" />
                </div>
            @endforeach

            @if($headerApi)<p class="lp-header-titulo">Integre com a OficialData</p>@endif
            <div class="lp-header-mobile-links">
                @foreach($navegacao['links'] as $item)
                    <a href="{{ $item['url'] }}" @if($item['ativo']) aria-current="page" @endif>
                        @if($headerApi)<x-icone-api />@endif
                        {{ $item['rotulo'] }}
                    </a>
                @endforeach
                @if($headerApi)<a href="{{ \App\Support\Marca::url() }}">Conhecer a plataforma</a>@endif
                <div class="lp-header-mobile-theme"><span>Tema</span><x-theme-toggle /></div>
            </div>
        </div>
        <div class="lp-header-mobile-actions">
            <x-landing.cadastro-menu :href="$navegacao['cadastro']" />
        </div>
    </nav>
</header>
<div class="lp-header-mobile-spacer" aria-hidden="true"></div>
