@foreach ($fichas as $secao)
    @include('pdf._secao', ['icone' => 'documento', 'titulo' => $secao['titulo']])
    @if ($secao['meta'])
        <div class="apoio" style="page-break-after: avoid">{{ $secao['meta'] }}</div>
    @endif
    @foreach ($secao['linhas'] as $linha)
        <table class="inteiro">
            <tr>
                @foreach ($linha as $campo)
                    <td style="width: {{ 100 / count($linha) }}%" class="campo-ficha">
                        @include('pdf._ficha', $campo)
                        @if ($campo['nota'])
                            <div class="nota-ficha apoio">{{ $campo['nota'] }}</div>
                        @endif
                    </td>
                @endforeach
            </tr>
        </table>
    @endforeach
    @foreach ($secao['listas'] as $relacao)
        @if ($relacao['titulo'])
            <div class="subtitulo">{{ $relacao['titulo'] }}</div>
        @endif
        @foreach ($relacao['itens'] as $valor)
            <div class="linha-lista inteiro"><span class="mono apoio" style="margin-right: 12px">{{ $loop->iteration }}</span>{{ $valor }}</div>
        @endforeach
    @endforeach
@endforeach
