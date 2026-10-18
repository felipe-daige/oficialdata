{{-- Relatório em LOTE: capa com o índice dos processos do cliente + um relatório completo por
     processo. Reusa o mesmo corpo do individual.
     Payload: ProcessosController::relatorioLotePdf. --}}
@extends('reports.layout')

@php
    // `$parte` é a chave canônica do acervo já resolvida (alvoDaRequest): tipo, id, nome, documento.
    $nomeParte = $parte['nome'] ?: ($parte['documento'] ?: 'Parte');
    $truncado = $total > $processos->count();
@endphp

{{-- O nome da parte NÃO entra no título: o cabeçalho é `position:fixed` numa célula de largura
     fixa, e razão social longa quebrava em duas linhas por cima do conteúdo. O nome aparece
     inteiro na capa e na linha de meta, onde há espaço para ele. --}}
@section('titulo', 'Relatório de Processos')
@section('rodape_hash', \App\Support\PdfReport::hashDocumento('processos-lote', $parte['chave'], $processos->count()))
@section('meta')
    <div>{{ \Illuminate\Support\Str::limit($nomeParte, 38) }}</div>
    <div>{{ $processos->count() }} {{ $processos->count() === 1 ? 'processo' : 'processos' }} · {{ $recorte['rotulo'] }}</div>
@endsection
@section('rodape_nota', 'Serviço auxiliar de acompanhamento processual. Não substitui a consulta ao Diário de Justiça nem ao sistema do tribunal, e não constitui aviso oficial de prazo.')

@section('conteudo')
    @include('reports.partials._sintese', [
        'tituloSintese' => 'Processos reunidos no acervo',
        'fonteSintese' => 'Dados processuais armazenados e cálculos salvos pelo escritório',
        'dataSintese' => \App\Support\HoraBr::de($geradoEm),
        'indicadoresSintese' => [['label' => 'Processos neste PDF', 'valor' => $processos->count()], ['label' => 'Processos da parte', 'valor' => $total]],
        'textoSintese' => '',
        'apontamentosSintese' => [],
        'pendenciasSintese' => $total > $processos->count() ? ['Recorte limitado aos processos apresentados; veja o índice e gere recorte menor para o conteúdo completo.'] : [],
        'detalhesSintese' => 'índice e relatório completo de cada processo',
    ])

    <div class="secao">
        <div class="secao-header">
            Processos de {{ $nomeParte }}
            <span class="meta">
                @if($parte['documento']) {{ $parte['documento'] }} · @endif
                gerado em {{ $geradoEm->format('d/m/Y H:i') }}
            </span>
        </div>
        <div class="secao-body">
            @if($processos->isEmpty())
                <p class="muted">Nenhum processo desta parte no acervo.</p>
            @else
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:22px;">#</th>
                            <th style="width:45%;">Número</th>
                            <th>Classe / área</th>
                            <th class="center" style="width:66px;">Monitorado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($processos as $item)
                            @php $p = $item['processo']; @endphp
                            <tr>
                                <td class="mono">{{ $loop->iteration }}</td>
                                <td class="mono" style="white-space:nowrap;">{{ $p->numero_formatado ?: $p->numero_cnj }}</td>
                                <td>{{ $p->classe ?: '—' }}<div class="small muted">{{ $p->area ?: '—' }}</div></td>
                                <td class="center">
                                    @if($p->monitorado)
                                        <span class="badge" style="background-color: #047857;">Sim</span>
                                    @else
                                        <span class="muted">não</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                @if($truncado)
                    <div class="small muted" style="margin-top:6px;">
                        Esta parte tem {{ $total }} processos; este documento traz os
                        {{ $processos->count() }} mais recentes. Gere por recorte menor para o
                        conteúdo completo.
                    </div>
                @endif
            @endif
        </div>
    </div>

    @foreach($processos as $item)
        @php $p = $item['processo']; @endphp
        <div style="page-break-before:always;">
            <div class="secao-header" style="background:#374151;letter-spacing:.06em;">
                Processo {{ $loop->iteration }}/{{ $processos->count() }}
                <span class="meta mono">{{ $p->numero_formatado ?: $p->numero_cnj }}</span>
            </div>
            <div style="height:8px;"></div>
            @include('reports.processo._processo', [
                'processo' => $p,
                'eventos' => $item['eventos'],
                'previaValor' => $item['previaValor'],
                'calculoSalvo' => $item['calculoSalvo'] ?? null,
                'recorte' => $recorte,
            ])
        </div>
    @endforeach
@endsection
