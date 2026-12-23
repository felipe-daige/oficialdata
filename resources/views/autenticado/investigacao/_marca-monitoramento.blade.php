@if(!empty($marca['logo']))
    <img src="{{ $marca['logo'] }}" title="{{ $marca['nome'] }}" alt="{{ $marca['nome'] }}" style="background-color:{{ $marca['fundo'] ?: '#fff' }}">
@else
    <span class="ico" style="--c:var(--icone)" data-icon="{{ $r['renovacao'] ? 'certificate' : 'doc' }}"></span>
@endif
