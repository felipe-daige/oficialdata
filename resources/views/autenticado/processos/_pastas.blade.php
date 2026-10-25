<div class="acervo-pastas" aria-label="Pastas do acervo">
    @forelse($pastasVisiveis as $itemPasta)
        <a class="acervo-pasta" data-link href="{{ route('app.processos.acervo', array_filter(array_replace($queryFiltros, ['pasta' => $itemPasta->id, 'modo' => 'pastas']))) }}">
            <svg class="acervo-pasta__icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v10H3Z"/></svg>
            <strong>{{ $itemPasta->nome }}</strong>
            <span>{{ number_format($itemPasta->processos_count, 0, ',', '.') }} {{ $itemPasta->processos_count === 1 ? 'processo' : 'processos' }}</span>
            <span class="acervo-pasta__abrir">Abrir pasta <span aria-hidden="true">→</span></span>
        </a>
    @empty
        @unless($mostrarSemPasta)
            <div class="acervo-pastas__vazio">
                <p><strong>{{ $temFiltro ? 'Nenhuma pasta com esses filtros' : 'Nenhuma pasta criada ainda' }}</strong></p>
                <p>{{ $temFiltro ? 'Ajuste os filtros para ver as outras pastas.' : 'Ao colar vários números, escolha um nome para organizar os processos em uma pasta.' }}</p>
            </div>
        @endunless
    @endforelse
    @if($mostrarSemPasta)
        <a class="acervo-pasta" data-link href="{{ route('app.processos.acervo', array_filter(array_replace($queryFiltros, ['pasta' => 'sem-pasta', 'modo' => 'pastas']))) }}">
            <svg class="acervo-pasta__icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M4 5h16v15H4ZM8 2v6m8-6v6M8 12h8m-8 4h5"/></svg>
            <strong>Sem pasta</strong>
            <span>{{ number_format($semPastaTotal, 0, ',', '.') }} {{ $semPastaTotal === 1 ? 'processo' : 'processos' }}</span>
            <span class="acervo-pasta__abrir">Ver processos <span aria-hidden="true">→</span></span>
        </a>
    @endif
</div>
