@extends('reports.layout')

@php
    use App\Services\Risk\Export\RiskScoreReportBuilder as Builder;

    $k = $relatorio['kpis'];
    $registros = $relatorio['registros'];
    $truncado = count($registros) > Builder::LIMITE_PDF;
    $visiveis = $truncado ? array_slice($registros, 0, Builder::LIMITE_PDF) : $registros;
    $inteiro = fn ($valor) => $valor === null ? '—' : (string) $valor;

    // Rótulo curto do badge — o rótulo longo ("Consulta incompleta") vazava pra coluna
    // vizinha; o cabeçalho "Classificação" já dá o contexto.
    $labelCurto = [
        'baixo' => 'Baixo', 'medio' => 'Médio', 'alto' => 'Alto',
        'critico' => 'Crítico', 'inconclusivo' => 'Incompleta',
    ];
@endphp

@section('titulo', $relatorio['titulo'])
@section('rodape_hash', \App\Support\PdfReport::hashDocumento('score-fiscal', auth()->id(), json_encode($relatorio['filtros'])))

@section('meta')
    @foreach ($relatorio['filtros'] as $rotulo => $valor)
        <div>{{ $rotulo }}: {{ $valor }}</div>
    @endforeach
@endsection

@push('estilos')
<style>
</style>
@endpush

@section('conteudo')
    @include('reports.partials._sintese', [
        'tituloSintese' => 'Risco fiscal no recorte',
        'fonteSintese' => 'Consultas fiscais armazenadas; metodologia do Score Fiscal',
        'dataSintese' => collect($registros)->pluck('ultima_consulta')->filter(fn ($data) => $data && $data !== '—')->unique()->implode(' · '),
        'indicadoresSintese' => [['label' => 'Alto ou crítico', 'valor' => $k['alto'] + $k['critico']], ['label' => 'Avaliados', 'valor' => $k['avaliados']], ['label' => 'Sem conclusão', 'valor' => $k['inconclusivo'] + $k['nao_consultados']]],
        'textoSintese' => 'A classificação e o motivo de cada CNPJ estão nas fichas abaixo. O score não classifica crédito pessoal.',
        'apontamentosSintese' => ($k['alto'] + $k['critico']) > 0 ? [($k['alto'] + $k['critico']).' CNPJ(s) com classificação alta ou crítica.'] : [],
        'pendenciasSintese' => array_filter([$k['inconclusivo'] > 0 ? $k['inconclusivo'].' avaliação(ões) inconclusiva(s).' : null, $k['nao_consultados'] > 0 ? $k['nao_consultados'].' CNPJ(s) não consultado(s).' : null]),
        'detalhesSintese' => 'CNPJs por risco e metodologia',
    ])

    <div class="secao">
        <div class="secao-header">Resumo do recorte</div>
        <div class="secao-body">
            @include('reports.partials._kpi-strip', ['itens' => [
                ['label' => 'Avaliados', 'valor' => $k['avaliados']],
                ['label' => 'Baixo', 'valor' => $k['baixo']],
                ['label' => 'Médio', 'valor' => $k['medio']],
                ['label' => 'Alto', 'valor' => $k['alto']],
                ['label' => 'Crítico', 'valor' => $k['critico']],
                ['label' => 'Inconclusivo', 'valor' => $k['inconclusivo']],
                ['label' => 'Não consultados', 'valor' => $k['nao_consultados']],
            ], 'compacto' => true])
            <div class="small muted" style="margin-top:6px;">
                O score vai de 0 (melhor regularidade) a 100 (pior). “—” indica fonte não avaliada.
                A classificação pode ter piso por certidão positiva, mesmo quando a nota numérica é baixa.
            </div>
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">
            CNPJs por risco
            @if ($truncado)
                <span class="meta">{{ Builder::LIMITE_PDF }} de {{ count($registros) }} linhas — planilhas trazem tudo</span>
            @endif
        </div>
        <div class="secao-body">
            @if (empty($registros))
                <span class="small muted">Nenhum CNPJ no recorte.</span>
            @else
                @foreach ($visiveis as $registro)
                    <div class="secao">
                        <div class="secao-header">{{ $registro['razao_social'] }} <span class="meta">Ficha {{ $loop->iteration }}</span></div>
                        <div class="secao-body">
                            <p><x-documento-pdf :valor="$registro['cnpj']" /> · {{ $registro['uf'] }} · {{ $registro['tipo'] }}{{ $registro['papel'] !== '—' ? ' · '.$registro['papel'] : '' }}</p>
                            <p style="margin:6px 0;font-size:13pt;">
                                <span class="badge" style="background-color:{{ Builder::corClassificacao($registro['classificacao_codigo']) }}">{{ $labelCurto[$registro['classificacao_codigo']] ?? 'Não avaliado' }}</span>
                                Score {{ $inteiro($registro['score_total']) }} · {{ $registro['credito_reforma'] }}
                            </p>
                            <p><strong>Motivo da conclusão:</strong> {{ $registro['motivo'] ?? '—' }}</p>
                            @include('reports.partials._procedencia', ['fonteResultado' => 'Últimas consultas fiscais armazenadas', 'dataResultado' => $registro['ultima_consulta'], 'procedenciaResultado' => 'Classificação e subscores do Score Fiscal; fontes não avaliadas aparecem como —'])
                            <table class="table" style="margin-top:8px;">
                                <thead><tr><th>Fonte avaliada</th><th class="right">Subscore (0–100)</th></tr></thead>
                                <tbody>
                                    @foreach(['Situação cadastral' => 'score_cadastral', 'CND Federal' => 'score_cnd_federal', 'CND Estadual' => 'score_cnd_estadual', 'FGTS' => 'score_fgts', 'CNDT' => 'score_trabalhista'] as $rotulo => $campo)
                                        <tr><td>{{ $rotulo }}</td><td class="right">{{ $inteiro($registro[$campo]) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            @endif
        </div>
    </div>

    {{-- Metodologia — lê a regra REAL do RiskScoreService (fonte única): se pesos,
         penalidades, faixas ou pisos mudarem no código, este bloco acompanha. --}}
    @php $met = app(\App\Services\RiskScoreService::class)->metodologia(); @endphp
    <div class="secao">
        <div class="secao-header">Como o risco é classificado <span class="meta">metodologia</span></div>
        <div class="secao-body">
            <table style="width:100%;"><tr>
                <td style="width:50%;vertical-align:top;padding-right:8px;">
                    <div style="font-weight:bold;font-size:9pt;margin-bottom:3px;">1. Fontes, pesos e penalidades</div>
                    <table class="table">
                        <thead><tr><th>Fonte</th><th class="right" style="width:40px;">Peso</th><th class="right" style="width:80px;">Se irregular</th></tr></thead>
                        <tbody>
                            @foreach ($met['categorias'] as $cat)
                                <tr>
                                    <td>{{ $cat['label'] }}</td>
                                    <td class="right">{{ $cat['peso_pct'] }}%</td>
                                    <td class="right">{{ $cat['penalidade'] !== null ? '+'.$cat['penalidade'].' pts' : 'até +100 pts' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="small muted" style="margin-top:4px;">
                        Cada fonte gera um subscore de 0 (regular) a 100 (pior). O total é a média ponderada
                        <b>apenas das fontes efetivamente avaliadas</b> — fonte não consultada ou indeterminada
                        fica fora do cálculo e não penaliza. Situação cadastral: ATIVA = 0 · SUSPENSA = 50 ·
                        INAPTA/BAIXADA/NULA = 100.
                    </div>
                </td>
                <td style="width:50%;vertical-align:top;padding-left:8px;">
                    <div style="font-weight:bold;font-size:9pt;margin-bottom:3px;">2. Faixas do score total</div>
                    <table class="table">
                        <tbody>
                            @foreach ($met['faixas'] as $fx)
                                <tr>
                                    <td style="width:70px;"><span class="badge" style="background-color:{{ $fx['hex'] }};">{{ $fx['label'] }}</span></td>
                                    <td>score {{ $fx['faixa'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div style="font-weight:bold;font-size:9pt;margin:6px 0 3px;">3. Piso por irregularidade conhecida</div>
                    <div class="small muted" style="margin-bottom:3px;">
                        Débito ou situação irregular conhecida nunca fica "Baixo Risco", mesmo que a média
                        ponderada dê nota baixa — a classificação mínima (piso) vence:
                    </div>
                    <table class="table">
                        <tbody>
                            @foreach ($met['pisos'] as $p)
                                <tr><td>{{ $p['fonte'] }}</td><td style="width:90px;">mínimo <b>{{ $p['piso'] }}</b></td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </td>
            </tr></table>
            <div class="small muted" style="margin-top:6px;">
                <b>Cobertura mínima:</b> {{ $met['cobertura'] }}
            </div>
        </div>
    </div>
@endsection
