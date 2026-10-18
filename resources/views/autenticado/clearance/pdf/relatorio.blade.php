@php
    /** @var array $r */
    $fmt = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $sevHex = [
        'critica' => \App\Support\Reports\ReportTheme::IRREGULAR,
        'revisar' => \App\Support\Reports\ReportTheme::ALERTA,
        'ok' => \App\Support\Reports\ReportTheme::OK,
    ];
    $sevLabel = ['critica' => 'Crítica', 'revisar' => 'A revisar', 'ok' => 'Conforme'];
    $vSev = $r['resumo']['veredito']['severidade'] ?? 'ok';
@endphp
@extends('reports.layout')

@section('titulo', 'Clearance DF-e — Lote #'.($r['capa']['lote_id'] ?? ''))
@section('rodape_hash', strtoupper(substr((string) ($r['hash'] ?? ''), 0, 12)))

@section('meta')
    @include('reports.partials._badge', ['hex' => $sevHex[$vSev] ?? '#6b7280', 'label' => $sevLabel[$vSev] ?? ucfirst($vSev)])
    <div>Hash: {{ $r['hash'] }}</div>
@endsection

{{-- Estilos do dossiê — só quando o Clearance completo anexa os dossiês das contrapartes. --}}
@if(!empty($r['dossies']))
    @push('estilos')
        @include('reports.dossie._estilos')
    @endpush
@endif

@push('estilos')
<style>
    .grid2 { width:100%; border-collapse:separate; border-spacing:6px 0; table-layout:fixed; }
    .grid2 > tbody > tr > td { width:50%; vertical-align:top; padding:0; border:none; }
    .kv2 { width:100%; border-collapse:collapse; }
    .kv2 td { padding:1px 0; font-size:10pt; vertical-align:top; border:none; }
</style>
@endpush

@section('conteudo')
    @include('reports.partials._sintese', [
        'tituloSintese' => $r['resumo']['veredito']['mensagem'] ?? 'Resultado da auditoria',
        'fonteSintese' => 'Acervo auditado e respostas oficiais armazenadas',
        'dataSintese' => $r['capa']['periodo']['label'] ?? null,
        'indicadoresSintese' => [['label' => 'Exposição total estimada', 'valor' => $r['exposicao']['total_label']], ['label' => 'Divergências', 'valor' => $r['resumo']['total_divergencias']], ['label' => 'Críticas', 'valor' => $r['resumo']['total_criticas']]],
        'textoSintese' => '',
        'apontamentosSintese' => [],
        'pendenciasSintese' => [],
        'detalhesSintese' => 'exposição fiscal, divergências e documentos auditados',
    ])


    {{-- ===== ACERVO AUDITADO ===== --}}
    <div class="secao">
        <div class="secao-header">Acervo Auditado</div>
        <div class="secao-body">
            <table class="grid2">
                <tr>
                    <td>
                        <div class="card-slate">
                            <div class="small muted" style="text-transform:uppercase;">Escritório responsável</div>
                            <div style="font-weight:bold; color:#111827;">{{ $r['capa']['escritorio']['razao_social'] }}</div>
                            <div class="muted mono" style="font-size:9pt;">CNPJ {{ $r['capa']['escritorio']['cnpj'] }}</div>
                        </div>
                    </td>
                    <td>
                        <div class="card-slate">
                            <div class="small muted" style="text-transform:uppercase;">Acervo auditado</div>
                            <div style="font-weight:bold; color:#111827;">{{ $r['capa']['cliente_auditado']['razao_social'] }}</div>
                            <div class="muted" style="font-size:9pt;">Período: {{ $r['capa']['periodo']['label'] }} · Lote #{{ $r['capa']['lote_id'] }}</div>
                        </div>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    {{-- ===== RESUMO EXECUTIVO ===== --}}
    <div class="secao">
        <div class="secao-header">Resumo Executivo</div>
        <div class="secao-body">
            <div class="card-slate" style="background:#f9fafb;">{{ $r['resumo']['veredito']['mensagem'] ?? '—' }}</div>
        </div>
        @include('reports.partials._kpi-strip', ['itens' => [
            ['label' => 'Documentos auditados', 'valor' => $r['resumo']['total_documentos']],
            ['label' => 'Divergências', 'valor' => $r['resumo']['total_divergencias']],
            ['label' => 'Críticas', 'valor' => $r['resumo']['total_criticas']],
            ['label' => 'Exposição total', 'valor' => $r['exposicao']['total_label']],
        ]])
    </div>

    {{-- ===== EXPOSIÇÃO FISCAL ===== --}}
    <div class="secao">
        <div class="secao-header">Exposição Fiscal Estimada</div>
        <div class="secao-body">
            <table class="table">
                <thead><tr><th>Componente</th><th class="right">Valor</th></tr></thead>
                <tbody>
                    <tr><td>Crédito / imposto exposto (divergências críticas)</td><td class="right">{{ $r['exposicao']['base_label'] }}</td></tr>
                    <tr><td>Multa de ofício (75% — art. 44, I, Lei 9.430/96)</td><td class="right">{{ $r['exposicao']['multa_label'] }}</td></tr>
                    <tr><td style="font-weight:bold; color:#111827;">Exposição total estimada</td><td class="right" style="font-weight:bold; color:#dc2626;">{{ $r['exposicao']['total_label'] }}</td></tr>
                </tbody>
            </table>
            <div class="muted small" style="margin-top:4px;">
                Estimativa. Não inclui juros de mora (Selic acumulada). Prazo decadencial: 5 anos da emissão (art. 173, I, CTN).
            </div>
        </div>
    </div>

    {{-- ===== CONCENTRAÇÃO DE RISCO ===== --}}
    @if ($r['concentracao']->isNotEmpty())
        <div class="secao">
            <div class="secao-header">Concentração de Risco — Principais Emitentes</div>
            <div class="secao-body">
                <table class="table">
                    <thead><tr><th style="width:5%;">#</th><th>Emitente</th><th>CNPJ</th><th class="center">Divergências</th><th class="right">Valor exposto</th></tr></thead>
                    <tbody>
                        @foreach ($r['concentracao'] as $i => $emit)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td>{{ $emit['emit_nome'] }}</td>
                                <td class="mono">{{ $emit['emit_cnpj'] }}</td>
                                <td class="center">{{ $emit['qtd'] }}</td>
                                <td class="right">{{ $emit['valor_exposto_label'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- ===== DIVERGÊNCIAS POR DOCUMENTO ===== --}}
    <div class="secao" style="page-break-before: always;">
        <div class="secao-header">Divergências por Documento</div>
        <div class="secao-body">
            @if ($r['documentos']->isEmpty())
                <div class="muted">Nenhuma divergência crítica ou a revisar neste lote.</div>
            @else
                @foreach ($r['documentos'] as $doc)
                    @php $s = $doc->severidade ?? 'ok'; @endphp
                    <div class="card-slate" style="margin-bottom:12px;">
                        <div style="font-weight:bold;page-break-after:avoid;">
                            {{ $doc->tipo_documento ?? 'NFE' }} {{ $doc->numero ?? '' }}/{{ $doc->serie ?? '' }}
                            <span class="badge" style="background-color: {{ $sevHex[$s] ?? '#6b7280' }};">{{ $sevLabel[$s] ?? ucfirst($s) }}</span>
                        </div>
                        <div class="small" style="word-wrap:break-word;">Chave: {{ $doc->chave_acesso ?? '—' }}</div>
                        <div style="margin:4px 0;">{{ $doc->emit_nome ?? '—' }} · <x-documento-pdf :valor="$doc->emit_cnpj ?? null" /></div>
                        <table class="table" style="table-layout:fixed;">
                            <thead><tr><th style="width:65%;">Indicador</th><th class="right" style="width:35%;">Resultado</th></tr></thead>
                            <tbody>
                                <tr><td>Valor declarado</td><td class="right">{{ $doc->declarado_valor_label ?? '—' }}</td></tr>
                                <tr><td>Valor SEFAZ</td><td class="right">{{ $doc->valor_total_label ?? '—' }}</td></tr>
                                <tr><td>Diferença (Δ)</td><td class="right">{{ $doc->delta_valor_label ?? '—' }}</td></tr>
                                <tr><td>Decadência</td><td class="right">{{ $doc->decadencia_label ?? '—' }}</td></tr>
                                <tr><td><strong>Exposição estimada</strong></td><td class="right"><strong>{{ $fmt($doc->exposicao_base ?? 0) }}</strong></td></tr>
                            </tbody>
                        </table>
                        @if(!empty($doc->motivos))
                            <div style="margin-top:6px;">{{ implode(' · ', (array) $doc->motivos) }}</div>
                        @endif
                    </div>
                @endforeach
            @endif
        </div>
    </div>

    {{-- ===== ANEXO: SEM DIVERGÊNCIA ===== --}}
    @if ($r['sem_divergencia']->isNotEmpty())
        <div class="secao">
            <div class="secao-header">Anexo — Documentos sem Divergência <span class="meta">{{ $r['sem_divergencia']->count() }}</span></div>
            <div class="secao-body">
                <div class="muted small" style="margin-bottom:4px;">Evidência de cobertura: documentos auditados que conferem com a SEFAZ dentro da tolerância de ruído (R$&nbsp;{{ number_format($r['metodologia']['tolerancia_absoluta'], 2, ',', '.') }} ou {{ $r['metodologia']['tolerancia_percentual'] }}%).</div>
                <table class="table">
                    <thead><tr><th>Documento</th><th>Emitente</th><th class="right">Valor</th></tr></thead>
                    <tbody>
                        @foreach ($r['sem_divergencia'] as $doc)
                            <tr>
                                <td>{{ ($doc->tipo_documento ?? 'NFE') }} {{ $doc->numero ?? '' }}/{{ $doc->serie ?? '' }}</td>
                                <td>{{ $doc->emit_nome ?? '—' }}</td>
                                <td class="right">{{ $doc->valor_total_label ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- ===== METODOLOGIA / NOTA LEGAL ===== --}}
    <div class="secao">
        <div class="secao-header">Metodologia e Nota Legal</div>
        <div class="secao-body">
            <div class="muted" style="font-size:9pt;">
                <strong>Fonte da verdade:</strong> consulta à Receita Federal via InfoSimples (Declarado × SEFAZ por chave de acesso).
                <strong>Tolerância de ruído:</strong> R$&nbsp;{{ number_format($r['metodologia']['tolerancia_absoluta'], 2, ',', '.') }} ou {{ $r['metodologia']['tolerancia_percentual'] }}%.
                <strong>Severidade:</strong> crítica (ação imediata) / a revisar (análise recomendada).
                A exposição fiscal é <strong>estimativa</strong> e não substitui parecer formal; a multa de ofício segue o art. 44, I da Lei 9.430/96 e o prazo decadencial o art. 173, I do CTN.
                Integridade verificável pelo hash SHA-256 no cabeçalho.
            </div>
        </div>
    </div>

    {{-- Clearance completo: DOSSIÊ das contrapartes, anexado DEPOIS do resultado do clearance.
         Reusa o dossiê canônico do participante (mesmo partial `_bloco` do PDF individual e do
         dossiê em lote) — o relatório e o botão "Dossiê dos CNPJs" entregam o mesmo conteúdo. --}}
    @if(!empty($r['dossies']))
        {{-- Estilo INLINE de propósito: os estilos do dossiê (`reports.dossie._estilos`) redefinem
             `.secao-head`, então usar a classe aqui deixaria o título sem o carimbo escuro. --}}
        @foreach($r['dossies'] as $i => $d)
            <div style="page-break-before: always;">
                @if($i === 0)
                    {{-- Intro vai na MESMA página do 1º dossiê — com page-break próprio ela ocupava
                         uma folha inteira quase em branco. --}}
                    <div style="margin-bottom:12px;">
                        <div style="background:#1f2937;color:#ffffff;padding:6px 10px;font-size:9pt;font-weight:700;text-transform:uppercase;letter-spacing:0.08em;">
                            Dossiê das contrapartes ({{ count($r['dossies']) }})
                        </div>
                        <div style="font-size:9pt;color:#6b7280;padding:6px 2px 0;">
                            Um dossiê por CNPJ que figura como contraparte nos documentos deste lote — situação cadastral,
                            certidões, movimentação e score. Mesmo conteúdo do dossiê individual do participante.
                        </div>
                    </div>
                @endif
                @include('reports.dossie._bloco', $d)
            </div>
        @endforeach
    @endif

@endsection
