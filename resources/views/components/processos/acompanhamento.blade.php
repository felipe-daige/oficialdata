@props([
    'prefixo' => 'processos-acompanhamento', 'titulo' => 'Consultando tribunais…',
    'detalhe' => 'Pode continuar trabalhando: a busca segue em segundo plano.',
    'estado' => 'Em andamento', 'centro' => [], 'fontes' => [], 'contador' => null,
    'fracao' => null, 'final' => false, 'atencao' => false, 'dados' => [],
    'contexto' => null, 'resumo' => '', 'mapaVisivel' => true, 'logos' => null,
    'nota' => 'Uma fonte sem resposta não comprova ausência de processos.',
])
@php
    // Uma única casca para documento, CNJ, colagem, OAB e vigilância. O transporte pertence à tela.
    $colagem = $contexto === 'colagem';
    $logos ??= \App\Support\LogoTribunal::mapa();
    $semente = compact('titulo', 'detalhe', 'estado', 'centro', 'fontes', 'contador', 'fracao', 'final', 'atencao', 'resumo', 'logos');
@endphp
<section id="{{ $prefixo }}-card" data-processos-acompanhamento data-progresso-card data-prefixo="{{ $prefixo }}"
         @foreach($dados as $chave => $valor) data-{{ $chave }}="{{ $valor }}" @endforeach
         {{ $attributes->class(['rede-oficial processos-acompanhamento']) }} aria-labelledby="{{ $prefixo }}-titulo">
    <script type="application/json" data-acomp-dados>@json($semente, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
    <div class="rede-stage">
        <header class="rede-head">
            <div>
                <p class="rede-status" data-acomp-estado @if($colagem) data-colagem-status @endif role="status">{{ $estado }}</p>
                <h2 id="{{ $prefixo }}-titulo" data-acomp-titulo @if($colagem) data-colagem-titulo @endif>{{ $titulo }}</h2>
                <p id="{{ $prefixo }}-detalhe" data-acomp-detalhe @if($colagem) data-colagem-frase @endif>{{ $detalhe }}</p>
            </div>
            <div class="rede-tempo" data-acomp-relogio @if(! $colagem && ! isset($contador['decorrido'])) hidden @endif>
                <strong data-acomp-tempo @if($colagem) data-colagem-tempo @endif>00:00</strong>
                <span data-acomp-tempo-rotulo @if($colagem) data-colagem-tempo-rotulo @endif>{{ $final ? 'duração da busca' : 'tempo decorrido' }}</span>
                <span class="processos-acompanhamento__restam" data-acomp-restam @if($colagem) data-colagem-restam @endif hidden></span>
            </div>
        </header>
        <progress data-acomp-barra max="100" @if($fracao !== null) value="{{ max(0, min(100, $fracao * 100)) }}" @endif aria-label="Andamento registrado"></progress>
        {{ $acoes ?? '' }}
        <div class="rede-map" data-muitas="false" @if(! $mapaVisivel) hidden @endif>
            <span class="rede-caption">Rede OficialData</span>
            <span class="rede-caption-right" data-acomp-legenda @if($colagem) data-colagem-legenda @endif></span>
            <svg class="rede-conexoes" aria-hidden="true"></svg>
            <div class="rede-centro">
                <div class="rede-selo" aria-hidden="true">
                    <svg class="rede-borda" viewBox="0 0 86 86"><rect x="3" y="3" width="80" height="80" rx="24" pathLength="100" data-acomp-anel @if($colagem) data-colagem-anel @endif stroke-dasharray="0 100"/></svg>
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="1.8" stroke-linejoin="round"><path d="M7 3h7l4 4v14H5V3zM14 3v5h5M8 12h6M8 16h4"/></svg>
                </div>
                <h3 data-acomp-centro-rotulo>{{ $centro['rotulo'] ?? 'Acompanhamento da busca' }}</h3>
                <div class="rede-alvo">
                    <span data-acomp-centro-tipo>{{ $centro['tipo'] ?? '' }}</span>
                    <strong data-acomp-centro-nome>{{ $centro['nome'] ?? 'Processos' }}</strong>
                    <span data-acomp-centro-documento>{{ $centro['documento'] ?? '' }}</span>
                    <span data-acomp-contador @if($colagem) data-colagem-centro-total @endif></span>
                </div>
            </div>
            <div class="rede-nodes"></div>
        </div>
        <footer class="rede-caption-bottom" @if(! $mapaVisivel) hidden @endif>
            <span data-acomp-resumo @if($colagem) data-colagem-rodape @endif>{{ $resumo }}</span>
            <span data-acomp-instrucao @if($colagem) data-colagem-rodape-nota @endif>Selecione uma fonte para ver o estado.</span>
        </footer>
    </div>
    <div class="rede-map-nav" hidden>
        <button type="button" class="rede-btn" data-rede-anterior>Fontes anteriores</button>
        <span data-rede-pagina></span>
        <button type="button" class="rede-btn" data-rede-proxima>Próximas fontes</button>
    </div>
    <div class="processos-acompanhamento__fonte" data-acomp-inspecao hidden role="status"><strong></strong><p></p></div>
    <ul class="processos-acompanhamento__avisos" data-acomp-linhas hidden></ul>
    <div class="processos-acompanhamento__acoes" data-acomp-acoes hidden></div>
    <p class="processos-acompanhamento__nota">{{ $nota }}</p>
</section>
