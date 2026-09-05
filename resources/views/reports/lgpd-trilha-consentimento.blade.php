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

    $fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y H:i') : '—';

    $acaoHex = [
        'aceite' => ReportTheme::OK,
        'revogacao' => ReportTheme::ALERTA,
        'solicitacao' => ReportTheme::IRREGULAR,
        'cancelamento' => ReportTheme::OUTRO,
    ];
@endphp

@section('conteudo')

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
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:13%;">Data e hora</th>
                            <th style="width:19%;">Objeto</th>
                            <th style="width:13%;">Ato</th>
                            <th style="width:8%;" class="center">Valor</th>
                            <th style="width:8%;" class="center">Versão</th>
                            <th style="width:13%;">IP de origem</th>
                            <th>Dispositivo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($trilha as $log)
                            <tr>
                                <td class="mono">{{ $fmt($log->created_at) }}</td>
                                <td style="color:#111827;">{{ $tipoLabels[$log->tipo] ?? ucfirst($log->tipo) }}</td>
                                <td style="color:{{ $acaoHex[$log->acao] ?? ReportTheme::OUTRO }}; font-weight:bold;">{{ $acaoLabels[$log->acao] ?? ucfirst($log->acao) }}</td>
                                <td class="center">{{ $log->valor === null ? '—' : ($log->valor ? 'Sim' : 'Não') }}</td>
                                <td class="center mono">{{ $log->versao ?: '—' }}</td>
                                <td class="mono">{{ $log->ip ?: '—' }}</td>
                                {{-- UA cru numa coluna estreita rende 5 linhas por registro e estica a
                                     tabela; a forma curta preserva o que identifica o dispositivo. --}}
                                <td class="muted small">{{ $log->user_agent ? \App\Support\UserAgentResumo::curto($log->user_agent) : '—' }}</td>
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
