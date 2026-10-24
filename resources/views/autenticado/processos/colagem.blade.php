{{-- Acompanhamento de uma colagem de CNJ confirmada — tela própria, no visual da Rede Oficial.

     O retrato vem de `AcompanhamentoColagem::snapshot()` (embutido em #colagem-snapshot) e é
     reconsultado em `data-status-url` enquanto a busca anda (`public/js/processos-colagem.js`).
     O Blade pinta cabeçalho, botão e contadores; o JS monta o mapa, a lista, "Não entraram" e a
     linha do tempo a partir do mesmo retrato (um molde só para cada linha, como na Rede Oficial).
     Classes `.rede-*` são o contrato de `public/css/rede-oficial.css`; `.colagem-*` são desta tela.
     Os ids e `data-colagem-*` são contrato com o JS.

     Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md --}}
@php
    $s = $snapshot;
    $concluida = $s['estado'] === 'concluida';
    $c = $s['contagem'];
    $fuso = 'America/Sao_Paulo';
    $confirmada = \Illuminate\Support\Carbon::parse($s['confirmada_em'])->timezone($fuso);
    $encerrada = $s['encerrada_em'] ? \Illuminate\Support\Carbon::parse($s['encerrada_em'])->timezone($fuso) : null;
    $pct = $c['acompanhados'] > 0 ? round(100 * $c['concluidos'] / $c['acompanhados']) : 100;
    $plural = fn (int $n, string $um, string $varios) => $n === 1 ? $um : $varios;
    // "Não entraram" é o mesmo conjunto do painel: atenção + fora da busca.
    $naoEntraram = $c['atencao'] + $c['fora'];
    $semMapa = count($s['tribunais']) === 0;
    // Nota do rodapé: só promete busca enquanto anda; só cita a gaveta que ainda existe (gêmea no JS).
    $nota = trim(($concluida ? '' : 'Pode sair desta tela: a busca continua em segundo plano. ')
        .($s['gaveta']['url'] ? 'A lista fica na gaveta “'.$s['gaveta']['nome'].'”.' : ''));
@endphp
<link rel="stylesheet" href="/css/rede-oficial.css?v={{ @filemtime(public_path('css/rede-oficial.css')) }}">
<link rel="stylesheet" href="/css/processos-colagem.css?v={{ @filemtime(public_path('css/processos-colagem.css')) }}">
<section id="colagem-root" class="rede-oficial colagem" aria-label="Acompanhamento da lista colada"
         data-spa-init="iniciarColagem"
         data-status-url="{{ route('app.processos.colagens.status', $s['id']) }}"
         data-estado="{{ $s['estado'] }}">
    <script type="application/json" id="colagem-snapshot">@json($s, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>

    <div class="rede-identidade">
        <div>
            <strong>{{ $s['gaveta']['nome'] }}</strong>
            <p>Lista confirmada em {{ $confirmada->format('d/m/Y') }} às {{ $confirmada->format('H:i') }}</p>
        </div>
        <a href="{{ route('app.processos.acervo') }}" data-link class="rede-btn">Continuar trabalhando · Processos</a>
    </div>

    <div class="rede-stage">
        <header class="rede-head">
            <div>
                <p class="rede-status" data-colagem-status role="status">
                    @if($concluida)
                        Busca concluída em {{ $encerrada->format('d/m/Y') }} às {{ $encerrada->format('H:i') }}
                    @else
                        Consultando tribunais
                    @endif
                </p>
                <h2 data-colagem-titulo>
                    @if($concluida && $c['acompanhados'] === 0)
                        {{ $c['ja_no_acervo'] }} {{ $plural($c['ja_no_acervo'], 'processo já monitorado entrou', 'processos já monitorados entraram') }} na gaveta.
                    @elseif($concluida)
                        {{ $c['prontos'] }} {{ $plural($c['prontos'], 'processo pronto', 'processos prontos') }} na gaveta.
                    @else
                        Tribunais conectados.<br> Sua gaveta toma forma.
                    @endif
                </h2>
                <p data-colagem-frase>
                    @if(! $concluida)
                        Cada processo aparece abaixo assim que o tribunal responde. Pode sair desta tela: a busca continua.
                    @elseif($naoEntraram > 0)
                        {{ $naoEntraram === 1 ? 'O que não entrou está abaixo do mapa, com o motivo.' : 'Os '.$naoEntraram.' que não entraram estão abaixo do mapa, com o motivo.' }}
                    @elseif($c['acompanhados'] === 0)
                        Nenhuma busca nova foi necessária: todos já eram monitorados.
                    @else
                        Todos estão no acervo e monitorados.
                    @endif
                </p>
            </div>
            <div class="rede-tempo">
                <strong data-colagem-tempo>00:00</strong>
                <span data-colagem-tempo-rotulo>{{ $concluida ? 'duração da busca' : 'tempo decorrido' }}</span>
                <span class="colagem-restam" data-colagem-restam hidden></span>
            </div>
        </header>

        <div class="colagem-acoes" data-colagem-cta{{ $concluida ? '' : ' hidden' }}>
            @if($s['gaveta']['url'])
                <a class="colagem-cta" href="{{ $s['gaveta']['url'] }}" data-link>
                    <span class="colagem-cta__halo" aria-hidden="true"></span>
                    <span class="colagem-cta__mascara" aria-hidden="true"><span class="colagem-cta__brilho"></span></span>
                    <span class="colagem-cta__corpo">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M3 11h18"/></svg>
                        <span>
                            <strong>Abrir a gaveta no acervo</strong>
                            <span data-colagem-cta-sub>{{ $s['gaveta']['processos'] }} {{ $plural($s['gaveta']['processos'], 'processo monitorado', 'processos monitorados') }}</span>
                        </span>
                    </span>
                    <svg class="colagem-cta__seta" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </a>
            @else
                <p class="colagem-sem-gaveta">A gaveta desta lista foi excluída. <a href="{{ route('app.processos.acervo') }}" data-link>Abrir o acervo</a></p>
            @endif
            <button type="button" id="link-lote-cnj" class="colagem-outra">Colar outra lista</button>
        </div>

        <div class="rede-map" data-muitas="false"{{ $semMapa ? ' hidden' : '' }}>
            <span class="rede-caption">Rede OficialData</span>
            <span class="rede-caption-right" data-colagem-legenda>{{ count($s['tribunais']) }} {{ $plural(count($s['tribunais']), 'tribunal', 'tribunais') }} · {{ $c['acompanhados'] }} {{ $plural($c['acompanhados'], 'processo', 'processos') }}</span>
            <svg class="rede-conexoes" aria-hidden="true"></svg>
            <div class="rede-centro">
                <div class="rede-selo colagem-selo" aria-hidden="true">
                    <svg class="rede-borda" viewBox="0 0 86 86"><rect x="3" y="3" width="80" height="80" rx="24" pathLength="100" data-colagem-anel stroke-dasharray="{{ $pct }} 100"/></svg>
                    <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="1.8" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M3 11h18"/></svg>
                </div>
                <h3>Gaveta da lista</h3>
                <div class="rede-alvo colagem-centro">
                    <span>{{ $s['gaveta']['nome'] }}</span>
                    <strong data-colagem-centro-total>{{ $c['concluidos'] }} de {{ $c['acompanhados'] }} {{ $plural($c['acompanhados'], 'concluído', 'concluídos') }}</strong>
                </div>
            </div>
            <div class="rede-nodes"></div>
        </div>
        <footer class="rede-caption-bottom"{{ $semMapa ? ' hidden' : '' }}>
            <span data-colagem-rodape>{{ $c['concluidos'] }} de {{ $c['acompanhados'] }} {{ $plural($c['acompanhados'], 'processo concluído', 'processos concluídos') }} · {{ $s['movimentacoes'] }} {{ $plural($s['movimentacoes'], 'movimentação registrada', 'movimentações registradas') }}</span>
            <span data-colagem-rodape-nota>{{ $concluida ? 'Toque num tribunal para ver só os processos dele.' : 'Os processos prontos já podem ser abertos.' }}</span>
        </footer>
    </div>

    <div class="rede-map-nav" hidden>
        <button type="button" class="rede-btn" data-rede-anterior>Tribunais anteriores</button>
        <span data-rede-pagina></span>
        <button type="button" class="rede-btn" data-rede-proxima>Próximos tribunais</button>
    </div>

    <div class="colagem-paineis">
        <div class="colagem-coluna">
            <section class="colagem-painel colagem-painel--atencao" data-colagem-nao-entraram hidden aria-labelledby="colagem-nao-entraram-titulo">
                <div class="colagem-painel__cabeca">
                    <h3 id="colagem-nao-entraram-titulo">Não entraram · <span data-colagem-nao-entraram-n>0</span></h3>
                    <button type="button" class="colagem-botao" data-colagem-copiar>Copiar os números</button>
                </div>
                <ul class="colagem-lista" data-colagem-nao-entraram-lista></ul>
                <p class="colagem-nota" data-colagem-copiado role="status"></p>
            </section>

            <section class="colagem-painel" aria-labelledby="colagem-lista-titulo">
                <div class="colagem-painel__cabeca">
                    <h3 id="colagem-lista-titulo">Processos da lista</h3>
                    <div class="colagem-filtros" data-colagem-filtros role="group" aria-label="Filtrar processos"></div>
                </div>
                <ul class="colagem-lista" data-colagem-lista></ul>
                <p class="colagem-nota" data-colagem-acervo-info hidden></p>
            </section>
        </div>

        <section class="colagem-painel colagem-eventos" aria-labelledby="colagem-eventos-titulo">
            <h3 id="colagem-eventos-titulo">{{ $concluida ? 'O que aconteceu' : 'O que já aconteceu' }}</h3>
            <ul data-colagem-eventos></ul>
        </section>
    </div>

    <p class="rede-nota" data-colagem-nota{{ $nota === '' ? ' hidden' : '' }}>{{ $nota }}</p>
</section>

@include('autenticado.processos._modal-lote-cnj')
<script src="/js/processos-lote-cnj.js?v={{ @filemtime(public_path('js/processos-lote-cnj.js')) }}"></script>
<script src="/js/processos-colagem.js?v={{ @filemtime(public_path('js/processos-colagem.js')) }}" data-spa-init="iniciarColagem"></script>
