{{-- Relatório do ACERVO por período — a prestação de contas.

     🔴 Responde três perguntas, nesta ordem: o que foi gasto, o que foi encontrado e o que foi
     executado. A terceira é a que sustenta as outras duas, e é por isso que a folha de execuções
     vem inteira, sem teto: prestação de contas com amostra não é prestação de contas. --}}
@extends('reports.layout')

@section('titulo', 'Relatório do acervo')
@section('rodape_hash', $hashDoc)

@section('meta')
    <div>Período: {{ $periodo['de'] }} a {{ $periodo['ate'] }}</div>
    <div>Emitido em: {{ $emitidoEm }}</div>
@endsection

@section('rodape_nota')
    Relatório do que esta conta consultou e localizou no período — <strong>não é certidão e não
    prova titularidade</strong>. Bem localizado por busca de titular é apontamento da origem, não
    ato registral. Base que não foi consultada não produziu resultado negativo.
@endsection

@section('conteudo')
    @include('reports.partials._sintese', [
        'tituloSintese' => 'Resultados e gasto no período',
        'fonteSintese' => 'Consultas, bens, certidões e processos armazenados pela conta',
        'dataSintese' => $periodo['de'].' a '.$periodo['ate'],
        'indicadoresSintese' => [['label' => 'Bens localizados', 'valor' => $totais['bens']], ['label' => 'Processos', 'valor' => $totais['processos']], ['label' => 'Gasto (rateio)', 'valor' => \App\Support\Dinheiro::brl($totais['gasto'])]],
        'textoSintese' => 'Bem localizado é apontamento da origem; não comprova titularidade.',
        'apontamentosSintese' => [],
        'pendenciasSintese' => [],
        'detalhesSintese' => 'resultados e folha integral de execuções',
    ])


    <div class="card-slate" style="margin-bottom:14px;">
        @include('reports.partials._kpi-strip', ['compacto' => true, 'itens' => [
            ['label' => 'Execuções', 'valor' => $totais['execucoes']],
            ['label' => 'Alvos', 'valor' => $totais['alvos']],
            ['label' => 'Bens localizados', 'valor' => $totais['bens']],
            ['label' => 'Certidões', 'valor' => $totais['certidoes']],
            ['label' => 'Processos', 'valor' => $totais['processos']],
            ['label' => 'Gasto (rateio)', 'valor' => \App\Support\Dinheiro::brl($totais['gasto'])],
        ]])
    </div>

    @if(!empty($bens))
        <div class="secao">
            <div class="secao-header">Bens localizados no período<span class="meta">{{ $totais['bens'] }} em {{ $totais['alvos'] }} alvo(s)</span></div>
            <div class="secao-body">
                @foreach($bens as $documento => $grupo)
                    <div style="margin-bottom:9px;">
                        <div style="font-weight:bold;">
                            {{ $grupo['itens']->first()->descricao ? $grupo['documento'] : $grupo['documento'] }}
                            <span class="small muted">— {{ $grupo['itens']->count() }} bem(ns)</span>
                        </div>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th style="width:80px;">Tipo</th>
                                    <th>Identificador</th>
                                    <th style="width:78px;">Confiança</th>
                                    <th style="width:22%;">Fonte</th>
                                    <th style="width:62px;">Localizado</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($grupo['itens'] as $bem)
                                    <tr>
                                        <td class="small">{{ \App\Support\Bem::rotuloTipo($bem->tipo) }}</td>
                                        <td class="small">{{ $bem->identificador ?: $bem->descricao }}</td>
                                        <td class="small">{{ \App\Support\Bem::rotuloConfianca($bem->confianca) }}</td>
                                        <td class="small">{{ \App\Support\NomeFonte::de((string) $bem->fonte) ?? $bem->fonte }}</td>
                                        <td class="small mono">{{ $bem->consultado_em?->format('d/m/Y') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if($certidoes->isNotEmpty())
        <div class="secao">
            <div class="secao-header">Certidões<span class="meta">{{ $certidoes->count() }}</span></div>
            <div class="secao-body">
                <table class="table">
                    <thead><tr><th style="width:26%;">Órgão</th><th>Alvo</th><th style="width:64px;">Emitida</th><th style="width:64px;">Válida até</th><th style="width:22%;">Código</th></tr></thead>
                    <tbody>
                        @foreach($certidoes as $certidao)
                            <tr>
                                <td class="small">{{ $certidao->orgao ?: $certidao->tipo }}</td>
                                <td class="small mono">{{ $certidao->alvo_documento }}</td>
                                <td class="small mono">{{ $certidao->emitida_em?->format('d/m/Y') ?: '—' }}</td>
                                <td class="small mono">{{ $certidao->valida_ate?->format('d/m/Y') ?: '—' }}</td>
                                <td class="small mono">{{ $certidao->certidao_codigo ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if($processos->isNotEmpty())
        <div class="secao">
            <div class="secao-header">Processos entrados no acervo<span class="meta">{{ $processos->count() }}</span></div>
            <div class="secao-body">
                <table class="table">
                    <thead><tr><th style="width:24%;">Processo</th><th style="width:60px;">Tribunal</th><th>Classe</th><th style="width:70px;" class="right">Valor</th><th style="width:64px;">Distribuído</th></tr></thead>
                    <tbody>
                        @foreach($processos as $processo)
                            <tr>
                                <td class="small mono">{{ $processo->numero_formatado ?: $processo->numero_cnj }}</td>
                                <td class="small">{{ $processo->tribunal }}</td>
                                <td class="small">{{ $processo->classe }}</td>
                                <td class="small right mono">{{ $processo->valor_acao > 0 ? \App\Support\Dinheiro::brl((float) $processo->valor_acao) : '—' }}</td>
                                <td class="small mono">{{ $processo->distribuicao_em?->format('d/m/Y') ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- 🔴 SEM TETO. É esta folha que sustenta o gasto do topo da página; cortada, o número da
         capa passa a ser afirmação sem lastro. --}}
    <div class="secao" style="page-break-before:always;">
        <div class="secao-header">Folha de execuções<span class="meta">{{ $totais['execucoes'] }} no período</span></div>
        <div class="secao-body">
            @if(empty($execucoes))
                <div class="small muted">Nenhuma consulta executada nesta janela.</div>
            @else
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:74px;">Quando</th>
                            <th style="width:76px;">Protocolo</th>
                            <th style="width:26%;">Alvo</th>
                            <th>Fontes do pedido</th>
                            <th style="width:52px;">Situação</th>
                            <th style="width:62px;" class="right">Custo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($execucoes as $execucao)
                            <tr>
                                <td class="small mono">{{ $execucao['consultado_em'] ? \Carbon\Carbon::parse($execucao['consultado_em'])->format('d/m/Y H:i') : '—' }}</td>
                                <td class="small mono">{{ $execucao['protocolo'] }}</td>
                                <td class="small">{{ $execucao['alvo'] ?: '—' }}</td>
                                <td class="small">{{ $execucao['fontes'] ? implode(' · ', $execucao['fontes']) : '—' }}</td>
                                <td class="small">
                                    {{ $execucao['status'] }}
                                    @if($execucao['erro'])
                                        <div class="muted">{{ \Illuminate\Support\Str::limit((string) $execucao['erro'], 60) }}</div>
                                    @endif
                                </td>
                                <td class="small right mono">{{ \App\Support\Dinheiro::brl($execucao['custo']) }}{{ $execucao['rateado'] ? '*' : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="small muted" style="margin-top:4px;">
                    O custo é <strong>rateio do lote</strong>: o débito é gravado por pedido, não por
                    fonte, e um pedido pode cobrir vários alvos. <strong>*</strong> marca a linha
                    dividida. Execução com situação de erro foi <strong>tentada e não respondida</strong> —
                    não é resultado negativo.
                </div>
            @endif
        </div>
    </div>

@endsection
