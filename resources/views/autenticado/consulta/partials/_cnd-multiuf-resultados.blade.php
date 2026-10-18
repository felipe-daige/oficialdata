@php
    $cndUfs = app(\App\Services\Consultas\CndEstadualMultiUfPresenter::class)->snapshot($lote);
@endphp
<link rel="stylesheet" href="/css/consulta-cnd-ufs.css?v={{ filemtime(public_path('css/consulta-cnd-ufs.css')) }}">
<section id="cnd-multiuf-painel" class="cnd-multiuf-resultados" aria-label="Resultados da seleção de estados"
         data-url="{{ route('app.consulta.lote.status', $lote->id) }}?cnd_multiuf=1"
         data-pendente="{{ $cndUfs['pendente'] ? '1' : '0' }}">
    <h2 class="text-lg font-semibold">CND Estadual · estados selecionados</h2>
    <p class="text-sm mt-1">Acompanhe cada UF. Os cards se atualizam até todas as consultas terminarem.</p>
    <p class="cnd-ufs-conexao" data-cnd-conexao role="status" aria-live="polite"></p>
    <div data-cnd-conteudo>@include('autenticado.consulta.partials._cnd-multiuf-cards')</div>
</section>
<script src="/js/cnd-multiuf.js?v={{ filemtime(public_path('js/cnd-multiuf.js')) }}" data-spa-init="initCndMultiUf"></script>
