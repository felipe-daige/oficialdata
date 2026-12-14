@php
    $detalhadosDossie = \App\Support\Reports\QuadroFontesPdf::de(
        $consulta['blocos'] ?? [],
        fn (string $chave) => app(\App\Services\ConsultaReportService::class)->temaDaFonte($chave),
    )['detalhados'];
@endphp
@if(!empty($consulta['tem']) && $detalhadosDossie)
<div class="secao">
    <div class="secao-header">Detalhamento por fonte</div>
    <div class="secao-body">
        @foreach($detalhadosDossie as $bloco)
            @include('reports.consulta-lote._resultado', ['bloco' => $bloco, 'numero' => $loop->iteration, 'dataFonte' => $consulta['consultado_em'] ?? null])
            @if(!empty($bloco['comprovante_url']) && \App\Support\Reports\AnexosPdf::daOrigem($bloco))
                <div class="comprovante" style="margin:-6px 0 12px 14px;"><a href="{{ $bloco['comprovante_url'] }}">Baixar comprovante (PDF)</a></div>
            @endif
        @endforeach
    </div>
</div>
@endif
