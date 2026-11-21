{{-- Lista marcável com busca para os filtros do radar (classes ~160, assuntos ~730, localidades
     ~340). Vêm todas no HTML; o módulo mostra 40 por vez ao rolar, e a busca (sem acento e sem
     caixa) roda sobre TODAS. A contagem de marcados é inline porque o painel troca sem script. --}}
@php
    $selecionados = array_values((array) ($selecionados ?? []));
    // Marcados primeiro: com 700 opções, o que já foi escolhido sumiria no meio da rolagem.
    $ordenadas = array_merge(
        array_values(array_intersect($opcoes, $selecionados)),
        array_values(array_diff($opcoes, $selecionados)),
    );
    $idLista = 'rd-lista-'.$nome;
@endphp
<div class="rd-busca">
    <svg width="16" height="16" class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
    <input type="search" class="rd-campo-texto" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}" aria-controls="{{ $idLista }}" autocomplete="off" data-rd-checklist-busca>
</div>
{{-- As opções chegam aos poucos (40 por vez) conforme a lista rola — public/js/radar-distribuicao.js. --}}
<div class="rd-checklist" id="{{ $idLista }}" role="group" aria-label="{{ $placeholder }}" data-rd-checklist
     onchange="const c=this.querySelectorAll('input:checked').length;this.parentElement.querySelector('[data-rd-contagem]').textContent=c?(c===1?'1 marcado':c+' marcados'):'Nenhum marcado'">
    @forelse($ordenadas as $opcao)
        <label><input type="checkbox" name="{{ $nome }}[]" value="{{ $opcao }}" @checked(in_array($opcao, $selecionados, true))> <span><span data-rd-nome>{{ $opcao }}</span> <span class="rd-opcao-n" data-rd-n aria-hidden="true"></span></span></label>
    @empty
        <p class="rd-checklist-vazio">Índice ainda sem valores para este filtro.</p>
    @endforelse
    <div class="rd-checklist-mais" data-rd-mais hidden><span class="rd-girando-mini" aria-hidden="true"></span><span data-rd-mais-texto>Carregando mais…</span></div>
</div>
<p class="rd-checklist-vazio" hidden>Nenhuma opção com esse texto.</p>
<p class="rd-checklist-contagem" data-rd-contagem aria-live="polite">{{ count($selecionados) ? (count($selecionados) === 1 ? '1 marcado' : count($selecionados).' marcados') : 'Nenhum marcado' }}</p>
