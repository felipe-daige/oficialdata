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

@push('estilos')
@include('autenticado.calculos._pdf-estilos')
@endpush

@section('conteudo')
    @include('reports.partials._sintese', [
        'tituloSintese' => 'Custo total estimado',
        'fonteSintese' => 'Parâmetros e lançamentos informados pelo usuário',
        'dataSintese' => \App\Support\HoraBr::de($geradoEm),
        'indicadoresSintese' => [['label' => 'Total estimado', 'valor' => $brl($memoria['total_cents'] ?? 0)], ['label' => 'Período', 'valor' => $periodo], ['label' => 'Lançamentos', 'valor' => count($linhas)]],
        'textoSintese' => 'Estimativa de custo; confira premissas, rateios e reembolsos nas linhas da memória.',
        'apontamentosSintese' => [],
        'pendenciasSintese' => [],
        'detalhesSintese' => 'linhas de custo e totais',
    ])


    <div class="calculo-identificacao">
        <div class="calculo-titulo">Estimativa de custo de processo</div>
        <table class="calculo-partes">
            <tr>
                <td><span class="calculo-rotulo">Processo</span><div class="calculo-ident-valor">{{ ($form['numero_processo'] ?? null) ?: '—' }}</div></td>
                <td><span class="calculo-rotulo">Período considerado</span><div class="calculo-ident-valor">{{ $periodo }}</div></td>
            </tr>
        </table>
        <div class="calculo-criterios">{{ (int) ($memoria['dias_uteis_mes'] ?? 0) }} dias úteis/mês · {{ $numero($memoria['semanas_mes'] ?? 0) }} semanas/mês</div>
        @if(! empty($form['descricao']))
            <p class="small">{{ $form['descricao'] }}</p>
        @endif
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
                            <th style="width:14%">Categoria</th>
                            <th style="width:20%">Descrição</th>
                            <th style="width:27%">Memória do cálculo</th>
                            <th class="right" style="width:11%">Aloc.</th>
                            <th class="right" style="width:9%">Reemb.</th>
                            <th class="right" style="width:19%">Custo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($linhas as $l)
                            <tr>
                                <td>{{ $l['categoria_label'] ?? '—' }}</td>
                                <td>{{ $l['descricao'] !== '' ? $l['descricao'] : '—' }}</td>
                                <td class="small">{{ $l['detalhe'] ?? '—' }}</td>
                                <td class="right mono valor">{{ $numero($l['alocacao_pct'] ?? 100) }}%</td>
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
                    <tr><td colspan="2"><b>Reembolso</b></td></tr>
                    <tr><td>Do total, reembolsável pelo cliente</td><td class="right mono">{{ $brl($memoria['total_reembolsavel_cents'] ?? 0) }}</td></tr>
                    <tr><td><b>Custo líquido (não volta)</b></td><td class="right mono"><b>{{ $brl($memoria['custo_liquido_cents'] ?? 0) }}</b></td></tr>
                </tbody>
            </table>
            <p class="small muted" style="margin-top:4px">
                Reembolso já incluído no custo total.
            </p>
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">Fluxo mensal</div>
        <div class="secao-body">
            <table class="table">
                <thead>
                    <tr>
                        @for($coluna = 0; $coluna < 2; $coluna++)
                            <th style="width:10%">Mês</th>
                            <th class="right" style="width:20%">Custo (R$)</th>
                            <th class="right" style="width:20%">Acumulado (R$)</th>
                        @endfor
                    </tr>
                </thead>
                <tbody>
                    @foreach(array_chunk($memoria['fluxo_mensal'] ?? [], 2) as $par)
                        <tr>
                            @foreach($par as $f)
                                <td>{{ $f['mes'] }}</td>
                                <td class="right">{{ $numero($f['total_cents'] / 100) }}</td>
                                <td class="right">{{ $numero($f['acumulado_cents'] / 100) }}</td>
                            @endforeach
                            @if(count($par) === 1)
                                <td></td><td></td><td></td>
                            @endif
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
        <b>Escopo:</b> estimativa conforme premissas informadas; sem correção monetária, honorários, risco de sucumbência ou probabilidade de êxito.
    </p>
@endsection
