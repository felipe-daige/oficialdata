{{-- Sem JS, os links levam a capas visíveis. O script aprimora para abas acessíveis. --}}
<section id="ferramentas" class="od-section od-demos" aria-labelledby="od-demos-title" data-demos>
    <div class="od-shell">
        <div class="od-simple-head">
            <h2 id="od-demos-title">Conheça suas ferramentas.</h2>
            <p>Da primeira consulta à rotina do escritório.</p>
        </div>
        <p class="od-demos__scroll-hint"><span aria-hidden="true">↔</span> Deslize para ver mais ferramentas</p>
        <div class="od-demos__rail">
        <nav class="od-demos__tabs" aria-label="Ferramentas" data-demo-tabs>
            @foreach($demonstracoes as $slug => $demo)
                <a id="demo-tab-{{ $slug }}" href="#demo-{{ $slug }}" data-demo-tab="{{ $slug }}" @if($demo['futura']) aria-label="{{ $demo['nome'] }}, em desenvolvimento" @endif>
                    {{ $demo['nome'] }}
                </a>
            @endforeach
        </nav>
        </div>
        @foreach($demonstracoes as $slug => $demo)
            <article id="demo-{{ $slug }}" class="od-demo" data-demo-panel="{{ $slug }}" aria-labelledby="demo-tab-{{ $slug }}">
                <div class="od-demo__media od-demo__media--{{ $slug }}{{ $demo['video'] ? ' od-demo__media--video' : '' }}">
                    @if($demo['futura'])
                        <span class="od-demo__status">Em desenvolvimento</span>
                    @elseif(!$demo['video'])
                        <span class="od-demo__status od-demo__status--illustration">Visão ilustrativa</span>
                    @endif
                    @if($demo['video'])
                        <video controls playsinline preload="none" width="1280" height="720" poster="{{ asset($demo['poster']) }}" aria-label="Demonstração de {{ $demo['nome'] }}"
                            @if(!empty($demo['video_mobile'])) data-video-responsive data-poster-desktop="{{ asset($demo['poster']) }}" data-poster-mobile="{{ asset($demo['poster_mobile']) }}" @endif>
                            @if(!empty($demo['video_mobile']))
                                <source src="{{ asset($demo['video_mobile']) }}" media="(max-width: 640px)" type="video/mp4">
                            @endif
                            <source src="{{ asset($demo['video']) }}" type="video/mp4">
                            Seu navegador não reproduz este vídeo.
                        </video>
                    @elseif($slug === 'relatorios')
                        @include('landing_page.partials.previa-relatorios')
                    @else
                        @include('landing_page.partials.demonstracao-capa', ['tipo' => $slug])
                    @endif
                </div>
                <div class="od-demo__caption">
                    <div><h3>{{ $demo['titulo'] }}</h3><p>{{ $demo['resumo'] }}</p></div>
                    @if($demo['destino'])
                        <a href="{{ route('solucoes.ferramenta', ['ferramenta' => $demo['destino']]) }}" class="od-link">Conhecer ferramenta <span aria-hidden="true">→</span></a>
                    @else
                        <a href="{{ route('agendar') }}" class="od-link">Conversar sobre a proposta <span aria-hidden="true">→</span></a>
                    @endif
                </div>
                @if($slug === 'relatorios')
                    <p class="od-demo__secondary">Exemplo do Essencial em /app/relatorios: formato, alvo, cobertura, processamento e PDF. Essencial e Completo conforme acesso da conta; Busca de Bens e Inquilino seguem restritos ao administrador.</p>
                @endif
                @if($slug === 'gestao')
                    <p class="od-demo__secondary">Exemplo de rotina: delegação, etapas, tempo de execução, conversa e revisão da entrega.</p>
                @endif
            </article>
        @endforeach
    </div>
</section>
