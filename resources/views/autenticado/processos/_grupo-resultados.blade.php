@php
    $pg = $paginacaoGrupo;
    $primeiro = $pg['total'] ? ($pg['page'] - 1) * $pg['per_page'] + 1 : 0;
    $ultimo = min($pg['page'] * $pg['per_page'], $pg['total']);
@endphp
<div class="acervo-resultados__resumo">
    <strong>{{ $primeiro }}–{{ $ultimo }} de {{ $pg['total'] }} processos</strong>
    @if($processos->contains(fn ($p) => ! $p->monitorado))
        <label><input type="checkbox" data-grupo-selecionar-pagina> Selecionar não monitorados desta página</label>
    @endif
</div>
@include('autenticado.processos._grupo-paginacao')
@if($pg['total'] === 0)
    <div class="acervo-grupo__estado">
        <strong>Nenhum processo com esses filtros.</strong>
        <p>Ajuste a busca ou a instância para continuar neste cliente.</p>
    </div>
@else
    @include('autenticado.processos._lista-processos', ['leituraFoco' => true])
@endif
@include('autenticado.processos._grupo-paginacao')
