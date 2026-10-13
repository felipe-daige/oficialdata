{{-- Abertura do miolo (página 2): o alcance da pesquisa. A identificação do alvo, o responsável,
     as datas e o QR moraram aqui até 2026-10-07 e foram para a capa de parecer
     (`reports.partials._capa-parecer`, montada no `consulta-lote.blade.php`). --}}
@php
    $escopoCapa = $capa['escopo'] ?? [];
@endphp
<div class="secao">
    <div class="secao-header">Alcance da pesquisa <span class="meta">Relatório #{{ $lote->id }}</span></div>
    <div class="secao-body">
        @forelse($escopoCapa as $tema => $fontesTema)
            <div class="capa-escopo-grupo">
                <div class="capa-tema">{{ $tema }}</div>
                <div class="capa-fontes">{{ implode(' · ', $fontesTema) }}</div>
            </div>
        @empty
            <div class="capa-fontes">Escopo por fonte não disponível neste registro.</div>
        @endforelse
        <div class="capa-subtexto">A situação e a abrangência de cada fonte estão descritas nos resultados. Responsável pela emissão: {{ $emitente }}.</div>
        <div class="capa-restrito">Documento de uso restrito.</div>
    </div>
</div>
