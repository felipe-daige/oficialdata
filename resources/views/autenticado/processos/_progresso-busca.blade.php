@php
    $terminadas = collect($fontesDoLote)->whereIn('estado', ['concluida', 'vazio', 'parcial', 'erro', 'indisponivel', 'sem_atualizacao'])->count();
@endphp
<section id="banner-progresso-card" class="processos-timeline" data-processos-timeline data-progresso-card data-prefixo="banner-progresso"
         @if(! $concluido) data-lote="{{ $lote->id }}" data-alvo="{{ $alvoSelecionado['chave'] ?? '' }}" data-tab="{{ $tabBusca ?? '' }}" @endif
         aria-labelledby="banner-progresso-titulo">
    <h2 id="banner-progresso-titulo">{{ $concluido ? 'Consulta encerrada' : 'Consultando fontes judiciais' }}</h2>
    <p id="banner-progresso-detalhe" class="processos-timeline__aviso" role="status">{{ $concluido ? 'Confira o retorno de cada fonte e os processos disponíveis abaixo.' : 'Os resultados aparecem conforme cada fonte responde.' }}</p>
    <div class="processos-timeline__resumo"><span data-processos-contagem>{{ $terminadas }} de {{ count($fontesDoLote) }} fontes/graus encerrados</span><a href="#processos-resultados" data-processos-ancora>Ver resultados disponíveis ↓</a></div>
    <progress data-processos-progresso value="{{ $terminadas }}" max="{{ max(1, count($fontesDoLote)) }}" aria-label="Fontes com processamento encerrado"></progress>
    <ul data-processos-fontes>
        @foreach($fontesDoLote as $fonte)
            <li data-processos-fonte="{{ $fonte['chave'] }}">
                <span><strong>{{ $fonte['curto'] ?: $fonte['nome'] }}</strong><small>{{ $fonte['nome'] }}</small></span>
                <span class="processos-timeline__estado" style="background-color: var(--ui-surface-muted)">{{ $fonte['rotulo'] ?? 'Aguardando' }}@if(isset($fonte['quantidade'])) · {{ $fonte['quantidade'] }} {{ $fonte['quantidade'] === 1 ? 'processo' : 'processos' }}@endif</span>
            </li>
        @endforeach
    </ul>
    <p class="processos-timeline__aviso" data-processos-desfecho>{{ $concluido ? 'Busca encerrada. Uma fonte sem resposta não comprova ausência de processos.' : 'Você pode abrir os processos disponíveis enquanto a busca continua.' }}</p>
</section>
