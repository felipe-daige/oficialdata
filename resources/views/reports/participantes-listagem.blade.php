@extends('reports.layout')

@php
    use App\Support\Reports\ReportTheme;

    $fmtRs = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');

    // Regularidade → cor do design system (mesmo mapa de clientes-listagem).
    $regHex = [
        'regular' => ReportTheme::OK,
        'irregular' => ReportTheme::IRREGULAR,
        'indeterminada' => ReportTheme::ALERTA,
        'nao_consultado' => ReportTheme::NEUTRO,
        'cpf' => ReportTheme::OUTRO, // CPF: neutro-escuro, não "sem dado"
    ];
@endphp

@section('titulo', 'Participantes')

@section('meta')
    <div>{{ $total }} {{ $total === 1 ? 'participante' : 'participantes' }}</div>
@endsection

@section('rodape_hash', \App\Support\PdfReport::hashDocumento(auth()->id(), 'participantes-listagem', $total))

@push('estilos')
<style>
    .table td { padding:8px 5px; }
    .badge { display:inline-block; white-space:normal; text-transform:none; }
    .small { margin-top:4px; }
</style>
@endpush

@section('conteudo')
    @include('reports.partials._sintese', [
        'tituloSintese' => 'Participantes do recorte',
        'fonteSintese' => 'Cadastro da conta e consultas armazenadas',
        'dataSintese' => $gerado_em,
        'indicadoresSintese' => [['label' => 'Registros', 'valor' => $total]],
        'textoSintese' => 'Regularidade e última consulta permanecem discriminadas por documento.',
        'apontamentosSintese' => [],
        'pendenciasSintese' => [],
        'detalhesSintese' => 'cadastro e regularidade na listagem',
    ])


    <div class="secao">
        <div class="secao-header">
            Participantes
            <span class="meta">Emitido em {{ $gerado_em }}</span>
        </div>
        <div class="secao-body">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width:40%;">Participante e documento</th>
                        <th style="width:35%;">Cadastro</th>
                        <th style="width:25%;">Regularidade</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($participantes as $p)
                        @php
                            $situacao = trim((string) ($p['situacao'] ?? ''));
                            $situacao = $situacao !== '' && $situacao !== '-' ? $situacao : 'Não consultada';
                            $regime = trim((string) ($p['regime'] ?? ''));
                            $regime = $regime !== '' && $regime !== '-' ? $regime : 'Não consultado';
                        @endphp
                        <tr>
                            <td><strong>{{ $p['nome'] }}</strong><br>
                                <x-documento-pdf :valor="$p['documento']" />
                                <div class="small muted">UF: {{ $p['uf'] }}</div>
                            </td>
                            <td><div class="small muted">Situação</div>
                                <span class="badge" style="background-color:{{ ReportTheme::statusHex($situacao) }};">{{ $situacao }}</span>
                                <div class="small muted">Regime</div>
                                <span class="badge" style="background-color:{{ ReportTheme::regimeHex($regime) }};">{{ $regime }}</span>
                            </td>
                            <td><span class="badge" style="background-color:{{ $regHex[$p['regularidade_classe']] ?? ReportTheme::NEUTRO }};">{{ $p['regularidade'] }}</span>
                                <div class="small muted">Últ. consulta</div><div>{{ $p['ultima_consulta'] ?? '-' }}</div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

@endsection
