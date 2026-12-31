@php($trocaCalculo = fn (string $texto) => $texto)
@if ($folha === 'p1')
    @include('pdf._topo')
@else
    <div class="cabecalho-repetido">@include('pdf._topo', ['paginaAtual' => max(2, $paginaAtual)])</div>
@endif
@if ($folha === 'p1')
    <div class="caixa inteiro">
        <table>
            <tr>
                <td>
                    @include('pdf._pilula', ['texto' => 'Estimativa, Não É Cobrança'])
                    <div class="nome-caixa" style="{{ mb_strlen($caixa['nome']) > 60 ? 'font-size: 16px; line-height: 20px' : '' }}">{{ $caixa['nome'] }}</div>
                    @if ($caixa['processo'])
                        <div class="orgao">Processo <span class="doc" style="color: #0e1a2b">{{ $caixa['processo'] }}</span></div>
                    @endif
                </td>
                <td class="lado">
                    <table>
                        @foreach (array_chunk($caixa['fichas'], 2, true) as $parFichas)
                            <tr>
                                @foreach ($parFichas as $rotuloFicha => $valorFicha)
                                    <td style="width: 50%; padding: {{ $loop->parent->first ? 0 : 12 }}px 8px 0 0">
                                        @include('pdf._ficha', ['rotulo' => $rotuloFicha, 'valor' => $valorFicha])
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
                </td>
            </tr>
        </table>
    </div>
    @include('pdf.calculo._total', ['comSoma' => true])
    @if (count($categorias) > 1)
        @include('pdf._secao', ['titulo' => 'Para Onde Vai o Dinheiro', 'icone' => 'dinheiro', 'notaSecao' => 'Por Categoria, do Maior para o Menor'])
        <table class="categorias inteiro">
            @foreach ($categorias as $categoria)
                <tr>
                    <td style="width: 150px; font-weight: 600">{{ $categoria['rotulo'] }}</td>
                    <td style="width: 374px"><div class="barra-fundo"><div style="width: {{ $categoria['largura'] }}px"></div></div></td>
                    <td style="width: 52px; text-align: right"><span class="doc">{{ $categoria['pct'] }}</span></td>
                    <td style="text-align: right"><span class="doc" style="font-weight: 600">{{ $categoria['valor'] }}</span></td>
                </tr>
            @endforeach
        </table>
    @elseif ($categorias)
        @include('pdf._secao', ['titulo' => 'Para Onde Vai o Dinheiro', 'icone' => 'dinheiro'])
        <div style="font-size: 13px">Tudo em {{ $categorias[0]['rotulo'] }}, 100%.</div>
    @endif
@endif
@if ($grafico && ($folha === 'p1' ? $comGrafico : ! $graficoNaP1))
        <div class="inteiro">
            @include('pdf._secao', ['titulo' => 'Quando o Dinheiro Sai', 'icone' => 'relogio', 'notaSecao' => $grafico['nota']])
            <div class="grafico">
                @foreach ($grafico['colunas'] as $colunaGrafico)
                    <div class="coluna-grafico" style="left: {{ $colunaGrafico['esquerda'] }}px; top: {{ 124 - $colunaGrafico['altura'] }}px; width: {{ $colunaGrafico['largura'] }}px; height: {{ $colunaGrafico['altura'] }}px"></div>
                    @if ($colunaGrafico['pico'])
                        <div class="rotulo-grafico" style="left: {{ min(532, $colunaGrafico['esquerda'] + $colunaGrafico['largura'] + 4) }}px; top: {{ max(0, 124 - $colunaGrafico['altura']) }}px">
                            <span class="doc" style="font-weight: 600; color: #0e1a2b">{{ $colunaGrafico['pico']['valor'] }}</span>
                            @if ($colunaGrafico['pico']['destaque'])
                                <div>{{ $colunaGrafico['pico']['destaque'] }}</div>
                            @endif
                        </div>
                    @endif
                    @if ($colunaGrafico['eixo'] !== '')
                        <div class="eixo" style="left: {{ $colunaGrafico['esquerda'] }}px">{{ $colunaGrafico['eixo'] }}</div>
                    @endif
                @endforeach
            </div>
            <table class="apoio">
                <tr>
                    <td>{{ $grafico['eixo'] }}</td>
                    <td style="text-align: right">{{ $grafico['faixa'] }}</td>
                </tr>
            </table>
        </div>
@endif
@if ($folha === 'p1')
    @if ($premissas)
        @include('pdf._secao', ['titulo' => 'Premissas', 'icone' => 'lista', 'notaSecao' => 'Quem Mudar Estes Números Muda o Total'])
        <table class="criterios inteiro">
            <tr>
                @foreach ($dadosPremissas as $rotuloPremissa => $valorPremissa)
                    <td>@include('pdf._ficha', ['rotulo' => $rotuloPremissa, 'valor' => $valorPremissa])</td>
                @endforeach
            </tr>
        </table>
    @endif
    @include('pdf._procedencia', $prova)
@else
    @unless ($premissasNaP1)
        @include('pdf._secao', ['titulo' => 'Premissas', 'icone' => 'lista', 'notaSecao' => 'Quem Mudar Estes Números Muda o Total'])
        <table class="criterios inteiro">
            <tr>
                @foreach ($dadosPremissas as $rotuloPremissa => $valorPremissa)
                    <td>@include('pdf._ficha', ['rotulo' => $rotuloPremissa, 'valor' => $valorPremissa])</td>
                @endforeach
            </tr>
        </table>
    @endunless
    @if ($descricao !== '')
        @include('pdf._secao', ['titulo' => 'Sobre o Processo', 'icone' => 'documento'])
        <div style="font-size: 13px; line-height: 18px">{{ $descricao }}</div>
    @endif
    @include('pdf._secao', ['titulo' => 'A Conta de Cada Custo', 'icone' => 'recibo', 'notaSecao' => 'Valores em R$'])
    @include('pdf.calculo._tabela', ['tabelaCalculo' => $contas])
    @if ($recorte)
        <div class="apoio" style="margin-top: 8px"><strong>Fim do Recorte, {{ number_format($recorte['exibidos'], 0, ',', '.') }} de {{ number_format($recorte['total'], 0, ',', '.') }}.</strong> Os totais contam todas as linhas.</div>
    @endif
    <div class="apoio" style="margin-top: 8px">Reembolsável continua no custo total, porque o dinheiro sai do caixa na hora. Só o custo líquido o desconta.</div>
    @foreach ($avisos as $aviso)
        @include('pdf._ressalva', ['texto' => $aviso])
    @endforeach
    @if ($observacoes !== '')
        @include('pdf._secao', ['titulo' => 'Observações', 'icone' => 'info'])
        <div style="font-size: 13px; line-height: 18px">{{ $observacoes }}</div>
    @endif
@endif
