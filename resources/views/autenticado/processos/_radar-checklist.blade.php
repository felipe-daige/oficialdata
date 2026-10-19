{{-- Lista marcável com busca para os filtros do radar (classes ~160, assuntos ~730, localidades
     ~340). O filtro ignora acento e caixa; o handler é inline porque o SPA troca só o #app. --}}
@php
    $selecionados = array_values((array) ($selecionados ?? []));
    // Marcados primeiro: com 700 opções, o que já foi escolhido sumiria no meio da rolagem.
    $ordenadas = array_merge(
        array_values(array_intersect($opcoes, $selecionados)),
        array_values(array_diff($opcoes, $selecionados)),
    );
@endphp
<input type="search" class="rd-input" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}"
       oninput="const n=s=>s.normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase();const t=n(this.value);this.nextElementSibling.querySelectorAll('label').forEach(l=>{l.style.display=n(l.textContent).includes(t)?'':'none'})">
<div class="rd-lista" role="group" aria-label="{{ $placeholder }}">
    @forelse($ordenadas as $opcao)
        <label><input type="checkbox" name="{{ $nome }}[]" value="{{ $opcao }}" @checked(in_array($opcao, $selecionados, true))> <span>{{ $opcao }}</span></label>
    @empty
        <p class="rd-meta">Índice ainda sem valores para este filtro.</p>
    @endforelse
</div>
