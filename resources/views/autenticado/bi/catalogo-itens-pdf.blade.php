@php
    /** @var \Illuminate\Support\Collection $itens */
    /** @var array $resumoFiltros */
    $fmt = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $origemHex = ['efd' => '#1d4ed8', 'xml' => '#7c3aed', 'ambas' => '#047857'];
@endphp

@extends('reports.layout')

@section('titulo', 'Catálogo de Itens')
@section('rodape_hash', \App\Support\PdfReport::hashDocumento('cat', json_encode($resumoFiltros ?? []), $itens->count()))
@section('rodape_doc_tipo', 'cat')

@section('meta')
    <div>{{ number_format($itens->count(), 0, ',', '.') }} itens</div>
    <div>Total movimentado: {{ $fmt($totalValor) }}</div>
@endsection

@push('estilos')
<style>
    .kv2 { width:100%; border-collapse:collapse; }
    .kv2 td { padding:1px 0; vertical-align:top; font-size:9pt; border:none; }
    .num { text-align:right; }
</style>
@endpush

@section('conteudo')
    @include('reports.partials._sintese', [
        'tituloSintese' => 'Movimentação dos itens',
        'fonteSintese' => 'Itens EFD/XML e cadastro 0200 do acervo',
        'dataSintese' => null,
        'indicadoresSintese' => [['label' => 'Valor movimentado', 'valor' => $fmt($totalValor)], ['label' => 'Itens no recorte', 'valor' => $itens->count()]],
        'textoSintese' => '',
        'apontamentosSintese' => [],
        'pendenciasSintese' => [],
        'detalhesSintese' => 'fichas de itens e filtros aplicados',
    ])


    {{-- ===== FILTROS APLICADOS ===== --}}
    <div class="secao">
        <div class="secao-header">Filtros Aplicados</div>
        <div class="secao-body">
            @if(count($resumoFiltros))
                <table class="kv2">
                    @foreach($resumoFiltros as $f)
                        <tr>
                            <td style="width:120px; color:#6b7280; text-transform:uppercase; font-size:9pt;">{{ $f['rotulo'] }}</td>
                            <td style="font-weight:bold; color:#374151;">{{ $f['valor'] }}</td>
                        </tr>
                    @endforeach
                </table>
            @else
                <div class="muted" style="font-size:9pt;">Nenhum filtro — todos os itens movimentados.</div>
            @endif
        </div>
    </div>

    {{-- ===== ITENS ===== --}}
    <div class="secao">
        <div class="secao-header">Itens <span class="meta">{{ number_format($itens->count(), 0, ',', '.') }}</span></div>
        <div class="secao-body">
            @forelse($itens as $i)
                <div class="secao">
                    <div class="secao-header">{{ $i['codigo_item'] }} · {{ $i['descricao'] ?: '—' }}</div>
                    <div class="secao-body">
                        <p style="font-size:13pt;font-weight:bold;">{{ $fmt($i['valor_total']) }} movimentados</p>
                        <table class="table">
                            <thead><tr><th style="width:35%;">Indicador</th><th>Resultado</th></tr></thead>
                            <tbody>
                                <tr><td>Origem</td><td><span class="badge" style="background-color:{{ $origemHex[$i['fontes']] ?? '#334155' }};">{{ $i['fontes'] }}</span></td></tr>
                                <tr><td>NCM</td><td>{{ $i['ncm'] ?: '—' }}</td></tr>
                                <tr><td>CFOPs / CSTs</td><td>{{ $i['cfops'] ?: '—' }} / {{ $i['csts'] ?: '—' }}</td></tr>
                                <tr><td>Quantidade / ocorrências</td><td>{{ number_format((float) $i['quantidade'], 0, ',', '.') }} / {{ $i['ocorrencias'] }}</td></tr>
                                <tr><td>Alíquota média</td><td>{{ $i['aliquota_media'] !== null ? number_format((float) $i['aliquota_media'], 2, ',', '.').'%' : '—' }}</td></tr>
                                <tr><td>Catálogo</td><td>{{ $i['tem_catalogo'] ? ($i['catalogo']['descr_item'] ?? 'Sim') : 'Sem catálogo' }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            @empty
                <p class="muted">Nenhum item movimentado no período/filtro.</p>
            @endforelse
        </div>
    </div>

@endsection
