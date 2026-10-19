<x-abas-produto familia="processos" atual="radar" />
<link rel="stylesheet" href="{{ asset('css/radar-distribuicao.css') }}?v={{ filemtime(public_path('css/radar-distribuicao.css')) }}">
{{-- Ficha de UM radar: o que chegou desde a criação (gera aviso) e a prévia de 30 dias (calibra,
     não gera aviso). Doc: docs/produtos/monitoramento-processos/radar-distribuicao.md --}}
@php
    $tz = 'America/Sao_Paulo';
    $linhasAchados = $achados->getCollection()
        ->map(fn ($a) => \App\Services\Monitoramento\RadarDistribuicaoService::linha($a->distribuicao))->all();
    $ultimo = $achados->first()?->achado_em;
@endphp

<div class="rd-pagina">
    <a class="rd-voltar" href="{{ route('app.processos.radar.index') }}" data-link>← Todos os radares</a>

    <header class="rd-cabecalho" style="display:flex; flex-wrap:wrap; gap:12px; justify-content:space-between; align-items:flex-start;">
        <div style="min-width:0">
            <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
                <h1>{{ $radar->nome }}</h1>
                <span class="rd-estado {{ $radar->ativo ? 'rd-ativo' : 'rd-pausado' }}">{{ $radar->ativo ? 'Ativo' : 'Pausado' }}</span>
            </div>
            <p>Criado em {{ $radar->desde->copy()->timezone($tz)->format('d/m/Y H:i') }}@if($radar->ultima_varredura_em) · última leitura em {{ $radar->ultima_varredura_em->copy()->timezone($tz)->format('d/m/Y H:i') }}@endif</p>
        </div>
        <div class="rd-acoes">
            <a class="rd-botao" href="{{ route('app.processos.radar.csv', $radar->id) }}">Exportar CSV</a>
            <form method="POST" action="{{ route('app.processos.radar.alternar', $radar->id) }}">
                @csrf
                <button type="submit" class="rd-botao">{{ $radar->ativo ? 'Pausar' : 'Reativar' }}</button>
            </form>
            <form method="POST" action="{{ route('app.processos.radar.destroy', $radar->id) }}" onsubmit="return confirm('Excluir este radar e o histórico de achados? A ação não tem volta.');">
                @csrf
                @method('DELETE')
                <button type="submit" class="rd-botao rd-botao-perigo">Excluir</button>
            </form>
        </div>
    </header>

    @if(session('ok'))
        <div class="rd-flash" role="status">{{ session('ok') }}</div>
    @endif

    <div class="rd-chips" aria-label="Filtros do radar">
        @foreach($radar->classes as $c)<span class="rd-chip">Classe: {{ $c }}</span>@endforeach
        @foreach($radar->assuntos ?? [] as $a)<span class="rd-chip">Assunto: {{ $a }}</span>@endforeach
        @forelse($radar->localidades ?? [] as $l)<span class="rd-chip">Região: {{ $l }}</span>@empty<span class="rd-chip">Região: estado todo</span>@endforelse
        @if($radar->orgao_contem)<span class="rd-chip">Órgão contém: {{ $radar->orgao_contem }}</span>@endif
        <span class="rd-chip">{{ collect($radar->graus)->map(fn ($g) => $g.'º')->implode(' e ') }} grau</span>
    </div>

    <dl class="rd-kpis">
        <div class="rd-kpi"><dt>Processos novos desde a criação</dt><dd>{{ $achados->total() }}</dd></div>
        <div class="rd-kpi"><dt>Último achado</dt><dd style="font-size:17px">{{ $ultimo ? $ultimo->copy()->timezone($tz)->format('d/m/Y H:i') : '—' }}</dd></div>
        <div class="rd-kpi"><dt>Prévia: últimos 30 dias</dt><dd>{{ $previa['total'] }}</dd></div>
    </dl>

    <section class="rd-cartao" aria-labelledby="rd-achados">
        <h2 id="rd-achados">Processos novos</h2>
        <p class="rd-ajuda">Distribuídos depois da criação do radar. Cada leitura com novidade manda um e-mail com a lista.</p>
        @if($linhasAchados === [])
            <p class="rd-vazio">Nada novo ainda. A próxima leitura da lista é às 06:30, 11h, 15h ou 19h (dia útil).</p>
        @else
            @include('autenticado.processos._radar-tabela', ['linhas' => $linhasAchados])
            <div style="margin-top:12px">{{ $achados->links() }}</div>
        @endif
    </section>

    <section class="rd-cartao" aria-labelledby="rd-previa">
        <h2 id="rd-previa">Prévia: últimos 30 dias</h2>
        <p class="rd-ajuda">
            O que este filtro teria achado desde {{ \Illuminate\Support\Carbon::parse($previa['desde'])->format('d/m/Y') }}, inclusive antes da criação. Serve para calibrar e não gera aviso.
            @if($previa['total'] > count($previa['itens'])) Mostrando os {{ count($previa['itens']) }} mais recentes de {{ $previa['total'] }}. @endif
        </p>
        @if($previa['itens'] === [])
            <p class="rd-vazio">Nenhum processo com estes filtros nos últimos 30 dias. Vale revisar a classe ou a região.</p>
        @else
            @include('autenticado.processos._radar-tabela', ['linhas' => $previa['itens']])
        @endif
    </section>
</div>
