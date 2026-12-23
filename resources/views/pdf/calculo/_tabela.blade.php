{{-- Tabela de valores da Peça Jurídica. Colunas medidas em Calculo::tabela(): número pelo maior valor. --}}
<table class="demo" style="{{ ($tabelaCalculo['novaPagina'] ?? false) ? 'page-break-before: always' : '' }}">
    <thead>
        <tr>
            @foreach ($tabelaCalculo['colunas'] as $colunaCalculo)
                <th class="{{ $colunaCalculo['direita'] ? 'direita' : '' }}" style="width: {{ $colunaCalculo['largura'] - 16 }}px">{{ $colunaCalculo['rotulo'] }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($tabelaCalculo['linhas'] as $linhaCalculo)
            @php($posicaoCalculo = 0)
            <tr class="{{ $linhaCalculo['classe'] ?? '' }}{{ filled($linhaCalculo['detalhe'] ?? null) ? ' com-detalhe' : '' }}">
                @foreach ($linhaCalculo['celulas'] as $celulaCalculo)
                    @php($vaoCalculo = $celulaCalculo['span'] ?? 1)
                    <td @if ($vaoCalculo > 1) colspan="{{ $vaoCalculo }}" @endif
                        class="{{ $vaoCalculo === 1 && $tabelaCalculo['colunas'][$posicaoCalculo]['direita'] ? 'direita' : '' }}{{ ($celulaCalculo['apoio'] ?? false) ? ' cinza' : '' }}"
                        style="{{ $vaoCalculo === 1 ? 'width: '.($tabelaCalculo['colunas'][$posicaoCalculo]['largura'] - 16).'px;' : '' }}{{ ($celulaCalculo['forte'] ?? false) ? ' font-weight: 600' : '' }}">
                        @if ($celulaCalculo['m'] ?? false)
                            <span class="m">{{ $trocaCalculo($celulaCalculo['t']) }}</span>
                        @else
                            {{ $trocaCalculo($celulaCalculo['t']) }}
                        @endif
                        @if (filled($celulaCalculo['n'] ?? null))
                            @if ($celulaCalculo['abaixo'] ?? false)
                                <div class="nota-celula">{{ $trocaCalculo($celulaCalculo['n']) }}</div>
                            @else
                                <span class="nota-celula">{{ $trocaCalculo($celulaCalculo['n']) }}</span>
                            @endif
                        @endif
                    </td>
                    @php($posicaoCalculo += $vaoCalculo)
                @endforeach
            </tr>
            @if (filled($linhaCalculo['detalhe'] ?? null))
                <tr class="detalhe">
                    <td></td>
                    <td colspan="{{ count($tabelaCalculo['colunas']) - 1 }}">{{ $linhaCalculo['detalhe'] }}</td>
                </tr>
            @endif
        @endforeach
    </tbody>
</table>
