@php
    /** @var array $memoria */
    /** @var array $form */
    use App\Support\Reports\ReportTheme;

    // Centavos → R$ só aqui, na borda de saída. O cálculo nunca sai do inteiro.
    $brl = fn ($cents) => 'R$ '.number_format(((int) $cents) / 100, 2, ',', '.');
    $numero = fn ($n) => number_format((float) $n, 2, ',', '.');

    $linhas = $memoria['linhas'] ?? [];
    $duracao = (int) ($memoria['duracao_meses'] ?? 0);
    $periodo = $duracao.' '.($duracao === 1 ? 'mês' : 'meses');
@endphp
@extends('reports.layout')

@section('titulo', ($form['titulo'] ?? null) ?: 'Estimativa de Custo de Processo')
{{-- Código de integridade + QR de conferência no rodapé, como nos demais relatórios. --}}
@section('rodape_hash', \App\Support\PdfReport::hashDocumento('custo', json_encode($form), (string) ($memoria['total'] ?? '')))
@section('rodape_doc_tipo', 'doc')

@section('meta')
    <div>Período de {{ $periodo }}</div>
    <div>Estimativa de custo — não é cobrança</div>
@endsection

@section('conteudo')

    <div class="secao">
        <div class="secao-header">
            Identificação
            <span class="meta">Emitido em {{ $geradoEm->format('d/m/Y H:i') }}</span>
        </div>
        <div class="secao-body">
            <table class="ident">
                <tr>
                    <td>
                        <div class="ident-k">Título</div>
                        <div class="ident-v">{{ ($form['titulo'] ?? null) ?: '—' }}</div>
                    </td>
                    <td>
                        <div class="ident-k">Processo</div>
                        <div class="ident-v mono">{{ ($form['numero_processo'] ?? null) ?: '—' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="ident-k">Período considerado</div>
                        <div class="ident-v">{{ $periodo }}</div>
                    </td>
                    <td>
                        <div class="ident-k">Multiplicadores de tempo</div>
                        <div class="ident-v">
                            {{ (int) ($memoria['dias_uteis_mes'] ?? 0) }} dias úteis/mês ·
                            {{ $numero($memoria['semanas_mes'] ?? 0) }} semanas/mês
                        </div>
                    </td>
                </tr>
            </table>
            @if(! empty($form['descricao']))
                <p class="small" style="margin-top:6px">{{ $form['descricao'] }}</p>
            @endif
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">
            Linhas de custo
            <span class="meta">{{ count($linhas) }} linha(s)</span>
        </div>
        <div class="secao-body">
            @if($linhas === [])
                <p class="muted">Nenhuma linha de custo informada.</p>
            @else
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:12%">Categoria</th>
                            <th style="width:22%">Descrição</th>
                            <th style="width:34%">Memória do cálculo</th>
                            <th class="right" style="width:8%">Aloc.</th>
                            <th class="right" style="width:8%">Reemb.</th>
                            <th class="right" style="width:16%">Custo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($linhas as $l)
                            <tr>
                                <td>{{ $l['categoria_label'] ?? '—' }}</td>
                                <td>{{ $l['descricao'] !== '' ? $l['descricao'] : '—' }}</td>
                                <td class="small">{{ $l['detalhe'] ?? '—' }}</td>
                                <td class="right mono">{{ $numero($l['alocacao_pct'] ?? 100) }}%</td>
                                <td class="right">{{ ! empty($l['reembolsavel']) ? 'Sim' : '—' }}</td>
                                <td class="right mono">{{ $brl($l['total_cents'] ?? 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">Apuração</div>
        <div class="secao-body">
            <table class="table">
                <tbody>
                    @foreach(($memoria['por_categoria'] ?? []) as $cat)
                        <tr>
                            <td>{{ $cat['label'] }} <span class="muted small">({{ $numero($cat['pct']) }}% do total)</span></td>
                            <td class="right mono">{{ $brl($cat['total_cents']) }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <td style="border-top:1.5px solid #1f2937"><b>CUSTO TOTAL NO PERÍODO</b></td>
                        <td class="right mono" style="border-top:1.5px solid #1f2937"><b>{{ $brl($memoria['total_cents'] ?? 0) }}</b></td>
                    </tr>
                    <tr><td>Horas de equipe no período</td><td class="right mono">{{ $numero($memoria['horas_totais'] ?? 0) }} h</td></tr>
                    <tr><td>Média por mês</td><td class="right mono">{{ $brl($memoria['media_mensal_cents'] ?? 0) }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Reembolsável em seção própria: é RECORTE do total acima (sai do caixa e
         volta), nunca uma parcela adicional. Somar as duas seções seria erro. --}}
    <div class="secao">
        <div class="secao-header">Reembolso</div>
        <div class="secao-body">
            <table class="table">
                <tbody>
                    <tr><td>Do total, reembolsável pelo cliente</td><td class="right mono">{{ $brl($memoria['total_reembolsavel_cents'] ?? 0) }}</td></tr>
                    <tr><td><b>Custo líquido (não volta)</b></td><td class="right mono"><b>{{ $brl($memoria['custo_liquido_cents'] ?? 0) }}</b></td></tr>
                </tbody>
            </table>
            <p class="small muted" style="margin-top:4px">
                O reembolsável já está somado no custo total — sai do caixa na hora e retorna depois.
            </p>
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">Fluxo mensal</div>
        <div class="secao-body">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width:34%">Mês</th>
                        <th class="right" style="width:33%">Custo no mês</th>
                        <th class="right" style="width:33%">Acumulado</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach(($memoria['fluxo_mensal'] ?? []) as $f)
                        <tr>
                            <td>Mês {{ $f['mes'] }}</td>
                            <td class="right mono">{{ $brl($f['total_cents']) }}</td>
                            <td class="right mono">{{ $brl($f['acumulado_cents']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if(! empty($memoria['avisos']) || ! empty($form['observacoes']))
        <div class="secao">
            <div class="secao-header">Ressalvas</div>
            <div class="secao-body">
                @foreach(($memoria['avisos'] ?? []) as $aviso)
                    <p class="small" style="color: {{ ReportTheme::ALERTA }}">{{ $aviso }}</p>
                @endforeach
                @if(! empty($form['observacoes']))
                    <p class="small">{{ $form['observacoes'] }}</p>
                @endif
            </div>
        </div>
    @endif

    <p class="small muted" style="margin-top:10px; border-top:1px solid #e5e7eb; padding-top:6px">
        <b>Escopo:</b> estimativa de custo a partir das premissas informadas pelo próprio usuário. Não é
        proposta de honorários, não considera risco de sucumbência nem probabilidade de êxito, e não corrige
        valores no tempo — R$ 1,00 no primeiro mês e no último somam igual.
    </p>
@endsection
