@extends('reports.layout')

@php
    use App\Support\Reports\ReportTheme;
    use App\Support\TrilhaConta;

    // O PDF é o formato de ENTREGA da auditoria: vai anexo num e-mail, num processo, numa
    // resposta a titular. Por isso ele leva a frase, não o dado técnico — método, rota, caminho
    // cru, status HTTP e user-agent continuam saindo em CSV/XLSX, que são os formatos de
    // trabalho. Sete colunas cabem em A4 retrato sem quebrar linha; treze não caberiam, e um
    // relatório ilegível não prova nada.
    $fmtRs = fn ($v) => $v === null ? '—' : 'R$ '.number_format((float) $v, 2, ',', '.');
@endphp

@section('titulo', 'Trilha de atividade')

@section('meta')
    <div>{{ $conta }}</div>
    <div>{{ $total }} {{ $total === 1 ? 'registro' : 'registros' }} · últimos {{ $janela }} dia(s)</div>
@endsection

@section('rodape_hash', \App\Support\PdfReport::hashDocumento(auth()->id(), 'trilha-atividade', $janela, $total))

@section('rodape_nota', 'Registro de auditoria da própria conta. As colunas técnicas (método, rota, caminho, status HTTP, IP de origem e dispositivo) saem nos formatos CSV e XLSX desta mesma tela.')

@section('conteudo')

    <div class="secao">
        <div class="secao-header">
            Recorte
            <span class="meta">Emitido em {{ $gerado_em }}</span>
        </div>
        <div class="secao-body">
            <table class="ident">
                <tr>
                    <td>
                        <div class="ident-k">Conta</div>
                        <div class="ident-v">{{ $conta }}</div>
                    </td>
                    <td>
                        <div class="ident-k">Pessoa</div>
                        <div class="ident-v">{{ $pessoa ?? 'Toda a equipe' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="ident-k">Período</div>
                        <div class="ident-v">Últimos {{ $janela }} dia(s)</div>
                    </td>
                    <td>
                        <div class="ident-k">Tipo de evento</div>
                        <div class="ident-v">{{ $grupoLabel }}</div>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">
            Linha do tempo
            <span class="meta">{{ $total }} {{ $total === 1 ? 'registro' : 'registros' }}</span>
        </div>
        <div class="secao-body">
            @if($linhas === [])
                <p class="muted">Nenhum registro no período com estes filtros.</p>
            @else
                <table class="table">
                    <thead>
                        <tr>
                            {{-- Larguras medidas em raster: a área útil do A4 retrato deste layout
                                 é 531px, e a Descrição é a coluna que carrega a informação — as
                                 outras seis ficam no mínimo legível para sobrar espaço a ela. --}}
                            <th style="width:72px;">Data e hora</th>
                            <th style="width:92px;">Pessoa</th>
                            <th class="center" style="width:58px;">Tipo</th>
                            <th style="width:58px;">Ação</th>
                            <th>Descrição</th>
                            <th class="right" style="width:52px;">Valor</th>
                            <th style="width:68px;">IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($linhas as $l)
                            <tr>
                                <td class="mono">{{ $l['quando'] }}</td>
                                <td>{{ $l['pessoa'] }}</td>
                                <td class="center">
                                    <span class="badge" style="background-color:{{ $l['hex'] }};">{{ $l['tipo'] }}</span>
                                </td>
                                <td style="color:{{ $l['acao_hex'] }}; font-weight:600;">{{ $l['acao'] }}</td>
                                <td>{{ $l['descricao'] }}</td>
                                <td class="right mono">{{ $fmtRs($l['valor']) }}</td>
                                <td class="mono">{{ $l['ip'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                @if($truncado)
                    <p class="muted small" style="margin-top:6px;">
                        Este PDF traz os {{ number_format(count($linhas), 0, ',', '.') }} registros mais recentes do recorte,
                        de {{ number_format($total, 0, ',', '.') }} no total. Para levar o restante, reduza o período,
                        filtre por pessoa ou por tipo de evento — ou use o export em planilha, que suporta muito mais linhas.
                    </p>
                @endif
            @endif
        </div>
    </div>

@endsection
