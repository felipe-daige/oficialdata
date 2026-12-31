@php
    use App\Support\Pdf\QrPontos;
    use App\Support\Reports\IconePdf;

    // Na medição as páginas seguintes ainda não têm número; a largura da coluna é fixa.
    $pag = static fn (?string $ancora) => $ancora !== null && isset($paginaDe[$ancora]) ? 'Pág. '.$paginaDe[$ancora] : 'Pág.';
    $cores = [
        'restricao' => ['#a8251b', '#fce7e4', '#f1bfb8'], 'ok' => ['#12663f', '#e3f4ea', '#b3dcc4'],
        'info' => ['#1a4fd0', '#e8effd', '#c4d3f6'], 'neutro' => ['#45536a', '#edf1f6', '#dce2ea'],
    ];
@endphp
@if ($secao !== 'procedencia')
    <div class="cabecalho-repetido">
        @include('pdf._topo', ['paginaAtual' => 2])
    </div>
    @if ($abertura)
        <div class="primeiro-topo">@include('pdf._topo', ['paginaAtual' => 1])</div>
    @endif
@endif

@if ($secao === 'documento')
    <div class="identificacao quadro inteiro">
        <table>
            <tr>
                <td>
                    <div class="nome">{{ $alvo['nome'] }}</div>
                    @if ($alvo['identificador'])
                        <div class="id mono">{{ $alvo['identificador'] }}</div>
                    @endif
                </td>
                <td class="ficha">
                    <table>
                        <tr>
                            <td>@include('pdf._ficha', ['rotulo' => 'Consultada em', 'valor' => $alvo['consultadoEm'] ?? '-'])</td>
                            <td>@include('pdf._ficha', ['rotulo' => 'Fontes', 'valor' => $alvo['fontes']])</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>
    <div class="faixa inteiro">
        <table>
            <tr>
                @foreach ($faixa as $item)
                    <td style="width: {{ floor(100 / count($faixa)) }}%">
                        <img src="{{ IconePdf::uri($item['icone'], $cores[$item['tom']][0], '2.2') }}" width="20" height="20" alt="">{{ $item['texto'] }}
                    </td>
                @endforeach
            </tr>
        </table>
    </div>
    @if ($mapa)
        @include('pdf.comprovante._mapa')
    @endif

    @include('pdf._secao', ['titulo' => 'Resultado por Fonte', 'icone' => 'lista', 'notaSecao' => $alvo['fontes'].($alvo['fontes'] === 1 ? ' Fonte' : ' Fontes')])
    @foreach ($indice as $estado => $linhas)
        <table class="indice" style="margin-top: 4px">
            <tr>
                <td colspan="4" class="grupo-fonte">
                    @include('pdf._selo', ['estado' => $estado])<span class="apoio">{{ count($linhas) }} {{ $frases[$estado][count($linhas) === 1 ? 0 : 1] }}</span>
                </td>
            </tr>
            @foreach ($linhas as $linha)
                <tr>
                    <td style="width: 20px; padding-right: 0"><img src="{{ $linha['logo'] ?? IconePdf::uri('documento', '#7e8b9d', '1.8') }}" width="20" height="20" alt=""></td>
                    <td style="width: 212px" class="fonte">{{ $linha['nome'] }}</td>
                    <td>
                        @if ($linha['fato'] !== '')<strong>{{ $linha['fato'] }}</strong>@if ($linha['complemento'] !== '')<span class="apoio" style="font-size: 13px">, {{ $linha['complemento'] }}</span>@endif
                        @else{{ $linha['complemento'] }}@endif
                    </td>
                    <td style="width: 64px" class="pagina">{{ $pag($linha['ancora']) }}</td>
                </tr>
            @endforeach
        </table>
    @endforeach

    @if ($atencao)
        @include('pdf._secao', ['titulo' => 'Pedem Atenção', 'icone' => 'triangulo', 'notaSecao' => 'O Mais Grave Primeiro'])
        <table class="indice">
            @foreach ($atencao as $item)
                <tr>
                    <td style="width: 28px"><img src="{{ IconePdf::uri($item['icone'], '#7e8b9d', '1.8') }}" width="16" height="16" alt=""></td>
                    <td>
                        <strong>{{ $item['titulo'] }}</strong>
                        <div class="apoio" style="margin-top: 4px">{{ $item['detalhe'] }}</div>
                    </td>
                    <td style="width: 128px; text-align: center">@include('pdf._selo', ['estado' => $item['selo'], 'tom' => $item['tom']])</td>
                    <td style="width: 64px" class="pagina">{{ $pag($item['ancora']) }}</td>
                </tr>
            @endforeach
        </table>
        @if ($maisAtencao)
            <div class="apoio" style="margin-top: 8px">Mais {{ number_format($maisAtencao, 0, ',', '.') }} {{ $maisAtencao === 1 ? 'ocorrência' : 'ocorrências' }} nos comprovantes.</div>
        @endif
    @endif

    @php
        $primeiroAnexo = $paginaDe[$prefixo.'f1'] ?? null;
        $resumoProcedencia = [$procedencia['pedido'], $alvo['fontes'].($alvo['fontes'] === 1 ? ' comprovante anexado' : ' comprovantes anexados')
            .($primeiroAnexo ? ', a partir da página '.$primeiroAnexo : '').'.'];
    @endphp
    @include('pdf.resultado.index', ['secao' => 'procedencia', 'resumoProcedencia' => $resumoProcedencia])

@elseif ($secao === 'procedencia')
    <div class="quadro compacta inteiro">
        <table>
            <tr>
                <td>
                    <div class="apoio" style="font-weight: 600">
                        <img src="{{ IconePdf::uri('documento', '#7e8b9d', '1.8') }}" alt="" width="16" height="16" style="vertical-align: middle; margin-right: 8px">Procedência
                    </div>
                    @foreach ((array) $resumoProcedencia as $linhaProcedencia)
                        <div style="{{ $loop->first ? 'margin-top: 8px; ' : '' }}font-size: 13px; line-height: 18px">{{ $linhaProcedencia }}</div>
                    @endforeach
                    <div class="apoio" style="margin-top: 8px">Impressão Digital do Resultado (SHA-256)</div>
                    @foreach (str_split($procedencia['sha'], 32) as $metade)
                        <div class="sha mono">{{ $metade }}</div>
                    @endforeach
                </td>
                <td class="qr">
                    <table>
                        <tr>
                            <td style="width: 100px"><img width="88" height="88" src="data:image/svg+xml;base64,{{ base64_encode(QrPontos::svg($procedencia['url'])) }}" alt="Código QR para conferir este documento"></td>
                            <td>
                                <strong>Confira este Documento</strong>
                                @foreach (str_split(preg_replace('~^https?://~', '', $procedencia['url']), 22) as $trecho)
                                    <div><a href="{{ $procedencia['url'] }}" class="mono">{{ $trecho }}</a></div>
                                @endforeach
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

@elseif ($secao === 'lote')
    <div class="identificacao quadro inteiro">
        <table>
            <tr>
                <td>
                    <div class="nome">{{ $quantidade }}</div>
                    @if ($cliente)
                        <div class="apoio" style="margin-top: 8px">Cliente: {{ $cliente }}</div>
                    @endif
                </td>
                <td class="ficha" style="width: 296px">
                    <table>
                        @foreach (array_chunk($ficha, 2, true) as $par)
                            <tr>
                                @foreach ($par as $rotulo => $valor)
                                    <td style="padding: 2px 8px 2px 0">@include('pdf._ficha', ['rotulo' => $rotulo, 'valor' => $valor])</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
                </td>
            </tr>
        </table>
    </div>
    @php
        $totalDocumentos = max(1, array_sum($situacoes));
        $barras = ['restricao' => ['#c0392b', 'Com Restrição'], 'pendente' => ['#9aa6b6', 'Não Confirmadas'], 'limpo' => ['#2e8b57', 'Sem Restrição']];
    @endphp
    @include('pdf._secao', ['titulo' => 'Situação das '.$quantidade, 'icone' => 'porcento'])
    <table class="barra">
        <tr>
            @foreach ($barras as $chave => [$cor])
                @if ($situacoes[$chave])
                    <td style="width: {{ round(100 * $situacoes[$chave] / $totalDocumentos, 2) }}%; background-color: {{ $cor }}; border-right: 2px solid #ffffff"></td>
                @endif
            @endforeach
        </tr>
    </table>
    <table class="legenda" style="margin-top: 8px; width: auto">
        <tr>
            @foreach ($barras as $chave => [$cor, $rotulo])
                <td><span class="marcador" style="background-color: {{ $cor }}"></span><strong>{{ number_format($situacoes[$chave], 0, ',', '.') }}</strong>
                    <span class="apoio" style="font-size: 13px">{{ $rotulo }}, {{ round(100 * $situacoes[$chave] / $totalDocumentos) }}%</span></td>
            @endforeach
        </tr>
    </table>

    @if ($atencaoLote)
        @include('pdf._secao', ['titulo' => 'Pedem Atenção', 'icone' => 'triangulo', 'notaSecao' => 'Mais Restrições Primeiro'])
        <table class="tabela atencao-lote">
            <thead>
                <tr><th>Documento</th><th style="width: 300px; text-align: center">Restrições</th><th style="width: 52px; text-align: right">Total</th>@if ($atencaoLote[0]['ancora'] !== null)<th style="width: 64px"></th>@endif</tr>
            </thead>
            @foreach ($atencaoLote as $item)
                <tr>
                    <td><strong>{{ $item['nome'] }}</strong><div class="mono apoio" style="white-space: nowrap">{{ $item['documento'] }}</div></td>
                    <td style="text-align: center">@foreach ($item['restricoes'] as $nomeRestricao)@include('pdf._selo', ['estado' => $nomeRestricao, 'tom' => 'restricao']) @endforeach</td>
                    <td class="numero-col">{{ count($item['restricoes']) }}</td>
                    @if ($item['ancora'] !== null)<td class="pagina">{{ $pag($item['ancora']) }}</td>@endif
                </tr>
            @endforeach
        </table>
        @if ($maisRestricoes)
            <div class="apoio" style="margin-top: 8px">Mais {{ number_format($maisRestricoes, 0, ',', '.') }} com restrição na Lista Completa, {{ isset($paginaDe['grade']) ? 'página '.$paginaDe['grade'] : 'adiante' }}.</div>
        @endif
    @endif

    @include('pdf._secao', ['titulo' => 'Por Fonte', 'icone' => 'lista', 'notaSecao' => number_format(array_sum(array_map('array_sum', $porFonte)), 0, ',', '.').' Consultas'])
    <table class="tabela">
        <thead>
            <tr><th style="width: 28px">Nº</th><th>Fonte</th><th style="width: 80px; text-align: right">Consta</th><th style="width: 80px; text-align: right">Registros</th>
                <th style="width: 88px; text-align: right">Nada Consta</th><th style="width: 96px; text-align: right">Sem Resposta</th></tr>
        </thead>
        @foreach ($fontesDoLote as $chave => $nomeFonte)
            @php $contas = $porFonte[$chave] ?? []; @endphp
            <tr>
                <td class="mono apoio">{{ $loop->iteration }}</td>
                <td><strong>{{ $nomeFonte }}</strong></td>
                @foreach ([['Consta'], ['Encontrado'], ['Nada Consta'], ['Fora do Ar', 'Sem Emissão', 'Em Andamento']] as $estados)
                    @php $conta = array_sum(array_intersect_key($contas, array_flip($estados))); @endphp
                    <td class="numero-col" style="color: {{ $estados === ['Consta'] && $conta ? '#a8251b' : '#0e1a2b' }}">{{ $conta ? number_format($conta, 0, ',', '.') : '-' }}</td>
                @endforeach
            </tr>
        @endforeach
    </table>
    @include('pdf.resultado.index', ['secao' => 'procedencia', 'resumoProcedencia' => $procedencia['pedido']])

@elseif ($secao === 'grade')
    @if ($inicioGrade)
        @include('pdf._secao', ['titulo' => 'Lista Completa', 'icone' => 'lista', 'notaSecao' => 'Por Situação, em Ordem Alfabética'])
        <table class="fontes-grade inteiro">
            @foreach (array_chunk($colunas, 2, true) as $par)
                <tr>
                    @foreach ($par as $chave => $numeroFonte)
                        <td style="width: 50%"><span class="mono apoio">{{ $numeroFonte }}</span>&nbsp;&nbsp;{{ $fontesDoLote[$chave] }}</td>
                    @endforeach
                </tr>
            @endforeach
        </table>
        <table class="legenda" style="margin: 8px 0; width: auto">
            <tr>
                <td class="apoio"><span class="caixa" style="background-color: #fce7e4; border-color: #f1bfb8"><img src="{{ IconePdf::uri('x', '#a8251b', '2.4') }}" width="12" height="12" alt=""></span> Consta ou Positiva</td>
                <td class="apoio"><span class="caixa" style="background-color: #e8effd; border-color: #c4d3f6"><img src="{{ IconePdf::uri('lupa', '#1a4fd0', '2.4') }}" width="12" height="12" alt=""></span> Registros, Leia o Comprovante</td>
                <td class="apoio"><img src="{{ IconePdf::uri('certo', '#9aa6b6', '2.4') }}" width="14" height="14" alt="" style="vertical-align: middle"> Nada Consta ou Regular</td>
                <td class="apoio"><span class="caixa" style="background-color: #edf1f6; border-color: #dce2ea; color: #45536a; font-weight: 700; font-size: 12px; line-height: 18px">?</span> Sem Resposta</td>
            </tr>
        </table>
    @endif
    <table class="grade">
        <thead>
            <tr>
                <th style="width: 24px"></th>
                <th style="width: {{ 682 - 28 - 44 * count($colunas) - 4 }}px; text-align: left">Documento</th>
                @foreach ($colunas as $numeroFonte)
                    <th style="width: 40px">{{ $numeroFonte }}</th>
                @endforeach
            </tr>
        </thead>
        @foreach ($linhas as $linhaGrade)
            @if ($linhaGrade['grupo'])
                <tr>
                    <td colspan="{{ 2 + count($colunas) }}" class="situacao">
                        @include('pdf._selo', ['estado' => $linhaGrade['grupo']['rotulo'], 'tom' => ['restricao' => 'restricao', 'pendente' => 'neutro', 'limpo' => 'ok'][$linhaGrade['grupo']['situacao']]])
                        <span class="apoio" style="margin-left: 8px">{{ $linhaGrade['grupo']['quantidade'] }}</span>
                    </td>
                </tr>
            @endif
            <tr>
                <td class="mono apoio">{{ $linhaGrade['n'] }}</td>
                <td><strong>{{ $linhaGrade['nome'] }}</strong><div class="mono apoio" style="white-space: nowrap">{{ $linhaGrade['documento'] }}</div></td>
                @foreach ($colunas as $chave => $numeroFonte)
                    <td class="simbolo">
                        @switch($linhaGrade['estados'][$chave] ?? null)
                            @case('Consta')
                                <span class="caixa" style="background-color: #fce7e4; border-color: #f1bfb8"><img src="{{ IconePdf::uri('x', '#a8251b', '2.4') }}" width="12" height="12" alt="Consta"></span>
                                @break
                            @case('Encontrado')
                                <span class="caixa" style="background-color: #e8effd; border-color: #c4d3f6"><img src="{{ IconePdf::uri('lupa', '#1a4fd0', '2.4') }}" width="12" height="12" alt="Registros"></span>
                                @break
                            @case('Nada Consta')
                                <img src="{{ IconePdf::uri('certo', '#9aa6b6', '2.4') }}" width="14" height="14" alt="Nada Consta">
                                @break
                            @case(null)
                                <span class="apoio">-</span>
                                @break
                            @default
                                <span class="caixa" style="background-color: #edf1f6; border-color: #dce2ea; color: #45536a; font-weight: 700; font-size: 12px; line-height: 18px">?</span>
                        @endswitch
                    </td>
                @endforeach
            </tr>
        @endforeach
    </table>
@endif
