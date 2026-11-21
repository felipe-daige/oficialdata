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
@section('rodape_hash', \App\Support\PdfReport::hashDocumento('processos-lote', $parte['chave'], $processos->count(), $buscaRelatorio['lote_id'] ?? null, $volumesRelatorio['atual'] ?? null))
@section('meta')
    <div>{{ \Illuminate\Support\Str::limit($nomeParte, 38) }}</div>
    <div>{{ $processos->count() }} {{ $processos->count() === 1 ? 'processo' : 'processos' }} · {{ $recorte['rotulo'] }}</div>
@endsection
@section('rodape_nota', 'Serviço auxiliar de acompanhamento processual. Não substitui a consulta ao Diário de Justiça nem ao sistema do tribunal, e não constitui aviso oficial de prazo.')

@section('conteudo')
    @include('reports.partials._sintese', [
        'tituloSintese' => isset($buscaRelatorio) ? 'Processos desta busca' : 'Processos reunidos no acervo',
        'fonteSintese' => 'Dados processuais armazenados e cálculos salvos pelo escritório',
        'dataSintese' => \App\Support\HoraBr::de($geradoEm),
        'indicadoresSintese' => [['label' => 'Processos neste PDF', 'valor' => $processos->count()], ['label' => isset($buscaRelatorio) ? 'Processos nesta busca' : 'Processos da parte', 'valor' => $total]],
        'textoSintese' => '',
        'apontamentosSintese' => [],
        'pendenciasSintese' => $total > $processos->count() ? [isset($volumesRelatorio) ? 'Este arquivo é um volume do relatório; os links na cobertura permitem acessar os demais.' : 'Recorte limitado aos processos apresentados; veja o índice e gere recorte menor para o conteúdo completo.'] : [],
        'detalhesSintese' => 'índice e relatório completo de cada processo',
    ])

    @if(isset($buscaRelatorio))
        <div class="secao">
            <div class="secao-header">Cobertura da busca #{{ $buscaRelatorio['lote_id'] }}</div>
            <div class="secao-body">
                @if(isset($volumesRelatorio))
                    <p><strong>Volume {{ $volumesRelatorio['atual'] }} de {{ $volumesRelatorio['total'] }}</strong> · até 40 processos por arquivo, em ordem de número.</p>
                    @if($volumesRelatorio['anterior']) <p><a href="{{ $volumesRelatorio['anterior'] }}">Baixar volume anterior</a></p> @endif
                    @if($volumesRelatorio['proximo']) <p><a href="{{ $volumesRelatorio['proximo'] }}">Baixar próximo volume</a> · requer acesso à mesma conta.</p> @endif
                @endif
                {{-- 🔴 A frase do "mesmo tribunal" é de 07/11/2026, e não é zelo: a BA passou a ter
                     CINCO fontes (PJe 1º e 2º, Projudi, eproc, SAJ 1º e 2º) e um leitor que soma os
                     escopos concluiria que o tribunal fechou. Não fecha — cada acervo tem recorte
                     próprio, medido e impresso logo abaixo, e portal que corta a contagem (o PJe da
                     BA para em "somente os 50 primeiros") não permite nem dizer quanto falta. --}}
                <p>Resultado restrito aos acervos consultados. Resposta vazia não comprova ausência de processos em outros sistemas. <strong>Somar as fontes de um mesmo tribunal não equivale a cobertura integral dele:</strong> cada acervo tem recorte próprio, declarado abaixo, e parte do que fica de fora não é quantificável porque a origem não publica o total. Processo criminal não equivale a condenação; valor da causa não equivale a dívida.</p>
                @if(! $buscaRelatorio['vinculo_exato'])
                    <p>Relação reconstruída pela janela da consulta e expansões; buscas simultâneas podem compartilhar processos neste recorte.</p>
                @endif
                @foreach($buscaRelatorio['fontes'] as $fonteBusca)
                    <div style="margin-top:8px; page-break-inside:avoid;">
                        <strong>{{ $fonteBusca['nome'] }} — {{ $fonteBusca['rotulo'] }}</strong>
                        @if($fonteBusca['limite_contratado'] ?? null)
                            <p>Escopo contratado: {{ $fonteBusca['limite_contratado'] }}</p>
                        @endif
                        @if($fonteBusca['consultado_em'])
                            <div>Data informada: {{ \App\Support\HoraBr::de($fonteBusca['consultado_em']) ?? $fonteBusca['consultado_em'] }}</div>
                        @elseif($fonteBusca['registrado_em'] ?? null)
                            <div>Atualização registrada pelo sistema: {{ \App\Support\HoraBr::de($fonteBusca['registrado_em']) ?? $fonteBusca['registrado_em'] }}. A fonte não informou data própria.</div>
                        @else
                            <div>Data informada: não informada pela fonte</div>
                        @endif
                        @foreach($fonteBusca['ressalvas'] as $ressalva)
                            <p>{{ $ressalva }}</p>
                        @endforeach
                    </div>
                @endforeach
                <p>Dados do acervo apresentados conforme disponíveis na emissão deste relatório. Certidões são complementos independentes; esta busca não atesta ausência de antecedentes.</p>
            </div>
        </div>
    @endif

    <div class="secao" @if(isset($buscaRelatorio) && $processos->isNotEmpty()) style="page-break-before:always;" @endif>
        <div class="secao-header">
            Processos de {{ $nomeParte }}
            <span class="meta">
                @if($parte['documento']) <x-documento-pdf :valor="$parte['documento']" /> · @endif
                gerado em {{ \App\Support\HoraBr::de($geradoEm) }}
            </span>
        </div>
        <div class="secao-body">
            @if($processos->isEmpty())
                <p class="muted">{{ isset($buscaRelatorio) ? 'Nenhum processo disponível no recorte desta busca. Confira o estado de cada fonte acima.' : 'Nenhum processo desta parte no acervo.' }}</p>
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
                                <td class="mono">{{ ($volumesRelatorio['inicio'] ?? 0) + $loop->iteration }}</td>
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
                        @if(isset($volumesRelatorio))
                            Esta busca tem {{ $total }} processos no recorte. Este volume traz {{ $processos->count() }}; use os links da cobertura para acessar os demais volumes.
                        @else
                        Esta parte tem {{ $total }} processos; este documento traz os
                        {{ $processos->count() }} mais recentes. Gere por recorte menor para o
                        conteúdo completo.
                        @endif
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
            @if(isset($buscaRelatorio))
                <div class="secao">
                    <div class="secao-header">Respostas deste número na busca</div>
                    <div class="secao-body">
                        @forelse(($buscaRelatorio['ocorrencias'][$p->numero_cnj] ?? []) as $ocorrencia)
                            <p><strong>{{ $ocorrencia['nome'] }}</strong>
                                @if($ocorrencia['graus']) · acervo da fonte: grau(s) {{ implode(', ', $ocorrencia['graus']) }} @endif
                                <br>Instância informada: {{ $ocorrencia['instancia_informada'] ?? (isset($ocorrencia['grau_informado']) ? $ocorrencia['grau_informado'].'º grau' : 'não informada nesta resposta') }}
                                <br>Participação informada: {{ $ocorrencia['participacao'] ?: 'não informada pela fonte' }}
                                <br>Situação informada: {{ $ocorrencia['situacao'] ?: 'não informada pela fonte' }}
                            </p>
                        @empty
                            <p>Sem relação individual persistida para comprovar origem, participação e situação nesta busca. Dados do acervo aparecem abaixo.</p>
                        @endforelse
                    </div>
                </div>
            @endif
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
