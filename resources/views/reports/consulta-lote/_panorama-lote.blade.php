{{-- Panorama de risco do lote. Espera $resumo, $analise e $comFiscal. Table-based (dompdf sem flex/grid). --}}
@php($comFiscal = $comFiscal ?? true)
@php($cls = $resumo['por_classificacao'] ?? [])
@php($cnpjs = $analise['cnpjs'] ?? [])
@php($sit = $resumo['por_situacao'] ?? [])

@include('reports.partials._kpi-strip', ['itens' => array_filter([
    ['label' => 'Total Consultado', 'valor' => $resumo['total'] ?? 0],
    ['label' => 'Concluídos', 'valor' => $resumo['sucesso'] ?? 0],
    ['label' => 'Falhas', 'valor' => $resumo['erro'] ?? 0],
    {{-- Score Médio = RiskScoreService, só pondera categoria fiscal (CND/FGTS/CNDT) — fora do
         modelo contador some, ou o KPI mentia "0" pra todo lote de advocacia/imobiliária. --}}
    $comFiscal ? ['label' => 'Score Médio', 'valor' => $resumo['score_medio'] ?? 0] : null,
])])

@if($comFiscal)
    @php($riscoRows = [['Baixo', (int) ($cls['baixo'] ?? 0), 'baixo'], ['Médio', (int) ($cls['medio'] ?? 0), 'medio'], ['Alto', (int) ($cls['alto'] ?? 0), 'alto'], ['Crítico', (int) ($cls['critico'] ?? 0), 'critico'], ['Não conclusivo', (int) ($cls['inconclusivo'] ?? 0), 'inconclusivo']])
    @php($riscoBase = array_sum(array_map(fn ($r) => $r[1], $riscoRows)))
    <div class="panorama-bloco">
        <div class="list-title">Distribuição de risco</div>
        @foreach($riscoRows as $row)
            @include('reports.consulta-lote._barra-linha', ['label' => $row[0], 'n' => $row[1], 'pct' => $riscoBase > 0 ? round(100 * $row[1] / $riscoBase, 1) : 0, 'hex' => \App\Support\Reports\ReportTheme::riscoHex($row[2])])
        @endforeach
    </div>
@endif

@php($regRows = [
    ['Regulares', (int) ($cnpjs['regular'] ?? 0), \App\Support\Reports\ReportTheme::OK],
    ['Com pendência', (int) ($cnpjs['pendencia'] ?? 0), \App\Support\Reports\ReportTheme::IRREGULAR],
    ['Indeterminado', (int) ($cnpjs['indeterminado'] ?? 0), \App\Support\Reports\ReportTheme::ALERTA],
    {{-- Documento pago e em fila na origem: sem esta linha, `$regBase` ia a zero num lote cujo
         único desfecho é a certidão em emissão e as quatro barras saíam todas em 0%. --}}
    ['Documento em emissão', (int) ($cnpjs['aguardando'] ?? 0), \App\Support\Reports\ReportTheme::ALERTA],
    ['Sem fontes de regularidade', (int) ($cnpjs['sem_info'] ?? 0), \App\Support\Reports\ReportTheme::NEUTRO],
])
@php($regBase = array_sum(array_map(fn ($r) => $r[1], $regRows)))
<div class="panorama-bloco">
    {{-- Rótulo genérico ("das consultas", não "fiscal"): o rollup vem de analiseLote() e já
         é agnóstico de vertical — badge de CND tanto quanto de TJSP/CEIS/CAR. --}}
    <div class="list-title">Regularidade das consultas</div>
    @foreach($regRows as $row)
        @include('reports.consulta-lote._barra-linha', ['label' => $row[0], 'n' => $row[1], 'pct' => $regBase > 0 ? round(100 * $row[1] / $regBase, 1) : 0, 'hex' => $row[2]])
    @endforeach
</div>

<div class="panorama-bloco">
    <div class="list-title">Situação cadastral</div>
    @if(empty($sit))
        <div class="msg">—</div>
    @else
        @php($sitBase = array_sum($sit))
        @foreach(collect($sit)->sortDesc()->all() as $situacao => $n)
            @include('reports.consulta-lote._barra-linha', ['label' => $situacao ?: '—', 'n' => (int) $n, 'pct' => $sitBase > 0 ? round(100 * $n / $sitBase, 1) : 0, 'hex' => \App\Support\Reports\ReportTheme::statusHex((string) $situacao)])
        @endforeach
    @endif
</div>
