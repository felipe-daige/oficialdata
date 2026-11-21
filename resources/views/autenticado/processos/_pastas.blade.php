{{-- Lista de pastas. A linha inteira abre a pasta (o link se estica sobre ela); Renomear e Excluir
     ficam à vista em cada linha (27/10/2026) e editam ali mesmo, sem abrir a pasta antes.
     `data-pasta-*` é o contrato com `processos-pastas.js`. --}}
@php
    $iconePasta = '<svg width="26" height="26" class="acervo-pasta__icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v10H3Z"/></svg>';
@endphp
<div class="acervo-pastas" aria-label="Pastas do acervo" data-pastas-lista>
    @forelse($pastasVisiveis as $itemPasta)
        <div class="acervo-pasta" data-pasta-item data-pasta-nome="{{ $itemPasta->nome }}"
             data-url-pasta="{{ route('app.processos.pastas.update', $itemPasta->id) }}">
            {!! $iconePasta !!}
            <a class="acervo-pasta__link" data-link data-no-active href="{{ route('app.processos.acervo', array_filter(array_replace($queryFiltros, ['pasta' => $itemPasta->id, 'modo' => 'pastas']))) }}"><strong>{{ $itemPasta->nome }}</strong></a>
            <span class="acervo-pasta__total">{{ number_format($itemPasta->processos_count, 0, ',', '.') }} {{ $itemPasta->processos_count === 1 ? 'processo' : 'processos' }}</span>
            <span class="acervo-pasta__acoes">
                <button type="button" class="acervo-pasta__acao" data-pasta-renomear
                        aria-label="Renomear a pasta {{ $itemPasta->nome }}" title="Renomear">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16Z"/><path d="m13.5 6.5 4 4"/></svg>
                    <span>Renomear</span>
                </button>
                <button type="button" class="acervo-pasta__acao acervo-pasta__acao--excluir" data-pasta-excluir
                        aria-label="Excluir a pasta {{ $itemPasta->nome }}" title="Excluir">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>
                    <span>Excluir</span>
                </button>
            </span>
            <span class="acervo-pasta__abrir" aria-hidden="true">Abrir pasta →</span>
            <div class="acervo-pasta__painel" data-pasta-painel hidden></div>
        </div>
    @empty
        @unless($mostrarSemPasta)
            <div class="acervo-pastas__vazio">
                <p><strong>{{ $temFiltro ? 'Nenhuma pasta com esses filtros' : 'Nenhuma pasta criada ainda' }}</strong></p>
                <p>{{ $temFiltro ? 'Ajuste os filtros para ver as outras pastas.' : 'Ao colar vários números, escolha um nome para organizar os processos em uma pasta.' }}</p>
            </div>
        @endunless
    @endforelse
    @if($mostrarSemPasta)
        <div class="acervo-pasta">
            <svg width="26" height="26" class="acervo-pasta__icone acervo-pasta__icone--sem" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-dasharray="2.6 2.2" stroke-linecap="round" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v10H3Z"/></svg>
            <a class="acervo-pasta__link" data-link data-no-active href="{{ route('app.processos.acervo', array_filter(array_replace($queryFiltros, ['pasta' => 'sem-pasta', 'modo' => 'pastas']))) }}"><strong>Sem pasta</strong></a>
            <span class="acervo-pasta__total">{{ number_format($semPastaTotal, 0, ',', '.') }} {{ $semPastaTotal === 1 ? 'processo' : 'processos' }}</span>
            <span class="acervo-pasta__abrir" aria-hidden="true">Ver processos →</span>
        </div>
    @endif
</div>
