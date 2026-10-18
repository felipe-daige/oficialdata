@extends('reports.layout')

@section('titulo', 'Comprovante de Consentimento')

@section('meta')
    <div>{{ $titular['nome'] }}</div>
    <div>{{ $trilha->count() }} {{ $trilha->count() === 1 ? 'evento registrado' : 'eventos registrados' }}</div>
@endsection

@section('rodape_hash', $hashDoc)

@section('rodape_nota', 'Extrato da trilha de consentimento (LGPD, art. 8º e 18). A tabela reproduz integralmente os registros append-only da conta — nenhuma linha é editada ou removida após a gravação. Documento gerado pelo próprio titular a partir de /app/perfil/privacidade.')

@php
    use App\Support\Reports\ReportTheme;

    $fmt = fn ($d) => \App\Support\HoraBr::de($d) ?? '—';

    $acaoHex = [
        'aceite' => ReportTheme::OK,
        'revogacao' => ReportTheme::ALERTA,
        'solicitacao' => ReportTheme::IRREGULAR,
        'cancelamento' => ReportTheme::OUTRO,
    ];
@endphp

@section('conteudo')
    @include('reports.partials._sintese', [
        'tituloSintese' => 'Eventos de consentimento registrados',
        'fonteSintese' => 'Trilha append-only de consentimento da conta',
        'dataSintese' => null,
        'indicadoresSintese' => [['label' => 'Eventos registrados', 'valor' => $trilha->count()]],
        'textoSintese' => 'O extrato preserva a sequência de aceites, revogações e solicitações; datas e versões estão em cada evento.',
        'apontamentosSintese' => [],
        'pendenciasSintese' => [],
        'detalhesSintese' => 'titular e trilha integral',
    ])


    {{-- ── Identificação do titular ─────────────────────────────────────────── --}}
    <div class="secao">
        <div class="secao-header">Titular dos dados</div>
        <div class="secao-body">
            <table class="ident">
                <tr>
                    <td>
                        <div class="ident-k">Nome</div>
                        <div class="ident-v">{{ $titular['nome'] }}</div>
                    </td>
                    <td>
                        <div class="ident-k">E-mail</div>
                        <div class="ident-v">{{ $titular['email'] }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="ident-k">Conta</div>
                        <div class="ident-v">{{ $titular['conta'] ?? '—' }}</div>
                    </td>
                    <td>
                        <div class="ident-k">Cadastro criado em</div>
                        <div class="ident-v">{{ $fmt($titular['criado_em']) }}</div>
                    </td>
                </tr>
                @if($titular['empresa'] || $titular['cnpj'])
                    <tr>
                        <td>
                            <div class="ident-k">Empresa informada</div>
                            <div class="ident-v">{{ $titular['empresa'] ?: '—' }}</div>
                        </td>
                        <td>
                            <div class="ident-k">CNPJ informado</div>
                            <div class="ident-v mono">{{ $titular['cnpj'] ?: '—' }}</div>
                        </td>
                    </tr>
                @endif
            </table>
        </div>
    </div>

    {{-- ── Situação vigente ─────────────────────────────────────────────────── --}}
    <div class="secao">
        <div class="secao-header">Situação vigente dos consentimentos<span class="meta">em {{ \App\Support\HoraBr::agora() }}</span></div>
        <div class="secao-body">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width:32%;">Objeto</th>
                        <th style="width:20%;">Situação</th>
                        <th style="width:14%;" class="center">Versão</th>
                        <th>Registro</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($situacao as $linha)
                        <tr>
                            <td style="color:#111827; font-weight:bold;">{{ $linha['objeto'] }}</td>
                            <td><span class="badge" style="background:{{ $linha['hex'] }};">{{ $linha['estado'] }}</span></td>
                            <td class="center mono">{{ $linha['versao'] ?? '—' }}</td>
                            <td class="muted">{{ $linha['detalhe'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- ── Trilha completa ──────────────────────────────────────────────────── --}}
    <div class="secao">
        <div class="secao-header">
            Trilha de consentimento
            <span class="meta">{{ $trilha->count() }} {{ $trilha->count() === 1 ? 'registro' : 'registros' }} · append-only</span>
        </div>
        <div class="secao-body">
            @if($trilha->isEmpty())
                <div class="muted" style="padding:10px 2px;">
                    Não há eventos registrados para esta conta. Contas criadas antes da trilha de consentimento não recebem registro retroativo — a ausência de linhas aqui não significa ausência de aceite.
                </div>
            @else
                <table class="table" style="table-layout:fixed;">
                    <thead><tr><th style="width:24%;">Data e hora</th><th style="width:36%;">Objeto / ato</th><th style="width:40%;">Registro de origem</th></tr></thead>
                    <tbody>
                        @foreach($trilha as $log)
                            <tr>
                                <td>{{ $fmt($log->created_at) }}</td>
                                <td>{{ $tipoLabels[$log->tipo] ?? ucfirst($log->tipo) }}<br>
                                    <strong style="color:{{ $acaoHex[$log->acao] ?? ReportTheme::OUTRO }};">{{ $acaoLabels[$log->acao] ?? ucfirst($log->acao) }}</strong><br>
                                    Valor: {{ $log->valor === null ? '—' : ($log->valor ? 'Sim' : 'Não') }} · Versão: {{ $log->versao ?: '—' }}
                                </td>
                                <td style="word-wrap:break-word;">IP: {{ $log->ip ?: '—' }}<br>
                                    Dispositivo: {{ $log->user_agent ? \App\Support\UserAgentResumo::curto($log->user_agent) : '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    {{-- ── Volume administrado ──────────────────────────────────────────────── --}}
    <div class="secao">
        <div class="secao-header">Volume de dados na conta</div>
        <div class="secao-body">
            @include('reports.partials._kpi-strip', ['itens' => $kpis])
            <div class="muted small" style="margin-top:6px;">
                Clientes, participantes e documentos fiscais são dados de terceiros administrados pela conta — não são dados pessoais do titular deste comprovante. Aparecem como contagem, sem conteúdo.
            </div>
        </div>
    </div>

@endsection
