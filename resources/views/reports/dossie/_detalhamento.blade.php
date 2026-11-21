@php $fmt = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.'); $imp = $movimentacao['impostos']; @endphp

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

@if($comFiscalDossie)
<div class="secao">
    <div class="secao-header">Detalhamento — Impostos (EFD)</div>
    @include('reports.partials._kpi-strip', ['itens' => [
        ['label' => 'ICMS', 'valor' => $fmt($imp['icms'])],
        ['label' => 'PIS', 'valor' => $fmt($imp['pis'])],
        ['label' => 'COFINS', 'valor' => $fmt($imp['cofins'])],
        ['label' => 'Alíq. ICMS média', 'valor' => number_format($imp['aliquota_icms_media'], 2, ',', '.').'%'],
    ]])
</div>

<div class="secao">
    <div class="secao-header">Detalhamento — Por CST (ICMS)</div>
    <div class="secao-body">
        <table class="tab">
            <thead><tr><th>CST</th><th class="right">Qtd</th><th class="right">Valor</th></tr></thead>
            <tbody>
            @forelse($movimentacao['por_cst'] as $c)
                <tr><td class="mono">{{ $c['cst'] ?: '—' }}</td><td class="right">{{ $c['qtd'] }}</td><td class="right">{{ $fmt($c['valor']) }}</td></tr>
            @empty
                <tr><td colspan="3" style="color:#475569;">Sem itens EFD.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif
