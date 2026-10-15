@php
    $terminadas = collect($fontesDoLote)->whereIn('estado', ['concluida', 'vazio', 'parcial', 'erro', 'indisponivel', 'sem_atualizacao'])->count();
    $responderam = collect($fontesDoLote)->whereIn('estado', ['concluida', 'vazio', 'parcial'])->count();
    $semResposta = collect($fontesDoLote)->whereIn('estado', ['erro', 'indisponivel', 'sem_atualizacao'])->count();
    $esperasVisiveis = 0;
@endphp
<section id="banner-progresso-card" class="processos-timeline" data-processos-timeline data-fontes-expandido="false" data-progresso-card data-prefixo="banner-progresso"
         @if(! $concluido) data-lote="{{ $lote->id }}" data-alvo="{{ $alvoSelecionado['chave'] ?? '' }}" data-tab="{{ $tabBusca ?? '' }}" @endif
         aria-labelledby="banner-progresso-titulo">
    <h2 id="banner-progresso-titulo">{{ $concluido ? 'Consulta encerrada' : 'Consultando fontes judiciais' }}</h2>
    <p id="banner-progresso-detalhe" class="processos-timeline__aviso" role="status">
        {{ $paginacao['total'] }} {{ $paginacao['total'] === 1 ? 'processo disponível' : 'processos disponíveis' }} · {{ $responderam }} {{ $responderam === 1 ? 'fonte respondeu' : 'fontes responderam' }}
        @if($semResposta) · {{ $semResposta }} sem resposta @endif
    </p>
    <div class="processos-timeline__resumo"><span data-processos-contagem>{{ $terminadas }} de {{ count($fontesDoLote) }} fontes/graus encerrados</span><a href="#processos-resultados" data-processos-ancora>Ver resultados disponíveis ↓</a></div>
    <progress data-processos-progresso value="{{ $terminadas }}" max="{{ max(1, count($fontesDoLote)) }}" aria-label="Fontes com processamento encerrado"></progress>
    <ul data-processos-fontes id="processos-fontes-lista">
        @foreach($fontesDoLote as $fonte)
            @php
                $estado = $fonte['estado'] ?? 'aguardando';
                $recolhida = in_array($estado, ['concluida', 'vazio'], true) || ($estado === 'aguardando' && ++$esperasVisiveis > 1);
                $tom = in_array($estado, ['concluida', 'vazio'], true) ? 'green' : (in_array($estado, ['erro', 'indisponivel', 'parcial', 'sem_atualizacao'], true) ? 'amber' : 'action');
            @endphp
            <li data-processos-fonte="{{ $fonte['chave'] }}" data-fonte-recolhida="{{ $recolhida ? '1' : '0' }}">
                <span><strong>{{ $fonte['curto'] ?: $fonte['nome'] }}</strong><small>{{ $fonte['nome'] }}</small></span>
                <span class="processos-timeline__estado" style="background-color: var(--ui-tint-{{ $tom }}-bg); color: var(--ui-tint-{{ $tom }}-text)">{{ $fonte['rotulo'] ?? 'Aguardando' }}@if(isset($fonte['quantidade'])) · {{ $fonte['quantidade'] }} {{ $fonte['quantidade'] === 1 ? 'processo' : 'processos' }}@endif</span>
            </li>
        @endforeach
    </ul>
    <button type="button" class="processos-timeline__expandir" data-processos-fontes-toggle aria-expanded="false" aria-controls="processos-fontes-lista">Ver todas as fontes ({{ count($fontesDoLote) }}) ↓</button>
    <p class="processos-timeline__aviso" data-processos-desfecho>{{ $concluido ? 'Busca encerrada. Uma fonte sem resposta não comprova ausência de processos.' : 'Você pode abrir os processos disponíveis enquanto a busca continua.' }}</p>
</section>
