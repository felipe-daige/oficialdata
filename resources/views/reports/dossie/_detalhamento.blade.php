@php $fmt = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.'); $imp = $movimentacao['impostos']; @endphp

@if($consulta['tem'] && !empty($consulta['blocos']))
<div class="secao">
    <div class="secao-header">Detalhamento das Certidões / Fontes</div>
    <div class="secao-body">
        @foreach($consulta['blocos'] as $bloco)
            <div class="card">
                <div class="card-h">Resultado {{ $loop->iteration }} · {{ $bloco['titulo'] }} @if(!empty($bloco['badge']))<span class="badge" style="background-color: {{ $bloco['badge']['hex'] }}">{{ $bloco['badge']['label'] }}</span>@endif</div>
                <div class="card-b">
                    @include('reports.partials._procedencia', ['fonteResultado' => $bloco['titulo'], 'dataResultado' => $consulta['consultado_em'] ?? null, 'rotuloDataResultado' => 'Última consulta consolidada', 'procedenciaResultado' => 'O dossiê pode reunir histórico; emissão e validade próprias da fonte constam nos campos disponíveis'])
                    @if(!empty($bloco['itens']))
                        @foreach($bloco['itens'] as $it)
                            @if(mb_strlen((string) $it['valor']) > 220 || str_contains((string) $it['valor'], "\n"))
                                <div class="ident-k" style="margin-top:8px;page-break-after:avoid;">{{ $it['label'] }}</div>
                                <div style="font-size:11pt;white-space:pre-line;word-wrap:break-word;">{{ $it['valor'] }}</div>
                            @else
                                <table class="kv"><tr><td class="k">{{ $it['label'] }}</td><td>{{ $it['valor'] }}</td></tr></table>
                            @endif
                        @endforeach
                    @endif
                    @if(!empty($bloco['mensagem']))<p style="font-size:11pt;margin-top:6px;">{{ $bloco['mensagem'] }}</p>@endif
                    @foreach($bloco['listas'] ?? [] as $lista)
                        <div class="ident-k" style="font-size:10pt;margin-top:8px;page-break-after:avoid;">{{ $lista['titulo'] }}</div>
                        @foreach($lista['linhas'] as $linha)<p style="font-size:11pt;padding:4px 0;word-wrap:break-word;">{{ $linha }}</p>@endforeach
                    @endforeach
                    @foreach($bloco['ressalvas_leitura'] ?? [] as $ressalva)
                        <p class="small muted" style="margin-top:6px;">{{ is_array($ressalva) ? $ressalva['texto'] : $ressalva }}</p>
                    @endforeach
                    @if(!empty($bloco['nota']))<p class="small muted" style="margin-top:6px;">{{ $bloco['nota'] }}</p>@endif
                    @if(!empty($bloco['comprovante_url']) && \App\Support\Reports\AnexosPdf::daOrigem($bloco))
                        <div class="comprovante"><a href="{{ $bloco['comprovante_url'] }}">Baixar comprovante (PDF)</a></div>
                    @endif
                </div>
            </div>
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
