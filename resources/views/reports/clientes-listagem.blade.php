@extends('reports.layout')

@php
    use App\Support\Reports\ReportTheme;

    $fmtRs = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');

    // Regularidade → cor do design system (mesmo mapa da grade/relatórios).
    $regHex = [
        'regular' => ReportTheme::OK,
        'irregular' => ReportTheme::IRREGULAR,
        'indeterminada' => ReportTheme::ALERTA,
        'nao_consultado' => ReportTheme::NEUTRO,
        'cpf' => ReportTheme::OUTRO, // CPF: neutro-escuro, não "sem dado"
    ];
@endphp

@section('titulo', 'Carteira de Clientes')

@section('meta')
    <div>{{ $total }} {{ $total === 1 ? 'cliente' : 'clientes' }}</div>
    <div>{{ $fmtRs($total_movimentado) }} movimentado</div>
@endsection

@section('rodape_hash', \App\Support\PdfReport::hashDocumento(auth()->id(), 'clientes-listagem', $total))

@push('estilos')
<style>
    .table td { padding:8px 5px; }
    .badge { display:inline-block; white-space:normal; text-transform:none; }
    .small { margin-top:4px; }
</style>
@endpush

@section('conteudo')
    @include('reports.partials._sintese', [
        'tituloSintese' => 'Carteira de clientes',
        'fonteSintese' => 'Cadastro da conta, acervo fiscal e consultas armazenadas',
        'dataSintese' => $gerado_em,
        'indicadoresSintese' => [['label' => 'Valor movimentado', 'valor' => $fmtRs($total_movimentado)], ['label' => 'Registros', 'valor' => $total]],
        'textoSintese' => 'Regularidade e última consulta permanecem discriminadas por documento.',
        'apontamentosSintese' => [],
        'pendenciasSintese' => [],
        'detalhesSintese' => 'cadastro, movimentação e regularidade na listagem',
    ])


    <div class="secao">
        <div class="secao-header">
            Carteira de Clientes
            <span class="meta">Emitido em {{ $gerado_em }}</span>
        </div>
        <div class="secao-body">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width:35%;">Cliente e documento</th>
                        <th style="width:25%;">Cadastro</th>
                        <th style="width:20%;">Movimentação</th>
                        <th style="width:20%;">Regularidade</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($clientes as $c)
                        @php
                            $situacao = trim((string) ($c['situacao'] ?? ''));
                            $situacao = $situacao !== '' && $situacao !== '-' ? $situacao : 'Não consultada';
                            $regime = trim((string) ($c['regime'] ?? ''));
                            $regime = $regime !== '' && $regime !== '-' ? $regime : 'Não consultado';
                        @endphp
                        <tr>
                            <td><strong>{{ $c['nome'] }}</strong><br>
                                <x-documento-pdf :valor="$c['documento']" />
                                <div class="small muted">Tipo: {{ $c['tipo'] }} · UF: {{ $c['uf'] }}</div>
                            </td>
                            <td><div class="small muted">Situação</div>
                                <span class="badge" style="background-color:{{ ReportTheme::statusHex($situacao) }};">{{ $situacao }}</span>
                                <div class="small muted">Regime</div>
                                <span class="badge" style="background-color:{{ ReportTheme::regimeHex($regime) }};">{{ $regime }}</span>
                            </td>
                            <td><div>{{ $fmtRs($c['movimentado']) }}</div></td>
                            <td><span class="badge" style="background-color:{{ $regHex[$c['regularidade_classe']] ?? ReportTheme::NEUTRO }};">{{ $c['regularidade'] }}</span>
                                <div class="small muted">Últ. consulta</div><div>{{ $c['ultima_consulta'] ?? '-' }}</div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2" class="right" style="border-top:1.5px solid #1f2937; font-weight:bold;">Total movimentado</td>
                        <td colspan="2" style="border-top:1.5px solid #1f2937; font-weight:bold;">{{ $fmtRs($total_movimentado) }}</td>
                    </tr>
                </tfoot>
            </table>
            <p class="muted small" style="margin-top:6px;">
                Movimentado = soma das notas (EFD fiscal + XML, deduplicadas por chave). Regularidade e última
                consulta refletem a consulta de CNPJ mais recente do documento. Panorama complementar ao dossiê individual.
            </p>
        </div>
    </div>

@endsection
