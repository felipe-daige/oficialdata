@foreach($fichas as $ficha)
    @php
        $itens = collect($ficha['itens'] ?? [])->filter(fn ($i) => trim((string) ($i['valor'] ?? '')) !== '');
        $listas = collect($ficha['listas'] ?? [])->filter(fn ($l) => ! empty($l['linhas']));
        // Textos longos fluem fora de tabelas: dompdf não divide células entre páginas.
        $grupos = [];
        $curtos = [];
        foreach ($itens as $item) {
            if (mb_strlen((string) $item['valor']) > 110 || str_contains((string) $item['valor'], "\n") || mb_strlen((string) ($item['nota'] ?? '')) > 110) {
                if ($curtos) {
                    $grupos[] = ['itens' => $curtos, 'longo' => false];
                    $curtos = [];
                }
                $grupos[] = ['itens' => [$item], 'longo' => true];
            } else {
                $curtos[] = $item;
                if (count($curtos) === 2) {
                    $grupos[] = ['itens' => $curtos, 'longo' => false];
                    $curtos = [];
                }
            }
        }
        if ($curtos) {
            $grupos[] = ['itens' => $curtos, 'longo' => false];
        }
    @endphp
    @if($itens->isNotEmpty() || $listas->isNotEmpty())
        <div class="secao">
            <div class="secao-header">
                {{ $ficha['titulo'] ?? 'Resultado' }}
                @if(trim((string) ($ficha['meta'] ?? '')) !== '')
                    <div class="evidencia-subtitulo">{{ $ficha['meta'] }}</div>
                @endif
            </div>
            <div class="secao-body">
                @foreach($grupos as $grupo)
                    @if($grupo['longo'])
                        <div class="evidencia-campo-longo">
                            @include('reports.consulta-evidencia._campo', ['item' => $grupo['itens'][0]])
                        </div>
                    @else
                        <table class="evidencia-campos"><tr>
                            @foreach($grupo['itens'] as $item)
                                <td>@include('reports.consulta-evidencia._campo', ['item' => $item])</td>
                            @endforeach
                            @if(count($grupo['itens']) === 1)<td></td>@endif
                        </tr></table>
                    @endif
                @endforeach
                @foreach($listas as $lista)
                    <div class="evidencia-lista-titulo">{{ $lista['titulo'] }}</div>
                    @foreach($lista['linhas'] as $linha)
                        <div class="evidencia-lista-item">{{ $linha }}</div>
                    @endforeach
                @endforeach
            </div>
        </div>
    @endif
@endforeach
