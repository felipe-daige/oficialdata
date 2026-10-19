{{-- Lista marcável com busca para os filtros do radar (classes ~160, assuntos ~730, localidades
     ~340). O filtro ignora acento e caixa e roda sobre TODAS as opções (vieram inteiras); o
     handler é inline porque o painel é trocado sem executar script. --}}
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
    <svg class="rd-icone" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
    <input type="search" class="rd-campo-texto" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}" aria-controls="{{ $idLista }}" autocomplete="off"
           oninput="const n=s=>s.normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase();const t=n(this.value.trim());const l=document.getElementById('{{ $idLista }}');let v=0;l.querySelectorAll('label').forEach(e=>{const p=n(e.querySelector('[data-rd-nome]').textContent).includes(t);e.style.display=p?'':'none';if(p)v++});l.nextElementSibling.hidden=v>0">
</div>
<div class="rd-checklist" id="{{ $idLista }}" role="group" aria-label="{{ $placeholder }}"
     onchange="const c=this.querySelectorAll('input:checked').length;this.parentElement.querySelector('[data-rd-contagem]').textContent=c?(c===1?'1 marcado':c+' marcados'):'Nenhum marcado'">
    @forelse($ordenadas as $opcao)
        <label><input type="checkbox" name="{{ $nome }}[]" value="{{ $opcao }}" @checked(in_array($opcao, $selecionados, true))> <span><span data-rd-nome>{{ $opcao }}</span> <span class="rd-opcao-n" data-rd-n aria-hidden="true"></span></span></label>
    @empty
        <p class="rd-checklist-vazio">Índice ainda sem valores para este filtro.</p>
    @endforelse
</div>
<p class="rd-checklist-vazio" hidden>Nenhuma opção com esse texto.</p>
<p class="rd-checklist-contagem" data-rd-contagem aria-live="polite">{{ count($selecionados) ? (count($selecionados) === 1 ? '1 marcado' : count($selecionados).' marcados') : 'Nenhum marcado' }}</p>
